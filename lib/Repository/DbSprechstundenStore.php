<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Repository;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

final class DbSprechstundenStore implements SprechstundenStore
{
    private const TABLE = 'brsprech_sp';

    public function __construct(private IDBConnection $db)
    {
    }

    public function insert(array $row): array
    {
        $qb = $this->db->getQueryBuilder();
        $values = [];
        foreach ($row as $key => $value)
        {
            $values[$key] = $qb->createNamedParameter($this->dbValue($key, $value), $this->dbType($key));
        }
        $qb->insert(self::TABLE)->values($values)->executeStatement();
        $id = (int)$this->db->lastInsertId(self::TABLE);
        $stored = $this->listForMember((string)$row['member_uid']);
        foreach ($stored as $candidate)
        {
            if ((int)$candidate['id'] === $id)
            {
                return $candidate;
            }
        }
        throw new \RuntimeException('Die Sprechstunde konnte nach dem Speichern nicht gelesen werden.');
    }

    public function existsForMemberDate(string $memberUid, string $date): bool
    {
        $qb = $this->db->getQueryBuilder();
        $count = $qb->select($qb->func()->count('*', 'n'))
            ->from(self::TABLE)
            ->where($qb->expr()->eq('member_uid', $qb->createNamedParameter($memberUid, IQueryBuilder::PARAM_STR)))
            ->andWhere($qb->expr()->eq('sprechstunde_date', $qb->createNamedParameter($date, IQueryBuilder::PARAM_STR)))
            ->executeQuery()
            ->fetchOne();
        return (int)$count > 0;
    }

    public function listForMember(string $memberUid): array
    {
        $qb = $this->db->getQueryBuilder();
        $rows = $qb->select('id', 'member_uid', 'sprechstunde_date', 'created_at')
            ->from(self::TABLE)
            ->where($qb->expr()->eq('member_uid', $qb->createNamedParameter($memberUid, IQueryBuilder::PARAM_STR)))
            ->orderBy('sprechstunde_date', 'DESC')
            ->addOrderBy('id', 'DESC')
            ->executeQuery()
            ->fetchAllAssociative();
        return array_map(fn(array $row): array => $this->normalize($row), $rows);
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function normalize(array $row): array
    {
        $row['id'] = (int)$row['id'];
        if ($row['created_at'] instanceof DateTimeInterface)
        {
            $row['created_at'] = $row['created_at']->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM);
        }
        return $row;
    }

    private function dbValue(string $key, mixed $value): mixed
    {
        if ($key === 'created_at' && $value instanceof DateTimeInterface)
        {
            return $value->setTimezone(new DateTimeZone('UTC'));
        }
        return $value;
    }

    private function dbType(string $key): int|string|null
    {
        return match ($key)
        {
            'id' => IQueryBuilder::PARAM_INT,
            'created_at' => IQueryBuilder::PARAM_DATETIME_IMMUTABLE,
            default => null,
        };
    }
}
