<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding;

use Webconsulting\WebconTemplates\Seeding\Exception\SeedingException;
use Webconsulting\WebconTemplates\Seeding\Run\SeedReport;

/**
 * Guards and fills the reserved uid range 7000-7099 (Architecture.md
 * section 7, "Reserved uids").
 *
 * Guard: every page row in the range (deleted, hidden and workspace rows
 * included) must belong to the reservation or to a site's identity map;
 * anything else is a foreign record and stops the run before it writes.
 *
 * Reservation: the first run creates all placeholders (root, 404, data of the
 * ten blocks plus the 7099 sentinel) as hidden pages in one DataHandler pass
 * with suggestedInsertUids, ascending, so AUTO_INCREMENT ends past 7099.
 * Later runs re-create a placeholder that vanished and restore one that was
 * soft-deleted, as long as no template has adopted it yet.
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
        foreach ($this->state->pagesInRange(ReservedBlocks::FIRST_UID, ReservedBlocks::LAST_UID) as $row) {
            if (isset($owned[$row['uid']]) || isset($reserved[$row['uid']])) {
                continue;
            }
            $flags = array_filter([
                $row['deleted'] !== 0 ? 'deleted' : '',
                $row['t3ver_wsid'] !== 0 ? 'workspace ' . $row['t3ver_wsid'] : '',
            ]);
            $foreign[] = sprintf('pages:%d "%s" (pid %d%s)', $row['uid'], $row['title'], $row['pid'], $flags === [] ? '' : ', ' . implode(', ', $flags));
        }

        return $foreign;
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
                if (!$this->isReserved($uid) && $uid === ReservedBlocks::SENTINEL_UID) {
                    throw new SeedingException(sprintf('pages:%d (the reservation sentinel) is held by %s. Remove that site first (--scratch --remove --purge).', $uid, $owned[$uid]), 1792000601);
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
        $lastChildOf = [];
        foreach ($toCreate as $placeholder) {
            $uid = $placeholder['uid'];
            // No underscore in NEW ids (see SeedRun::newId()).
            $newId = 'NEWwebconReserve' . $uid;
            if ($placeholder['pid'] === 0) {
                // Append to the end of the page tree, in uid order.
                $pid = $lastAtRoot === null ? 0 : '-' . $lastAtRoot;
                $lastAtRoot = $newId;
            } else {
                $parent = $placeholderIds[$placeholder['pid']] ?? $placeholder['pid'];
                $pid = isset($lastChildOf[$placeholder['pid']]) ? '-' . $lastChildOf[$placeholder['pid']] : $parent;
                $lastChildOf[$placeholder['pid']] = $newId;
            }
            $placeholderIds[$uid] = $newId;
            $dataMap['pages'][$newId] = [
                'uid' => $uid,
                'pid' => $pid,
                'title' => $placeholder['title'],
                'slug' => $placeholder['pageSlug'],
                'doktype' => $placeholder['doktype'],
                'hidden' => 1,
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
        if ($autoIncrement !== null && $autoIncrement <= ReservedBlocks::LAST_UID) {
            $report->warn(sprintf('pages AUTO_INCREMENT is %d, inside the reserved range; ordinary pages may land in a block.', $autoIncrement));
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
