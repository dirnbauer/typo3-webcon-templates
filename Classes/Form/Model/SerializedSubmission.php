<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Form\Model;

/**
 * A submission ready for webcon_templates_submission: the labelled values
 * (submitted_values JSON) and the sender's name and e-mail for the list view.
 */
final readonly class SerializedSubmission
{
    /**
     * @param list<array{identifier: string, label: string, type: string, value: string|list<string>, display?: string|list<string>}> $values
     */
    public function __construct(
        public array $values,
        public string $name,
        public string $email,
    ) {}

    public function json(): string
    {
        return json_encode($this->values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
