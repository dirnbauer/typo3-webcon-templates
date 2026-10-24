<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Asset;

/**
 * Where one snapshot asset ends up in the extension.
 */
final readonly class AssetTarget
{
    /**
     * @param string $source snapshot path (`assets/img/hero.webp`)
     * @param string $sourceFile absolute path of the bytes to ship (snapshot file or replacement)
     * @param string $target extension-relative target (`Resources/Private/Fixtures/Odera/odera-hero-1a2b3c4d.webp`)
     * @param bool $convert true when the bytes go through the WebP converter
     */
    public function __construct(
        public string $source,
        public string $sourceFile,
        public string $target,
        public string $kind,
        public bool $convert,
        public ?AssetRecord $record,
    ) {}

    public function extPath(): string
    {
        return 'EXT:webcon_templates/' . $this->target;
    }

    /** url() value for a stylesheet in Resources/Public/Themes/<Theme>/Css/. */
    public function cssUrl(): string
    {
        $parts = explode('/', $this->target);
        // Resources/Public/Themes/<Theme>/<Dir>/<file> → ../<Dir>/<file>
        if (count($parts) >= 6 && $parts[0] === 'Resources' && $parts[1] === 'Public' && $parts[2] === 'Themes') {
            return '../' . implode('/', array_slice($parts, 4));
        }

        return '/_assets/' . $this->target;
    }
}
