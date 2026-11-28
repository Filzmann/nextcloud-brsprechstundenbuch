<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Tests\Support;

use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;

/** Test-Double: In-Memory-SprechstundenStore für Service-Tests. */
final class InMemorySprechstundenStore implements SprechstundenStore {
    /** @var array<int, array<string, mixed>> */
    public array $rows = [];
    private int $nextId = 1;

    public function insert(array $row): array {
        $row['id'] = $this->nextId++;
        $this->rows[$row['id']] = $row;
        return $row;
    }

    public function existsForMemberDate(string $memberUid, string $date): bool {
        foreach ($this->rows as $row) {
            if ($row['member_uid'] === $memberUid && $row['sprechstunde_date'] === $date) {
                return true;
            }
        }
        return false;
    }

    public function listForMember(string $memberUid): array {
        return array_values(array_filter(
            $this->rows,
            static fn(array $row): bool => $row['member_uid'] === $memberUid,
        ));
    }

    public function listAll(): array {
        return array_values($this->rows);
    }

    public function getById(int $id): ?array {
        return isset($this->rows[$id]) ? $this->rows[$id] : null;
    }

    /** @var array<int, list<array<string, mixed>>> */
    public array $entries = [];
    private int $nextEntryId = 1;

    public function insertEntry(int $sprechstundenId, array $entry): array {
        $entry['id'] = $this->nextEntryId++;
        $entry['sprechstunden_id'] = $sprechstundenId;
        $this->entries[$sprechstundenId][] = $entry;
        return $entry;
    }

    public function listEntriesForSprechstunde(int $sprechstundenId): array {
        return array_values($this->entries[$sprechstundenId] ?? []);
    }
}
