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

    /** @param array<string, mixed> $fall @return array<string, mixed> */
    public function insertFall(int $sprechstundenId, array $fall): array;

    /** @return array<string, mixed>|null */
    public function getFallById(int $id): ?array;

    /** @param array<string, mixed> $changes @return array<string, mixed> */
    public function updateFall(int $id, array $changes): array;

    /** @return list<array<string, mixed>> */
    public function listFaelleForSprechstunde(int $sprechstundenId): array;

    /** @return list<array<string, mixed>> */
    public function listAllFaelle(): array;

    /** @return list<string> distinct member_uid aller Sprechstunden */
    public function listMemberUids(): array;

    /** Löscht alle Sprechstunden samt Einträgen und Fällen eines Mitglieds; @return int Anzahl gelöschter Sprechstunden */
    public function deleteForMember(string $memberUid): int;

    /** Löscht eine Sprechstunde samt Einträgen und Fällen; @return bool true bei Erfolg */
    public function deleteSprechstunde(int $id): bool;
}
