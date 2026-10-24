<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding;

use Webconsulting\WebconTemplates\Seeding\Exception\SeedingException;

/**
 * Validates decoded JSON against a JSON Schema (draft 2020-12), implementing
 * exactly the keywords Resources/Private/Data/Sites/_schema.json uses.
 *
 * Unknown assertion keywords throw instead of being ignored, so the schema
 * can never promise a constraint this validator silently skips. Annotations
 * ($schema, $id, title, description, $comment, default, examples) are ignored.
 *
 * Input is the result of json_decode($json, false): objects are \stdClass and
 * arrays are lists, so `{}` and `[]` stay distinguishable.
 */
final class JsonSchemaValidator
{
    private const array ANNOTATIONS = ['$schema', '$id', 'title', 'description', '$comment', 'default', 'examples', '$defs', 'deprecated'];

    private const array ASSERTIONS = [
        '$ref', 'type', 'enum', 'const', 'properties', 'required', 'additionalProperties', 'propertyNames',
        'items', 'minItems', 'maxItems', 'pattern', 'minLength', 'maxLength', 'minimum', 'maximum',
    ];

    /** @var array<string, mixed> */
    private array $root = [];

    /**
     * @param array<string, mixed> $schema the schema, decoded as associative array
     * @return list<string> error messages "<json pointer>: <message>"; empty when valid
     */
    public function validate(mixed $data, array $schema): array
    {
        $this->root = $schema;
        $errors = [];
        $this->check($data, $schema, '', $errors);

        return $errors;
    }

    /**
     * @param array<string, mixed> $schema
     * @param list<string> $errors
     */
    private function check(mixed $data, array $schema, string $pointer, array &$errors): void
    {
        foreach (array_keys($schema) as $keyword) {
            if (!in_array($keyword, self::ASSERTIONS, true) && !in_array($keyword, self::ANNOTATIONS, true)) {
                throw new SeedingException(sprintf('Unsupported JSON Schema keyword "%s" at schema position %s.', $keyword, $pointer === '' ? '/' : $pointer), 1792000001);
            }
        }

        if (isset($schema['$ref'])) {
            $this->check($data, $this->resolveReference($this->string($schema['$ref'])), $pointer, $errors);
        }

        if (isset($schema['type']) && !$this->matchesType($data, $schema['type'])) {
            $errors[] = sprintf('%s: expected %s, got %s', $this->label($pointer), implode(' or ', $this->types($schema['type'])), $this->describe($data));
            // Further checks on a value of the wrong type only produce noise.
            return;
        }

        if (array_key_exists('const', $schema) && !$this->equals($data, $schema['const'])) {
            $errors[] = sprintf('%s: must be %s', $this->label($pointer), json_encode($schema['const']));
        }
        if (isset($schema['enum']) && is_array($schema['enum'])) {
            $found = false;
            foreach ($schema['enum'] as $candidate) {
                if ($this->equals($data, $candidate)) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $errors[] = sprintf('%s: must be one of %s', $this->label($pointer), (string)json_encode($schema['enum']));
            }
        }

        if (is_string($data)) {
            $this->checkString($data, $schema, $pointer, $errors);
        }
        if (is_int($data) || is_float($data)) {
            if (isset($schema['minimum']) && is_numeric($schema['minimum']) && $data < $schema['minimum']) {
                $errors[] = sprintf('%s: must be >= %s', $this->label($pointer), (string)$schema['minimum']);
            }
            if (isset($schema['maximum']) && is_numeric($schema['maximum']) && $data > $schema['maximum']) {
                $errors[] = sprintf('%s: must be <= %s', $this->label($pointer), (string)$schema['maximum']);
            }
        }
        if (is_array($data)) {
            $this->checkArray($data, $schema, $pointer, $errors);
        }
        if ($data instanceof \stdClass) {
            $this->checkObject($data, $schema, $pointer, $errors);
        }
    }

    /**
     * @param array<string, mixed> $schema
     * @param list<string> $errors
     */
    private function checkString(string $data, array $schema, string $pointer, array &$errors): void
    {
        $length = mb_strlen($data);
        if (isset($schema['minLength']) && is_int($schema['minLength']) && $length < $schema['minLength']) {
            $errors[] = sprintf('%s: must have at least %d characters', $this->label($pointer), $schema['minLength']);
        }
        if (isset($schema['maxLength']) && is_int($schema['maxLength']) && $length > $schema['maxLength']) {
            $errors[] = sprintf('%s: must have at most %d characters', $this->label($pointer), $schema['maxLength']);
        }
        if (isset($schema['pattern'])) {
            $pattern = $this->string($schema['pattern']);
            $result = preg_match('/' . str_replace('/', '\\/', $pattern) . '/u', $data);
            if ($result === false) {
                throw new SeedingException(sprintf('Invalid pattern "%s" in schema.', $pattern), 1792000002);
            }
            if ($result === 0) {
                $errors[] = sprintf('%s: "%s" does not match %s', $this->label($pointer), mb_strimwidth($data, 0, 60, '…'), $pattern);
            }
        }
    }

    /**
     * @param array<mixed> $data
     * @param array<string, mixed> $schema
     * @param list<string> $errors
     */
    private function checkArray(array $data, array $schema, string $pointer, array &$errors): void
    {
        $count = count($data);
        if (isset($schema['minItems']) && is_int($schema['minItems']) && $count < $schema['minItems']) {
            $errors[] = sprintf('%s: must have at least %d items', $this->label($pointer), $schema['minItems']);
        }
        if (isset($schema['maxItems']) && is_int($schema['maxItems']) && $count > $schema['maxItems']) {
            $errors[] = sprintf('%s: must have at most %d items', $this->label($pointer), $schema['maxItems']);
        }
        if (isset($schema['items']) && is_array($schema['items'])) {
            /** @var array<string, mixed> $itemSchema */
            $itemSchema = $schema['items'];
            foreach (array_values($data) as $index => $item) {
                $this->check($item, $itemSchema, $pointer . '/' . $index, $errors);
            }
        }
    }

    /**
     * @param array<string, mixed> $schema
     * @param list<string> $errors
     */
    private function checkObject(\stdClass $data, array $schema, string $pointer, array &$errors): void
    {
        $values = get_object_vars($data);
        if (isset($schema['required']) && is_array($schema['required'])) {
            foreach ($schema['required'] as $required) {
                if (is_string($required) && !array_key_exists($required, $values)) {
                    $errors[] = sprintf('%s: missing required property "%s"', $this->label($pointer), $required);
                }
            }
        }
        /** @var array<string, mixed> $properties */
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        foreach ($values as $name => $value) {
            $name = (string)$name;
            $childPointer = $pointer . '/' . str_replace(['~', '/'], ['~0', '~1'], $name);
            if (isset($schema['propertyNames']) && is_array($schema['propertyNames'])) {
                /** @var array<string, mixed> $nameSchema */
                $nameSchema = $schema['propertyNames'];
                $nameErrors = [];
                $this->check($name, $nameSchema, $childPointer, $nameErrors);
                foreach ($nameErrors as $error) {
                    $errors[] = 'property name ' . $error;
                }
            }
            if (array_key_exists($name, $properties) && is_array($properties[$name])) {
                /** @var array<string, mixed> $propertySchema */
                $propertySchema = $properties[$name];
                $this->check($value, $propertySchema, $childPointer, $errors);
                continue;
            }
            $additional = $schema['additionalProperties'] ?? true;
            if ($additional === false) {
                $errors[] = sprintf('%s: unknown property "%s"', $this->label($pointer), $name);
            } elseif (is_array($additional)) {
                /** @var array<string, mixed> $additional */
                $this->check($value, $additional, $childPointer, $errors);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveReference(string $reference): array
    {
        if (!str_starts_with($reference, '#/')) {
            throw new SeedingException(sprintf('Only local references are supported, got "%s".', $reference), 1792000003);
        }
        $node = $this->root;
        foreach (explode('/', substr($reference, 2)) as $segment) {
            $segment = str_replace(['~1', '~0'], ['/', '~'], $segment);
            if (!is_array($node) || !array_key_exists($segment, $node)) {
                throw new SeedingException(sprintf('Unresolvable reference "%s".', $reference), 1792000004);
            }
            $node = $node[$segment];
        }
        if (!is_array($node)) {
            throw new SeedingException(sprintf('Reference "%s" does not point to a schema.', $reference), 1792000005);
        }
        /** @var array<string, mixed> $node */
        return $node;
    }

    private function matchesType(mixed $data, mixed $type): bool
    {
        foreach ($this->types($type) as $candidate) {
            $matches = match ($candidate) {
                'string' => is_string($data),
                'integer' => is_int($data) || (is_float($data) && floor($data) === $data && is_finite($data)),
                'number' => is_int($data) || is_float($data),
                'boolean' => is_bool($data),
                'null' => $data === null,
                'array' => is_array($data) && array_is_list($data),
                'object' => $data instanceof \stdClass,
                default => throw new SeedingException(sprintf('Unknown JSON Schema type "%s".', $candidate), 1792000006),
            };
            if ($matches) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function types(mixed $type): array
    {
        if (is_string($type)) {
            return [$type];
        }
        if (is_array($type)) {
            return array_values(array_filter($type, is_string(...)));
        }

        return [];
    }

    private function equals(mixed $a, mixed $b): bool
    {
        return json_encode($a) === json_encode($b);
    }

    private function describe(mixed $data): string
    {
        return match (true) {
            $data === null => 'null',
            is_bool($data) => 'boolean',
            is_int($data) => 'integer',
            is_float($data) => 'number',
            is_string($data) => 'string',
            is_array($data) => 'array',
            default => 'object',
        };
    }

    private function label(string $pointer): string
    {
        return $pointer === '' ? '/' : $pointer;
    }

    private function string(mixed $value): string
    {
        if (!is_string($value)) {
            throw new SeedingException('Expected a string in the schema.', 1792000007);
        }

        return $value;
    }
}
