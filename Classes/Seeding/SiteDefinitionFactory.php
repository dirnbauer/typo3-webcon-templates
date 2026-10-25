<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding;

use Webconsulting\WebconTemplates\Seeding\Definition\FileDefinition;
use Webconsulting\WebconTemplates\Seeding\Definition\PageDefinition;
use Webconsulting\WebconTemplates\Seeding\Definition\RecordDefinition;
use Webconsulting\WebconTemplates\Seeding\Definition\SiteDefinition;
use Webconsulting\WebconTemplates\Seeding\Exception\SeedingException;
use Webconsulting\WebconTemplates\Seeding\Exception\ValidationException;

/**
 * Turns a schema-valid site definition (decoded as associative array) into a
 * SiteDefinition and enforces the rules a schema cannot express: one root,
 * unique keys, uids inside the site's block, placeholders that point at
 * existing keys, existing fixture files. Pure: file existence is a callback.
 */
final class SiteDefinitionFactory
{
    /** tt_content properties of a content entry and the column each one sets. */
    private const array CONTENT_PROPERTIES = [
        'ctype' => 'CType',
        'colPos' => 'colPos',
        'layout' => 'layout',
        'frame_class' => 'frame_class',
        'header_layout' => 'header_layout',
        'imageorient' => 'imageorient',
    ];

    /** Plain page properties of the JSON and their pages column. */
    private const array PAGE_TEXT_PROPERTIES = [
        'title' => 'title',
        'slug' => 'slug',
        'navTitle' => 'nav_title',
        'description' => 'description',
        'subtitle' => 'subtitle',
        'abstract' => 'abstract',
        'author' => 'author',
    ];

    /** @var list<string> */
    private array $errors = [];

    /** @var array<string, true> */
    private array $pageKeys = [];

    /** @var array<string, true> "<pageKey>/<recordKey>" */
    private array $recordKeys = [];

    /** @var list<array{where: string, value: mixed}> */
    private array $placeholderValues = [];

    /**
     * @param array<mixed> $data
     * @param ?\Closure(string): bool $fileExists checks an EXT: path; null skips the check
     */
    public function create(array $data, string $source, bool $scratch = false, ?\Closure $fileExists = null): SiteDefinition
    {
        $this->errors = [];
        $this->pageKeys = [];
        $this->recordKeys = [];
        $this->placeholderValues = [];

        $slug = $this->string($data['slug'] ?? '');
        $rootUid = is_int($data['rootUid'] ?? null) ? $data['rootUid'] : 0;
        $this->checkSlugAndRoot($slug, $rootUid, $scratch);

        $pagesData = is_array($data['pages'] ?? null) ? array_values($data['pages']) : [];
        $rootData = null;
        $topLevel = [];
        foreach ($pagesData as $index => $pageData) {
            if (!is_array($pageData)) {
                continue;
            }
            if (($pageData['slug'] ?? null) === '/') {
                if ($rootData !== null) {
                    $this->errors[] = sprintf('/pages/%d: a second page with slug "/"; only the site root has it', $index);
                    continue;
                }
                $rootData = $pageData;
                continue;
            }
            $topLevel[] = $pageData;
        }
        if ($rootData === null) {
            throw new ValidationException($source, ['/pages: no page with slug "/" (the site root)']);
        }
        if (isset($rootData['uid']) && $rootData['uid'] !== $rootUid) {
            $this->errors[] = sprintf('root page: uid %s differs from rootUid %d', $this->string($rootData['uid']), $rootUid);
        }

        // Top-level siblings of the root are its children, after its own.
        $rootData['children'] = array_merge(is_array($rootData['children'] ?? null) ? array_values($rootData['children']) : [], $topLevel);
        if (!$scratch) {
            $rootData['children'] = $this->withSystemPages($rootData['children'], $rootUid);
            $rootData['children'][] = $this->libraryPage($slug, $data['library'] ?? null);
            $rootData['children'][] = $this->formDataPage($slug);
        } elseif (isset($data['library'])) {
            $this->errors[] = '/library: a scratch site has no element library';
        }

        $usedUids = [$rootUid => 'root'];
        $root = $this->page($rootData, 'root', $slug, $rootUid, $scratch, true, $usedUids, $fileExists);
        $this->checkPlaceholders();

        if ($this->errors !== []) {
            throw new ValidationException($source, $this->errors);
        }

        return new SiteDefinition(
            $slug,
            $this->string($data['theme'] ?? ''),
            $this->string($data['set'] ?? ''),
            $rootUid,
            $this->string($data['locale'] ?? ''),
            $this->string($data['websiteTitle'] ?? ''),
            $root,
            $source,
        );
    }

    private function checkSlugAndRoot(string $slug, int $rootUid, bool $scratch): void
    {
        if ($scratch) {
            if (!str_starts_with($slug, '_')) {
                $this->errors[] = sprintf('/slug: "%s" is not a scratch slug (scratch slugs start with "_")', $slug);
            }
            return;
        }
        if (str_starts_with($slug, '_')) {
            $this->errors[] = sprintf('/slug: "%s" is a scratch site; seed it with --scratch', $slug);
            return;
        }
        $expected = ReservedBlocks::rootUid($slug);
        if ($expected === null) {
            $this->errors[] = sprintf('/slug: "%s" is not one of the ten templates (%s)', $slug, implode(', ', ReservedBlocks::slugs()));
        } elseif ($expected !== $rootUid) {
            $this->errors[] = sprintf('/rootUid: %d, but the reserved root of "%s" is %d', $rootUid, $slug, $expected);
        }
    }

    /**
     * The 404 page (root + 1) and the data folder (root + 2) always exist on a
     * template site: their placeholders become real when the template seeds.
     * A definition that does not list them gets these defaults.
     *
     * @param array<mixed> $children
     * @return list<mixed>
     */
    private function withSystemPages(array $children, int $rootUid): array
    {
        $claimed = [];
        $this->collectUids($children, $claimed);
        $children = array_values($children);
        if (!isset($claimed[$rootUid + 1])) {
            $children[] = ['key' => '404', 'uid' => $rootUid + 1, 'title' => 'Page not found', 'slug' => '/404', 'navHide' => true];
        }
        if (!isset($claimed[$rootUid + 2])) {
            $children[] = ['key' => 'data', 'uid' => $rootUid + 2, 'title' => 'Data', 'slug' => '/data', 'doktype' => 254, 'navHide' => true];
        }

        return $children;
    }

    /**
     * The template's element library folder (ReservedBlocks::libraryUid(), the
     * site's elementLibrary.storagePid): a hidden-in-menu sysfolder below the
     * root that holds one demo record per CType, in the order of the
     * definition's `library` list. It always exists on a template site (its
     * placeholder becomes real when the template seeds), empty without a list.
     * An entry is a content entry without colPos; its key defaults to the CType
     * without the `webcon_templates_` prefix (the archetype name).
     *
     * @return array<string, mixed>
     */
    private function libraryPage(string $slug, mixed $library): array
    {
        $content = [];
        $cTypes = [];
        foreach (is_array($library) ? array_values($library) : [] as $index => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $cType = $this->string($entry['ctype'] ?? '');
            if (isset($cTypes[$cType])) {
                $this->errors[] = sprintf('/library/%d: a second record of %s; the picker shows one demo record per CType (first: /library/%d)', $index, $cType, $cTypes[$cType]);
            }
            $cTypes[$cType] = $index;
            if (!isset($entry['key'])) {
                $entry['key'] = str_starts_with($cType, 'webcon_templates_') ? substr($cType, strlen('webcon_templates_')) : $cType;
            }
            $content[] = $entry;
        }

        return [
            'key' => ReservedBlocks::LIBRARY_PAGE_KEY,
            'uid' => ReservedBlocks::libraryUid($slug) ?? 0,
            'title' => ReservedBlocks::LIBRARY_TITLE,
            'slug' => ReservedBlocks::LIBRARY_SLUG,
            'doktype' => 254,
            'navHide' => true,
            'content' => $content,
        ];
    }

    /**
     * The template's form data folder (ReservedBlocks::formDataUid()): an empty
     * sysfolder below the root, hidden in menus, where the template's form
     * submissions are stored as records. The seeder never writes records there.
     *
     * @return array<string, mixed>
     */
    private function formDataPage(string $slug): array
    {
        return [
            'key' => ReservedBlocks::FORM_DATA_PAGE_KEY,
            'uid' => ReservedBlocks::formDataUid($slug) ?? 0,
            'title' => ReservedBlocks::FORM_DATA_TITLE,
            'slug' => ReservedBlocks::FORM_DATA_SLUG,
            'doktype' => 254,
            'navHide' => true,
            'content' => [],
        ];
    }

    /**
     * @param array<mixed> $pages
     * @param array<int, true> $claimed
     */
    private function collectUids(array $pages, array &$claimed): void
    {
        foreach ($pages as $page) {
            if (!is_array($page)) {
                continue;
            }
            if (is_int($page['uid'] ?? null)) {
                $claimed[$page['uid']] = true;
            }
            if (is_array($page['children'] ?? null)) {
                $this->collectUids($page['children'], $claimed);
            }
        }
    }

    /**
     * @param array<mixed> $data
     * @param array<int, string> $usedUids
     * @param ?\Closure(string): bool $fileExists
     */
    private function page(array $data, string $where, string $siteSlug, int $rootUid, bool $scratch, bool $isRoot, array &$usedUids, ?\Closure $fileExists): PageDefinition
    {
        $key = $this->string($data['key'] ?? '');
        $where = sprintf('page "%s"', $key);
        if (isset($this->pageKeys[$key])) {
            $this->errors[] = sprintf('%s: duplicate page key', $where);
        }
        $this->pageKeys[$key] = true;

        $uid = $isRoot ? $rootUid : (is_int($data['uid'] ?? null) ? $data['uid'] : null);
        if (!$isRoot && $uid !== null) {
            if ($scratch) {
                $this->errors[] = sprintf('%s: a scratch site gives no page a fixed uid except the root', $where);
            } elseif (!ReservedBlocks::isSpareUidOf($siteSlug, $uid)
                && !($key === ReservedBlocks::LIBRARY_PAGE_KEY && $uid === ReservedBlocks::libraryUid($siteSlug))
                && !($key === ReservedBlocks::FORM_DATA_PAGE_KEY && $uid === ReservedBlocks::formDataUid($siteSlug))) {
                $this->errors[] = sprintf('%s: uid %d is not a reserved uid of "%s" (%d-%d)', $where, $uid, $siteSlug, $rootUid + 1, $rootUid + 9);
            }
            if (isset($usedUids[$uid])) {
                $this->errors[] = sprintf('%s: uid %d is already used by %s', $where, $uid, $usedUids[$uid]);
            }
            $usedUids[$uid] = $where;
        }
        $systemPage = !$scratch && $uid !== null && ($uid === $rootUid + 1 || $uid === $rootUid + 2);

        $values = [];
        foreach (self::PAGE_TEXT_PROPERTIES as $property => $column) {
            if (isset($data[$property]) && is_string($data[$property])) {
                $values[$column] = $data[$property];
            }
        }
        $values['doktype'] = is_int($data['doktype'] ?? null) ? $data['doktype'] : ($uid === $rootUid + 2 && !$scratch ? 254 : 1);
        $values['hidden'] = ($data['hidden'] ?? false) === true ? 1 : 0;
        $values['nav_hide'] = is_bool($data['navHide'] ?? null) ? (int)$data['navHide'] : ($systemPage ? 1 : 0);
        foreach (['backendLayout' => 'backend_layout', 'backendLayoutNextLevel' => 'backend_layout_next_level'] as $property => $column) {
            if (isset($data[$property]) && is_string($data[$property])) {
                $layout = $data[$property];
                $values[$column] = $layout === '' || str_starts_with($layout, 'pagets__') ? $layout : 'pagets__' . $layout;
            }
        }
        if ($isRoot) {
            $values['is_siteroot'] = 1;
        }
        $values = $this->mergeFields($values, $data['fields'] ?? null, $where);

        $files = $this->files($data['files'] ?? null, $where, $fileExists);
        if (is_array($data['media'] ?? null)) {
            if (isset($files['media'])) {
                $this->errors[] = sprintf('%s: media is given twice (media and files.media)', $where);
            }
            $files['media'] = $this->fileList($data['media'], $where . ' media', $fileExists);
        }
        $this->rememberPlaceholders($where, $values, $files);

        $records = [];
        $seenRecords = [];
        foreach (is_array($data['content'] ?? null) ? array_values($data['content']) : [] as $recordData) {
            if (!is_array($recordData)) {
                continue;
            }
            $record = $this->record($recordData, $where, $fileExists);
            if (isset($seenRecords[$record->key])) {
                $this->errors[] = sprintf('%s: duplicate content key "%s"', $where, $record->key);
            }
            $seenRecords[$record->key] = true;
            $this->recordKeys[$key . '/' . $record->key] = true;
            $records[] = $record;
        }

        $children = [];
        foreach (is_array($data['children'] ?? null) ? array_values($data['children']) : [] as $childData) {
            if (is_array($childData)) {
                $children[] = $this->page($childData, $where, $siteSlug, $rootUid, $scratch, false, $usedUids, $fileExists);
            }
        }

        return new PageDefinition($key, $uid, $values, $files, $records, $children);
    }

    /**
     * @param array<mixed> $data
     * @param ?\Closure(string): bool $fileExists
     */
    private function record(array $data, string $pageWhere, ?\Closure $fileExists): RecordDefinition
    {
        $key = $this->string($data['key'] ?? '');
        $table = is_string($data['table'] ?? null) ? $data['table'] : 'tt_content';
        $where = sprintf('%s, content "%s"', $pageWhere, $key);
        $values = [];
        foreach (self::CONTENT_PROPERTIES as $property => $column) {
            if (!array_key_exists($property, $data)) {
                continue;
            }
            if ($table !== 'tt_content') {
                $this->errors[] = sprintf('%s: "%s" only applies to tt_content (table is %s)', $where, $property, $table);
                continue;
            }
            $value = $data[$property];
            if (is_string($value) || is_int($value)) {
                $values[$column] = $value;
            }
        }
        if ($table === 'tt_content') {
            if (!isset($values['CType'])) {
                $this->errors[] = sprintf('%s: ctype is required for tt_content', $where);
            }
            $values['colPos'] ??= 0;
            $values['hidden'] = ($data['hidden'] ?? false) === true ? 1 : 0;
        } elseif (is_bool($data['hidden'] ?? null)) {
            $values['hidden'] = (int)$data['hidden'];
        }
        $values = $this->mergeFields($values, $data['fields'] ?? null, $where);

        $flexform = null;
        if (is_array($data['flexform'] ?? null)) {
            if ($table !== 'tt_content') {
                $this->errors[] = sprintf('%s: flexform only applies to tt_content', $where);
            }
            $flexform = $this->flexform($data['flexform']);
        }
        $files = $this->files($data['files'] ?? null, $where, $fileExists);
        $this->rememberPlaceholders($where, $values, $files, $flexform);
        $collections = $this->collections($data['collections'] ?? null, $where, $fileExists);

        return new RecordDefinition($key, $table, $values, $files, $collections, $flexform);
    }

    /**
     * @param ?\Closure(string): bool $fileExists
     * @return array<string, list<RecordDefinition>>
     */
    private function collections(mixed $data, string $where, ?\Closure $fileExists): array
    {
        if (!is_array($data)) {
            return [];
        }
        $collections = [];
        foreach ($data as $field => $items) {
            $field = (string)$field;
            $children = [];
            $seen = [];
            foreach (is_array($items) ? array_values($items) : [] as $position => $item) {
                if (!is_array($item)) {
                    continue;
                }
                $key = is_string($item['key'] ?? null) ? $item['key'] : (string)$position;
                $childWhere = sprintf('%s, %s[%s]', $where, $field, $key);
                if (isset($seen[$key])) {
                    $this->errors[] = sprintf('%s: duplicate collection key', $childWhere);
                }
                $seen[$key] = true;
                $values = is_bool($item['hidden'] ?? null) ? ['hidden' => (int)$item['hidden']] : [];
                $values = $this->mergeFields($values, $item['fields'] ?? null, $childWhere);
                $files = $this->files($item['files'] ?? null, $childWhere, $fileExists);
                $this->rememberPlaceholders($childWhere, $values, $files);
                $children[] = new RecordDefinition($key, null, $values, $files, $this->collections($item['collections'] ?? null, $childWhere, $fileExists));
            }
            $collections[$field] = $children;
        }

        return $collections;
    }

    /**
     * @param array<string, string|int|float|bool> $values
     * @return array<string, string|int|float|bool>
     */
    private function mergeFields(array $values, mixed $fields, string $where): array
    {
        if (!is_array($fields)) {
            return $values;
        }
        foreach ($fields as $column => $value) {
            $column = (string)$column;
            if (array_key_exists($column, $values)) {
                $this->errors[] = sprintf('%s: fields.%s repeats a value the entry already sets', $where, $column);
                continue;
            }
            if (in_array($column, ['uid', 'pid'], true)) {
                $this->errors[] = sprintf('%s: fields.%s cannot be seeded', $where, $column);
                continue;
            }
            if (is_bool($value)) {
                $values[$column] = $value ? 1 : 0;
            } elseif (is_string($value) || is_int($value) || is_float($value)) {
                $values[$column] = $value;
            }
        }

        return $values;
    }

    /**
     * @param ?\Closure(string): bool $fileExists
     * @return array<string, list<FileDefinition>>
     */
    private function files(mixed $data, string $where, ?\Closure $fileExists): array
    {
        if (!is_array($data)) {
            return [];
        }
        $files = [];
        foreach ($data as $field => $list) {
            $files[(string)$field] = $this->fileList(is_array($list) ? $list : [], sprintf('%s files.%s', $where, (string)$field), $fileExists);
        }

        return $files;
    }

    /**
     * @param array<mixed> $list
     * @param ?\Closure(string): bool $fileExists
     * @return list<FileDefinition>
     */
    private function fileList(array $list, string $where, ?\Closure $fileExists): array
    {
        $files = [];
        foreach (array_values($list) as $index => $file) {
            if (!is_array($file)) {
                continue;
            }
            $src = $this->string($file['src'] ?? '');
            if ($fileExists !== null && !$fileExists($src)) {
                $this->errors[] = sprintf('%s[%d]: fixture file %s does not exist', $where, $index, $src);
            }
            $files[] = new FileDefinition(
                $src,
                is_string($file['alt'] ?? null) ? $file['alt'] : null,
                is_string($file['title'] ?? null) ? $file['title'] : null,
                is_string($file['description'] ?? null) ? $file['description'] : null,
                is_string($file['link'] ?? null) ? $file['link'] : null,
                is_array($file['crop'] ?? null) ? (json_encode($file['crop'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) ?: null) : null,
            );
        }

        return $files;
    }

    /**
     * @param array<mixed> $data
     * @return array<string, array<string, string|int|float|bool>>
     */
    private function flexform(array $data): array
    {
        $flexform = [];
        foreach ($data as $sheet => $fields) {
            foreach (is_array($fields) ? $fields : [] as $field => $value) {
                if (is_string($value) || is_int($value) || is_float($value) || is_bool($value)) {
                    $flexform[(string)$sheet][(string)$field] = is_bool($value) ? (int)$value : $value;
                }
            }
        }

        return $flexform;
    }

    /**
     * @param array<string, string|int|float|bool> $values
     * @param array<string, list<FileDefinition>> $files
     * @param array<string, array<string, string|int|float|bool>>|null $flexform
     */
    private function rememberPlaceholders(string $where, array $values, array $files, ?array $flexform = null): void
    {
        $this->placeholderValues[] = ['where' => $where, 'value' => $values];
        $this->placeholderValues[] = ['where' => $where, 'value' => $flexform ?? []];
        foreach ($files as $list) {
            foreach ($list as $file) {
                $this->placeholderValues[] = ['where' => $where, 'value' => $file->link ?? ''];
            }
        }
    }

    /**
     * Runs after the whole tree is read, so a placeholder may point forward.
     */
    private function checkPlaceholders(): void
    {
        foreach ($this->placeholderValues as ['where' => $where, 'value' => $value]) {
            try {
                $references = PlaceholderResolver::referencesIn($value);
            } catch (SeedingException $exception) {
                $this->errors[] = sprintf('%s: %s', $where, $exception->getMessage());
                continue;
            }
            foreach ($references as $reference) {
                if (in_array($reference['type'], [PlaceholderResolver::PAGE, PlaceholderResolver::PAGEUID], true) && !isset($this->pageKeys[$reference['target']])) {
                    $this->errors[] = sprintf('%s: %s points to no page of this site', $where, $reference['token']);
                }
                if ($reference['type'] === PlaceholderResolver::RECORD && !isset($this->recordKeys[$reference['target']])) {
                    $this->errors[] = sprintf('%s: %s points to no content entry of this site', $where, $reference['token']);
                }
            }
        }
    }

    private function string(mixed $value): string
    {
        return is_scalar($value) ? (string)$value : '';
    }
}
