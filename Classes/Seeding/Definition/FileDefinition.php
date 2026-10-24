<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding\Definition;

/**
 * One file reference of a fixture: the fixture file plus the reference's own
 * texts. A null text is left empty on the reference, so the file's metadata
 * shows through; an empty string is written as such ("" = decorative image).
 */
final readonly class FileDefinition
{
    public function __construct(
        public string $src,
        public ?string $alternative = null,
        public ?string $title = null,
        public ?string $description = null,
        public ?string $link = null,
    ) {}

    /**
     * @return array{src: string, alternative: ?string, title: ?string, description: ?string, link: ?string}
     */
    public function toArray(): array
    {
        return [
            'src' => $this->src,
            'alternative' => $this->alternative,
            'title' => $this->title,
            'description' => $this->description,
            'link' => $this->link,
        ];
    }
}
