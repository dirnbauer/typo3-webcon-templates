<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding;

/**
 * The hashes of the identity map: sha1 of a canonical JSON form, so the same
 * values always give the same hash, whatever their key order or whether the
 * database returned 1 or "1".
 *
 * Canonical form: associative arrays are key-sorted (recursively), lists keep
 * their order, every scalar becomes a string (true → "1", false → "0"),
 * null stays null (an inherited file text is not the same as an empty one).
 */
final class IdentityHasher
{
    /**
     * @param array<mixed> $data
     */
    public static function hash(array $data): string
    {
        return sha1(json_encode(self::canonicalize($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    public static function canonicalize(mixed $value): mixed
    {
        if (is_array($value)) {
            if (array_is_list($value)) {
                return array_map(self::canonicalize(...), $value);
            }
            $canonical = [];
            foreach ($value as $key => $item) {
                $canonical[(string)$key] = self::canonicalize($item);
            }
            ksort($canonical, SORT_STRING);

            return $canonical;
        }

        return match (true) {
            $value === null => null,
            is_bool($value) => $value ? '1' : '0',
            is_float($value) => self::floatToString($value),
            is_scalar($value) => (string)$value,
            $value instanceof \Stringable => (string)$value,
            default => throw new \InvalidArgumentException(sprintf('Cannot hash a value of type %s.', get_debug_type($value)), 1792000301),
        };
    }

    private static function floatToString(float $value): string
    {
        // 2.0 and "2" are the same value in a database column.
        if (floor($value) === $value && abs($value) < 1e15) {
            return (string)(int)$value;
        }

        return (string)$value;
    }
}
