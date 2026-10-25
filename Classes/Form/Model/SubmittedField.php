<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Form\Model;

/**
 * One form element of a submission, as the StoreSubmission finisher hands it
 * to the serializer: no TYPO3 objects, so the serialisation is testable.
 */
final readonly class SubmittedField
{
    /**
     * @param array<int|string, mixed> $options value => label of a choice element (SingleSelect, RadioButton, …)
     * @param string $autocomplete the element's autocomplete token ("name", "given-name", "email", …)
     */
    public function __construct(
        public string $identifier,
        public string $label,
        public string $type,
        public mixed $value,
        public array $options = [],
        public string $autocomplete = '',
    ) {}
}
