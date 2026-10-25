<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding;

use Webconsulting\WebconTemplates\Seeding\Exception\SeedingException;
use Webconsulting\WebconTemplates\Seeding\Run\SeedReport;

/**
 * Guards and fills the reserved uid ranges 7000-7099 and 7900-7929
 * (Architecture.md section 7, "Reserved uids" and "Element library").
 *
 * Guard: every page row in the ranges (deleted, hidden and workspace rows
 * included) must belong to the reservation or to a site's identity map;
 * anything else is a foreign record and stops the run before it writes.
 *
 * Reservation: the first run creates all placeholders (root, 404, data of the
 * ten blocks plus the 7099 sentinel, the ten element library folders, the
 * 7910 divider and the ten form data folders) in one DataHandler pass with
 * suggestedInsertUids, the highest uid first (its parent permitting) and then
 * ascending, so AUTO_INCREMENT is past 7929 before any lower uid is written. A pass that
 * only adds the uids missing from an older reservation (the folders and the
 * divider, 2026-10-25) works the same way. Placeholders are hidden; the divider
 * is a visible spacer sorted directly before the first template root. Folders
 * go last below their root. Later runs re-create a placeholder that vanished and
 * restore one that was soft-deleted, as long as no template has adopted it yet.
 */
final class ReservationService
{
    public function __construct(
        private readonly DatabaseRecordState $state,
        private readonly IdentityMapStore $store,
        private readonly DataHandlerExecutor $executor,
    ) {}

    /**
     * @return list<string> descriptions of the page rows in the range nobody owns
     */
    public function foreignPages(): array
    {
        $owned = $this->store->ownedPageUids();
        $reserved = array_flip($this->store->reservedUids());
        $foreign = [];
        foreach (ReservedBlocks::guardedRanges() as [$from, $to]) {
            foreach ($this->state->pagesInRange($from, $to) as $row) {
                if (isset($owned[$row['uid']]) || isset($reserved[$row['uid']]) || $this->isPlaceholderRow($row)) {
                    continue;
                }
                $flags = array_filter([
                    $row['deleted'] !== 0 ? 'deleted' : '',
                    $row['t3ver_wsid'] !== 0 ? 'workspace ' . $row['t3ver_wsid'] : '',
                ]);
                $foreign[] = sprintf('pages:%d "%s" (pid %d%s)', $row['uid'], $row['title'], $row['pid'], $flags === [] ? '' : ', ' . implode(', ', $flags));
            }
        }

        return $foreign;
    }

    /**
     * A row that is exactly its placeholder (uid, pid, title) although the reservation list does not
     * name it yet: written by a reservation pass that stopped before it saved the list. The next
     * pass completes the list instead of the guard calling it foreign.
     *
     * @param array{uid: int, pid: int, title: string, deleted: int, t3ver_wsid: int} $row
     */
    private function isPlaceholderRow(array $row): bool
    {
        $placeholder = ReservedBlocks::placeholderFor($row['uid']);

        return $placeholder !== null && $row['t3ver_wsid'] === 0 && $placeholder['pid'] === $row['pid'] && $placeholder['title'] === $row['title'];
    }

    public function isReserved(int $uid): bool
    {
        return in_array($uid, $this->store->reservedUids(), true);
    }

    /**
     * Makes sure every placeholder exists (or has been adopted by its template).
     */
    public function ensure(SeedReport $report, bool $dryRun): void
    {
        $owned = $this->store->ownedPageUids();
        $toCreate = [];
        $toRestore = [];
        foreach (ReservedBlocks::placeholders() as $placeholder) {
            $uid = $placeholder['uid'];
            $row = $this->state->row('pages', $uid);
            if (isset($owned[$uid])) {
                // Adopted by a template (or held by the scratch site); that site's run looks after it.
                if ($row === null || !$this->state->isLive('pages', $row)) {
                    $report->warn(sprintf('Reserved pages:%d belongs to %s but is %s; its seed run re-creates it with --force.', $uid, $owned[$uid], $row === null ? 'missing' : 'deleted'));
                }
                if (!$this->isReserved($uid) && in_array($uid, [ReservedBlocks::SENTINEL_UID, ReservedBlocks::DIVIDER_UID], true)) {
                    throw new SeedingException(sprintf('pages:%d (the reservation sentinel or the page tree divider) is held by %s. Remove that site first (--scratch --remove --purge).', $uid, $owned[$uid]), 1792000601);
                }
                continue;
            }
            if ($row === null) {
                $toCreate[] = $placeholder;
            } elseif ($this->state->isDeleted('pages', $row)) {
                $toRestore[] = $uid;
            }
        }

        $complete = $this->store->reservedUids() === ReservedBlocks::placeholderUids();
        if ($toCreate === [] && $toRestore === [] && $complete) {
            return;
        }
        if ($dryRun) {
            $this->countChanges($report, count($toCreate), count($toRestore));
            $report->log(sprintf('reserve: would create %d placeholder page(s) %s and restore %d', count($toCreate), $this->uidRanges(array_column($toCreate, 'uid')), count($toRestore)));
            return;
        }

        $dataMap = [];
        $suggested = [];
        $placeholderIds = [];
        $lastAtRoot = $this->state->lastRootLevelPageUid();
        // The divider sits directly before the first template root: after the page that precedes
        // that root now, or, when the root is created in this pass, after the page that was last
        // at the root level before the pass (the root is the first page this pass appends there).
        $firstRoot = ReservedBlocks::FIRST_UID;
        $beforeFirstRoot = in_array($firstRoot, array_column($toCreate, 'uid'), true) ? $lastAtRoot : $this->state->pageBefore($firstRoot);
        $lastChildOf = [];
        // The highest uid goes first when its parent already exists: inserting it moves
        // AUTO_INCREMENT past the whole reservation at once, so a page another process creates
        // meanwhile can never take one of the lower uids of this pass (2026-10-25: a concurrent
        // seeder took 7901 between the inserts of 7900 and 7901). The rest follow ascending, so
        // a parent created in this pass still comes before its children.
        $highest = end($toCreate);
        if ($highest !== false && ($highest['pid'] === 0 || $this->state->row('pages', $highest['pid']) !== null)) {
            $toCreate = [$highest, ...array_slice($toCreate, 0, -1)];
        }
        foreach ($toCreate as $placeholder) {
            $uid = $placeholder['uid'];
            // No underscore in NEW ids (see SeedRun::newId()).
            $newId = 'NEWwebconReserve' . $uid;
            if ($placeholder['role'] === ReservedBlocks::ROLE_DIVIDER) {
                $pid = $beforeFirstRoot === null ? 0 : '-' . $beforeFirstRoot;
            } elseif ($placeholder['pid'] === 0) {
                // Append to the end of the page tree, in uid order.
                $pid = $lastAtRoot === null ? 0 : '-' . $lastAtRoot;
                $lastAtRoot = $newId;
            } else {
                // Last below its parent: after a sibling created in this pass, else after the
                // parent's current last child (a library folder joins a seeded site at the end).
                $parentUid = $placeholder['pid'];
                $parent = $placeholderIds[$parentUid] ?? $parentUid;
                $lastChild = $lastChildOf[$parentUid] ?? (isset($placeholderIds[$parentUid]) ? null : $this->state->lastChildPageUid($parentUid));
                $pid = $lastChild !== null ? '-' . $lastChild : $parent;
                $lastChildOf[$parentUid] = $newId;
            }
            $placeholderIds[$uid] = $newId;
            $dataMap['pages'][$newId] = [
                'uid' => $uid,
                'pid' => $pid,
                'title' => $placeholder['title'],
                'slug' => $placeholder['pageSlug'],
                'doktype' => $placeholder['doktype'],
                'hidden' => $placeholder['hidden'] ? 1 : 0,
                'nav_hide' => $placeholder['navHide'] ? 1 : 0,
                'is_siteroot' => $placeholder['isSiteRoot'] ? 1 : 0,
            ];
            $suggested[] = 'pages:' . $uid;
        }
        $commandMap = [];
        foreach ($toRestore as $uid) {
            $commandMap['pages'][$uid]['undelete'] = 1;
        }

        $result = $this->executor->process($dataMap, $commandMap, $suggested);
        foreach ($result->errors as $error) {
            $report->error('reserve: ' . $error);
        }
        foreach ($placeholderIds as $uid => $newId) {
            $created = $result->uidOf($newId);
            if ($created !== $uid) {
                throw new SeedingException(sprintf('Reserving pages:%d failed (DataHandler gave uid %s). Is the CLI user an admin?', $uid, $created === null ? 'none' : (string)$created), 1792000602);
            }
        }
        $this->store->saveReservation(ReservedBlocks::placeholderUids());
        $this->countChanges($report, count($toCreate), count($toRestore));
        $report->log(sprintf('reserve: created %d placeholder page(s) %s, restored %d', count($toCreate), $this->uidRanges(array_keys($placeholderIds)), count($toRestore)));

        $autoIncrement = $this->state->pagesAutoIncrement();
        if ($autoIncrement !== null && $autoIncrement <= ReservedBlocks::FOLDERS_LAST_UID) {
            $report->warn(sprintf('pages AUTO_INCREMENT is %d, inside a reserved range; ordinary pages may land in a block or on a library uid.', $autoIncrement));
        }
    }

    private function countChanges(SeedReport $report, int $created, int $restored): void
    {
        if ($created > 0) {
            $report->count(SeedReport::RESERVED, 'pages', $created);
        }
        if ($restored > 0) {
            $report->count(SeedReport::RESTORED, 'pages', $restored);
        }
    }

    /**
     * @param list<int> $uids
     */
    private function uidRanges(array $uids): string
    {
        if ($uids === []) {
            return '(none)';
        }
        sort($uids);

        return sprintf('%d…%d', $uids[0], $uids[count($uids) - 1]);
    }
}
