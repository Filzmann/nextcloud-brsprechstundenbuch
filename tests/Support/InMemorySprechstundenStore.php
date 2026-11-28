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

    /** @var array<int, array<string, mixed>> */
    public array $faelle = [];
    private int $nextFallId = 1;

    public function insertFall(int $sprechstundenId, array $fall): array {
        $fall['id'] = $this->nextFallId++;
        $fall['sprechstunden_id'] = $sprechstundenId;
        $this->faelle[$fall['id']] = $fall;
        return $fall;
    }

    public function getFallById(int $id): ?array {
        return $this->faelle[$id] ?? null;
    }

    public function updateFall(int $id, array $changes): array {
        if (!isset($this->faelle[$id])) throw new \DomainException('Fall nicht gefunden.');
        $this->faelle[$id] = array_merge($this->faelle[$id], $changes);
        return $this->faelle[$id];
    }

    public function listFaelleForSprechstunde(int $sprechstundenId): array {
        return array_values(array_filter($this->faelle, static fn(array $f): bool => (int)$f['sprechstunden_id'] === $sprechstundenId));
    }

    public function listAllFaelle(): array {
        return array_values($this->faelle);
    }

    /** @return list<string> */
    public function listMemberUids(): array
    {
        $uids = [];
        foreach ($this->rows as $row) { $uids[(string)$row['member_uid']] = true; }
        return array_keys($uids);
    }

    public function deleteForMember(string $memberUid): int
    {
        $spIds = [];
        foreach ($this->rows as $i => $row)
        {
            if ((string)$row['member_uid'] === $memberUid)
            {
                $spIds[] = (int)$row['id'];
                unset($this->rows[$i]);
            }
        }
        foreach ($this->entries as $spId => $list)
        {
            if (in_array((int)$spId, $spIds, true)) unset($this->entries[$spId]);
        }
        foreach ($this->faelle as $i => $fall)
        {
            if (in_array((int)$fall['sprechstunden_id'], $spIds, true)) unset($this->faelle[$i]);
        }
        return count($spIds);
    }

    public function deleteSprechstunde(int $id): bool
    {
        if (!isset($this->rows[$id])) return false;
        unset($this->rows[$id]);
        unset($this->entries[$id]);
        foreach ($this->faelle as $i => $fall)
        {
            if ((int)$fall['sprechstunden_id'] === $id) unset($this->faelle[$i]);
        }
        return true;
    }
}
