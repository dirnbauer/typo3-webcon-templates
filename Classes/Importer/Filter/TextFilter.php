<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Filter;

use Webconsulting\WebconTemplates\Importer\Asset\AssetRecord;
use Webconsulting\WebconTemplates\Importer\Dom\Query;
use Webconsulting\WebconTemplates\Importer\ImporterException;
use Webconsulting\WebconTemplates\Importer\Mapping\CollectionRule;
use Webconsulting\WebconTemplates\Importer\Mapping\ContentRef;
use Webconsulting\WebconTemplates\Importer\Mapping\FieldRule;
use Webconsulting\WebconTemplates\Importer\Mapping\FileRule;
use Webconsulting\WebconTemplates\Importer\Mapping\PageRule;
use Webconsulting\WebconTemplates\Importer\Mapping\SectionRule;
use Webconsulting\WebconTemplates\Importer\Output\OutputWriter;
use Webconsulting\WebconTemplates\Seeding\JsonSchemaValidator;

/**
 * `text` (contract §6/§7): section texts, images and repeated items →
 * Resources/Private/Data/Sites/<slug>.json, the site definition the seeder
 * reads. Text rules (curly quotes, replacements) and the identity scrub run
 * on every string; link fields get `{{page:<key>}}` placeholders; the result
 * is validated against Resources/Private/Data/Sites/_schema.json.
 */
final class TextFilter implements TemplateFilter
{
    private const array CHILD_TABLES = [
        'webcon_items' => 'webcon_templates_item',
        'webcon_facts' => 'webcon_templates_fact',
        'facts' => 'webcon_templates_fact',
        'links' => 'webcon_templates_fact',
        'features' => 'webcon_templates_fact',
    ];

    /** @var array<string, string> content sources the site uses → their fixture path, in order of appearance (imageCredits) */
    private array $usedSources = [];

    public function id(): string
    {
        return 'text';
    }

    public function apply(ImportDocument $document, FilterContext $context): void
    {
        $this->usedSources = [];
        $pages = [];
        foreach ($context->mapping->pages as $page) {
            $pages[] = $this->page($page, $document, $context);
        }
        $pages = $this->fillGenerated($pages, $context);
        $library = [];
        foreach ($context->mapping->library as $ref) {
            $entry = $ref->section !== null ? $this->section($ref, $document, $context, 'library') : $this->literal($ref, $context);
            if ($entry !== null) {
                // A library record has no column: the seeder puts it into the library folder.
                unset($entry['colPos']);
                $library[] = $entry;
            }
        }

        $site = [
            'slug' => $context->template->slug,
            'theme' => $context->template->theme,
            'set' => $context->mapping->set,
            'rootUid' => $context->mapping->rootUid,
            'locale' => $context->mapping->locale,
            'websiteTitle' => $context->mapping->websiteTitle !== '' ? $context->mapping->websiteTitle : $context->template->theme,
            'pages' => $pages,
        ];
        if ($library !== []) {
            $site['library'] = $library;
        }
        $this->scrub($site, '', $context);
        $this->validate($site, $context);
        $document->siteData = $site;

        $json = self::json($site);
        $path = 'Resources/Private/Data/Sites/' . $context->template->slug . '.json';
        $action = $context->writer->write($path, $json, OutputWriter::DATA, $this->id());
        $context->report->note($this->id(), sprintf('%s: %s (%d pages, %d content elements%s)', $path, $action, count($context->mapping->allPages()), $this->countContent($pages), $library === [] ? '' : sprintf(', %d library records', count($library))));
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function json(array $data): string
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        // Two-space indent like the other data files.
        $json = (string)preg_replace_callback('/^( +)/m', static fn(array $m): string => str_repeat(' ', intdiv(strlen($m[1]), 2)), $json);

        return $json . "\n";
    }

    /**
     * @return array<string, mixed>
     */
    private function page(PageRule $page, ImportDocument $document, FilterContext $context): array
    {
        $out = ['key' => $page->key];
        $route = $page->route ?? $context->mapping->route;
        $properties = $page->properties;
        foreach ($page->extracted as $name => $rule) {
            if (!$context->snapshot->hasRoute($route)) {
                $context->report->error($this->id(), sprintf('page %s: %s reads route %s, which is not in the snapshot.', $page->key, $name, $route));
                continue;
            }
            $root = $document->document($route)->documentElement;
            if ($root === null) {
                continue;
            }
            $value = $this->field($root, $rule, $route, $context, 'page ' . $page->key);
            if ($value !== null) {
                $properties[$name] = $value;
            }
        }
        foreach (['uid', 'title', 'slug', 'doktype', 'hidden', 'backendLayout', 'backendLayoutNextLevel', 'navTitle', 'navHide', 'description', 'subtitle', 'abstract', 'author'] as $property) {
            if (!array_key_exists($property, $properties)) {
                continue;
            }
            $value = $properties[$property];
            if (is_string($value) && in_array($property, ['title', 'navTitle', 'description', 'subtitle', 'abstract'], true)) {
                $value = $context->textRules->apply($value);
            }
            $out[$property] = in_array($property, ['uid', 'doktype'], true) ? (int)$value : (in_array($property, ['hidden', 'navHide'], true) ? (bool)$value : $value);
        }
        foreach ($page->fields as $name => $value) {
            if (is_string($value)) {
                $value = $this->isLinkName($name) ? $context->links->resolve($value, $route) : $context->textRules->apply($value);
            }
            $out['fields'][$name] = $value;
        }
        // Page file fields (`media`: an article's cover, a contributor's portrait), read from the
        // page's own route like the extracted properties above.
        if ($page->files !== []) {
            $pageRoot = $context->snapshot->hasRoute($route) ? $document->document($route)->documentElement : null;
            if ($pageRoot === null) {
                $context->report->error($this->id(), sprintf('page %s: files read route %s, which is not in the snapshot.', $page->key, $route));
            } else {
                foreach ($page->files as $rule) {
                    $list = $this->files($pageRoot, $rule, $route, $context, 'page ' . $page->key);
                    if ($list !== null) {
                        $out['files'][$rule->name] = $list;
                    }
                }
            }
        }
        // Literal page files name a shipped fixture (passed through like literal content files).
        foreach ($page->literalFiles as $name => $list) {
            $out['files'][$name] = $list;
        }
        $content = [];
        foreach ($page->content as $ref) {
            $entry = $ref->section !== null ? $this->section($ref, $document, $context, $page->key) : $this->literal($ref, $context);
            if ($entry !== null) {
                $content[] = $entry;
            }
        }
        $out['content'] = $content;
        if ($page->children !== []) {
            $out['children'] = array_map(fn(PageRule $child): array => $this->page($child, $document, $context), $page->children);
        }

        return $out;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function section(ContentRef $ref, ImportDocument $document, FilterContext $context, string $pageKey): ?array
    {
        $section = $context->mapping->section((string)$ref->section);
        $where = sprintf('page %s / %s', $pageKey, $ref->key);
        if (!$context->snapshot->hasRoute($section->route)) {
            $context->report->error($this->id(), sprintf('%s: route %s is not in the snapshot.', $where, $section->route));

            return null;
        }
        $root = Extraction::sectionRoot($document, $section);
        if ($root === null) {
            if (!$section->optional) {
                $context->report->error($this->id(), sprintf('%s: section selector "%s" matches nothing on %s (stale anchor).', $where, $section->select, $section->route));
            }

            return null;
        }
        $entry = $this->head($ref->key, $section, $ref->variant, $context, $where);
        $fields = [];
        foreach ($section->fields as $rule) {
            $value = $this->field($root, $rule, $section->route, $context, $where);
            if ($value !== null) {
                $fields[$rule->name] = $value;
            }
        }
        $this->checkFields($section, array_keys($fields), $context, $where);
        $files = [];
        foreach ($section->files as $rule) {
            $list = $this->files($root, $rule, $section->route, $context, $where);
            if ($list !== null) {
                $files[$rule->name] = $list;
            }
        }
        $collections = [];
        foreach ($section->collections as $rule) {
            $items = $this->collection($root, $rule, $section->route, $context, $where);
            if ($items !== null) {
                $collections[$rule->name] = $items;
                if ($rule->name === 'webcon_items') {
                    $this->checkItemFields($section, $items, $context, $where);
                }
            }
        }
        $entry['fields'] = $fields;
        if ($files !== []) {
            $entry['files'] = $files;
        }
        if ($collections !== []) {
            $entry['collections'] = $collections;
        }
        if ($section->flexform !== []) {
            $entry['flexform'] = $section->flexform;
        }

        return $this->override($entry, $ref, $context);
    }

    /**
     * @return array<string, mixed>
     */
    private function head(string $key, SectionRule $section, ?string $variant, FilterContext $context, string $where): array
    {
        $entry = ['key' => $key, 'ctype' => $section->ctype, 'colPos' => $section->colPos];
        $variant ??= $section->variant;
        $layout = $section->layout;
        if ($variant !== null) {
            $resolved = $context->archetypes->layout($section->archetype, $variant);
            if ($resolved === null) {
                $message = sprintf('%s: archetype %s has no variant "%s" (known: %s).', $where, $section->archetype, $variant, implode(', ', $context->archetypes->variants($section->archetype)) ?: 'Build/Data/archetypes.json missing');
                $context->archetypes->isEmpty() ? $context->report->warn($this->id(), $message) : $context->report->error($this->id(), $message);
            } else {
                $layout = $resolved;
            }
        }
        if ($layout !== null) {
            $entry['layout'] = $layout;
        }
        if ($section->frameClass !== null) {
            $entry['frame_class'] = $section->frameClass;
        }
        if ($section->headerLayout !== null) {
            $entry['header_layout'] = $section->headerLayout;
        }
        if ($section->imageorient !== null) {
            $entry['imageorient'] = $section->imageorient;
        }
        if ($section->hidden) {
            $entry['hidden'] = true;
        }
        if (!$context->archetypes->isEmpty() && str_starts_with($section->ctype, 'webcon_templates_') && !$context->archetypes->has($section->archetype)) {
            $context->report->error($this->id(), sprintf('%s: unknown archetype %s.', $where, $section->archetype));
        }

        return $entry;
    }

    /**
     * Applies `as:` / literal overrides of a content reference.
     *
     * @param array<string, mixed> $entry
     * @return array<string, mixed>
     */
    private function override(array $entry, ContentRef $ref, FilterContext $context): array
    {
        foreach ($ref->overrides as $key => $value) {
            if (in_array($key, ['fields', 'files', 'collections', 'flexform'], true) && is_array($value)) {
                $current = is_array($entry[$key] ?? null) ? $entry[$key] : [];
                foreach ($value as $name => $override) {
                    if ($override === null) {
                        unset($current[$name]);
                        continue;
                    }
                    $current[$name] = $key === 'fields' && is_string($override) && !$this->isLinkName((string)$name) ? $context->textRules->apply($override) : $override;
                }
                $entry[$key] = $current;
                continue;
            }
            $entry[$key] = $value;
        }
        if (isset($entry['fields']) && is_array($entry['fields'])) {
            foreach ($entry['fields'] as $name => $value) {
                if (is_string($value) && $this->isLinkName((string)$name)) {
                    $entry['fields'][$name] = $context->links->resolve($value, $context->mapping->route);
                }
            }
        }
        return $entry;
    }

    /**
     * @return array<string, mixed>
     */
    private function literal(ContentRef $ref, FilterContext $context): array
    {
        $table = $ref->overrides['table'] ?? 'tt_content';
        // Records of other tables (`table: sys_category`) carry neither CType nor colPos.
        $entry = $table === 'tt_content'
            ? ['key' => $ref->key, 'ctype' => $ref->overrides['ctype'] ?? 'text', 'colPos' => 0, 'fields' => []]
            : ['key' => $ref->key, 'fields' => []];
        $entry = $this->override($entry, $ref, $context);
        if ($ref->generate !== null) {
            $entry['$generate'] = $ref->generate;
        }

        return $entry;
    }

    private function field(\Dom\Element $scope, FieldRule $rule, string $route, FilterContext $context, string $where): ?string
    {
        if ($rule->value !== null) {
            $value = $rule->value;
        } else {
            $elements = Query::all($scope, (string)$rule->select);
            if ($elements === []) {
                if ($rule->default !== null) {
                    return $rule->default;
                }
                if (!$rule->optional) {
                    $context->report->error($this->id(), sprintf('%s field %s: selector "%s" matches nothing (stale anchor).', $where, $rule->name, $rule->select));
                }

                return null;
            }
            if (!$rule->all) {
                $elements = [$elements[0]];
            }
            $parts = [];
            foreach ($elements as $element) {
                $text = $context->extractor->extract($element, $rule);
                if ($text !== '') {
                    $parts[] = $text;
                }
            }
            $value = implode($rule->join, $parts);
            if ($rule->map !== []) {
                $tokens = preg_split('/\s+/', $value) ?: [];
                foreach ($rule->map as $token => $mapped) {
                    if (in_array($token, $tokens, true)) {
                        return $mapped;
                    }
                }

                return $rule->default;
            }
            if ($value === '' && $rule->default !== null) {
                $value = $rule->default;
            }
        }
        if ($rule->isLink()) {
            return $context->links->resolve($value, $route);
        }

        return $rule->raw ? $value : $context->textRules->apply($value, $rule->replace);
    }

    /**
     * @return list<array<string, string>>|null
     */
    private function files(\Dom\Element $scope, FileRule $rule, string $route, FilterContext $context, string $where): ?array
    {
        $elements = Extraction::fileElements($scope, $rule);
        if ($elements === []) {
            if (!$rule->optional) {
                $context->report->error($this->id(), sprintf('%s file %s: selector "%s" matches nothing (stale anchor).', $where, $rule->name, $rule->select));
            }

            return null;
        }
        $out = [];
        foreach ($elements as $element) {
            $image = Extraction::imageOf($element);
            if ($image === null) {
                continue;
            }
            $source = Extraction::sourceOf($image, $context->snapshot, $route);
            if ($source === null) {
                $context->report->error($this->id(), sprintf('%s file %s: %s is not in the snapshot.', $where, $rule->name, $image['url']));
                continue;
            }
            try {
                $target = $context->assets->target($source, 'content');
            } catch (ImporterException $exception) {
                $context->report->error($this->id(), $where . ': ' . $exception->getMessage());
                continue;
            }
            $this->usedSources[$source] ??= $target->extPath();
            $record = $context->manifest->get($source);
            // The upstream alt fits the context (the same portrait is decorative in one
            // place, described in another); a replaced picture needs the manifest's alt.
            $replaced = $record !== null && in_array($record->decision, ['replace', 'regenerate'], true);
            $alt = $rule->alt
                ?? ($replaced ? $record->alt : null)
                ?? $image['element']->getAttribute('alt')
                ?? $record->alt
                ?? '';
            $file = ['src' => $target->extPath(), 'alt' => $context->textRules->apply(trim($alt))];
            $title = $rule->title ?? $record?->title;
            if ($title !== null && $title !== '') {
                $file['title'] = $context->textRules->apply($title);
            }
            $description = $rule->description ?? $record?->description;
            if ($description !== null && $description !== '') {
                $file['description'] = $context->textRules->apply($description);
            }
            if ($rule->link !== null && $rule->link !== '') {
                $file['link'] = $rule->link;
            }
            $out[] = $file;
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function collection(\Dom\Element $scope, CollectionRule $rule, string $route, FilterContext $context, string $where): ?array
    {
        $where .= ' ' . $rule->name;
        $table = self::CHILD_TABLES[$rule->name] ?? null;
        $known = $table !== null ? $context->archetypes->childFields($table) : [];
        $items = [];
        foreach ($rule->values as $values) {
            $fields = [];
            foreach ($values as $name => $value) {
                $fields[$name] = is_string($value) ? ($this->isLinkName($name) ? $context->links->resolve($value, $route) : $context->textRules->apply($value)) : $value;
            }
            $items[] = ['fields' => $fields];
        }
        if ($rule->select !== null) {
            $elements = Extraction::collectionElements($scope, $rule);
            if ($elements === [] && !$rule->optional) {
                $context->report->error($this->id(), sprintf('%s: selector "%s" matches nothing (stale anchor).', $where, $rule->select));

                return null;
            }
            // `parallel` fields read the n-th match in the collection's parent (upstream keeps a
            // treatment index or a tab list beside the items it labels).
            $parallel = [];
            foreach ($rule->fields as $field) {
                if ($field->parallel && $field->select !== null) {
                    $parallel[$field->name] = Query::all($scope, $field->select);
                    if (count($parallel[$field->name]) !== count($elements) && !$field->optional) {
                        $context->report->warn($this->id(), sprintf('%s field %s: %d parallel match(es) for %d item(s).', $where, $field->name, count($parallel[$field->name]), count($elements)));
                    }
                }
            }
            foreach ($elements as $index => $element) {
                $item = [];
                $fields = [];
                foreach ($rule->fields as $field) {
                    if (isset($parallel[$field->name])) {
                        $match = $parallel[$field->name][$index] ?? null;
                        $text = $match !== null ? $context->extractor->extract($match, $field) : '';
                        if ($text !== '') {
                            $fields[$field->name] = $field->raw ? $text : $context->textRules->apply($text, $field->replace);
                        }
                        continue;
                    }
                    $value = $this->field($element, $field, $route, $context, $where . '[' . $index . ']');
                    if ($value !== null) {
                        $fields[$field->name] = $value;
                    }
                }
                $item['fields'] = $fields;
                $files = [];
                foreach ($rule->files as $file) {
                    $list = $this->files($element, $file, $route, $context, $where . '[' . $index . ']');
                    if ($list !== null) {
                        $files[$file->name] = $list;
                    }
                }
                if ($files !== []) {
                    $item['files'] = $files;
                }
                $collections = [];
                foreach ($rule->collections as $child) {
                    $list = $this->collection($element, $child, $route, $context, $where . '[' . $index . ']');
                    if ($list !== null) {
                        $collections[$child->name] = $list;
                    }
                }
                if ($collections !== []) {
                    $item['collections'] = $collections;
                }
                if ($fields === [] && $files === [] && $collections === []) {
                    $context->report->warn($this->id(), sprintf('%s[%d]: nothing extracted, item skipped.', $where, $index));
                    continue;
                }
                $items[] = $item;
            }
        }
        if ($known !== []) {
            foreach ($items as $item) {
                $fieldNames = array_keys($item['fields']);
                foreach (array_diff([...$fieldNames, ...array_keys(is_array($item['files'] ?? null) ? $item['files'] : []), ...array_keys(is_array($item['collections'] ?? null) ? $item['collections'] : [])], $known) as $unknown) {
                    $context->report->error($this->id(), sprintf('%s: %s has no field "%s" (known: %s).', $where, $table, $unknown, implode(', ', $known)));
                }
            }
        }

        return $items;
    }

    /**
     * @param list<string> $names
     */
    private function checkFields(SectionRule $section, array $names, FilterContext $context, string $where): void
    {
        $known = $context->archetypes->fields($section->archetype);
        if ($known === [] || !str_starts_with($section->ctype, 'webcon_templates_')) {
            return;
        }
        $names = [...$names, ...array_map(static fn(FileRule $rule): string => $rule->name, $section->files), ...array_map(static fn(CollectionRule $rule): string => $rule->name, $section->collections)];
        foreach (array_diff($names, $known) as $unknown) {
            // The column exists on tt_content, but this CType's form does not show it.
            $context->report->warn($this->id(), sprintf('%s: archetype %s does not show field "%s" (archetypes.json lists: %s).', $where, $section->archetype, $unknown, implode(', ', $known)));
        }
    }

    /**
     * The item table has every column, but each archetype's inline form shows only
     * its subset (archetypes.json `items.fields`): a value outside it is seeded yet
     * invisible to editors (e.g. a faq answer mapped to `text` instead of `content`).
     *
     * @param list<array<string, mixed>> $items
     */
    private function checkItemFields(SectionRule $section, array $items, FilterContext $context, string $where): void
    {
        $shown = $context->archetypes->itemFields($section->archetype);
        if ($shown === [] || !str_starts_with($section->ctype, 'webcon_templates_')) {
            return;
        }
        $used = [];
        foreach ($items as $item) {
            foreach (['fields', 'files', 'collections'] as $part) {
                if (is_array($item[$part] ?? null)) {
                    $used = [...$used, ...array_map('strval', array_keys($item[$part]))];
                }
            }
        }
        foreach (array_diff(array_unique($used), $shown) as $hidden) {
            $context->report->warn($this->id(), sprintf('%s webcon_items: the %s item form does not show "%s" (archetypes.json items.fields: %s).', $where, $section->archetype, $hidden, implode(', ', $shown)));
        }
    }

    /**
     * Fills `generate:` entries once every page is known. imageCredits lists the content
     * images the site uses: the credit most of them share is stated once in the text, and
     * an image whose author, licence or treatment differs says so in its own line. A
     * textmedia entry also gets every image as a thumbnail (`files.assets`, alt "" because
     * the caption describes it); a text entry gets the list in the text instead.
     *
     * @param list<array<string, mixed>> $pages
     * @return list<array<string, mixed>>
     */
    private function fillGenerated(array $pages, FilterContext $context): array
    {
        foreach ($pages as $i => $page) {
            $content = is_array($page['content'] ?? null) ? $page['content'] : [];
            foreach ($content as $j => $entry) {
                if (!is_array($entry) || !isset($entry['$generate'])) {
                    continue;
                }
                unset($entry['$generate']);
                $credits = $this->imageCredits($context);
                $fields = is_array($entry['fields'] ?? null) ? $entry['fields'] : [];
                if (($entry['ctype'] ?? null) === 'textmedia' && $credits['items'] !== []) {
                    $fields['bodytext'] = $credits['statement'];
                    $files = is_array($entry['files'] ?? null) ? $entry['files'] : [];
                    $files['assets'] = array_map(
                        static fn (array $item): array => ['src' => $item['src'], 'alt' => '', 'description' => $item['caption']],
                        $credits['items']
                    );
                    $entry['files'] = $files;
                } else {
                    $fields['bodytext'] = $credits['statement'] . $credits['list'];
                }
                $entry['fields'] = $fields;
                $content[$j] = $entry;
            }
            $page['content'] = $content;
            if (is_array($page['children'] ?? null)) {
                /** @var list<array<string, mixed>> $children */
                $children = $page['children'];
                $page['children'] = $this->fillGenerated($children, $context);
            }
            $pages[$i] = $page;
        }

        return $pages;
    }

    /**
     * @return array{statement: string, list: string, items: list<array{src: string, caption: string}>}
     */
    private function imageCredits(FilterContext $context): array
    {
        $records = [];
        $groups = [];
        // Derived content files (assets.yaml `derived/…`) ship without a File rule: credit them too.
        foreach ($context->manifest->all() as $record) {
            if (str_starts_with($record->source, 'derived/') && $record->kind === 'content' && $record->ships()) {
                $this->usedSources[$record->source] ??= $context->assets->target($record->source, 'content')->extPath();
            }
        }
        $listed = [];
        foreach ($this->usedSources as $source => $src) {
            $record = $context->manifest->get($source);
            // Two upstream files that ship as one fixture (a logo's light and dark file replaced by
            // the same SVG) are one image: list it once.
            if ($record === null || isset($listed[$src])) {
                continue;
            }
            $listed[$src] = true;
            $key = json_encode([$record->author, $record->licence, $record->licenceUrl, $record->aiGenerated, $record->generator, $record->modifications], JSON_THROW_ON_ERROR);
            $records[] = ['src' => $src, 'record' => $record, 'key' => $key];
            $groups[$key] = ($groups[$key] ?? 0) + 1;
        }
        if ($records === []) {
            return ['statement' => '<p>No third-party images.</p>', 'list' => '', 'items' => []];
        }
        arsort($groups);
        $shared = (string)array_key_first($groups);
        $first = null;
        foreach ($records as $entry) {
            if ($entry['key'] === $shared) {
                $first = $entry['record'];
                break;
            }
        }
        $total = count($records);
        $lead = match (true) {
            $total === 1 => 'The image',
            $groups[$shared] === $total => sprintf('All %d images', $total),
            default => sprintf('Unless a caption says otherwise (%d of %d images)', $groups[$shared], $total),
        };
        $statement = $first === null ? '' : sprintf('<p>%s: %s.</p>', $lead, $this->credit($first, true));
        $licences = [];
        $items = [];
        $rows = [];
        foreach ($records as $entry) {
            $record = $entry['record'];
            if ($record->licenceUrl !== '') {
                $licences[$record->licence . "\n" . $record->licenceUrl] = sprintf('<a href="%s">%s</a>', htmlspecialchars($record->licenceUrl), htmlspecialchars($record->licence));
            }
            // A decorative picture (alt "") is named by its credit description, the role only as a last resort.
            $what = match (true) {
                $record->alt !== null && $record->alt !== '' => $record->alt,
                $record->description !== null && $record->description !== '' => $record->description,
                default => $record->role,
            };
            $caption = $entry['key'] === $shared ? $what : $what . ' — ' . $this->credit($record, false);
            $items[] = ['src' => $entry['src'], 'caption' => $caption];
            $rows[] = sprintf('<li>%s</li>', htmlspecialchars($caption));
        }
        if (count($licences) > 1) {
            $statement .= sprintf('<p>Licences: %s.</p>', implode(', ', $licences));
        }

        return ['statement' => $statement, 'list' => '<ul>' . implode('', $rows) . '</ul>', 'items' => $items];
    }

    /** Author, licence, AI note and treatment of one image; HTML (licence linked) or plain text for captions. */
    private function credit(AssetRecord $record, bool $html): string
    {
        $escape = static fn (string $text): string => $html ? htmlspecialchars($text) : $text;
        $credit = $record->author !== '' ? $record->author : 'webconsulting';
        $licence = $html && $record->licenceUrl !== ''
            ? sprintf('<a href="%s">%s</a>', htmlspecialchars($record->licenceUrl), htmlspecialchars($record->licence))
            : $escape($record->licence);
        $parts = [$html ? '<strong>' . $escape($credit) . '</strong>' : $credit, $licence];
        if ($record->aiGenerated) {
            $aiNote = 'AI-generated' . ($record->generator !== '' ? ' (' . $escape($record->generator) . ')' : '');
            // Lab-generated images carry licence "generated"; say it once, not "generated, AI-generated".
            if (stripos($record->licence, 'generated') !== false) {
                $parts[1] = $aiNote;
            } else {
                $parts[] = $aiNote;
            }
        }
        $modifications = trim($record->modifications);
        if ($modifications !== '') {
            // assets.yaml says "none (WebP as published)"; a visitor reads "unmodified (…)".
            $parts[] = $escape((string)preg_replace('/^none\b/i', 'unmodified', $modifications));
        }

        return implode(', ', $parts);
    }

    /**
     * Identity scrub: every string of the site data against the deny list.
     *
     * @param array<mixed> $data
     */
    private function scrub(array $data, string $pointer, FilterContext $context): void
    {
        foreach ($data as $key => $value) {
            $path = $pointer . '/' . $key;
            if (is_array($value)) {
                $this->scrub($value, $path, $context);
            } elseif (is_string($value) && ($hits = $context->textRules->denied($value)) !== []) {
                $context->report->error($this->id(), sprintf('%s contains denied "%s": %s', $path, implode('", "', $hits), mb_strimwidth($value, 0, 80, '…')));
            }
        }
    }

    /**
     * @param array<string, mixed> $site
     */
    private function validate(array $site, FilterContext $context): void
    {
        $schemaFile = $context->template->path('Resources/Private/Data/Sites/_schema.json');
        if (!is_file($schemaFile) || !class_exists(JsonSchemaValidator::class)) {
            $context->report->warn($this->id(), 'Site schema or validator not found; site JSON not validated.');

            return;
        }
        /** @var array<string, mixed>|null $schema */
        $schema = json_decode((string)file_get_contents($schemaFile), true);
        if (!is_array($schema)) {
            return;
        }
        $data = json_decode(json_encode($site, JSON_THROW_ON_ERROR), false);
        foreach ((new JsonSchemaValidator())->validate($data, $schema) as $error) {
            $context->report->error($this->id(), 'site schema: ' . $error);
        }
    }

    private function isLinkName(string $name): bool
    {
        return (new FieldRule(name: $name))->isLink();
    }

    /**
     * @param list<array<string, mixed>> $pages
     */
    private function countContent(array $pages): int
    {
        $n = 0;
        foreach ($pages as $page) {
            $n += is_array($page['content'] ?? null) ? count($page['content']) : 0;
            if (is_array($page['children'] ?? null)) {
                /** @var list<array<string, mixed>> $children */
                $children = $page['children'];
                $n += $this->countContent($children);
            }
        }

        return $n;
    }
}
