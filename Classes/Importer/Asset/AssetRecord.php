<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Asset;

/**
 * One row of Build/Templates/<slug>/assets.yaml (contract §2: sha256, role,
 * origin, author, licence, licenceUrl, modifications, aiGenerated, alt, decision).
 */
final readonly class AssetRecord
{
    public const array KINDS = ['content', 'chrome', 'font', 'licence'];
    public const array DECISIONS = ['keep', 'replace', 'regenerate', 'drop'];

    public function __construct(
        public string $source,
        public string $sha256,
        public string $kind,
        public string $role,
        public string $decision,
        public ?string $replacement,
        public string $licence,
        public string $licenceUrl,
        public string $author,
        public string $origin,
        public string $modifications,
        public bool $aiGenerated,
        public string $generator,
        public ?string $alt,
        public ?string $title,
        public ?string $description,
        public ?string $target,
    ) {}

    public function ships(): bool
    {
        return $this->decision !== 'drop';
    }
}
