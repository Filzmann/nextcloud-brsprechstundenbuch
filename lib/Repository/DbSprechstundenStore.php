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

    private const TABLE_FAELLE = 'brsprech_faelle';

    private const FALL_COLUMNS = ['id', 'sprechstunden_id', 'eintrag_id', 'status', 'kontakt_name', 'kontakt_tel', 'kontakt_email', 'betriebszugehoerigkeit', 'einsaetze', 'buero', 'einsatzbegleitung', 'thema', 'notiz', 'information', 'bisherige_massnahmen', 'bookmarks', 'massnahmen', 'weiterleiten_an', 'uebergeben_an', 'created_at', 'updated_at'];

    public function insertFall(int $sprechstundenId, array $fall): array
    {
        $fall['sprechstunden_id'] = $sprechstundenId;
        $qb = $this->db->getQueryBuilder();
        $values = [];
        foreach ($fall as $key => $value)
        {
            $values[$key] = $qb->createNamedParameter($this->dbValue($key, $value), $this->dbType($key));
        }
        $qb->insert(self::TABLE_FAELLE)->values($values)->executeStatement();
        $id = (int)$this->db->lastInsertId(self::TABLE_FAELLE);
        $stored = $this->getFallById($id);
        return $stored ?? throw new \RuntimeException('Der Einzelfall konnte nach dem Speichern nicht gelesen werden.');
    }

    public function getFallById(int $id): ?array
    {
        $qb = $this->db->getQueryBuilder();
        $row = $qb->select(...self::FALL_COLUMNS)
            ->from(self::TABLE_FAELLE)
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();
        return $row === false ? null : $this->normalizeFall($row);
    }

    public function updateFall(int $id, array $changes): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->update(self::TABLE_FAELLE);
        foreach ($changes as $key => $value)
        {
            $qb->set($key, $qb->createNamedParameter($this->dbValue($key, $value), $this->dbType($key)));
        }
        $qb->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
            ->executeStatement();
        return $this->getFallById($id) ?? throw new \DomainException('Einzelfall nicht gefunden.');
    }

    public function listFaelleForSprechstunde(int $sprechstundenId): array
    {
        $qb = $this->db->getQueryBuilder();
        $rows = $qb->select(...self::FALL_COLUMNS)
            ->from(self::TABLE_FAELLE)
            ->where($qb->expr()->eq('sprechstunden_id', $qb->createNamedParameter($sprechstundenId, IQueryBuilder::PARAM_INT)))
            ->orderBy('id', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();
        return array_map(fn(array $row): array => $this->normalizeFall($row), $rows);
    }

    public function listAllFaelle(): array
    {
        $qb = $this->db->getQueryBuilder();
        $rows = $qb->select(...[...array_map(static fn (string $column): string => 'f.' . $column, self::FALL_COLUMNS), 's.sprechstunde_date'])
            ->from(self::TABLE_FAELLE, 'f')
            ->innerJoin('f', self::TABLE, 's', $qb->expr()->eq('f.sprechstunden_id', 's.id'))
            ->orderBy('s.sprechstunde_date', 'DESC')
            ->addOrderBy('f.id', 'DESC')
            ->executeQuery()
            ->fetchAllAssociative();
        return array_map(fn(array $row): array => $this->normalizeFall($row), $rows);
    }

    /** @return list<string> */
    public function listMemberUids(): array
    {
        $qb = $this->db->getQueryBuilder();
        $rows = $qb->select('member_uid')
            ->from(self::TABLE)
            ->groupBy('member_uid')
            ->executeQuery()
            ->fetchAllAssociative();
        return array_values(array_map(static fn (array $row): string => (string)$row['member_uid'], $rows));
    }

    public function deleteForMember(string $memberUid): int
    {
        $qb = $this->db->getQueryBuilder();
        $ids = $qb->select('id')
            ->from(self::TABLE)
            ->where($qb->expr()->eq('member_uid', $qb->createNamedParameter($memberUid)))
            ->executeQuery()
            ->fetchAllAssociative();
        $idList = array_map(static fn (array $row): int => (int)$row['id'], $ids);
        if ($idList === [])
        {
            return 0;
        }
        foreach ([self::TABLE_FAELLE, self::TABLE_ENTRIES] as $table)
        {
            $del = $this->db->getQueryBuilder();
            $del->delete($table)
                ->where($del->expr()->in('sprechstunden_id', $del->createNamedParameter($idList, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT_ARRAY)))
                ->executeStatement();
        }
        $del = $this->db->getQueryBuilder();
        $del->delete(self::TABLE)
            ->where($del->expr()->eq('member_uid', $del->createNamedParameter($memberUid)))
            ->executeStatement();
        return count($idList);
    }

    public function deleteSprechstunde(int $id): bool
    {
        $this->db->beginTransaction();
        try
        {
            foreach ([self::TABLE_FAELLE, self::TABLE_ENTRIES] as $table)
            {
                $del = $this->db->getQueryBuilder();
                $del->delete($table)
                    ->where($del->expr()->eq('sprechstunden_id', $del->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
                    ->executeStatement();
            }
            $del = $this->db->getQueryBuilder();
            $affected = $del->delete(self::TABLE)
                ->where($del->expr()->eq('id', $del->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
                ->executeStatement();
            $this->db->commit();
            return $affected > 0;
        }
        catch (\Throwable $e)
        {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function normalizeFall(array $row): array
    {
        foreach (['id', 'sprechstunden_id', 'eintrag_id'] as $key)
        {
            if (isset($row[$key]) && $row[$key] !== null)
            {
                $row[$key] = (int)$row[$key];
            }
        }
        foreach (['created_at', 'updated_at'] as $key)
        {
            if (isset($row[$key]) && $row[$key] instanceof DateTimeInterface)
            {
                $row[$key] = $row[$key]->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM);
            }
        }
        return $row;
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
            'id', 'sprechstunden_id', 'eintrag_id' => IQueryBuilder::PARAM_INT,
            'digital', 'wichtig' => IQueryBuilder::PARAM_BOOL,
            'created_at', 'updated_at' => IQueryBuilder::PARAM_DATETIME_IMMUTABLE,
            default => null,
        };
    }
}
