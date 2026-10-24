<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding;

/**
 * The ten reserved uid blocks of Architecture.md section 2: block = root uid
 * … root uid + 9 (root, 404 page, data/forms folder, seven spare uids).
 *
 * The first real seed run creates a hidden placeholder for the root, the 404
 * page and the data folder of every block, plus a sentinel at 7099, in one
 * DataHandler pass with ascending uids. Because the highest uid comes last,
 * AUTO_INCREMENT ends past 7099, and no ordinary page can land in a block.
 */
final class ReservedBlocks
{
    public const int FIRST_UID = 7000;
    public const int LAST_UID = 7099;
    public const int SENTINEL_UID = 7099;

    public const string ROLE_ROOT = 'root';
    public const string ROLE_NOT_FOUND = '404';
    public const string ROLE_DATA = 'data';
    public const string ROLE_SENTINEL = 'sentinel';

    /**
     * slug => [theme, root uid], in the order of section 2.
     */
    public const array BLOCKS = [
        'odera' => ['Odera', 7000],
        'ombra' => ['Ombra', 7010],
        'quell' => ['Quell', 7020],
        'fernlow' => ['Fernlow', 7030],
        'atelier-ko' => ['AtelierKo', 7040],
        'parley' => ['Parley', 7050],
        'ocra' => ['Ocra', 7060],
        'halftone' => ['Halftone', 7070],
        'quiet-pages' => ['QuietPages', 7080],
        'yoga-fitness' => ['YogaFitness', 7090],
    ];

    public static function rootUid(string $slug): ?int
    {
        return isset(self::BLOCKS[$slug]) ? self::BLOCKS[$slug][1] : null;
    }

    /**
     * @return list<string>
     */
    public static function slugs(): array
    {
        return array_keys(self::BLOCKS);
    }

    public static function inRange(int $uid): bool
    {
        return $uid >= self::FIRST_UID && $uid <= self::LAST_UID;
    }

    /**
     * True when $uid is one of the uids a site definition of $slug may give a
     * page explicitly (root + 1 … root + 9).
     */
    public static function isSpareUidOf(string $slug, int $uid): bool
    {
        $root = self::rootUid($slug);

        return $root !== null && $uid > $root && $uid <= $root + 9;
    }

    /**
     * The placeholder pages, ascending by uid (= the order they must be inserted
     * in). Parents come before their children because a child's uid is higher.
     *
     * @return list<array{uid: int, pid: int, slug: string, role: string, title: string, pageSlug: string, doktype: int, isSiteRoot: bool, navHide: bool}>
     */
    public static function placeholders(): array
    {
        $placeholders = [];
        foreach (self::BLOCKS as $slug => [$theme, $root]) {
            $placeholders[] = self::placeholder($root, 0, $slug, self::ROLE_ROOT, sprintf('Reserved: %s (webcon_templates)', $theme), '/', 1, true, false);
            $placeholders[] = self::placeholder($root + 1, $root, $slug, self::ROLE_NOT_FOUND, sprintf('Reserved: %s 404', $theme), '/404', 1, false, true);
            $placeholders[] = self::placeholder($root + 2, $root, $slug, self::ROLE_DATA, sprintf('Reserved: %s data', $theme), '/data', 254, false, true);
        }
        $placeholders[] = self::placeholder(self::SENTINEL_UID, 0, '', self::ROLE_SENTINEL, sprintf('Reserved: webcon_templates uids %d-%d (keep)', self::FIRST_UID, self::LAST_UID), '/webcon-templates-reserved', 254, false, true);
        usort($placeholders, static fn (array $a, array $b): int => $a['uid'] <=> $b['uid']);

        return $placeholders;
    }

    /**
     * @return list<int>
     */
    public static function placeholderUids(): array
    {
        return array_column(self::placeholders(), 'uid');
    }

    /**
     * @return array{uid: int, pid: int, slug: string, role: string, title: string, pageSlug: string, doktype: int, isSiteRoot: bool, navHide: bool}|null
     */
    public static function placeholderFor(int $uid): ?array
    {
        foreach (self::placeholders() as $placeholder) {
            if ($placeholder['uid'] === $uid) {
                return $placeholder;
            }
        }

        return null;
    }

    /**
     * @return array{uid: int, pid: int, slug: string, role: string, title: string, pageSlug: string, doktype: int, isSiteRoot: bool, navHide: bool}
     */
    private static function placeholder(int $uid, int $pid, string $slug, string $role, string $title, string $pageSlug, int $doktype, bool $isSiteRoot, bool $navHide): array
    {
        return [
            'uid' => $uid,
            'pid' => $pid,
            'slug' => $slug,
            'role' => $role,
            'title' => $title,
            'pageSlug' => $pageSlug,
            'doktype' => $doktype,
            'isSiteRoot' => $isSiteRoot,
            'navHide' => $navHide,
        ];
    }
}
