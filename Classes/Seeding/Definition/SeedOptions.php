<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding\Definition;

/**
 * What one seed run may do.
 */
final readonly class SeedOptions
{
    public function __construct(
        /** Plan and report, write nothing (no records, files or registry). */
        public bool $dryRun = false,
        /** Overwrite records an editor changed, re-create records an editor deleted. */
        public bool $force = false,
        /** The seeder's own test site: no ten-block reservation, rootUid may sit outside a block. */
        public bool $scratch = false,
        /** Remove everything the identity map holds for the site (reserved pages become placeholders again). */
        public bool $remove = false,
        /** With remove: delete for good (DataHandler hard delete) and drop the site's unreferenced files. */
        public bool $purge = false,
    ) {}
}
