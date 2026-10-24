<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Asset;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use Webconsulting\WebconTemplates\Importer\ImporterException;

/**
 * Build/Templates/<slug>/assets.yaml: the licence gate of contract §2/§6.
 *
 *   defaults: {author: Formgong, licence: MIT, licenceUrl: …, origin: …, aiGenerated: true}
 *   assets:
 *     - {source: assets/img/hero.webp, sha256: …, kind: content, role: hero, alt: …}
 *   denylist:
 *     - {sha256: …, reason: 'Shutterstock match'}
 *
 * Every shipped file needs a row; the licence must be on the allow list; a
 * denylisted sha256 or a `drop` decision on a used file fails the import.
 */
final class AssetManifest
{
    /** Redistributable licences (contract §2 image rules + research allow list). */
    public const array LICENCES = [
        'MIT', 'ISC', 'OFL-1.1', 'CC0-1.0', 'PDM-1.0', 'CC-BY-2.0', 'CC-BY-2.5', 'CC-BY-3.0', 'CC-BY-3.0-DE',
        'CC-BY-3.0-BR', 'CC-BY-4.0', 'Unsplash', 'Pexels', 'generated',
    ];

    private const array ROW_KEYS = ['source', 'sha256', 'kind', 'role', 'decision', 'replacement', 'licence', 'licenceUrl', 'author', 'origin', 'modifications', 'aiGenerated', 'generator', 'alt', 'title', 'description', 'target', 'notes'];

    /**
     * @param array<string, AssetRecord> $records snapshot path → record
     * @param array<string, string> $denylist sha256 → reason
     */
    private function __construct(
        private readonly array $records,
        private readonly array $denylist,
        private readonly bool $exists,
    ) {}

    public static function load(string $file): self
    {
        if (!is_file($file)) {
            return new self([], [], false);
        }
        try {
            $data = Yaml::parseFile($file);
        } catch (ParseException $exception) {
            throw new ImporterException(sprintf('%s: %s', $file, $exception->getMessage()), 1792100601, $exception);
        }

        return self::fromArray(is_array($data) ? $data : [], basename($file));
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, string $name = 'assets.yaml'): self
    {
        $unknown = array_diff(array_map('strval', array_keys($data)), ['defaults', 'assets', 'denylist', 'notes']);
        if ($unknown !== []) {
            throw new ImporterException(sprintf('%s: unknown top-level key(s) %s.', $name, implode(', ', $unknown)), 1792100602);
        }
        $defaults = is_array($data['defaults'] ?? null) ? $data['defaults'] : [];
        $records = [];
        foreach (is_array($data['assets'] ?? null) ? $data['assets'] : [] as $i => $row) {
            if (!is_array($row)) {
                throw new ImporterException(sprintf('%s: assets[%s] must be a mapping.', $name, $i), 1792100603);
            }
            $unknownKeys = array_diff(array_map('strval', array_keys($row)), self::ROW_KEYS);
            if ($unknownKeys !== []) {
                throw new ImporterException(sprintf('%s: assets[%s]: unknown key(s) %s.', $name, $i, implode(', ', $unknownKeys)), 1792100604);
            }
            $row += $defaults;
            $source = self::str($row, 'source');
            if ($source === '') {
                throw new ImporterException(sprintf('%s: assets[%s]: source is required.', $name, $i), 1792100605);
            }
            if (isset($records[$source])) {
                throw new ImporterException(sprintf('%s: %s is listed twice.', $name, $source), 1792100606);
            }
            $kind = self::str($row, 'kind') ?: 'content';
            $decision = self::str($row, 'decision') ?: 'keep';
            if (!in_array($kind, AssetRecord::KINDS, true) || !in_array($decision, AssetRecord::DECISIONS, true)) {
                throw new ImporterException(sprintf('%s: %s: kind must be %s; decision %s.', $name, $source, implode('|', AssetRecord::KINDS), implode('|', AssetRecord::DECISIONS)), 1792100607);
            }
            $records[$source] = new AssetRecord(
                source: $source,
                sha256: self::str($row, 'sha256'),
                kind: $kind,
                role: self::str($row, 'role') ?: self::roleFromPath($source),
                decision: $decision,
                replacement: self::nullable($row, 'replacement'),
                licence: self::str($row, 'licence'),
                licenceUrl: self::str($row, 'licenceUrl'),
                author: self::str($row, 'author'),
                origin: self::str($row, 'origin'),
                modifications: self::str($row, 'modifications'),
                aiGenerated: (bool)($row['aiGenerated'] ?? false),
                generator: self::str($row, 'generator'),
                alt: self::nullable($row, 'alt'),
                title: self::nullable($row, 'title'),
                description: self::nullable($row, 'description'),
                target: self::nullable($row, 'target'),
            );
        }
        $denylist = [];
        foreach (is_array($data['denylist'] ?? null) ? $data['denylist'] : [] as $row) {
            if (is_array($row) && is_string($row['sha256'] ?? null)) {
                $denylist[$row['sha256']] = is_string($row['reason'] ?? null) ? $row['reason'] : 'denylisted';
            }
        }

        return new self($records, $denylist, true);
    }

    public function exists(): bool
    {
        return $this->exists;
    }

    public function get(string $source): ?AssetRecord
    {
        return $this->records[$source] ?? null;
    }

    /**
     * @return array<string, AssetRecord>
     */
    public function all(): array
    {
        return $this->records;
    }

    public function deniedReason(string $sha256): ?string
    {
        return $this->denylist[$sha256] ?? null;
    }

    /**
     * Licence gate for one used snapshot file. Returns the problems (empty = ok).
     *
     * @return list<string>
     */
    public function check(string $source, string $actualSha256, string $templateDir): array
    {
        if (($reason = $this->deniedReason($actualSha256)) !== null) {
            return [sprintf('%s is denylisted (%s).', $source, $reason)];
        }
        $record = $this->get($source);
        if ($record === null) {
            return [sprintf('%s has no row in assets.yaml (unknown licence). Run with --propose-assets for a stub.', $source)];
        }
        $problems = [];
        if ($record->sha256 !== $actualSha256) {
            $problems[] = sprintf('%s: sha256 in assets.yaml (%s) does not match the snapshot (%s). Re-check the licence of the new file.', $source, substr($record->sha256, 0, 12), substr($actualSha256, 0, 12));
        }
        if (!in_array($record->licence, self::LICENCES, true)) {
            $problems[] = sprintf('%s: licence "%s" is not redistributable here (allowed: %s).', $source, $record->licence, implode(', ', self::LICENCES));
        }
        if ($record->decision === 'drop') {
            $problems[] = sprintf('%s is marked drop in assets.yaml but the mapping still uses it.', $source);
        }
        if (in_array($record->decision, ['replace', 'regenerate'], true)) {
            if ($record->replacement === null || !is_file($templateDir . '/' . $record->replacement)) {
                $problems[] = sprintf('%s is marked %s; add the replacement file (assets.yaml replacement: <path below Build/Templates/<slug>/>).', $source, $record->decision);
            }
        }
        if ($record->licence !== 'generated' && $record->author === '') {
            $problems[] = sprintf('%s: author is required for the credits.', $source);
        }

        return $problems;
    }

    /** `assets/_astro/hero.DLSKqXhp_1Gv7Kn.webp` → `hero`; `img/svc-veneers.webp` → `svc-veneers`. */
    public static function roleFromPath(string $path): string
    {
        $base = basename($path);
        $base = (string)preg_replace('/\.[A-Za-z0-9_-]{8}(_[A-Za-z0-9_-]+)?(?=\.[a-z0-9]+$)/i', '', $base);
        $base = (string)preg_replace('/\.[a-z0-9]+$/i', '', $base);
        $role = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '-', $base), '-'));

        return $role !== '' ? $role : 'image';
    }

    /**
     * @param array<mixed> $row
     */
    private static function str(array $row, string $key): string
    {
        $value = $row[$key] ?? '';

        return is_scalar($value) ? (string)$value : '';
    }

    /**
     * @param array<mixed> $row
     */
    private static function nullable(array $row, string $key): ?string
    {
        $value = $row[$key] ?? null;

        return is_scalar($value) ? (string)$value : null;
    }
}
