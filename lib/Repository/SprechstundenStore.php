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
}
