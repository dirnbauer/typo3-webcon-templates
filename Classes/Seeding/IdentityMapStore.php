<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Registry;
use Webconsulting\WebconTemplates\Seeding\Definition\IdentityEntry;

/**
 * The identity map in sys_registry, namespace `webcon_templates.seed`:
 *
 *   <slug>     => {v, slug, rootUid, seededAt, records: {<identity key> => IdentityEntry}}
 *   @reserved  => {uids: [7000, 7001, …], reservedAt}
 *
 * One registry row per site keeps the identity keys (which can be longer
 * than sys_registry.entry_key allows) inside the value. Only uids, hashes
 * and column names are stored, nothing a public database snapshot must not
 * show.
 */
final class IdentityMapStore
{
    public const string NAMESPACE = 'webcon_templates.seed';
    public const string RESERVATION_KEY = '@reserved';
    private const int VERSION = 1;

    public function __construct(
        private readonly Registry $registry,
        private readonly ConnectionPool $connectionPool,
    ) {}

    /**
     * @return array<string, IdentityEntry>
     */
    public function load(string $slug): array
    {
        $value = $this->registry->get(self::NAMESPACE, $slug);
        if (!is_array($value) || !is_array($value['records'] ?? null)) {
            return [];
        }
        $entries = [];
        foreach ($value['records'] as $key => $data) {
            $entry = is_array($data) ? IdentityEntry::fromArray($data) : null;
            if ($entry !== null) {
                $entries[(string)$key] = $entry;
            }
        }

        return $entries;
    }

    /**
     * @param array<string, IdentityEntry> $entries
     */
    public function save(string $slug, int $rootUid, array $entries): void
    {
        ksort($entries, SORT_STRING);
        $this->registry->set(self::NAMESPACE, $slug, [
            'v' => self::VERSION,
            'slug' => $slug,
            'rootUid' => $rootUid,
            'seededAt' => time(),
            'records' => array_map(static fn (IdentityEntry $entry): array => $entry->toArray(), $entries),
        ]);
    }

    public function remove(string $slug): void
    {
        $this->registry->remove(self::NAMESPACE, $slug);
    }

    /**
     * @return list<int>
     */
    public function reservedUids(): array
    {
        $value = $this->registry->get(self::NAMESPACE, self::RESERVATION_KEY);
        if (!is_array($value) || !is_array($value['uids'] ?? null)) {
            return [];
        }

        return array_values(array_filter($value['uids'], is_int(...)));
    }

    /**
     * @param list<int> $uids
     */
    public function saveReservation(array $uids): void
    {
        sort($uids);
        $this->registry->set(self::NAMESPACE, self::RESERVATION_KEY, ['uids' => $uids, 'reservedAt' => time()]);
    }

    /**
     * Slugs that have an identity map.
     *
     * @return list<string>
     */
    public function slugs(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_registry');
        $keys = $queryBuilder
            ->select('entry_key')
            ->from('sys_registry')
            ->where($queryBuilder->expr()->eq('entry_namespace', $queryBuilder->createNamedParameter(self::NAMESPACE)))
            ->executeQuery()
            ->fetchFirstColumn();

        return array_values(array_filter(
            array_map(static fn (mixed $key): string => is_scalar($key) ? (string)$key : '', $keys),
            static fn (string $key): bool => $key !== '' && $key !== self::RESERVATION_KEY
        ));
    }

    /**
     * Every page uid any site's identity map owns, with the owner.
     *
     * @return array<int, string> uid => "<slug>:<identity key>"
     */
    public function ownedPageUids(): array
    {
        $owned = [];
        foreach ($this->slugs() as $slug) {
            foreach ($this->load($slug) as $key => $entry) {
                if ($entry->table === 'pages') {
                    $owned[$entry->uid] = $slug . ':' . $key;
                }
            }
        }

        return $owned;
    }
}
