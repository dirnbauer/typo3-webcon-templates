<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer;

/**
 * What a run found and did, per filter: notes, warnings, errors and counters.
 * Errors block every write (the run is all-or-nothing).
 */
final class ImportReport
{
    /** @var array<string, list<string>> */
    private array $notes = [];

    /** @var array<string, list<string>> */
    private array $warnings = [];

    /** @var array<string, list<string>> */
    private array $errors = [];

    /** @var array<string, array<string, int>> */
    private array $counts = [];

    /** @var array<string, array{action: string, policy: string, filter: string, bytes: int}> */
    private array $plan = [];

    private int $written = 0;

    public function note(string $filter, string $message): void
    {
        $this->notes[$filter][] = $message;
    }

    public function warn(string $filter, string $message): void
    {
        $this->warnings[$filter][] = $message;
    }

    public function error(string $filter, string $message): void
    {
        $this->errors[$filter][] = $message;
    }

    public function count(string $filter, string $counter, int $by = 1): void
    {
        $this->counts[$filter][$counter] = ($this->counts[$filter][$counter] ?? 0) + $by;
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    /**
     * @return array<string, list<string>>
     */
    public function notes(): array
    {
        return $this->notes;
    }

    /**
     * @return array<string, list<string>>
     */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /**
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * @return array<string, array<string, int>>
     */
    public function counts(): array
    {
        return $this->counts;
    }

    /**
     * @param array<string, array{action: string, policy: string, filter: string, bytes: int}> $plan
     */
    public function setPlan(array $plan, int $written): void
    {
        $this->plan = $plan;
        $this->written = $written;
    }

    /**
     * @return array<string, array{action: string, policy: string, filter: string, bytes: int}>
     */
    public function plan(): array
    {
        return $this->plan;
    }

    public function written(): int
    {
        return $this->written;
    }
}
