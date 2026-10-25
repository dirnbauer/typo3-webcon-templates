<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Form\Model;

/**
 * What one cleanup run found and did.
 */
final readonly class CleanupResult
{
    public function __construct(
        public StoragePidList $pids,
        public RetentionPeriod $period,
        public \DateTimeImmutable $cutoff,
        /** Submissions created before the cutoff. */
        public int $expired,
        /** Younger submissions an editor already deleted (purged as well). */
        public int $deletedByEditors,
        /** Rows removed from the table (0 in a dry run). */
        public int $removed,
        public bool $dryRun,
    ) {}

    public function due(): int
    {
        return $this->expired + $this->deletedByEditors;
    }

    public function summary(): string
    {
        return sprintf(
            '%s %d form submission(s) from folder(s) %s: %d older than %s (before %s), %d deleted by an editor.',
            $this->dryRun ? 'Dry run: would delete' : 'Deleted',
            $this->dryRun ? $this->due() : $this->removed,
            $this->pids->describe(),
            $this->expired,
            $this->period->describe(),
            $this->cutoff->format('Y-m-d H:i T'),
            $this->deletedByEditors,
        );
    }
}
