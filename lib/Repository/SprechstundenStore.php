<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Repository;

interface SprechstundenStore
{
    /** @param array<string, mixed> $row @return array<string, mixed> */
    public function insert(array $row): array;

    public function existsForMemberDate(string $memberUid, string $date): bool;

    /** @return list<array<string, mixed>> */
    public function listForMember(string $memberUid): array;

    /** @return list<array<string, mixed>> */
    public function listAll(): array;

    /** @return array<string, mixed>|null */
    public function getById(int $id): ?array;

    /** @param array<string, mixed> $entry @return array<string, mixed> */
    public function insertEntry(int $sprechstundenId, array $entry): array;

    /** @return list<array<string, mixed>> */
    public function listEntriesForSprechstunde(int $sprechstundenId): array;
}
