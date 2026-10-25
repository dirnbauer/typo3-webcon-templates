<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Overview;

use Webconsulting\WebconTemplates\Seeding\ReservedBlocks;

/**
 * The lab's "Templates" overview page on the Desiderio site, read from
 * Resources/Private/Data/Overview/overview.json (copy, structure, links) and
 * Resources/Private/Fixtures/Overview/ (screenshots, the film).
 *
 * Plain PHP without TYPO3, so the unit tests load the shipped definition.
 * Resolution done here:
 *  - a file `src` is a file name or glob below the fixture folder
 *    (`templates-home-odera-*.webp`, content-hashed names) and must match
 *    exactly one file;
 *  - `film:<key>` values come from the film manifest
 *    (Fixtures/Overview/film/film.json: mp4, poster, vtt, duration, alt) that
 *    the film pipeline writes; without the manifest every entry that needs it
 *    is left out and listed in notes(), so a later seed run adds the film;
 *  - an entry with `"slot": true` (element, item or file) whose files do not
 *    exist yet is left out the same way: a named place for a screenshot that
 *    is still to be taken.
 *
 * Link placeholders stay in the field values for the seeder:
 * `{{anchor:<element key>}}`, `{{page:<slug>}}` (a page of the site) and
 * `{{template:<slug>}}` (a template site's root page).
 *
 * @phpstan-type FileSpec array{src: string, alternative: ?string, title: ?string, description: ?string, autoplay: ?int}
 * @phpstan-type Item array{fields: array<string, string|int>, files: array<string, list<FileSpec>>, collections: array<string, list<array<string, mixed>>>}
 * @phpstan-type Element array{key: string, ctype: string, fields: array<string, string|int>, files: array<string, list<FileSpec>>, collections: array<string, list<array<string, mixed>>>}
 */
final class OverviewDefinition
{
    public const string EXTENSION_KEY = 'webcon_templates';
    public const string DATA_FILE = 'Resources/Private/Data/Overview/overview.json';
    public const string FIXTURE_DIR = 'Resources/Private/Fixtures/Overview';
    public const string FILM_MANIFEST = 'Resources/Private/Fixtures/Overview/film/film.json';
    public const string MARKER_PREFIX = 'Seeded by webcon-templates:overview:seed';

    private const string PLACEHOLDER = '/\{\{(anchor|page|template):([^}]+)\}\}/';

    /** @var list<string> */
    private array $notes = [];

    /** @var array<string, mixed>|null */
    private ?array $film = null;

    /**
     * @param array{slug: string, parent: string, after: string, fields: array<string, string|int>} $page
     * @param list<Element> $content
     */
    private function __construct(
        public readonly string $site,
        public readonly array $page,
        public readonly array $content,
        private readonly string $extensionPath,
    ) {}

    /**
     * @throws \InvalidArgumentException with every problem found
     */
    public static function load(string $extensionPath): self
    {
        $extensionPath = rtrim($extensionPath, '/');
        $data = self::readJson($extensionPath . '/' . self::DATA_FILE);
        $loader = new self('', ['slug' => '', 'parent' => '', 'after' => '', 'fields' => []], [], $extensionPath);
        $filmFile = $extensionPath . '/' . self::FILM_MANIFEST;
        if (is_file($filmFile)) {
            $loader->film = self::readJson($filmFile);
        }

        $errors = [];
        $site = is_string($data['site'] ?? null) ? $data['site'] : '';
        if ($site === '') {
            $errors[] = 'site: missing';
        }
        $page = $loader->page(is_array($data['page'] ?? null) ? $data['page'] : [], $errors);
        $content = [];
        $keys = [];
        foreach (is_array($data['content'] ?? null) ? $data['content'] : [] as $position => $entry) {
            if (!is_array($entry)) {
                $errors[] = sprintf('content[%s]: not an object', $position);
                continue;
            }
            $key = is_string($entry['key'] ?? null) ? $entry['key'] : '';
            $ctype = is_string($entry['ctype'] ?? null) ? $entry['ctype'] : '';
            if ($key === '' || preg_match('/^[a-z0-9-]+$/', $key) !== 1 || isset($keys[$key])) {
                $errors[] = sprintf('content[%s]: key "%s" is missing, not [a-z0-9-] or not unique', $position, $key);
                continue;
            }
            $keys[$key] = true;
            if ($ctype === '') {
                $errors[] = sprintf('%s: ctype missing', $key);
                continue;
            }
            $record = $loader->record($entry, $key, $errors);
            if ($record === null) {
                continue;
            }
            $content[] = ['key' => $key, 'ctype' => $ctype] + $record;
        }
        if ($content === []) {
            $errors[] = 'content: no element';
        }

        $definition = new self($site, $page, $content, $extensionPath);
        $definition->notes = $loader->notes;
        $errors = [...$errors, ...$definition->placeholderErrors()];
        if ($errors !== []) {
            throw new \InvalidArgumentException(self::DATA_FILE . " is invalid:\n- " . implode("\n- ", $errors), 1792100001);
        }

        return $definition;
    }

    /**
     * Entries left out because their files do not exist yet (the film, slots).
     *
     * @return list<string>
     */
    public function notes(): array
    {
        return $this->notes;
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_column($this->content, 'key');
    }

    public function marker(string $key): string
    {
        return sprintf('%s (%s). A reseed replaces it.', self::MARKER_PREFIX, $key);
    }

    public static function keyFromMarker(string $marker): ?string
    {
        return preg_match('/^' . preg_quote(self::MARKER_PREFIX, '/') . ' \(([a-z0-9-]+)\)/', $marker, $match) === 1 ? $match[1] : null;
    }

    /**
     * Every placeholder in a value: list of [kind, argument, whole match].
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public static function placeholders(string $value): array
    {
        preg_match_all(self::PLACEHOLDER, $value, $matches, PREG_SET_ORDER);

        return array_map(static fn(array $match): array => [$match[1], trim($match[2]), $match[0]], $matches);
    }

    /**
     * Replaces the placeholders of a value; $resolve returns null when a
     * target cannot be resolved yet, and the whole value is then null.
     *
     * @param callable(string, string): ?string $resolve kind, argument => replacement
     */
    public static function resolve(string $value, callable $resolve): ?string
    {
        $unresolved = false;
        $result = preg_replace_callback(self::PLACEHOLDER, static function (array $match) use ($resolve, &$unresolved): string {
            $replacement = $resolve($match[1], trim($match[2]));
            if ($replacement === null) {
                $unresolved = true;

                return $match[0];
            }

            return $replacement;
        }, $value);

        return $unresolved || $result === null ? null : $result;
    }

    public function fixturePath(string $src): string
    {
        return $this->extensionPath . '/' . substr($src, strlen('EXT:' . self::EXTENSION_KEY . '/'));
    }

    /**
     * @param array<mixed> $data
     * @param list<string> $errors
     * @return array{slug: string, parent: string, after: string, fields: array<string, string|int>}
     */
    private function page(array $data, array &$errors): array
    {
        $page = [
            'slug' => is_string($data['slug'] ?? null) ? $data['slug'] : '',
            'parent' => is_string($data['parent'] ?? null) ? $data['parent'] : '',
            'after' => is_string($data['after'] ?? null) ? $data['after'] : '',
            'fields' => $this->scalars(is_array($data['fields'] ?? null) ? $data['fields'] : [], 'page', $errors),
        ];
        if (!str_starts_with($page['slug'], '/') || $page['parent'] === '') {
            $errors[] = 'page: slug (starting with /) and parent are required';
        }
        if (!is_string($page['fields']['title'] ?? null) || $page['fields']['title'] === '') {
            $errors[] = 'page: fields.title is required';
        }

        return $page;
    }

    /**
     * Fields, files and collections of an element or a collection item; null
     * when the entry is a slot whose files do not exist yet.
     *
     * @param array<mixed> $entry
     * @param list<string> $errors
     * @return array{fields: array<string, string|int>, files: array<string, list<FileSpec>>, collections: array<string, list<array<string, mixed>>>}|null
     */
    private function record(array $entry, string $path, array &$errors): ?array
    {
        $isSlot = ($entry['slot'] ?? false) === true;
        $fields = $this->scalars(is_array($entry['fields'] ?? null) ? $entry['fields'] : [], $path, $errors);
        $files = [];
        foreach (is_array($entry['files'] ?? null) ? $entry['files'] : [] as $field => $specs) {
            $resolved = [];
            foreach (is_array($specs) ? $specs : [] as $index => $spec) {
                $file = is_array($spec) ? $this->file($spec, sprintf('%s.%s[%s]', $path, $field, $index), $errors) : null;
                if ($file === false) {
                    // A slot's file (or the film) does not exist yet: an optional
                    // file is left out, a slot entry as a whole.
                    if (is_array($spec) && ($spec['slot'] ?? false) === true) {
                        continue;
                    }
                    if ($isSlot) {
                        $src = is_array($spec) && is_string($spec['src'] ?? null) ? $spec['src'] : '?';
                        if (!str_starts_with($src, 'film:')) {
                            $this->note(sprintf('%s: slot, no file matches %s yet', $path, $src));
                        }
                        return null;
                    }
                    $errors[] = sprintf('%s.%s[%s]: no file matches', $path, $field, $index);
                    continue;
                }
                if ($file !== null) {
                    $resolved[] = $file;
                }
            }
            $files[(string)$field] = $resolved;
        }
        $collections = [];
        foreach (is_array($entry['collections'] ?? null) ? $entry['collections'] : [] as $field => $items) {
            $list = [];
            foreach (is_array($items) ? $items : [] as $index => $item) {
                if (!is_array($item)) {
                    $errors[] = sprintf('%s.%s[%s]: not an object', $path, $field, $index);
                    continue;
                }
                $record = $this->record($item, sprintf('%s.%s[%s]', $path, $field, $index), $errors);
                if ($record !== null) {
                    $list[] = $record;
                }
            }
            $collections[(string)$field] = $list;
        }

        return ['fields' => $fields, 'files' => $files, 'collections' => $collections];
    }

    /**
     * @param array<mixed> $spec
     * @param list<string> $errors
     * @return FileSpec|false|null false: the file does not exist (yet); null: invalid (error recorded)
     */
    private function file(array $spec, string $path, array &$errors): array|false|null
    {
        $src = is_string($spec['src'] ?? null) ? $spec['src'] : '';
        if ($src === '') {
            $errors[] = $path . ': src missing';
            return null;
        }
        // A text is literal, or `film:<key>` from the manifest (null when it has none).
        $text = fn(mixed $value): ?string => is_string($value) ? (str_starts_with($value, 'film:') ? $this->filmValue($value) : $value) : null;
        if (str_starts_with($src, 'film:')) {
            $name = $this->filmValue($src);
            if ($name === null) {
                // No manifest, or the manifest has no such file (an optional vtt).
                if ($this->film === null || ($spec['slot'] ?? false) !== true) {
                    $this->note(sprintf('%s: %s (film manifest %s)', $path, $src, $this->film === null ? 'missing' : 'has no such key'));
                }
                return false;
            }
            $relative = str_contains($name, '/') ? $name : 'film/' . $name;
        } else {
            $relative = $src;
        }
        $matches = glob($this->extensionPath . '/' . self::FIXTURE_DIR . '/' . $relative) ?: [];
        $matches = array_values(array_filter($matches, 'is_file'));
        if (count($matches) > 1) {
            $errors[] = sprintf('%s: %d files match %s; remove the older ones', $path, count($matches), $relative);
            return null;
        }
        if ($matches === []) {
            if (($spec['slot'] ?? false) === true || str_starts_with($src, 'film:')) {
                $this->note(sprintf('%s: slot %s is empty', $path, $relative));
            }
            return false;
        }

        return [
            'src' => 'EXT:' . self::EXTENSION_KEY . '/' . substr($matches[0], strlen($this->extensionPath) + 1),
            'alternative' => $text($spec['alt'] ?? null),
            'title' => $text($spec['title'] ?? null),
            'description' => $text($spec['description'] ?? null),
            'autoplay' => isset($spec['autoplay']) ? (int)(bool)$spec['autoplay'] : null,
        ];
    }

    /**
     * `film:<key>` → the manifest's value (`film:posterAlt|alt` falls back to
     * the next key); other values are returned as they are when they are strings.
     */
    private function filmValue(mixed $value): ?string
    {
        if (!is_string($value) || !str_starts_with($value, 'film:')) {
            return null;
        }
        foreach (explode('|', substr($value, 5)) as $key) {
            $candidate = $this->film[$key] ?? null;
            if (is_string($candidate) && $candidate !== '') {
                return $candidate;
            }
            if (is_int($candidate) || is_float($candidate)) {
                return (string)$candidate;
            }
        }

        return null;
    }

    /**
     * @param array<mixed> $fields
     * @param list<string> $errors
     * @return array<string, string|int>
     */
    private function scalars(array $fields, string $path, array &$errors): array
    {
        $result = [];
        foreach ($fields as $name => $value) {
            if (is_bool($value)) {
                $value = (int)$value;
            }
            if (!is_string($value) && !is_int($value)) {
                $errors[] = sprintf('%s.%s: only strings and integers', $path, $name);
                continue;
            }
            $result[(string)$name] = $value;
        }

        return $result;
    }

    /**
     * Anchors must point at an element of this page, templates at a reserved
     * root, pages at a slug.
     *
     * @return list<string>
     */
    private function placeholderErrors(): array
    {
        $errors = [];
        $keys = array_flip($this->keys());
        $check = function (array $record, string $path) use (&$check, &$errors, $keys): void {
            foreach ($record['fields'] as $field => $value) {
                foreach (self::placeholders((string)$value) as [$kind, $argument]) {
                    $problem = match ($kind) {
                        'anchor' => isset($keys[$argument]) ? null : 'no element with this key',
                        'template' => ReservedBlocks::rootUid($argument) !== null ? null : 'unknown template',
                        default => str_starts_with($argument, '/') ? null : 'a page slug starts with /',
                    };
                    if ($problem !== null) {
                        $errors[] = sprintf('%s.%s: {{%s:%s}}: %s', $path, $field, $kind, $argument, $problem);
                    }
                }
            }
            foreach ($record['collections'] as $field => $items) {
                foreach ($items as $index => $item) {
                    $check($item, sprintf('%s.%s[%d]', $path, $field, $index));
                }
            }
        };
        foreach ($this->content as $element) {
            $check($element, $element['key']);
        }

        return $errors;
    }

    private function note(string $note): void
    {
        $this->notes[] = $note;
    }

    /**
     * @return array<string, mixed>
     */
    private static function readJson(string $file): array
    {
        if (!is_file($file)) {
            throw new \InvalidArgumentException(sprintf('%s does not exist.', $file), 1792100002);
        }
        $data = json_decode((string)file_get_contents($file), true);
        if (!is_array($data)) {
            throw new \InvalidArgumentException(sprintf('%s is not a JSON object: %s', $file, json_last_error_msg()), 1792100003);
        }
        $result = [];
        foreach ($data as $key => $value) {
            $result[(string)$key] = $value;
        }

        return $result;
    }
}
