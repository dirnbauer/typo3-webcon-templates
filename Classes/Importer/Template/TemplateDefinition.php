<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Template;

use Webconsulting\WebconTemplates\Importer\ImporterException;

/**
 * One template of contract §2, read from Build/Templates/<slug>/upstream.json
 * (+ upstream.lock.json once harvested).
 */
final readonly class TemplateDefinition
{
    public const string EXTENSION_KEY = 'webcon_templates';

    /**
     * @param list<string> $siteOrigins origins whose absolute URLs count as the template's own
     */
    public function __construct(
        public string $slug,
        public string $theme,
        public string $extensionRoot,
        public string $repo,
        public string $commit,
        public string $ref,
        public string $family,
        public array $siteOrigins,
        public string $base,
        public string $copyright,
        public string $licence,
    ) {}

    public static function load(string $extensionRoot, string $slug): self
    {
        if (preg_match('/^[a-z][a-z0-9-]*$/', $slug) !== 1) {
            throw new ImporterException(sprintf('Invalid template slug "%s".', $slug), 1792100101);
        }
        $extensionRoot = rtrim($extensionRoot, '/');
        $dir = $extensionRoot . '/Build/Templates/' . $slug;
        $upstream = self::readJson($dir . '/upstream.json');
        $lock = is_file($dir . '/upstream.lock.json') ? self::readJson($dir . '/upstream.lock.json') : [];

        $theme = self::string($upstream, 'theme');
        if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $theme) !== 1) {
            throw new ImporterException(sprintf('%s/upstream.json: theme "%s" must be UpperCamel.', $dir, $theme), 1792100102);
        }
        $origins = [];
        foreach ((array)($upstream['siteOrigins'] ?? []) as $origin) {
            if (is_string($origin) && $origin !== '') {
                $origins[] = rtrim($origin, '/');
            }
        }

        return new self(
            slug: $slug,
            theme: $theme,
            extensionRoot: $extensionRoot,
            repo: self::string($upstream, 'repo'),
            commit: is_string($lock['commit'] ?? null) ? $lock['commit'] : self::string($upstream, 'commit'),
            ref: self::string($upstream, 'ref'),
            family: self::string($upstream, 'family'),
            siteOrigins: $origins,
            base: is_string($upstream['base'] ?? null) ? $upstream['base'] : '/',
            copyright: is_string($lock['copyright'] ?? null) ? $lock['copyright'] : '',
            licence: self::string($upstream, 'licence'),
        );
    }

    /** `atelier-ko` → `atelier_ko` (XLIFF file name, contract §2 "snake"). */
    public function snake(): string
    {
        return str_replace('-', '_', $this->slug);
    }

    public function templateDir(): string
    {
        return $this->extensionRoot . '/Build/Templates/' . $this->slug;
    }

    public function snapshotDir(): string
    {
        return $this->templateDir() . '/snapshot';
    }

    public function shortCommit(): string
    {
        return substr($this->commit, 0, 7);
    }

    /** Absolute path of an extension-relative path. */
    public function path(string $relative): string
    {
        return $this->extensionRoot . '/' . ltrim($relative, '/');
    }

    /** `EXT:webcon_templates/<relative>` */
    public function extPath(string $relative): string
    {
        return 'EXT:' . self::EXTENSION_KEY . '/' . ltrim($relative, '/');
    }

    public function fixtureDir(): string
    {
        return 'Resources/Private/Fixtures/' . $this->theme;
    }

    public function publicDir(): string
    {
        return 'Resources/Public/Themes/' . $this->theme;
    }

    public function privateThemeDir(): string
    {
        return 'Resources/Private/Themes/' . $this->theme;
    }

    /**
     * @return array<string, mixed>
     */
    private static function readJson(string $file): array
    {
        if (!is_file($file)) {
            throw new ImporterException(sprintf('%s not found. Harvest the template first (node Build/Importer/harvest.mjs <slug>).', $file), 1792100103);
        }
        try {
            $data = json_decode((string)file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new ImporterException(sprintf('%s: %s', $file, $exception->getMessage()), 1792100104, $exception);
        }
        if (!is_array($data)) {
            throw new ImporterException(sprintf('%s: expected an object.', $file), 1792100105);
        }
        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value) || $value === '') {
            throw new ImporterException(sprintf('upstream.json: "%s" missing.', $key), 1792100106);
        }

        return $value;
    }
}
