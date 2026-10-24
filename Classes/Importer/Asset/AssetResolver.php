<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Asset;

use Webconsulting\WebconTemplates\Importer\ImporterException;
use Webconsulting\WebconTemplates\Importer\Template\Snapshot;
use Webconsulting\WebconTemplates\Importer\Template\TemplateDefinition;

/**
 * Snapshot asset → extension target (contract §6 `assets`):
 * - content images → Resources/Private/Fixtures/<Theme>/<slug>-<role>-<sha8>.webp
 *   (FAL-imported by the seeder; sha8 = first 8 hex of the shipped source bytes,
 *   so a new picture always gets a new name and re-runs are no-ops)
 * - chrome images (CSS backgrounds, logos) → Resources/Public/Themes/<Theme>/Images/
 * - fonts + licence texts → Resources/Public/Themes/<Theme>/Fonts/
 *
 * Pure: computes names, never writes. The assets filter writes.
 */
final class AssetResolver
{
    private const array RASTER = ['webp', 'jpg', 'jpeg', 'png', 'gif', 'avif'];

    /** @var array<string, true> clean basenames that more than one snapshot file shares */
    private readonly array $ambiguous;

    public function __construct(
        private readonly TemplateDefinition $template,
        private readonly Snapshot $snapshot,
        private readonly AssetManifest $manifest,
    ) {
        // Order-independent collision rule: a basename two files share always
        // gets the sha8 suffix, whichever filter asks first.
        $count = [];
        foreach (array_keys($snapshot->files()) as $path) {
            $base = $this->cleanBasename($path);
            $count[$base][$path] = true;
        }
        $ambiguous = [];
        foreach ($count as $base => $paths) {
            if (count($paths) > 1) {
                $ambiguous[$base] = true;
            }
        }
        $this->ambiguous = $ambiguous;
    }

    /**
     * @param string $usage content|chrome|font — how the reference uses the file;
     *                      assets.yaml `kind` wins when it says otherwise for images
     */
    public function target(string $source, string $usage): AssetTarget
    {
        $record = $this->manifest->get($source);
        $sourceFile = $this->snapshot->absolute($source);
        if ($record !== null && $record->replacement !== null && in_array($record->decision, ['replace', 'regenerate'], true)) {
            $sourceFile = $this->template->templateDir() . '/' . $record->replacement;
        }
        $extension = strtolower(pathinfo($source, PATHINFO_EXTENSION));
        $kind = $record->kind ?? $usage;
        if ($usage !== 'content' && $kind === 'content') {
            // A stylesheet needs a public URL even for a content picture.
            $kind = 'chrome';
        }

        if ($record?->target !== null && $record->target !== '') {
            return new AssetTarget($source, $sourceFile, ltrim($record->target, '/'), $kind, false, $record);
        }

        if ($kind === 'content') {
            $role = $record->role ?? AssetManifest::roleFromPath($source);
            $sha8 = substr($this->sha256($sourceFile), 0, 8);
            $raster = in_array($extension, self::RASTER, true);
            $name = sprintf('%s-%s-%s.%s', $this->template->slug, $role, $sha8, $raster ? 'webp' : $extension);

            return new AssetTarget($source, $sourceFile, $this->template->fixtureDir() . '/' . $name, 'content', $raster, $record);
        }

        $dir = $kind === 'font' || $kind === 'licence' ? 'Fonts' : 'Images';
        $base = $this->cleanBasename($source);
        if (isset($this->ambiguous[$base])) {
            $base = (string)preg_replace('/(\.[a-z0-9]+)$/i', '-' . substr($this->sha256($sourceFile), 0, 8) . '$1', $base);
        }

        return new AssetTarget($source, $sourceFile, $this->template->publicDir() . '/' . $dir . '/' . $base, $kind, false, $record);
    }

    /** `_astro/inter-latin.BLh7T8o8.woff2` → `inter-latin.woff2`. */
    public function cleanBasename(string $path): string
    {
        $base = basename($path);
        $clean = (string)preg_replace('/\.[A-Za-z0-9_-]{8}(_[A-Za-z0-9_-]+)?(?=\.[a-z0-9]+$)/i', '', $base);

        return $clean !== '' ? $clean : $base;
    }

    public function sha256(string $file): string
    {
        if (!is_file($file)) {
            throw new ImporterException(sprintf('Asset source %s does not exist.', $file), 1792100701);
        }

        return (string)hash_file('sha256', $file);
    }
}
