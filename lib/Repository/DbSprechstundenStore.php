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
    /**
     * In der DB liegen Datetime-Spalten als naive UTC-Walltime (Y-m-d H:i:s, ohne Zeitzone).
     * Beim Lesen als UTC interpretieren und als UTC-ISO ausgeben, damit Clients (Browser in
     * lokaler Zeitzone, PHP-default Europe/Berlin) die Zeit nicht um den UTC-Offset verschieben.
     */
    public static function storedDateTimeToUtcIso(mixed $value): ?string
    {
        if ($value === null || $value === '')
        {
            return null;
        }
        if ($value instanceof DateTimeInterface)
        {
            return $value->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM);
        }
        if (!is_string($value))
        {
            return null;
        }
        $v = trim($value);
        // Naive Werte (kein Z/Offset) explizit als UTC parsen
        if (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?(\.\d+)?$/', $v) === 1)
        {
            $v = str_replace(' ', 'T', $v) . 'Z';
        }
        try
        {
            $parsed = new DateTimeImmutable($v);
        }
        catch (\Exception)
        {
            return null;
        }
        return $parsed->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM);
    }

    private const TABLE = 'brsprech_sp';

    private const SP_COLUMNS = ['id', 'member_uid', 'sprechstunde_date', 'anlass', 'start_time', 'end_time', 'vorbereitung', 'nachbereitung', 'status', 'abgeschlossen_am', 'created_at'];

    public function __construct(private IDBConnection $db)
    {
    }

    public function withSprechstundeLock(int $id, callable $operation, ?callable $onFailure = null): mixed
    {
        $this->db->beginTransaction();
        try
        {
            $qb = $this->db->getQueryBuilder();
            $qb->update(self::TABLE)
                ->set('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT))
                ->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
                ->executeStatement();
            $result = $operation();
            $this->db->commit();
            return $result;
        }
        catch (\Throwable $error)
        {
            try
            {
                if ($onFailure !== null)
                {
                    $onFailure();
                }
            }
            finally
            {
                $this->db->rollBack();
            }
            throw $error;
        }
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
        $rows = $qb->select(...self::SP_COLUMNS)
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
        $rows = $qb->select(...self::SP_COLUMNS)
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
        $row = $qb->select(...self::SP_COLUMNS)
            ->from(self::TABLE)
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();
        return $row === false ? null : $this->normalize($row);
    }

    private const TABLE_EDITOREN = 'brsprech_sp_editoren';

    /** @return list<string> */
    public function listEditorsForSprechstunde(int $sprechstundenId): array
    {
        $qb = $this->db->getQueryBuilder();
        $rows = $qb->select('member_uid')
            ->from(self::TABLE_EDITOREN)
            ->where($qb->expr()->eq('sprechstunden_id', $qb->createNamedParameter($sprechstundenId, IQueryBuilder::PARAM_INT)))
            ->orderBy('id', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();
        return array_values(array_map(static fn (array $row): string => (string)$row['member_uid'], $rows));
    }

    public function isEditor(int $sprechstundenId, string $memberUid): bool
    {
        $qb = $this->db->getQueryBuilder();
        $count = $qb->select($qb->func()->count('*', 'n'))
            ->from(self::TABLE_EDITOREN)
            ->where($qb->expr()->eq('sprechstunden_id', $qb->createNamedParameter($sprechstundenId, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->eq('member_uid', $qb->createNamedParameter($memberUid, IQueryBuilder::PARAM_STR)))
            ->executeQuery()
            ->fetchOne();
        return (int)$count > 0;
    }

    public function addEditor(int $sprechstundenId, string $memberUid, string $invitedBy, DateTimeImmutable $invitedAt): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->insert(self::TABLE_EDITOREN)->values([
            'sprechstunden_id' => $qb->createNamedParameter($sprechstundenId, IQueryBuilder::PARAM_INT),
            'member_uid' => $qb->createNamedParameter($memberUid, IQueryBuilder::PARAM_STR),
            'invited_by' => $qb->createNamedParameter($invitedBy, IQueryBuilder::PARAM_STR),
            'invited_at' => $qb->createNamedParameter($invitedAt->setTimezone(new DateTimeZone('UTC')), IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
        ])->executeStatement();
        $id = (int)$this->db->lastInsertId(self::TABLE_EDITOREN);
        $qb = $this->db->getQueryBuilder();
        $row = $qb->select('id', 'sprechstunden_id', 'member_uid', 'invited_by', 'invited_at')
            ->from(self::TABLE_EDITOREN)
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();
        if ($row === false)
        {
            throw new \RuntimeException('Der Bearbeiter konnte nach dem Speichern nicht gelesen werden.');
        }
        $row['id'] = (int)$row['id'];
        $row['sprechstunden_id'] = (int)$row['sprechstunden_id'];
        if ($row['invited_at'] instanceof DateTimeInterface)
        {
            $row['invited_at'] = $row['invited_at']->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM);
        }
        return $row;
    }

    public function removeEditor(int $sprechstundenId, string $memberUid): bool
    {
        $qb = $this->db->getQueryBuilder();
        $affected = $qb->delete(self::TABLE_EDITOREN)
            ->where($qb->expr()->eq('sprechstunden_id', $qb->createNamedParameter($sprechstundenId, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->eq('member_uid', $qb->createNamedParameter($memberUid, IQueryBuilder::PARAM_STR)))
            ->executeStatement();
        return $affected > 0;
    }

    private const TABLE_ENTRIES = 'brsprech_eintraege';

    private const ENTRY_COLUMNS = ['id', 'sprechstunden_id', 'bereich', 'art', 'absender', 'beteiligte', 'tags', 'kurzinhalt', 'aktion', 'digital', 'wichtig', 'mog', 'termin_start', 'termin_ende', 'termin_titel', 'kalender_event_uid', 'ergaenzungen', 'created_at'];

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

    public function getEntryById(int $eintragId): ?array
    {
        $qb = $this->db->getQueryBuilder();
        $row = $qb->select(...self::ENTRY_COLUMNS)
            ->from(self::TABLE_ENTRIES)
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($eintragId, IQueryBuilder::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();
        return $row === false ? null : $this->normalizeEntry($row);
    }

    public function updateEntry(int $eintragId, array $changes): ?array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->update(self::TABLE_ENTRIES);
        foreach ($changes as $key => $value)
        {
            $qb->set($key, $qb->createNamedParameter($this->dbValue($key, $value), $this->dbType($key)));
        }
        $qb->where($qb->expr()->eq('id', $qb->createNamedParameter($eintragId, IQueryBuilder::PARAM_INT)))
            ->executeStatement();
        return $this->getEntryById($eintragId);
    }

    /** @return list<string> */
    public function listAllTags(): array
    {
        return $this->distinctJsonValues(self::TABLE_ENTRIES, 'tags');
    }

    /** @return list<string> */
    public function listAllFallTags(): array
    {
        return $this->distinctJsonValues(self::TABLE_FAELLE, 'tags');
    }

    public function removeTagGlobal(string $tag): int
    {
        $changed = 0;
        foreach ($this->listAll() as $sprechstunde)
        {
            $sprechstundenId = (int)$sprechstunde['id'];
            $changed += (int)$this->withSprechstundeLock($sprechstundenId, function () use ($sprechstundenId, $tag): int {
                $n = 0;
                foreach ($this->listEntriesForSprechstunde($sprechstundenId) as $entry)
                {
                    $tags = is_array($entry['tags'] ?? null) ? $entry['tags'] : [];
                    if (in_array($tag, $tags, true))
                    {
                        $this->updateEntry((int)$entry['id'], ['tags' => $this->ohneTag($tags, $tag)]);
                        $n++;
                    }
                }
                foreach ($this->listFaelleForSprechstunde($sprechstundenId) as $fall)
                {
                    $tags = is_array($fall['tags'] ?? null) ? $fall['tags'] : [];
                    if (in_array($tag, $tags, true))
                    {
                        $this->updateFall((int)$fall['id'], ['tags' => $this->ohneTag($tags, $tag)]);
                        $n++;
                    }
                }
                return $n;
            });
        }
        // entkoppelte Fälle (sprechstunden_id NULL) ebenfalls zentral bereinigen
        foreach ($this->listAllFaelle() as $fall)
        {
            if ($fall['sprechstunden_id'] !== null)
            {
                continue;
            }
            $tags = is_array($fall['tags'] ?? null) ? $fall['tags'] : [];
            if (in_array($tag, $tags, true))
            {
                $this->updateFall((int)$fall['id'], ['tags' => $this->ohneTag($tags, $tag)]);
                $changed++;
            }
        }
        return $changed;
    }

    /** @param list<mixed> $tags @return list<string> */
    private function ohneTag(array $tags, string $tag): array
    {
        return array_values(array_filter($tags, static fn ($t): bool => $t !== $tag));
    }

    /** @return list<string> */
    public function listAllBeteiligte(): array
    {
        return $this->distinctJsonValues(self::TABLE_ENTRIES, 'beteiligte');
    }

    /** @return list<string> */
    public function listAllAktionen(): array
    {
        $qb = $this->db->getQueryBuilder();
        $rows = $qb->select('aktion')
            ->from(self::TABLE_ENTRIES)
            ->where($qb->expr()->isNotNull('aktion'))
            ->andWhere($qb->expr()->neq('aktion', $qb->createNamedParameter('', IQueryBuilder::PARAM_STR)))
            ->groupBy('aktion')
            ->executeQuery()
            ->fetchAllAssociative();
        $list = array_values(array_map(static fn (array $row): string => (string)$row['aktion'], $rows));
        sort($list, SORT_STRING | SORT_FLAG_CASE);
        return $list;
    }

    /** @return list<string> */
    private function distinctJsonValues(string $table, string $column): array
    {
        $qb = $this->db->getQueryBuilder();
        $rows = $qb->select($column)
            ->from($table)
            ->where($qb->expr()->isNotNull($column))
            ->executeQuery()
            ->fetchAllAssociative();
        $values = [];
        foreach ($rows as $row)
        {
            $decoded = json_decode((string)$row[$column], true);
            if (!is_array($decoded))
            {
                continue;
            }
            foreach ($decoded as $value)
            {
                if (is_string($value) && $value !== '')
                {
                    $values[$value] = true;
                }
            }
        }
        $list = array_keys($values);
        sort($list, SORT_STRING | SORT_FLAG_CASE);
        return $list;
    }

    public function setEntryKalenderEventUid(int $eintragId, ?string $eventUid): ?array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->update(self::TABLE_ENTRIES)
            ->set('kalender_event_uid', $qb->createNamedParameter($eventUid, IQueryBuilder::PARAM_STR))
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($eintragId, IQueryBuilder::PARAM_INT)))
            ->executeStatement();
        return $this->getEntryById($eintragId);
    }

    public function setEntryTerminTitel(int $eintragId, ?string $titel): ?array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->update(self::TABLE_ENTRIES)
            ->set('termin_titel', $qb->createNamedParameter($titel, IQueryBuilder::PARAM_STR))
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($eintragId, IQueryBuilder::PARAM_INT)))
            ->executeStatement();
        return $this->getEntryById($eintragId);
    }

    public function listEntriesForSprechstunde(int $sprechstundenId): array
    {
        $qb = $this->db->getQueryBuilder();
        $rows = $qb->select(...self::ENTRY_COLUMNS)
            ->from(self::TABLE_ENTRIES)
            ->where($qb->expr()->eq('sprechstunden_id', $qb->createNamedParameter($sprechstundenId, IQueryBuilder::PARAM_INT)))
            ->orderBy('id', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();
        return array_map(fn(array $row): array => $this->normalizeEntry($row), $rows);
    }

    public function searchEntries(string $q): array
    {
        $like = '%' . addcslashes($q, '\\%_') . '%';
        $qb = $this->db->getQueryBuilder();
        $or = $qb->expr()->orX(
            $qb->expr()->iLike('e.kurzinhalt', $qb->createNamedParameter($like)),
            $qb->expr()->iLike('e.aktion', $qb->createNamedParameter($like)),
            $qb->expr()->iLike('e.absender', $qb->createNamedParameter($like)),
            $qb->expr()->iLike('e.beteiligte', $qb->createNamedParameter($like)),
            $qb->expr()->iLike('e.tags', $qb->createNamedParameter($like)),
            $qb->expr()->iLike('e.termin_titel', $qb->createNamedParameter($like)),
        );
        $rows = $qb->select(...[...array_map(static fn (string $column): string => 'e.' . $column, self::ENTRY_COLUMNS), 's.sprechstunde_date', 's.member_uid', 's.anlass'])
            ->from(self::TABLE_ENTRIES, 'e')
            ->innerJoin('e', self::TABLE, 's', $qb->expr()->eq('e.sprechstunden_id', 's.id'))
            ->where($or)
            ->orderBy('s.sprechstunde_date', 'DESC')
            ->addOrderBy('e.id', 'DESC')
            ->executeQuery()
            ->fetchAllAssociative();
        return array_map(fn(array $row): array => $this->normalizeEntry($row), $rows);
    }

    /** @return array<string, int> */
    public function countEntriesByBereich(): array
    {
        $qb = $this->db->getQueryBuilder();
        $rows = $qb->select('bereich', $qb->func()->count('*', 'anzahl'))
            ->from(self::TABLE_ENTRIES)
            ->groupBy('bereich')
            ->executeQuery()
            ->fetchAllAssociative();
        $counts = [];
        foreach ($rows as $row)
        {
            $counts[(string)$row['bereich']] = (int)$row['anzahl'];
        }
        return $counts;
    }

    public function reassignBereich(string $alt, string $ziel): int
    {
        $qb = $this->db->getQueryBuilder();
        return $qb->update(self::TABLE_ENTRIES)
            ->set('bereich', $qb->createNamedParameter($ziel, IQueryBuilder::PARAM_STR))
            ->where($qb->expr()->eq('bereich', $qb->createNamedParameter($alt, IQueryBuilder::PARAM_STR)))
            ->executeStatement();
    }

    private const TABLE_ANHAENGE = 'brsprech_anhaenge';

    private const ANHANG_COLUMNS = ['id', 'eintrag_id', 'file_name', 'mime_type', 'size', 'uploaded_by', 'created_at'];

    public function insertAnhang(int $eintragId, array $meta): array
    {
        $meta['eintrag_id'] = $eintragId;
        $qb = $this->db->getQueryBuilder();
        $values = [];
        foreach ($meta as $key => $value)
        {
            $values[$key] = $qb->createNamedParameter($this->dbValue($key, $value), $this->dbType($key));
        }
        $qb->insert(self::TABLE_ANHAENGE)->values($values)->executeStatement();
        $anhang = $this->getAnhangById((int)$this->db->lastInsertId(self::TABLE_ANHAENGE));
        return $anhang ?? throw new \RuntimeException('Der Anhang konnte nach dem Speichern nicht gelesen werden.');
    }

    public function listAnhaengeForEintrag(int $eintragId): array
    {
        $qb = $this->db->getQueryBuilder();
        $rows = $qb->select(...self::ANHANG_COLUMNS)
            ->from(self::TABLE_ANHAENGE)
            ->where($qb->expr()->eq('eintrag_id', $qb->createNamedParameter($eintragId, IQueryBuilder::PARAM_INT)))
            ->orderBy('id', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();
        return array_map(fn(array $row): array => $this->normalizeAnhang($row), $rows);
    }

    public function getAnhangById(int $anhangId): ?array
    {
        $qb = $this->db->getQueryBuilder();
        $row = $qb->select(...self::ANHANG_COLUMNS)
            ->from(self::TABLE_ANHAENGE)
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($anhangId, IQueryBuilder::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();
        return $row === false ? null : $this->normalizeAnhang($row);
    }

    public function deleteAnhang(int $anhangId): bool
    {
        $qb = $this->db->getQueryBuilder();
        $affected = $qb->delete(self::TABLE_ANHAENGE)
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($anhangId, IQueryBuilder::PARAM_INT)))
            ->executeStatement();
        return $affected > 0;
    }

    /** @return list<int> */
    public function listAnhangIdsForSprechstunde(int $sprechstundenId): array
    {
        $qb = $this->db->getQueryBuilder();
        $rows = $qb->select('a.id')
            ->from(self::TABLE_ANHAENGE, 'a')
            ->innerJoin('a', self::TABLE_ENTRIES, 'e', $qb->expr()->eq('a.eintrag_id', 'e.id'))
            ->where($qb->expr()->eq('e.sprechstunden_id', $qb->createNamedParameter($sprechstundenId, IQueryBuilder::PARAM_INT)))
            ->executeQuery()
            ->fetchAllAssociative();
        return array_values(array_map(static fn (array $row): int => (int)$row['id'], $rows));
    }

    private const TABLE_FAELLE = 'brsprech_faelle';

    private const FALL_COLUMNS = ['id', 'sprechstunden_id', 'sprechstunden_ids', 'eintrag_id', 'status', 'tags', 'statusverlauf', 'eintrag_ids', 'eintrag_verlauf', 'kontakt_name', 'kontakt_tel', 'kontakt_email', 'betriebszugehoerigkeit', 'einsaetze', 'buero', 'einsatzbegleitung', 'thema', 'notiz', 'information', 'bisherige_massnahmen', 'bookmarks', 'massnahmen', 'weiterleiten_an', 'uebergeben_an', 'mog', 'created_at', 'updated_at'];

    public function insertFall(int $sprechstundenId, array $fall): array
    {
        $fall['sprechstunden_id'] = $sprechstundenId;
        $fall['sprechstunden_ids'] = $fall['sprechstunden_ids'] ?? [$sprechstundenId];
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
            ->leftJoin('f', self::TABLE, 's', $qb->expr()->eq('f.sprechstunden_id', 's.id'))
            ->orderBy('f.id', 'DESC')
            ->executeQuery()
            ->fetchAllAssociative();
        return array_map(fn(array $row): array => $this->normalizeFall($row), $rows);
    }

    public function listMogEntries(): array
    {
        $qb = $this->db->getQueryBuilder();
        $rows = $qb->select(...[...array_map(static fn (string $column): string => 'e.' . $column, self::ENTRY_COLUMNS), 's.sprechstunde_date', 's.member_uid'])
            ->from(self::TABLE_ENTRIES, 'e')
            ->innerJoin('e', self::TABLE, 's', $qb->expr()->eq('e.sprechstunden_id', 's.id'))
            ->where($qb->expr()->eq('e.mog', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
            ->orderBy('s.sprechstunde_date', 'DESC')
            ->addOrderBy('e.id', 'DESC')
            ->executeQuery()
            ->fetchAllAssociative();
        return array_map(fn(array $row): array => $this->normalizeEntry($row), $rows);
    }

    public function listMogFaelle(): array
    {
        $qb = $this->db->getQueryBuilder();
        $rows = $qb->select(...[...array_map(static fn (string $column): string => 'f.' . $column, self::FALL_COLUMNS), 's.sprechstunde_date'])
            ->from(self::TABLE_FAELLE, 'f')
            ->leftJoin('f', self::TABLE, 's', $qb->expr()->eq('f.sprechstunden_id', 's.id'))
            ->where($qb->expr()->eq('f.mog', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)))
            ->orderBy('f.id', 'DESC')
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
        $entryIds = [];
        foreach ($idList as $spId)
        {
            foreach ($this->listEntriesForSprechstunde($spId) as $entry)
            {
                $entryIds[] = (int)$entry['id'];
            }
        }
        if ($entryIds !== [])
        {
            $del = $this->db->getQueryBuilder();
            $del->delete(self::TABLE_ANHAENGE)
                ->where($del->expr()->in('eintrag_id', $del->createNamedParameter($entryIds, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT_ARRAY)))
                ->executeStatement();
        }
        foreach ([self::TABLE_FAELLE, self::TABLE_ENTRIES, self::TABLE_EDITOREN] as $table)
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
            foreach ($this->listAnhangIdsForSprechstunde($id) as $anhangId)
            {
                $this->deleteAnhang($anhangId);
            }
            foreach ([self::TABLE_FAELLE, self::TABLE_ENTRIES, self::TABLE_EDITOREN] as $table)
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

    public function detachFaelleFromSprechstunde(int $sprechstundenId): int
    {
        $entries = $this->listEntriesForSprechstunde($sprechstundenId);
        $entryIds = array_map(static fn (array $entry): int => (int)$entry['id'], $entries);
        $sp = $this->getById($sprechstundenId);
        $spDatum = is_array($sp) ? (string)($sp['sprechstunde_date'] ?? '') : '';
        $qb = $this->db->getQueryBuilder();
        $affected = $qb->update(self::TABLE_FAELLE)
            ->set('sprechstunden_id', $qb->createNamedParameter(null, IQueryBuilder::PARAM_INT))
            ->set('eintrag_id', $qb->createNamedParameter(null, IQueryBuilder::PARAM_INT))
            ->where($qb->expr()->eq('sprechstunden_id', $qb->createNamedParameter($sprechstundenId, IQueryBuilder::PARAM_INT)))
            ->executeStatement();
        if ($entryIds !== [])
        {
            $select = $this->db->getQueryBuilder();
            $rows = $select->select('id', 'eintrag_ids', 'eintrag_verlauf')
                ->from(self::TABLE_FAELLE)
                ->where($select->expr()->isNotNull('eintrag_ids'))
                ->executeQuery()
                ->fetchAllAssociative();
            foreach ($rows as $row)
            {
                $ids = json_decode((string)$row['eintrag_ids'], true);
                if (!is_array($ids))
                {
                    continue;
                }
                $kept = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => !in_array($id, $entryIds, true)));
                if ($kept !== array_map('intval', $ids))
                {
                    // Ehemals verknüpften Einträgen bleibt der Text im chronologischen Verlauf erhalten (removed=true)
                    $verlauf = json_decode((string)$row['eintrag_verlauf'], true);
                    if (!is_array($verlauf))
                    {
                        $verlauf = [];
                    }
                    $byId = [];
                    foreach ($entries as $entry)
                    {
                        $byId[(int)$entry['id']] = $entry;
                    }
                    foreach ($verlauf as $i => $v)
                    {
                        if (isset($v['eintrag_id']) && in_array((int)$v['eintrag_id'], $entryIds, true))
                        {
                            $verlauf[$i]['removed'] = true;
                            if (isset($byId[(int)$v['eintrag_id']]))
                            {
                                $entry = $byId[(int)$v['eintrag_id']];
                                $verlauf[$i]['kurzinhalt'] = (string)($entry['kurzinhalt'] ?? '');
                                $verlauf[$i]['bereich'] = (string)($entry['bereich'] ?? '');
                                $verlauf[$i]['aktion'] = (string)($entry['aktion'] ?? '');
                                $verlauf[$i]['datum'] = $spDatum !== '' ? $spDatum : substr((string)($entry['created_at'] ?? ''), 0, 10);
                            }
                        }
                    }
                    foreach ($entryIds as $eid)
                    {
                        $found = false;
                        foreach ($verlauf as $v)
                        {
                            if (isset($v['eintrag_id']) && (int)$v['eintrag_id'] === $eid)
                            {
                                $found = true;
                                break;
                            }
                        }
                        if (!$found && isset($byId[$eid]))
                        {
                            $entry = $byId[$eid];
                            $verlauf[] = [
                                'eintrag_id' => $eid,
                                'sprechstunden_id' => $sprechstundenId,
                                'bereich' => (string)($entry['bereich'] ?? ''),
                                'aktion' => (string)($entry['aktion'] ?? ''),
                                'kurzinhalt' => (string)($entry['kurzinhalt'] ?? ''),
                                'datum' => $spDatum !== '' ? $spDatum : substr((string)($entry['created_at'] ?? ''), 0, 10),
                                'removed' => true,
                            ];
                        }
                    }
                    $upd = $this->db->getQueryBuilder();
                    $upd->update(self::TABLE_FAELLE)
                        ->set('eintrag_ids', $upd->createNamedParameter(json_encode($kept, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)))
                        ->set('eintrag_verlauf', $upd->createNamedParameter(json_encode($verlauf, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)))
                        ->where($upd->expr()->eq('id', $upd->createNamedParameter((int)$row['id'], IQueryBuilder::PARAM_INT)))
                        ->executeStatement();
                }
            }
        }
        return $affected;
    }

    public function detachFaelleFromEntry(int $eintragId): int
    {
        $entry = $this->getEntryById($eintragId);
        if ($entry === null)
        {
            return 0;
        }
        $sprechstundenId = (int)$entry['sprechstunden_id'];
        $sp = $this->getById($sprechstundenId);
        $spDatum = is_array($sp) ? (string)($sp['sprechstunde_date'] ?? '') : '';
        if ($spDatum === '')
        {
            $spDatum = substr((string)($entry['created_at'] ?? ''), 0, 10);
        }
        $upd = $this->db->getQueryBuilder();
        $affected = $upd->update(self::TABLE_FAELLE)
            ->set('eintrag_id', $upd->createNamedParameter(null, IQueryBuilder::PARAM_INT))
            ->where($upd->expr()->eq('eintrag_id', $upd->createNamedParameter($eintragId, IQueryBuilder::PARAM_INT)))
            ->executeStatement();
        $select = $this->db->getQueryBuilder();
        $rows = $select->select('id', 'eintrag_ids', 'eintrag_verlauf')
            ->from(self::TABLE_FAELLE)
            ->where($select->expr()->isNotNull('eintrag_ids'))
            ->executeQuery()
            ->fetchAllAssociative();
        foreach ($rows as $row)
        {
            $ids = json_decode((string)$row['eintrag_ids'], true);
            if (!is_array($ids))
            {
                continue;
            }
            $kept = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id !== $eintragId));
            if ($kept === array_map('intval', $ids))
            {
                continue;
            }
            $verlauf = json_decode((string)$row['eintrag_verlauf'], true);
            if (!is_array($verlauf))
            {
                $verlauf = [];
            }
            foreach ($verlauf as $i => $v)
            {
                if (isset($v['eintrag_id']) && (int)$v['eintrag_id'] === $eintragId)
                {
                    $verlauf[$i]['removed'] = true;
                    $verlauf[$i]['kurzinhalt'] = (string)($entry['kurzinhalt'] ?? '');
                    $verlauf[$i]['bereich'] = (string)($entry['bereich'] ?? '');
                    $verlauf[$i]['aktion'] = (string)($entry['aktion'] ?? '');
                    $verlauf[$i]['datum'] = $spDatum;
                }
            }
            if (!in_array($eintragId, array_map('intval', array_column($verlauf, 'eintrag_id')), true))
            {
                $verlauf[] = [
                    'eintrag_id' => $eintragId,
                    'sprechstunden_id' => $sprechstundenId,
                    'bereich' => (string)($entry['bereich'] ?? ''),
                    'aktion' => (string)($entry['aktion'] ?? ''),
                    'kurzinhalt' => (string)($entry['kurzinhalt'] ?? ''),
                    'datum' => $spDatum,
                    'removed' => true,
                ];
            }
            $upd2 = $this->db->getQueryBuilder();
            $upd2->update(self::TABLE_FAELLE)
                ->set('eintrag_ids', $upd2->createNamedParameter(json_encode($kept, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)))
                ->set('eintrag_verlauf', $upd2->createNamedParameter(json_encode($verlauf, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)))
                ->where($upd2->expr()->eq('id', $upd2->createNamedParameter((int)$row['id'], IQueryBuilder::PARAM_INT)))
                ->executeStatement();
        }
        return $affected;
    }

    public function deleteEntry(int $eintragId): bool
    {
        $this->db->beginTransaction();
        try
        {
            $del = $this->db->getQueryBuilder();
            $del->delete(self::TABLE_ANHAENGE)
                ->where($del->expr()->eq('eintrag_id', $del->createNamedParameter($eintragId, IQueryBuilder::PARAM_INT)))
                ->executeStatement();
            $del2 = $this->db->getQueryBuilder();
            $affected = $del2->delete(self::TABLE_ENTRIES)
                ->where($del2->expr()->eq('id', $del2->createNamedParameter($eintragId, IQueryBuilder::PARAM_INT)))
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

    public function closeSprechstunde(int $sprechstundenId, string $abgeschlossenAm): ?array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->update(self::TABLE)
            ->set('status', $qb->createNamedParameter('abgeschlossen'))
            ->set('abgeschlossen_am', $qb->createNamedParameter($abgeschlossenAm))
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($sprechstundenId, IQueryBuilder::PARAM_INT)))
            ->executeStatement();
        return $this->getById($sprechstundenId);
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
        foreach (['tags', 'statusverlauf', 'eintrag_ids', 'eintrag_verlauf', 'sprechstunden_ids'] as $key)
        {
            if (isset($row[$key]) && is_string($row[$key]))
            {
                $decoded = json_decode($row[$key], true);
                $row[$key] = is_array($decoded) ? array_values($decoded) : [];
            }
            elseif (!isset($row[$key]) || $row[$key] === null)
            {
                $row[$key] = [];
            }
        }
        // Verknüpfungsliste: ohne gespeicherte Liste gilt die Ursprungs-Sprechstunde
        if ($row['sprechstunden_ids'] === [] && $row['sprechstunden_id'] !== null)
        {
            $row['sprechstunden_ids'] = [$row['sprechstunden_id']];
        }
        // Bookmarks sind Tags: Legacy-Bookmarks-Feld wird in die Tags zusammengeführt (idempotent)
        if (isset($row['bookmarks']) && is_string($row['bookmarks']) && trim($row['bookmarks']) !== '')
        {
            foreach (preg_split('/[,;\n]+/u', $row['bookmarks']) ?: [] as $b)
            {
                $b = trim((string)$b);
                if ($b !== '' && !in_array($b, $row['tags'], true))
                {
                    $row['tags'][] = $b;
                }
            }
        }
        foreach (['created_at', 'updated_at'] as $key)
        {
            if (isset($row[$key]) && $row[$key] instanceof DateTimeInterface)
            {
                $row[$key] = $row[$key]->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM);
            }
        }
        $row['mog'] = (bool)($row['mog'] ?? false);
        return $row;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function normalizeEntry(array $row): array
    {
        $row['id'] = (int)$row['id'];
        $row['sprechstunden_id'] = (int)$row['sprechstunden_id'];
        $row['digital'] = (bool)$row['digital'];
        $row['wichtig'] = (bool)$row['wichtig'];
        $row['mog'] = (bool)($row['mog'] ?? false);
        $row['art'] = is_string($row['art'] ?? null) && $row['art'] !== '' ? $row['art'] : null;
        foreach (['beteiligte', 'tags'] as $key)
        {
            if (isset($row[$key]) && is_string($row[$key]))
            {
                $decoded = json_decode($row[$key], true);
                $row[$key] = is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
            }
            elseif (!isset($row[$key]))
            {
                $row[$key] = [];
            }
        }
        if (isset($row['ergaenzungen']) && is_string($row['ergaenzungen']))
        {
            $decoded = json_decode($row['ergaenzungen'], true);
            $row['ergaenzungen'] = is_array($decoded) ? array_values($decoded) : [];
        }
        elseif (!isset($row['ergaenzungen']))
        {
            $row['ergaenzungen'] = [];
        }
        foreach (['termin_start', 'termin_ende', 'created_at'] as $key)
        {
            if (isset($row[$key]) && $row[$key] !== null && $row[$key] !== '')
            {
                $row[$key] = self::storedDateTimeToUtcIso($row[$key]) ?? $row[$key];
            }
        }
        if (!array_key_exists('termin_titel', $row) || $row['termin_titel'] === null)
        {
            $row['termin_titel'] = null;
        }
        else
        {
            $row['termin_titel'] = (string)$row['termin_titel'];
        }
        return $row;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function normalizeAnhang(array $row): array
    {
        $row['id'] = (int)$row['id'];
        $row['eintrag_id'] = (int)$row['eintrag_id'];
        $row['size'] = (int)$row['size'];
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
        $row['vorbereitung'] = (bool)($row['vorbereitung'] ?? false);
        $row['nachbereitung'] = (bool)($row['nachbereitung'] ?? false);
        $row['status'] = (string)($row['status'] ?? 'offen');
        if ($row['created_at'] instanceof DateTimeInterface)
        {
            $row['created_at'] = $row['created_at']->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM);
        }
        return $row;
    }

    /**
     * Persönliche Referenzen je Tabelle. "beteiligte" ist eine JSON-Liste und wird
     * elementweise pseudonymisiert. Dateinamen bleiben erhalten, weil der AppData-
     * Ablagepfad eines Anhangs vom Dateinamen abhängt.
     * @var array<string, array<string, bool>> table => column => isJsonList
     */
    private const PERSONAL_REFERENCE_COLUMNS = [
        self::TABLE => ['member_uid' => false],
        self::TABLE_EDITOREN => ['member_uid' => false, 'invited_by' => false],
        self::TABLE_ENTRIES => ['absender' => false, 'beteiligte' => true],
        self::TABLE_ANHAENGE => ['uploaded_by' => false],
        self::TABLE_FAELLE => ['kontakt_name' => false, 'kontakt_tel' => false, 'kontakt_email' => false, 'weiterleiten_an' => false, 'uebergeben_an' => false],
    ];

    public function pseudonymizePersonalReferences(callable $pseudonym): array
    {
        $counts = [];
        foreach (self::PERSONAL_REFERENCE_COLUMNS as $table => $columns)
        {
            $total = 0;
            foreach ($columns as $column => $isJsonList)
            {
                $total += $this->pseudonymizeColumn($table, $column, $isJsonList, $pseudonym);
            }
            $counts[$table] = $total;
        }
        return $counts;
    }

    private function pseudonymizeColumn(string $table, string $column, bool $isJsonList, callable $pseudonym): int
    {
        $qb = $this->db->getQueryBuilder();
        $rows = $qb->select($column)
            ->from($table)
            ->where($qb->expr()->neq($column, $qb->createNamedParameter('', IQueryBuilder::PARAM_STR)))
            ->groupBy($column)
            ->executeQuery()
            ->fetchAllAssociative();
        $changed = 0;
        foreach ($rows as $row)
        {
            $old = (string)$row[$column];
            if ($isJsonList)
            {
                $decoded = json_decode($old, true);
                if (!is_array($decoded))
                {
                    continue;
                }
                $newValues = array_map(static function (mixed $value) use ($pseudonym): mixed
                {
                    return is_string($value) && $value !== '' ? $pseudonym($value) : $value;
                }, $decoded);
                $new = json_encode($newValues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            else
            {
                $new = $pseudonym($old);
            }
            if ($new === $old)
            {
                continue;
            }
            $upd = $this->db->getQueryBuilder();
            $changed += $upd->update($table)
                ->set($column, $upd->createNamedParameter($new, IQueryBuilder::PARAM_STR))
                ->where($upd->expr()->eq($column, $upd->createNamedParameter($old, IQueryBuilder::PARAM_STR)))
                ->executeStatement();
        }
        return $changed;
    }

    private function dbValue(string $key, mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface)
        {
            return $value->setTimezone(new DateTimeZone('UTC'));
        }
        if (is_array($value))
        {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        return $value;
    }

    private function dbType(string $key): int|string|null
    {
        return match ($key)
        {
            'id', 'sprechstunden_id', 'eintrag_id', 'size' => IQueryBuilder::PARAM_INT,
            'digital', 'wichtig', 'mog', 'vorbereitung', 'nachbereitung' => IQueryBuilder::PARAM_BOOL,
            'created_at', 'updated_at', 'termin_start', 'termin_ende', 'invited_at' => IQueryBuilder::PARAM_DATETIME_IMMUTABLE,
            default => null,
        };
    }
}
