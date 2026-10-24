<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding\Exception;

/**
 * A site definition that does not satisfy the schema or the seeder's rules.
 * Carries every problem at once, so one run lists them all.
 */
final class ValidationException extends \RuntimeException
{
    /**
     * @param list<string> $errors
     */
    public function __construct(
        private readonly string $source,
        private readonly array $errors,
    ) {
        parent::__construct(sprintf('%s is invalid: %s', $source, implode('; ', array_slice($errors, 0, 5)) . (count($errors) > 5 ? sprintf(' (+%d more)', count($errors) - 5) : '')), 1792000100);
    }

    public function getSource(): string
    {
        return $this->source;
    }

    /**
     * @return list<string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
