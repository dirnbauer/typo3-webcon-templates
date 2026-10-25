<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Form\Model;

/**
 * The storage folders (page uids) a cleanup run covers, parsed from the
 * scheduler task field or the `--pids` option: whole numbers separated by
 * commas (spaces, semicolons and line breaks are accepted too). Anything else
 * is rejected, never silently dropped: "79a" or "-1" must not shrink the list.
 */
final readonly class StoragePidList
{
    /**
     * @param non-empty-list<positive-int> $pids
     */
    private function __construct(
        public array $pids,
    ) {}

    /**
     * @throws InvalidStoragePidException naming the first token that is not a page uid
     */
    public static function fromString(string $value): self
    {
        $tokens = preg_split('/[\s,;]+/', trim($value), -1, PREG_SPLIT_NO_EMPTY);
        $pids = [];
        foreach ($tokens === false ? [] : $tokens as $token) {
            if (preg_match('/^[1-9][0-9]{0,9}$/', $token) !== 1 || (int)$token > 4294967295) {
                throw new InvalidStoragePidException($token);
            }
            $pids[] = (int)$token;
        }

        return self::fromInts($pids);
    }

    /**
     * @param list<int> $pids
     * @throws InvalidStoragePidException
     */
    public static function fromInts(array $pids): self
    {
        $unique = [];
        foreach ($pids as $pid) {
            if ($pid < 1) {
                throw new InvalidStoragePidException((string)$pid);
            }
            $unique[$pid] = $pid;
        }
        if ($unique === []) {
            throw new InvalidStoragePidException('');
        }

        return new self(array_values($unique));
    }

    /** "7920,7921" (the stored form). */
    public function toString(): string
    {
        return implode(',', $this->pids);
    }

    /** "7920–7929" for consecutive uids, else "7920, 7924". */
    public function describe(): string
    {
        $sorted = $this->pids;
        sort($sorted);
        $parts = [];
        $start = $previous = array_shift($sorted);
        foreach ([...$sorted, null] as $pid) {
            if ($pid !== null && $pid === $previous + 1) {
                $previous = $pid;
                continue;
            }
            $parts[] = match (true) {
                $start === $previous => (string)$start,
                $previous === $start + 1 => $start . ', ' . $previous,
                default => $start . '–' . $previous,
            };
            if ($pid !== null) {
                $start = $previous = $pid;
            }
        }

        return implode(', ', $parts);
    }
}
