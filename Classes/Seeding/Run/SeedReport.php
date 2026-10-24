<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding\Run;

/**
 * Counts and messages of one site's seed run.
 */
final class SeedReport
{
    public const string CREATED = 'created';
    public const string ADOPTED = 'adopted';
    public const string RESTORED = 'restored';
    public const string UPDATED = 'updated';
    public const string MOVED = 'moved';
    public const string UNCHANGED = 'unchanged';
    public const string SKIPPED = 'skipped';
    public const string DELETED = 'deleted';
    public const string PURGED = 'purged';
    public const string RESET = 'reset';
    public const string RESERVED = 'reserved';

    /** Actions that change the database. */
    private const array CHANGES = [self::CREATED, self::ADOPTED, self::RESTORED, self::UPDATED, self::MOVED, self::DELETED, self::PURGED, self::RESET, self::RESERVED];

    /** @var array<string, array<string, int>> action => table => count */
    private array $counts = [];

    /** @var list<string> */
    private array $skipped = [];

    /** @var list<string> */
    private array $warnings = [];

    /** @var list<string> */
    private array $errors = [];

    /** @var list<string> */
    private array $log = [];

    public int $filesImported = 0;
    public int $filesReused = 0;
    public int $filesPurged = 0;
    public int $referencesWritten = 0;
    public int $referencesDeleted = 0;

    public function __construct(
        public readonly string $slug,
        public readonly bool $dryRun,
    ) {}

    public function count(string $action, string $table, int $amount = 1): void
    {
        $this->counts[$action][$table] = ($this->counts[$action][$table] ?? 0) + $amount;
    }

    public function skip(string $message): void
    {
        $this->skipped[] = $message;
    }

    public function warn(string $message): void
    {
        $this->warnings[] = $message;
    }

    public function error(string $message): void
    {
        $this->errors[] = $message;
    }

    public function log(string $message): void
    {
        $this->log[] = $message;
    }

    /**
     * @return array<string, array<string, int>>
     */
    public function counts(): array
    {
        return $this->counts;
    }

    public function total(string $action): int
    {
        return array_sum($this->counts[$action] ?? []);
    }

    /**
     * Database changes this run made (or, in a dry run, would make).
     */
    public function changes(): int
    {
        $changes = $this->filesImported + $this->referencesWritten + $this->referencesDeleted + $this->filesPurged;
        foreach (self::CHANGES as $action) {
            $changes += $this->total($action);
        }

        return $changes;
    }

    /**
     * @return list<string>
     */
    public function skipped(): array
    {
        return $this->skipped;
    }

    /**
     * @return list<string>
     */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /**
     * @return list<string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * @return list<string>
     */
    public function logLines(): array
    {
        return $this->log;
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }
}
