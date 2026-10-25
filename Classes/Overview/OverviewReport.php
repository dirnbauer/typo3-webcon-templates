<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Overview;

/**
 * What one overview seed run did (or, in a dry run, would do).
 */
final class OverviewReport
{
    public int $created = 0;
    public int $updated = 0;
    public int $deleted = 0;
    public int $moved = 0;
    public int $references = 0;
    public int $filesImported = 0;

    /** @var list<string> */
    private array $log = [];

    /** @var list<string> */
    private array $notes = [];

    /** @var list<string> */
    private array $errors = [];

    public function changes(): int
    {
        return $this->created + $this->updated + $this->deleted + $this->moved + $this->references;
    }

    public function log(string $line): void
    {
        $this->log[] = $line;
    }

    public function note(string $line): void
    {
        $this->notes[] = $line;
    }

    public function error(string $line): void
    {
        $this->errors[] = $line;
    }

    /**
     * @return list<string>
     */
    public function lines(): array
    {
        return $this->log;
    }

    /**
     * @return list<string>
     */
    public function notes(): array
    {
        return $this->notes;
    }

    /**
     * @return list<string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    public function summary(): string
    {
        return sprintf(
            '%d change(s): %d created, %d updated, %d deleted, %d moved, %d file reference(s) written, %d file(s) imported.',
            $this->changes(),
            $this->created,
            $this->updated,
            $this->deleted,
            $this->moved,
            $this->references,
            $this->filesImported,
        );
    }
}
