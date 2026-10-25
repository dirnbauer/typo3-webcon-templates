<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Mapping;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use Webconsulting\WebconTemplates\Importer\ImporterException;

/**
 * Parses and validates mapping.yaml. Unknown keys fail loudly (a typo must not
 * silently drop a refinement), so every level lists its allowed keys.
 */
final class MappingLoader
{
    private const array TOP = ['schema', 'template', 'route', 'rootUid', 'locale', 'websiteTitle', 'set', 'strip', 'scope', 'links', 'text', 'layout', 'css', 'labels', 'sections', 'pages', 'library', 'notes'];
    private const array SECTION = ['route', 'select', 'archetype', 'ctype', 'variant', 'layout', 'colPos', 'frame_class', 'header_layout', 'imageorient', 'fields', 'files', 'items', 'facts', 'collections', 'drop', 'flexform', 'optional', 'hidden', 'notes'];
    private const array FIELD = ['select', 'attr', 'value', 'accent', 'lines', 'multiline', 'html', 'all', 'join', 'optional', 'default', 'replace', 'link', 'raw', 'map', 'parallel'];
    private const array FILE = ['select', 'all', 'optional', 'limit', 'alt', 'title', 'description', 'link'];
    private const array COLLECTION = ['select', 'fields', 'files', 'facts', 'links', 'features', 'collections', 'optional', 'limit', 'values', 'tone'];
    private const array PAGE = ['key', 'route', 'uid', 'title', 'slug', 'doktype', 'hidden', 'backendLayout', 'backendLayoutNextLevel', 'navTitle', 'navHide', 'description', 'subtitle', 'abstract', 'author', 'fields', 'files', 'content', 'children', 'notes'];
    private const array CONTENT = ['section', 'key', 'variant', 'as', 'ctype', 'table', 'layout', 'colPos', 'frame_class', 'header_layout', 'imageorient', 'hidden', 'fields', 'files', 'collections', 'flexform', 'generate'];
    private const array LABEL = ['select', 'attr', 'route', 'source', 'note'];
    private const array GENERATORS = ['imageCredits'];

    public function load(string $file, string $slug): Mapping
    {
        if (!is_file($file)) {
            throw new ImporterException(sprintf('%s not found. Write the mapping first (schema: Documentation/Developer/Importer.md).', $file), 1792100401);
        }
        try {
            $data = Yaml::parseFile($file);
        } catch (ParseException $exception) {
            throw new ImporterException(sprintf('%s: %s', $file, $exception->getMessage()), 1792100402, $exception);
        }
        if (!is_array($data)) {
            throw new ImporterException(sprintf('%s: expected a mapping at the top level.', $file), 1792100403);
        }

        /** @var array<string, mixed> $data */
        return $this->fromArray($data, $slug);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function fromArray(array $data, string $slug): Mapping
    {
        $this->keys($data, self::TOP, 'mapping');
        if (($data['schema'] ?? 1) !== 1) {
            throw new ImporterException('mapping.schema must be 1.', 1792100404);
        }
        $template = $this->str($data, 'template', 'mapping') ?? $slug;
        if ($template !== $slug) {
            throw new ImporterException(sprintf('mapping.template is "%s" but the import runs for "%s".', $template, $slug), 1792100405);
        }
        $route = $this->str($data, 'route', 'mapping') ?? '/';

        $sections = [];
        foreach ($this->map($data, 'sections', 'mapping') as $key => $section) {
            $where = 'sections.' . $key;
            $this->key((string)$key, $where);
            $sections[(string)$key] = $this->section((string)$key, $this->assoc($section, $where), $route, $where);
        }

        $pages = [];
        foreach ($this->list($data, 'pages', 'mapping') as $i => $page) {
            $pages[] = $this->page($this->assoc($page, 'pages[' . $i . ']'), 'pages[' . $i . ']', $sections);
        }
        $this->uniquePageKeys($pages);

        // The element library's demo records: content entries like a page's (an extracted section
        // with `as:` overrides, or literal), one per CType, seeded into the template's library folder.
        $library = [];
        $libraryCTypes = [];
        foreach ($this->list($data, 'library', 'mapping') as $i => $entry) {
            $where = 'library[' . $i . ']';
            $ref = $this->content($entry, $where, $sections);
            if (isset($ref->overrides['table']) || $ref->generate !== null) {
                throw new ImporterException(sprintf('mapping %s: library entries are tt_content records without a generator.', $where), 1792100451);
            }
            $cType = $ref->section !== null ? ($ref->overrides['ctype'] ?? $sections[$ref->section]->ctype) : ($ref->overrides['ctype'] ?? '');
            $cType = is_string($cType) ? $cType : '';
            if (isset($libraryCTypes[$cType])) {
                throw new ImporterException(sprintf('mapping %s: a second library record of %s (the picker shows one per CType).', $where, $cType), 1792100452);
            }
            $libraryCTypes[$cType] = true;
            $library[] = $ref;
        }

        $labels = [];
        foreach ($this->map($data, 'labels', 'mapping') as $id => $label) {
            $where = 'labels.' . $id;
            if (preg_match('/^[a-zA-Z][a-zA-Z0-9_.-]*$/', (string)$id) !== 1) {
                throw new ImporterException(sprintf('mapping %s: unit ids are <component>.<role> (letters, digits, . _ -).', $where), 1792100406);
            }
            $label = is_string($label) ? ['select' => $label] : $this->assoc($label, $where);
            $this->keys($label, self::LABEL, $where);
            $rule = new LabelRule(
                id: (string)$id,
                route: $this->str($label, 'route', $where),
                select: $this->str($label, 'select', $where),
                attr: $this->str($label, 'attr', $where),
                source: $this->str($label, 'source', $where),
                note: $this->str($label, 'note', $where),
            );
            if (($rule->select === null) === ($rule->source === null)) {
                throw new ImporterException(sprintf('mapping %s: give exactly one of select or source.', $where), 1792100407);
            }
            $labels[(string)$id] = $rule;
        }

        $strip = $this->assoc($data['strip'] ?? [], 'strip');
        $this->keys($strip, ['drop', 'unwrap'], 'strip');
        $scope = $this->assoc($data['scope'] ?? [], 'scope');
        $this->keys($scope, ['names'], 'scope');
        $links = $this->assoc($data['links'] ?? [], 'links');
        $this->keys($links, ['anchors', 'routes'], 'links');
        $text = $this->assoc($data['text'] ?? [], 'text');
        $this->keys($text, ['curlyQuotes', 'replace', 'regex', 'deny'], 'text');
        $layout = $this->assoc($data['layout'] ?? [], 'layout');
        $this->keys($layout, ['header', 'footer', 'menu'], 'layout');
        $css = $this->assoc($data['css'] ?? [], 'css');
        $this->keys($css, ['mode', 'routes', 'fontFaces', 'replace', 'tailwindEntry', 'dropLayers'], 'css');
        $mode = $this->str($css, 'mode', 'css') ?? 'plain';
        if (!in_array($mode, ['plain', 'tailwind'], true)) {
            throw new ImporterException('mapping css.mode must be plain or tailwind.', 1792100408);
        }

        $rootUid = $data['rootUid'] ?? null;
        if (!is_int($rootUid) || $rootUid < 1) {
            throw new ImporterException('mapping.rootUid must be the reserved root uid of contract §2.', 1792100409);
        }

        return new Mapping(
            template: $template,
            route: $route,
            rootUid: $rootUid,
            locale: $this->str($data, 'locale', 'mapping') ?? 'en-US',
            websiteTitle: $this->str($data, 'websiteTitle', 'mapping') ?? '',
            set: $this->str($data, 'set', 'mapping') ?? 'webconsulting/webcon-templates-' . $slug,
            sections: $sections,
            pages: $pages,
            labels: $labels,
            stripDrop: $this->strings($strip, 'drop', 'strip'),
            stripUnwrap: $this->strings($strip, 'unwrap', 'strip'),
            scopeNames: $this->stringMap($scope, 'names', 'scope'),
            linkAnchors: $this->stringMap($links, 'anchors', 'links'),
            linkRoutes: $this->stringMap($links, 'routes', 'links'),
            text: [
                'curlyQuotes' => (bool)($text['curlyQuotes'] ?? true),
                'replace' => $this->replacements($text['replace'] ?? [], 'text.replace'),
                'regex' => $this->regexes($text['regex'] ?? [], 'text.regex'),
                'deny' => $this->strings($text, 'deny', 'text'),
            ],
            layout: [
                'header' => $this->str($layout, 'header', 'layout'),
                'footer' => $this->str($layout, 'footer', 'layout'),
                'menu' => $this->str($layout, 'menu', 'layout'),
            ],
            css: [
                'mode' => $mode,
                'routes' => $this->strings($css, 'routes', 'css') ?: [$route],
                'fontFaces' => $this->strings($css, 'fontFaces', 'css'),
                'replace' => $this->replacements($css['replace'] ?? [], 'css.replace'),
                'tailwindEntry' => $this->str($css, 'tailwindEntry', 'css'),
                'dropLayers' => $this->strings($css, 'dropLayers', 'css') ?: ['utilities'],
            ],
            library: $library,
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function section(string $key, array $data, string $defaultRoute, string $where): SectionRule
    {
        $this->keys($data, self::SECTION, $where);
        $archetype = $this->str($data, 'archetype', $where) ?? throw new ImporterException(sprintf('mapping %s: archetype is required.', $where), 1792100410);
        $select = $this->str($data, 'select', $where) ?? throw new ImporterException(sprintf('mapping %s: select is required.', $where), 1792100411);
        $collections = [];
        if (array_key_exists('items', $data)) {
            $collections[] = $this->collection('webcon_items', $data['items'], $where . '.items');
        }
        if (array_key_exists('facts', $data)) {
            $collections[] = $this->collection('webcon_facts', $data['facts'], $where . '.facts');
        }
        foreach ($this->map($data, 'collections', $where) as $name => $collection) {
            $collections[] = $this->collection((string)$name, $collection, $where . '.collections.' . $name);
        }

        return new SectionRule(
            key: $key,
            route: $this->str($data, 'route', $where) ?? $defaultRoute,
            select: $select,
            archetype: $archetype,
            ctype: $this->str($data, 'ctype', $where) ?? 'webcon_templates_' . $archetype,
            variant: $this->str($data, 'variant', $where),
            layout: $this->int($data, 'layout', $where),
            colPos: $this->int($data, 'colPos', $where) ?? 0,
            frameClass: $this->str($data, 'frame_class', $where),
            headerLayout: $this->int($data, 'header_layout', $where),
            imageorient: $this->int($data, 'imageorient', $where),
            fields: $this->fields($this->map($data, 'fields', $where), $where . '.fields'),
            files: $this->files($this->map($data, 'files', $where), $where . '.files'),
            collections: $collections,
            drop: $this->strings($data, 'drop', $where),
            flexform: $this->flexform($data['flexform'] ?? [], $where . '.flexform'),
            optional: (bool)($data['optional'] ?? false),
            hidden: (bool)($data['hidden'] ?? false),
        );
    }

    /**
     * @param array<int|string, mixed> $data
     * @return list<FieldRule>
     */
    private function fields(array $data, string $where): array
    {
        $rules = [];
        foreach ($data as $name => $rule) {
            $name = (string)$name;
            $w = $where . '.' . $name;
            if (preg_match('/^[a-z][a-z0-9_]*$/', $name) !== 1) {
                throw new ImporterException(sprintf('mapping %s: field names are lower_snake_case column names.', $w), 1792100412);
            }
            if (is_string($rule)) {
                $rules[] = new FieldRule(name: $name, select: $rule);
                continue;
            }
            if (is_int($rule) || is_bool($rule) || is_float($rule)) {
                $rules[] = new FieldRule(name: $name, value: (string)(is_bool($rule) ? (int)$rule : $rule), raw: true);
                continue;
            }
            $rule = $this->assoc($rule, $w);
            $this->keys($rule, self::FIELD, $w);
            $value = $rule['value'] ?? null;
            if ($value !== null && !is_scalar($value)) {
                throw new ImporterException(sprintf('mapping %s.value must be a scalar.', $w), 1792100413);
            }
            $field = new FieldRule(
                name: $name,
                select: $this->str($rule, 'select', $w),
                attr: $this->str($rule, 'attr', $w),
                value: $value === null ? null : (string)(is_bool($value) ? (int)$value : $value),
                accent: (bool)($rule['accent'] ?? false),
                lines: (bool)($rule['lines'] ?? false),
                multiline: (bool)($rule['multiline'] ?? false),
                html: (bool)($rule['html'] ?? false),
                all: (bool)($rule['all'] ?? false),
                join: $this->str($rule, 'join', $w) ?? ' ',
                optional: (bool)($rule['optional'] ?? false),
                default: $this->str($rule, 'default', $w),
                replace: $this->replacements($rule['replace'] ?? [], $w . '.replace'),
                link: (bool)($rule['link'] ?? false),
                raw: (bool)($rule['raw'] ?? false),
                map: $this->scalarMap($rule['map'] ?? [], $w . '.map'),
                parallel: (bool)($rule['parallel'] ?? false),
            );
            if ($field->select === null && $field->value === null) {
                throw new ImporterException(sprintf('mapping %s: give select or value.', $w), 1792100414);
            }
            $rules[] = $field;
        }

        return $rules;
    }

    /**
     * @param array<int|string, mixed> $data
     * @return list<FileRule>
     */
    private function files(array $data, string $where): array
    {
        $rules = [];
        foreach ($data as $name => $rule) {
            $w = $where . '.' . $name;
            if (is_string($rule)) {
                $rules[] = new FileRule(name: (string)$name, select: $rule);
                continue;
            }
            $rule = $this->assoc($rule, $w);
            $this->keys($rule, self::FILE, $w);
            $rules[] = new FileRule(
                name: (string)$name,
                select: $this->str($rule, 'select', $w) ?? throw new ImporterException(sprintf('mapping %s: select is required.', $w), 1792100415),
                all: (bool)($rule['all'] ?? false),
                optional: (bool)($rule['optional'] ?? false),
                limit: $this->int($rule, 'limit', $w),
                alt: $this->str($rule, 'alt', $w),
                title: $this->str($rule, 'title', $w),
                description: $this->str($rule, 'description', $w),
                link: $this->str($rule, 'link', $w),
            );
        }

        return $rules;
    }

    private function collection(string $name, mixed $data, string $where): CollectionRule
    {
        if (is_string($data)) {
            $data = ['select' => $data];
        }
        $data = $this->assoc($data, $where);
        $this->keys($data, self::COLLECTION, $where);
        $nested = [];
        foreach (['facts', 'links', 'features'] as $child) {
            if (array_key_exists($child, $data)) {
                $nested[] = $this->collection($child, $data[$child], $where . '.' . $child);
            }
        }
        foreach ($this->map($data, 'collections', $where) as $childName => $child) {
            $nested[] = $this->collection((string)$childName, $child, $where . '.collections.' . $childName);
        }
        $values = [];
        foreach ($this->list($data, 'values', $where) as $i => $record) {
            $record = $this->assoc($record, $where . '.values[' . $i . ']');
            $clean = [];
            foreach ($record as $field => $value) {
                if (!is_string($value) && !is_int($value) && !is_bool($value)) {
                    throw new ImporterException(sprintf('mapping %s.values[%d].%s must be a scalar.', $where, $i, $field), 1792100416);
                }
                $clean[(string)$field] = $value;
            }
            $values[] = $clean;
        }
        $select = $this->str($data, 'select', $where);
        if ($select === null && $values === []) {
            throw new ImporterException(sprintf('mapping %s: give select or values.', $where), 1792100417);
        }

        return new CollectionRule(
            name: $name,
            select: $select,
            fields: $this->fields($this->map($data, 'fields', $where), $where . '.fields'),
            files: $this->files($this->map($data, 'files', $where), $where . '.files'),
            collections: $nested,
            optional: (bool)($data['optional'] ?? false),
            limit: $this->int($data, 'limit', $where),
            values: $values,
            tone: $this->str($data, 'tone', $where),
        );
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, SectionRule> $sections
     */
    private function page(array $data, string $where, array $sections): PageRule
    {
        $this->keys($data, self::PAGE, $where);
        $key = $this->str($data, 'key', $where) ?? throw new ImporterException(sprintf('mapping %s: key is required.', $where), 1792100418);
        $this->key($key, $where);
        $properties = [];
        $extracted = [];
        foreach (['uid', 'title', 'slug', 'doktype', 'hidden', 'backendLayout', 'backendLayoutNextLevel', 'navTitle', 'navHide', 'description', 'subtitle', 'abstract', 'author'] as $property) {
            if (!array_key_exists($property, $data)) {
                continue;
            }
            $value = $data[$property];
            if (is_array($value)) {
                $rule = $this->fields([$property => $value], $where);
                $extracted[$property] = $rule[0];
                continue;
            }
            if (!is_string($value) && !is_int($value) && !is_bool($value)) {
                throw new ImporterException(sprintf('mapping %s.%s must be a scalar or a field rule.', $where, $property), 1792100419);
            }
            $properties[$property] = $value;
        }
        if (!isset($properties['title']) && !isset($extracted['title'])) {
            throw new ImporterException(sprintf('mapping %s: title is required.', $where), 1792100420);
        }

        $content = [];
        foreach ($this->list($data, 'content', $where) as $i => $entry) {
            $content[] = $this->content($entry, $where . '.content[' . $i . ']', $sections);
        }
        $keys = array_map(static fn(ContentRef $ref): string => $ref->key, $content);
        $duplicates = array_unique(array_diff_assoc($keys, array_unique($keys)));
        if ($duplicates !== []) {
            throw new ImporterException(sprintf('mapping %s: content keys must be unique on a page (%s). Use {section: x, key: other}.', $where, implode(', ', $duplicates)), 1792100421);
        }
        $children = [];
        foreach ($this->list($data, 'children', $where) as $i => $child) {
            $children[] = $this->page($this->assoc($child, $where . '.children[' . $i . ']'), $where . '.children[' . $i . ']', $sections);
        }
        $fields = [];
        foreach (array_key_exists('fields', $data) ? $this->assoc($data['fields'], $where . '.fields') : [] as $name => $value) {
            $name = (string)$name;
            // Page columns are mostly lower_snake_case, but core's pages table has camelCase ones
            // (lastUpdated, newUntil): same rule as the site schema's fields.
            if (preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/', $name) !== 1) {
                throw new ImporterException(sprintf('mapping %s.fields: field names are column names (letters, digits, _).', $where), 1792100431);
            }
            if (!is_string($value) && !is_int($value) && !is_bool($value)) {
                throw new ImporterException(sprintf('mapping %s.fields.%s must be a scalar.', $where, $name), 1792100432);
            }
            $fields[$name] = is_bool($value) ? (int)$value : $value;
        }
        // Page files: a rule ('img' / {select: …}) reads the page's route; a literal list
        // ([{src: 'EXT:…/Fixtures/…', alt, description}]) names a shipped fixture, like literal
        // content files (e.g. a generated cover shipped as an assets.yaml `derived/…` file).
        $fileRules = [];
        $literalFiles = [];
        foreach ($this->map($data, 'files', $where) as $name => $value) {
            if (!is_array($value) || !array_is_list($value)) {
                $fileRules[$name] = $value;
                continue;
            }
            foreach ($value as $i => $file) {
                $w = sprintf('%s.files.%s[%d]', $where, $name, $i);
                $file = $this->assoc($file, $w);
                $this->keys($file, ['src', 'alt', 'title', 'description'], $w);
                $src = $this->str($file, 'src', $w) ?? '';
                if (!str_starts_with($src, 'EXT:')) {
                    throw new ImporterException(sprintf('mapping %s: a literal file needs src: EXT:… (a shipped fixture).', $w), 1792100441);
                }
                $entry = ['src' => $src];
                foreach (['alt', 'title', 'description'] as $property) {
                    $text = $this->str($file, $property, $w);
                    if ($text !== null) {
                        $entry[$property] = $text;
                    }
                }
                $literalFiles[(string)$name][] = $entry;
            }
        }

        return new PageRule(
            key: $key,
            route: $this->str($data, 'route', $where),
            properties: $properties,
            extracted: $extracted,
            content: $content,
            children: $children,
            fields: $fields,
            files: $this->files($fileRules, $where . '.files'),
            literalFiles: $literalFiles,
        );
    }

    /**
     * @param array<string, SectionRule> $sections
     */
    private function content(mixed $entry, string $where, array $sections): ContentRef
    {
        if (is_string($entry)) {
            $entry = ['section' => $entry];
        }
        $entry = $this->assoc($entry, $where);
        $this->keys($entry, self::CONTENT, $where);
        $section = $this->str($entry, 'section', $where);
        if ($section !== null && !isset($sections[$section])) {
            throw new ImporterException(sprintf('mapping %s: section "%s" is not defined under sections.', $where, $section), 1792100422);
        }
        $key = $this->str($entry, 'key', $where) ?? $section ?? throw new ImporterException(sprintf('mapping %s: key is required for literal content.', $where), 1792100423);
        $this->key($key, $where);
        $generate = $this->str($entry, 'generate', $where);
        if ($generate !== null && !in_array($generate, self::GENERATORS, true)) {
            throw new ImporterException(sprintf('mapping %s: unknown generator "%s" (known: %s).', $where, $generate, implode(', ', self::GENERATORS)), 1792100424);
        }
        $overrides = [];
        if (isset($entry['as'])) {
            $overrides = $this->assoc($entry['as'], $where . '.as');
        }
        foreach (['ctype', 'table', 'layout', 'colPos', 'frame_class', 'header_layout', 'imageorient', 'hidden', 'fields', 'files', 'collections', 'flexform'] as $literal) {
            if (array_key_exists($literal, $entry)) {
                $overrides[$literal] = $entry[$literal];
            }
        }
        // A record of another table (`table: sys_category` in the data folder) has no CType.
        if ($section === null && !isset($overrides['ctype']) && in_array($overrides['table'] ?? 'tt_content', ['tt_content', null], true)) {
            throw new ImporterException(sprintf('mapping %s: literal content needs a ctype.', $where), 1792100425);
        }

        $variant = $this->str($entry, 'variant', $where);
        if (isset($overrides['variant'])) {
            $variant = is_string($overrides['variant']) ? $overrides['variant'] : $variant;
            unset($overrides['variant']);
        }

        return new ContentRef(key: $key, section: $section, variant: $variant, overrides: $overrides, generate: $generate);
    }

    /**
     * @param list<PageRule> $pages
     */
    private function uniquePageKeys(array $pages): void
    {
        $seen = [];
        $walk = function (array $pages) use (&$walk, &$seen): void {
            /** @var list<PageRule> $pages */
            foreach ($pages as $page) {
                if (isset($seen[$page->key])) {
                    throw new ImporterException(sprintf('mapping pages: page key "%s" is used twice.', $page->key), 1792100426);
                }
                $seen[$page->key] = true;
                $walk($page->children);
            }
        };
        $walk($pages);
    }

    /**
     * @return array<string, array<string, string|int|float|bool>>
     */
    private function flexform(mixed $data, string $where): array
    {
        $out = [];
        foreach ($this->assoc($data, $where) as $sheet => $fields) {
            foreach ($this->assoc($fields, $where . '.' . $sheet) as $field => $value) {
                if (!is_scalar($value)) {
                    throw new ImporterException(sprintf('mapping %s.%s.%s must be a scalar.', $where, $sheet, $field), 1792100427);
                }
                $out[(string)$sheet][(string)$field] = $value;
            }
        }

        return $out;
    }

    /**
     * @return list<array{from: string, to: string}>
     */
    private function replacements(mixed $data, string $where): array
    {
        $out = [];
        foreach ($this->assocOrList($data, $where) as $i => $row) {
            $row = $this->assoc($row, $where . '[' . $i . ']');
            $this->keys($row, ['from', 'to'], $where . '[' . $i . ']');
            if (!is_string($row['from'] ?? null) || $row['from'] === '' || !is_string($row['to'] ?? null)) {
                throw new ImporterException(sprintf('mapping %s[%s]: from (non-empty) and to are strings.', $where, $i), 1792100428);
            }
            $out[] = ['from' => $row['from'], 'to' => $row['to']];
        }

        return $out;
    }

    /**
     * @return list<array{pattern: string, to: string}>
     */
    private function regexes(mixed $data, string $where): array
    {
        $out = [];
        foreach ($this->assocOrList($data, $where) as $i => $row) {
            $row = $this->assoc($row, $where . '[' . $i . ']');
            $this->keys($row, ['pattern', 'to'], $where . '[' . $i . ']');
            $pattern = $row['pattern'] ?? null;
            if (!is_string($pattern) || !is_string($row['to'] ?? null) || @preg_match($pattern, '') === false) {
                throw new ImporterException(sprintf('mapping %s[%s]: pattern must be a valid PCRE with delimiters, to a string.', $where, $i), 1792100429);
            }
            $out[] = ['pattern' => $pattern, 'to' => (string)$row['to']];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string> $allowed
     */
    private function keys(array $data, array $allowed, string $where): void
    {
        $unknown = array_diff(array_map('strval', array_keys($data)), $allowed);
        if ($unknown !== []) {
            throw new ImporterException(sprintf('mapping %s: unknown key(s) %s. Allowed: %s.', $where, implode(', ', $unknown), implode(', ', $allowed)), 1792100430);
        }
    }

    private function key(string $key, string $where): void
    {
        if (preg_match('/^[a-z0-9][a-z0-9_-]*$/', $key) !== 1 || strlen($key) > 64) {
            throw new ImporterException(sprintf('mapping %s: key "%s" must match ^[a-z0-9][a-z0-9_-]*$ (seeder identity).', $where, $key), 1792100431);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function assoc(mixed $value, string $where): array
    {
        if ($value === null) {
            return [];
        }
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new ImporterException(sprintf('mapping %s: expected a mapping (key: value).', $where), 1792100432);
        }
        $out = [];
        foreach ($value as $k => $v) {
            $out[(string)$k] = $v;
        }

        return $out;
    }

    /**
     * @return array<int|string, mixed>
     */
    private function assocOrList(mixed $value, string $where): array
    {
        if ($value === null) {
            return [];
        }
        if (!is_array($value)) {
            throw new ImporterException(sprintf('mapping %s: expected a list.', $where), 1792100433);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<int|string, mixed>
     */
    private function map(array $data, string $key, string $where): array
    {
        return $this->assoc($data[$key] ?? [], $where . '.' . $key);
    }

    /**
     * @param array<string, mixed> $data
     * @return list<mixed>
     */
    private function list(array $data, string $key, string $where): array
    {
        $value = $data[$key] ?? [];
        if (!is_array($value) || !array_is_list($value)) {
            throw new ImporterException(sprintf('mapping %s.%s: expected a list.', $where, $key), 1792100434);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function str(array $data, string $key, string $where): ?string
    {
        $value = $data[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (is_int($value) || is_float($value)) {
            return (string)$value;
        }
        if (!is_string($value)) {
            throw new ImporterException(sprintf('mapping %s.%s must be a string.', $where, $key), 1792100435);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function int(array $data, string $key, string $where): ?int
    {
        $value = $data[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_int($value)) {
            throw new ImporterException(sprintf('mapping %s.%s must be an integer.', $where, $key), 1792100436);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $data
     * @return list<string>
     */
    private function strings(array $data, string $key, string $where): array
    {
        $value = $data[$key] ?? [];
        if (is_string($value)) {
            return [$value];
        }
        if (!is_array($value)) {
            throw new ImporterException(sprintf('mapping %s.%s: expected a list of strings.', $where, $key), 1792100437);
        }
        $out = [];
        foreach ($value as $item) {
            if (!is_string($item)) {
                throw new ImporterException(sprintf('mapping %s.%s: expected a list of strings.', $where, $key), 1792100438);
            }
            $out[] = $item;
        }

        return $out;
    }

    /**
     * @return array<string, string>
     */
    private function scalarMap(mixed $data, string $where): array
    {
        $out = [];
        foreach ($this->assoc($data, $where) as $from => $to) {
            if (!is_scalar($to)) {
                throw new ImporterException(sprintf('mapping %s.%s must be a scalar.', $where, $from), 1792100440);
            }
            $out[$from] = is_bool($to) ? (string)(int)$to : (string)$to;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    private function stringMap(array $data, string $key, string $where): array
    {
        $out = [];
        foreach ($this->map($data, $key, $where) as $from => $to) {
            if (!is_string($to)) {
                throw new ImporterException(sprintf('mapping %s.%s.%s must be a string.', $where, $key, $from), 1792100439);
            }
            $out[(string)$from] = $to;
        }

        return $out;
    }
}
