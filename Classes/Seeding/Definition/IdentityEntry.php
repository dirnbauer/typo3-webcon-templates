<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Seeding\Definition;

/**
 * What the identity map remembers about one seeded record: where it is and two
 * hashes. `fixtureHash` is the hash of the fixture input (changes when the
 * site definition changes); `recordHash` is the hash of the record's columns
 * and file references as read back after the seeder wrote them (changes when
 * anyone else edits the record). Empty hashes mark a record that was created
 * by a run that did not finish: it is adopted and completed by the next run.
 */
final readonly class IdentityEntry
{
    /**
     * @param list<string> $columns the columns recordHash covers
     * @param list<string> $fileColumns the file fields recordHash covers
     */
    public function __construct(
        public string $table,
        public int $uid,
        public string $fixtureHash,
        public string $recordHash,
        public array $columns,
        public array $fileColumns,
        public string $placement,
        public ?string $parentKey,
    ) {}

    public function isComplete(): bool
    {
        return $this->fixtureHash !== '' && $this->recordHash !== '';
    }

    /**
     * @return array{t: string, u: int, f: string, r: string, c: list<string>, fc: list<string>, p: string, pk: ?string}
     */
    public function toArray(): array
    {
        return [
            't' => $this->table,
            'u' => $this->uid,
            'f' => $this->fixtureHash,
            'r' => $this->recordHash,
            'c' => $this->columns,
            'fc' => $this->fileColumns,
            'p' => $this->placement,
            'pk' => $this->parentKey,
        ];
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        $table = $data['t'] ?? null;
        $uid = $data['u'] ?? null;
        if (!is_string($table) || $table === '' || !is_int($uid) || $uid <= 0) {
            return null;
        }
        $strings = static fn (mixed $list): array => is_array($list) ? array_values(array_filter($list, is_string(...))) : [];
        $parentKey = $data['pk'] ?? null;

        return new self(
            $table,
            $uid,
            is_string($data['f'] ?? null) ? $data['f'] : '',
            is_string($data['r'] ?? null) ? $data['r'] : '',
            $strings($data['c'] ?? null),
            $strings($data['fc'] ?? null),
            is_string($data['p'] ?? null) ? $data['p'] : '',
            is_string($parentKey) ? $parentKey : null,
        );
    }
}
