<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding\Run;

/**
 * What one DataHandler pass did: the uids of the NEW placeholders and the
 * error log.
 */
final readonly class DataHandlerResult
{
    /**
     * @param array<string, int> $newIds NEW placeholder => uid
     * @param list<string> $errors
     */
    public function __construct(
        public array $newIds = [],
        public array $errors = [],
    ) {}

    public function uidOf(string $placeholder): ?int
    {
        return $this->newIds[$placeholder] ?? null;
    }
}
