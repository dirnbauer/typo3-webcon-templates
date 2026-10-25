<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding;

use Webconsulting\WebconTemplates\Seeding\Exception\SeedingException;

/**
 * Link placeholders in site definitions (Architecture.md section 7):
 *
 *   {{page:<key>}}                    → t3://page?uid=<uid of that page of this site>
 *   {{uid:<n>}}                       → t3://page?uid=<n>
 *   {{site:<identifier>}}             → t3://page?uid=<rootPageId of that site>
 *   {{record:<pageKey>/<recordKey>}}  → <uid of that seeded record> (bare, for relation fields)
 *   {{pageuid:<key>}}                 → <uid of that page of this site> (bare, for page relations: posts `pages`)
 *   {{form:<name>}}                   → <uid of the site's seeded form_definition record> (bare: a Form
 *                                       element's settings.persistenceIdentifier, FormDefinitionSeeder)
 *
 * A placeholder may sit anywhere in a string (an RTE link, a typolink with a
 * #fragment). Text without a placeholder is returned untouched.
 */
final class PlaceholderResolver
{
    public const string PAGE = 'page';
    public const string PAGEUID = 'pageuid';
    public const string UID = 'uid';
    public const string SITE = 'site';
    public const string RECORD = 'record';
    public const string FORM = 'form';

    private const string PATTERN = '/\{\{(pageuid|page|uid|site|record|form):([^{}\s]*)\}\}/';

    private const array TARGET_PATTERNS = [
        self::PAGE => '/^[a-z0-9][a-z0-9_-]*$/',
        self::PAGEUID => '/^[a-z0-9][a-z0-9_-]*$/',
        self::UID => '/^[1-9][0-9]*$/',
        self::SITE => '/^[A-Za-z0-9][A-Za-z0-9_.-]*$/',
        self::RECORD => '/^[a-z0-9][a-z0-9_-]*\/[a-z0-9][a-z0-9_-]*$/',
        self::FORM => '/^[a-z0-9][a-z0-9_-]*$/',
    ];

    /**
     * @return list<array{type: self::PAGE|self::PAGEUID|self::UID|self::SITE|self::RECORD|self::FORM, target: string, token: string}>
     */
    public static function references(string $value): array
    {
        if (!str_contains($value, '{{')) {
            return [];
        }
        preg_match_all(self::PATTERN, $value, $matches, PREG_SET_ORDER);
        $references = [];
        foreach ($matches as $match) {
            $type = $match[1];
            $target = $match[2];
            if (preg_match(self::TARGET_PATTERNS[$type], $target) !== 1) {
                throw new SeedingException(sprintf('Invalid placeholder %s.', $match[0]), 1792000201);
            }
            /** @var self::PAGE|self::PAGEUID|self::UID|self::SITE|self::RECORD|self::FORM $type */
            $references[] = ['type' => $type, 'target' => $target, 'token' => $match[0]];
        }

        return $references;
    }

    /**
     * Replaces every placeholder. Returns null when at least one target has no
     * uid yet (a record created later in the same run): the caller writes
     * that value in a later pass.
     *
     * @param \Closure(string, string): ?int $lookup (type, target) → uid, null when not known yet
     */
    public static function resolve(string $value, \Closure $lookup): ?string
    {
        $references = self::references($value);
        if ($references === []) {
            return $value;
        }
        $replacements = [];
        foreach ($references as $reference) {
            $uid = $reference['type'] === self::UID ? (int)$reference['target'] : $lookup($reference['type'], $reference['target']);
            if ($uid === null) {
                return null;
            }
            if ($uid <= 0) {
                throw new SeedingException(sprintf('Placeholder %s resolved to uid %d.', $reference['token'], $uid), 1792000202);
            }
            $replacements[$reference['token']] = in_array($reference['type'], [self::RECORD, self::PAGEUID, self::FORM], true) ? (string)$uid : 't3://page?uid=' . $uid;
        }

        return strtr($value, $replacements);
    }

    /**
     * Every placeholder of a nested value (strings in arrays included).
     *
     * @return list<array{type: self::PAGE|self::PAGEUID|self::UID|self::SITE|self::RECORD|self::FORM, target: string, token: string}>
     */
    public static function referencesIn(mixed $value): array
    {
        if (is_string($value)) {
            return self::references($value);
        }
        if (!is_array($value)) {
            return [];
        }
        $references = [];
        foreach ($value as $item) {
            foreach (self::referencesIn($item) as $reference) {
                $references[] = $reference;
            }
        }

        return $references;
    }
}
