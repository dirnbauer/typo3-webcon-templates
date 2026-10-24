<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding\Definition;

/**
 * A validated Resources/Private/Data/Sites/<slug>.json. `root` is the site
 * root page; every other top-level page of the file is one of its children.
 */
final readonly class SiteDefinition
{
    public function __construct(
        public string $slug,
        public string $theme,
        public string $set,
        public int $rootUid,
        public string $locale,
        public string $websiteTitle,
        public PageDefinition $root,
        public string $source,
    ) {}
}
