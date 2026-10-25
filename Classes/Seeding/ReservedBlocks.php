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

    /** Element library folders (one per template, in section 2 order), the divider, form data folders. */
    public const int LIBRARY_FIRST_UID = 7900;
    public const int DIVIDER_UID = 7910;
    public const int FORM_DATA_FIRST_UID = 7920;
    public const int FOLDERS_LAST_UID = 7929;

    /** Page key of a template's element library folder in its site definition. */
    public const string LIBRARY_PAGE_KEY = 'element-library';
    public const string LIBRARY_TITLE = 'Element library';
    public const string LIBRARY_SLUG = '/element-library';
    public const string DIVIDER_TITLE = 'Templates';

    /** Page key of a template's form data folder (stored form submissions). */
    public const string FORM_DATA_PAGE_KEY = 'form-data';
    public const string FORM_DATA_TITLE = 'Form data';
    public const string FORM_DATA_SLUG = '/form-data';

    public const string ROLE_ROOT = 'root';
    public const string ROLE_NOT_FOUND = '404';
    public const string ROLE_DATA = 'data';
    public const string ROLE_SENTINEL = 'sentinel';
    public const string ROLE_LIBRARY = 'library';
    public const string ROLE_DIVIDER = 'divider';
    public const string ROLE_FORM_DATA = 'form-data';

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
     * True for the element library folders, the divider and the form data folders (7900-7929).
     */
    public static function inFolderRange(int $uid): bool
    {
        return $uid >= self::LIBRARY_FIRST_UID && $uid <= self::FOLDERS_LAST_UID;
    }

    /**
     * Every uid the reservation guards (both ranges), as [from, to] pairs.
     *
     * @return list<array{int, int}>
     */
    public static function guardedRanges(): array
    {
        return [[self::FIRST_UID, self::LAST_UID], [self::LIBRARY_FIRST_UID, self::FOLDERS_LAST_UID]];
    }

    /**
     * The element library folder of a template: 7900 + its section 2 rank - 1
     * (odera 7900 … yoga-fitness 7909), the site's elementLibrary.storagePid.
     */
    public static function libraryUid(string $slug): ?int
    {
        $rank = array_search($slug, self::slugs(), true);

        return $rank === false ? null : self::LIBRARY_FIRST_UID + $rank;
    }

    /**
     * The form data folder of a template: 7920 + its section 2 rank - 1
     * (odera 7920 … yoga-fitness 7929), where its form submissions are stored.
     */
    public static function formDataUid(string $slug): ?int
    {
        $rank = array_search($slug, self::slugs(), true);

        return $rank === false ? null : self::FORM_DATA_FIRST_UID + $rank;
    }

    /**
     * slug => form data folder uid, for code that only needs the map.
     *
     * @return array<string, int>
     */
    public static function formDataUids(): array
    {
        $uids = [];
        foreach (self::slugs() as $slug) {
            $uids[$slug] = (int)self::formDataUid($slug);
        }

        return $uids;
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
     * in). Parents come before their children because a child's uid is higher;
     * the form data folders (7920-7929) come last, so AUTO_INCREMENT ends past them.
     *
     * @return list<array{uid: int, pid: int, slug: string, role: string, title: string, pageSlug: string, doktype: int, isSiteRoot: bool, navHide: bool, hidden: bool}>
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
        foreach (self::BLOCKS as $slug => [$theme, $root]) {
            $placeholders[] = self::placeholder((int)self::libraryUid($slug), $root, $slug, self::ROLE_LIBRARY, sprintf('Reserved: %s element library', $theme), self::LIBRARY_SLUG, 254, false, true);
        }
        // Not a placeholder a template adopts: the permanent, visible divider of the page tree.
        $placeholders[] = self::placeholder(self::DIVIDER_UID, 0, '', self::ROLE_DIVIDER, self::DIVIDER_TITLE, '/webcon-templates-divider', 199, false, true);
        foreach (self::BLOCKS as $slug => [$theme, $root]) {
            $placeholders[] = self::placeholder((int)self::formDataUid($slug), $root, $slug, self::ROLE_FORM_DATA, sprintf('Reserved: %s form data', $theme), self::FORM_DATA_SLUG, 254, false, true);
        }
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
     * @return array{uid: int, pid: int, slug: string, role: string, title: string, pageSlug: string, doktype: int, isSiteRoot: bool, navHide: bool, hidden: bool}|null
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
     * @return array{uid: int, pid: int, slug: string, role: string, title: string, pageSlug: string, doktype: int, isSiteRoot: bool, navHide: bool, hidden: bool}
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
            // Placeholders stay hidden until their template adopts them; the divider is shown.
            'hidden' => $role !== self::ROLE_DIVIDER,
        ];
    }
}
