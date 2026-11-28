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

    public function listAll(): array
    {
        $qb = $this->db->getQueryBuilder();
        $rows = $qb->select('id', 'member_uid', 'sprechstunde_date', 'created_at')
            ->from(self::TABLE)
            ->orderBy('sprechstunde_date', 'DESC')
            ->addOrderBy('id', 'DESC')
            ->executeQuery()
            ->fetchAllAssociative();
        return array_map(fn(array $row): array => $this->normalize($row), $rows);
    }

    public function getById(int $id): ?array
    {
        $qb = $this->db->getQueryBuilder();
        $row = $qb->select('id', 'member_uid', 'sprechstunde_date', 'created_at')
            ->from(self::TABLE)
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();
        return $row === false ? null : $this->normalize($row);
    }

    private const TABLE_ENTRIES = 'brsprech_eintraege';

    public function insertEntry(int $sprechstundenId, array $entry): array
    {
        $entry['sprechstunden_id'] = $sprechstundenId;
        $qb = $this->db->getQueryBuilder();
        $values = [];
        foreach ($entry as $key => $value)
        {
            $values[$key] = $qb->createNamedParameter($this->dbValue($key, $value), $this->dbType($key));
        }
        $qb->insert(self::TABLE_ENTRIES)->values($values)->executeStatement();
        $id = (int)$this->db->lastInsertId(self::TABLE_ENTRIES);
        foreach ($this->listEntriesForSprechstunde($sprechstundenId) as $candidate)
        {
            if ((int)$candidate['id'] === $id)
            {
                return $candidate;
            }
        }
        throw new \RuntimeException('Der Eintrag konnte nach dem Speichern nicht gelesen werden.');
    }

    public function listEntriesForSprechstunde(int $sprechstundenId): array
    {
        $qb = $this->db->getQueryBuilder();
        $rows = $qb->select('id', 'sprechstunden_id', 'bereich', 'absender', 'kurzinhalt', 'aktion', 'digital', 'wichtig', 'created_at')
            ->from(self::TABLE_ENTRIES)
            ->where($qb->expr()->eq('sprechstunden_id', $qb->createNamedParameter($sprechstundenId, IQueryBuilder::PARAM_INT)))
            ->orderBy('id', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();
        return array_map(fn(array $row): array => $this->normalizeEntry($row), $rows);
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function normalizeEntry(array $row): array
    {
        $row['id'] = (int)$row['id'];
        $row['sprechstunden_id'] = (int)$row['sprechstunden_id'];
        $row['digital'] = (bool)$row['digital'];
        $row['wichtig'] = (bool)$row['wichtig'];
        if ($row['created_at'] instanceof DateTimeInterface)
        {
            $row['created_at'] = $row['created_at']->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM);
        }
        return $row;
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
            'id', 'sprechstunden_id' => IQueryBuilder::PARAM_INT,
            'digital', 'wichtig' => IQueryBuilder::PARAM_BOOL,
            'created_at' => IQueryBuilder::PARAM_DATETIME_IMMUTABLE,
            default => null,
        };
    }
}
