<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Mapping;

/**
 * A File field filled from <img>/<source>/background images below a selector.
 *
 *   image: '.hero-media img'
 *   images: {select: '.faces img', all: true, limit: 3}
 *   image: {select: '.ban-img img', alt: 'Override alt', description: 'Photo: … (credit caption)'}
 *   media: {select: 'figure img', description: 'Photo by … on Unsplash', link: 'https://unsplash.com/photos/…'}
 *
 * link becomes the file reference's link (sys_file_reference.link), e.g. the photo's source page
 * for a credit caption.
 */
final readonly class FileRule
{
    public function __construct(
        public string $name,
        public string $select,
        public bool $all = false,
        public bool $optional = false,
        public ?int $limit = null,
        public ?string $alt = null,
        public ?string $title = null,
        public ?string $description = null,
        public ?string $link = null,
    ) {}
}
