<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Importer\Template;

use Webconsulting\WebconTemplates\Importer\ImporterException;

/**
 * Build/Data/archetypes.json (contract §5): archetypes, their variant layout
 * ints, their fields and the tones. Lets the importer resolve `variant: split`
 * to `layout: 10` and warn about fields an archetype does not have.
 */
final readonly class ArchetypeCatalog
{
    /**
     * @param array<string, array{variants: array<string, int>, fields: list<string>, itemFields: list<string>}> $archetypes
     * @param list<string> $tones
     * @param array<string, list<string>> $childFields child table → fields
     */
    public function __construct(
        private array $archetypes,
        private array $tones,
        private array $childFields,
    ) {}

    public static function load(string $file): self
    {
        if (!is_file($file)) {
            return new self([], [], []);
        }
        $data = json_decode((string)file_get_contents($file), true);
        if (!is_array($data)) {
            throw new ImporterException(sprintf('%s is not valid JSON.', $file), 1792101101);
        }
        $archetypes = [];
        foreach (is_array($data['archetypes'] ?? null) ? $data['archetypes'] : [] as $name => $definition) {
            if (!is_array($definition)) {
                continue;
            }
            $variants = [];
            foreach (is_array($definition['variants'] ?? null) ? $definition['variants'] : [] as $variant) {
                if (is_array($variant) && is_string($variant['key'] ?? null) && is_int($variant['value'] ?? null)) {
                    $variants[$variant['key']] = $variant['value'];
                }
            }
            $items = is_array($definition['items'] ?? null) ? $definition['items'] : [];
            $archetypes[(string)$name] = [
                'variants' => $variants,
                'fields' => self::flatten(is_array($definition['fields'] ?? null) ? $definition['fields'] : []),
                'itemFields' => self::flatten(is_array($items['fields'] ?? null) ? $items['fields'] : []),
            ];
        }
        $tones = array_values(array_map('strval', array_keys(is_array($data['tones'] ?? null) ? $data['tones'] : [])));
        $childFields = [];
        foreach (is_array($data['childTables'] ?? null) ? $data['childTables'] : [] as $table => $definition) {
            if (is_array($definition) && is_array($definition['fields'] ?? null)) {
                $childFields[(string)$table] = array_values(array_map('strval', array_keys($definition['fields'])));
            }
        }

        return new self($archetypes, $tones, $childFields);
    }

    public function isEmpty(): bool
    {
        return $this->archetypes === [];
    }

    public function has(string $archetype): bool
    {
        return isset($this->archetypes[$archetype]);
    }

    public function layout(string $archetype, string $variant): ?int
    {
        return $this->archetypes[$archetype]['variants'][$variant] ?? null;
    }

    /**
     * @return list<string>
     */
    public function variants(string $archetype): array
    {
        return array_keys($this->archetypes[$archetype]['variants'] ?? []);
    }

    /**
     * @return list<string> tt_content fields the archetype's Content Block shows
     */
    public function fields(string $archetype): array
    {
        return $this->archetypes[$archetype]['fields'] ?? [];
    }

    /**
     * @return list<string> fields of the archetype's webcon_items form (its overrideType subset)
     */
    public function itemFields(string $archetype): array
    {
        return $this->archetypes[$archetype]['itemFields'] ?? [];
    }

    /**
     * @return list<string>
     */
    public function childFields(string $table): array
    {
        return $this->childFields[$table] ?? [];
    }

    /**
     * @return list<string>
     */
    public function tones(): array
    {
        return $this->tones;
    }

    /**
     * @param array<mixed> $fields strings and {palette, fields} groups
     * @return list<string>
     */
    private static function flatten(array $fields): array
    {
        $out = [];
        foreach ($fields as $field) {
            if (is_string($field)) {
                $out[] = $field;
            } elseif (is_array($field) && is_array($field['fields'] ?? null)) {
                foreach ($field['fields'] as $inner) {
                    if (is_string($inner)) {
                        $out[] = $inner;
                    }
                }
            }
        }

        return $out;
    }
}
