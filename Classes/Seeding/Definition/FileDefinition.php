<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding\Definition;

/**
 * One file reference of a fixture: the fixture file plus the reference's own
 * texts. A null text is left empty on the reference, so the file's metadata
 * shows through; an empty string is written as such ("" = decorative image).
 * crop is the reference's crop variants as JSON (sys_file_reference.crop, the
 * image editor's format); null leaves the reference's crop alone.
 */
final readonly class FileDefinition
{
    public function __construct(
        public string $src,
        public ?string $alternative = null,
        public ?string $title = null,
        public ?string $description = null,
        public ?string $link = null,
        public ?string $crop = null,
    ) {}

    /**
     * @return array{src: string, alternative: ?string, title: ?string, description: ?string, link: ?string, crop: ?string}
     */
    public function toArray(): array
    {
        return [
            'src' => $this->src,
            'alternative' => $this->alternative,
            'title' => $this->title,
            'description' => $this->description,
            'link' => $this->link,
            'crop' => $this->crop,
        ];
    }
}
