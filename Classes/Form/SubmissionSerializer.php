<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Form;

use Webconsulting\WebconTemplates\Form\Model\SerializedSubmission;
use Webconsulting\WebconTemplates\Form\Model\SubmittedField;

/**
 * Turns the fields of a submission into the stored, labelled JSON list:
 *
 *     [{"identifier": "topic", "label": "What would you like to talk about?",
 *       "type": "RadioButton", "value": "Veneers", "display": "Veneers"}, …]
 *
 * in form order. `value` is what was sent (a string, or a list of strings
 * for multi-value elements); `display` is the option label the visitor saw,
 * only for choice elements. Empty optional fields stay in the list with "",
 * so the record shows every question that was asked. Name and e-mail for the
 * list view come from the autocomplete tokens the definitions put on personal
 * fields (Resources/Private/Forms/_shared/README.md), then from the element
 * type / identifier.
 */
final class SubmissionSerializer
{
    /** Columns name/email are varchar(255). */
    private const int MAX_COLUMN_LENGTH = 255;

    /**
     * @param list<SubmittedField> $fields
     */
    public function serialize(array $fields): SerializedSubmission
    {
        $values = [];
        foreach ($fields as $field) {
            $value = self::normalise($field->value);
            $entry = [
                'identifier' => $field->identifier,
                'label' => $field->label,
                'type' => $field->type,
                'value' => $value,
            ];
            if ($field->options !== []) {
                $entry['display'] = self::display($value, $field->options);
            }
            $values[] = $entry;
        }

        return new SerializedSubmission($values, $this->name($fields), $this->email($fields));
    }

    /**
     * A submitted value as text: scalars as strings (true → "1", false/null
     * → ""), lists of values as lists of strings, dates in ISO 8601.
     *
     * @return string|list<string>
     */
    public static function normalise(mixed $value): string|array
    {
        if (is_array($value)) {
            $list = [];
            foreach ($value as $item) {
                $item = self::normalise($item);
                $list[] = is_array($item) ? implode(', ', $item) : $item;
            }

            return $list;
        }

        return match (true) {
            $value === null, $value === false => '',
            $value === true => '1',
            is_float($value) => rtrim(rtrim(sprintf('%.10F', $value), '0'), '.'),
            is_scalar($value) => (string)$value,
            $value instanceof \DateTimeInterface => $value->format(\DateTimeInterface::ATOM),
            $value instanceof \Stringable => (string)$value,
            default => '',
        };
    }

    /**
     * @param string|list<string> $value
     * @param array<int|string, mixed> $options
     * @return string|list<string>
     */
    private static function display(string|array $value, array $options): string|array
    {
        $label = static function (string $key) use ($options): string {
            $option = $options[$key] ?? null;

            return is_scalar($option) ? (string)$option : $key;
        };

        return is_array($value) ? array_map($label, $value) : ($value === '' ? '' : $label($value));
    }

    /**
     * @param list<SubmittedField> $fields
     */
    private function email(array $fields): string
    {
        $candidates = [
            static fn (SubmittedField $field): bool => $field->type === 'Email',
            static fn (SubmittedField $field): bool => strtolower($field->autocomplete) === 'email',
            static fn (SubmittedField $field): bool => preg_match('/(^|[-_])e-?mail($|[-_])/i', $field->identifier) === 1,
        ];
        foreach ($candidates as $matches) {
            foreach ($fields as $field) {
                $value = self::normalise($field->value);
                if ($matches($field) && is_string($value) && trim($value) !== '') {
                    return self::column($value);
                }
            }
        }

        return '';
    }

    /**
     * @param list<SubmittedField> $fields
     */
    private function name(array $fields): string
    {
        $byToken = [];
        $byIdentifier = [];
        foreach ($fields as $field) {
            $value = self::normalise($field->value);
            if (!is_string($value) || trim($value) === '') {
                continue;
            }
            $token = strtolower(trim($field->autocomplete));
            if ($token !== '' && !isset($byToken[$token])) {
                $byToken[$token] = trim($value);
            }
            $byIdentifier[strtolower($field->identifier)] ??= trim($value);
        }

        $name = $byToken['name'] ?? null;
        $name ??= self::join($byToken['given-name'] ?? null, $byToken['family-name'] ?? null);
        foreach (['name', 'full-name', 'fullname', 'your-name'] as $identifier) {
            $name ??= $byIdentifier[$identifier] ?? null;
        }
        $name ??= self::join($byIdentifier['first-name'] ?? $byIdentifier['firstname'] ?? null, $byIdentifier['last-name'] ?? $byIdentifier['lastname'] ?? null);

        return $name === null ? '' : self::column($name);
    }

    private static function join(?string $first, ?string $last): ?string
    {
        $parts = array_filter([$first, $last], static fn (?string $part): bool => $part !== null && $part !== '');

        return $parts === [] ? null : implode(' ', $parts);
    }

    private static function column(string $value): string
    {
        return mb_substr(trim($value), 0, self::MAX_COLUMN_LENGTH);
    }
}
