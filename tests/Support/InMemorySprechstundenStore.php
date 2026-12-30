<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Tests\Support;

use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;

/** Test-Double: In-Memory-SprechstundenStore für Service-Tests. */
final class InMemorySprechstundenStore implements SprechstundenStore {
    /** @var array<int, array<string, mixed>> */
    public array $rows = [];
    private int $nextId = 1;

    /** @var null|callable Testet Änderungen zwischen Vorprüfung und Sperrerwerb. */
    public $beforeLock = null;
    /** @var null|callable Simuliert einen nächsten Schreiber nach Sperrfreigabe. */
    public $afterRollback = null;
    public bool $failCommit = false;
    public bool $failDelete = false;

    public function withSprechstundeLock(int $id, callable $operation, ?callable $onFailure = null): mixed
    {
        if ($this->beforeLock !== null)
        {
            $before = $this->beforeLock;
            $this->beforeLock = null;
            $before($id);
        }
        $state = [$this->rows, $this->entries, $this->editors, $this->faelle, $this->anhaenge, $this->nextAnhangId];
        try
        {
            $result = $operation();
            if ($this->failCommit)
            {
                throw new \RuntimeException('Synthetic commit failure.');
            }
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
                [$this->rows, $this->entries, $this->editors, $this->faelle, $this->anhaenge, $this->nextAnhangId] = $state;
            }
            if ($this->afterRollback !== null)
            {
                $after = $this->afterRollback;
                $this->afterRollback = null;
                $after();
            }
            throw $error;
        }
    }

    public function insert(array $row): array {
        $row['id'] = $this->nextId++;
        $row['status'] = $row['status'] ?? 'offen';
        $row['abgeschlossen_am'] = $row['abgeschlossen_am'] ?? null;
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

    /** @var array<int, list<array<string, mixed>>> key: sprechstunden_id */
    public array $editors = [];

    /** @return list<string> */
    public function listEditorsForSprechstunde(int $sprechstundenId): array {
        return array_values(array_map(static fn (array $row): string => (string)$row['member_uid'], $this->editors[$sprechstundenId] ?? []));
    }

    public function isEditor(int $sprechstundenId, string $memberUid): bool {
        foreach ($this->editors[$sprechstundenId] ?? [] as $row) {
            if ((string)$row['member_uid'] === $memberUid) return true;
        }
        return false;
    }

    public function addEditor(int $sprechstundenId, string $memberUid, string $invitedBy, \DateTimeImmutable $invitedAt): array {
        $row = [
            'id' => count($this->editors, COUNT_RECURSIVE) + 1,
            'sprechstunden_id' => $sprechstundenId,
            'member_uid' => $memberUid,
            'invited_by' => $invitedBy,
            'invited_at' => $invitedAt->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM),
        ];
        $this->editors[$sprechstundenId][] = $row;
        return $row;
    }

    public function removeEditor(int $sprechstundenId, string $memberUid): bool {
        foreach ($this->editors[$sprechstundenId] ?? [] as $i => $row) {
            if ((string)$row['member_uid'] === $memberUid) {
                unset($this->editors[$sprechstundenId][$i]);
                return true;
            }
        }
        return false;
    }

    /** @var array<int, list<array<string, mixed>>> */
    public array $entries = [];
    private int $nextEntryId = 1;

    public function insertEntry(int $sprechstundenId, array $entry): array {
        $entry['id'] = $this->nextEntryId++;
        $entry['sprechstunden_id'] = $sprechstundenId;
        $entry['ergaenzungen'] = $entry['ergaenzungen'] ?? [];
        $entry['mog'] = (bool)($entry['mog'] ?? false);
        $entry['art'] = is_string($entry['art'] ?? null) && $entry['art'] !== '' ? $entry['art'] : null;
        $this->entries[$sprechstundenId][] = $entry;
        return $entry;
    }

    public function getEntryById(int $eintragId): ?array {
        foreach ($this->entries as $list) {
            foreach ($list as $entry) {
                if ((int)$entry['id'] === $eintragId) return $entry;
            }
        }
        return null;
    }

    public function updateEntry(int $eintragId, array $changes): ?array {
        foreach ($this->entries as $spId => $list) {
            foreach ($list as $i => $entry) {
                if ((int)$entry['id'] === $eintragId) {
                    $this->entries[$spId][$i] = array_merge($entry, $changes);
                    return $this->entries[$spId][$i];
                }
            }
        }
        return null;
    }

    /** @return list<string> */
    public function listAllTags(): array {
        $values = [];
        foreach ($this->entries as $list) {
            foreach ($list as $entry) {
                foreach ((array)($entry['tags'] ?? []) as $tag) {
                    if (is_string($tag) && $tag !== '') $values[$tag] = true;
                }
            }
        }
        $list = array_keys($values);
        sort($list, SORT_STRING | SORT_FLAG_CASE);
        return $list;
    }

    /** @return list<string> */
    public function listAllFallTags(): array {
        $values = [];
        foreach ($this->faelle as $fall) {
            foreach ((array)($fall['tags'] ?? []) as $tag) {
                if (is_string($tag) && $tag !== '') $values[$tag] = true;
            }
        }
        $list = array_keys($values);
        sort($list, SORT_STRING | SORT_FLAG_CASE);
        return $list;
    }

    public function removeTagGlobal(string $tag): int {
        $changed = 0;
        foreach ($this->entries as $spId => $list) {
            foreach ($list as $i => $entry) {
                $tags = (array)($entry['tags'] ?? []);
                if (in_array($tag, $tags, true)) {
                    $this->entries[$spId][$i]['tags'] = array_values(array_filter($tags, static fn($t) => $t !== $tag));
                    $changed++;
                }
            }
        }
        foreach ($this->faelle as $id => $fall) {
            $tags = (array)($fall['tags'] ?? []);
            if (in_array($tag, $tags, true)) {
                $this->faelle[$id]['tags'] = array_values(array_filter($tags, static fn($t) => $t !== $tag));
                $changed++;
            }
        }
        return $changed;
    }

    /** @return list<string> */
    public function listAllBeteiligte(): array {
        $values = [];
        foreach ($this->entries as $list) {
            foreach ($list as $entry) {
                foreach ((array)($entry['beteiligte'] ?? []) as $b) {
                    if (is_string($b) && $b !== '') $values[$b] = true;
                }
            }
        }
        $list = array_keys($values);
        sort($list, SORT_STRING | SORT_FLAG_CASE);
        return $list;
    }

    public function listAllAktionen(): array {
        $values = [];
        foreach ($this->entries as $list) {
            foreach ($list as $entry) {
                $a = trim((string)($entry['aktion'] ?? ''));
                if ($a !== '') $values[$a] = true;
            }
        }
        $list = array_keys($values);
        sort($list, SORT_STRING | SORT_FLAG_CASE);
        return $list;
    }

    public function setEntryKalenderEventUid(int $eintragId, ?string $eventUid): ?array {
        foreach ($this->entries as $spId => $list) {
            foreach ($list as $i => $entry) {
                if ((int)$entry['id'] === $eintragId) {
                    $entry['kalender_event_uid'] = $eventUid;
                    $this->entries[$spId][$i] = $entry;
                    return $entry;
                }
            }
        }
        return null;
    }

    public function setEntryTerminTitel(int $eintragId, ?string $titel): ?array {
        foreach ($this->entries as $spId => $list) {
            foreach ($list as $i => $entry) {
                if ((int)$entry['id'] === $eintragId) {
                    $entry['termin_titel'] = $titel;
                    $this->entries[$spId][$i] = $entry;
                    return $entry;
                }
            }
        }
        return null;
    }

    public function listEntriesForSprechstunde(int $sprechstundenId): array {
        return array_values($this->entries[$sprechstundenId] ?? []);
    }

    public function searchEntries(string $q): array {
        $needle = strtolower(trim($q));
        $matches = [];
        foreach ($this->entries as $spId => $list) {
            $sp = $this->rows[$spId] ?? [];
            foreach ($list as $entry) {
                $haystack = strtolower(implode(' ', array_filter([
                    (string)($entry['kurzinhalt'] ?? ''),
                    (string)($entry['aktion'] ?? ''),
                    (string)($entry['absender'] ?? ''),
                    implode(' ', (array)($entry['beteiligte'] ?? [])),
                    implode(' ', (array)($entry['tags'] ?? [])),
                    (string)($entry['termin_titel'] ?? ''),
                ])));
                if ($needle !== '' && str_contains($haystack, $needle)) {
                    $matches[] = $entry + [
                        'sprechstunde_date' => $sp['sprechstunde_date'] ?? null,
                        'member_uid' => $sp['member_uid'] ?? null,
                        'anlass' => $sp['anlass'] ?? null,
                    ];
                }
            }
        }
        usort($matches, static function (array $a, array $b): int {
            $cmp = strcmp((string)($b['sprechstunde_date'] ?? ''), (string)($a['sprechstunde_date'] ?? ''));
            return $cmp !== 0 ? $cmp : ((int)$b['id'] <=> (int)$a['id']);
        });
        return $matches;
    }

    /** @return array<string, int> */
    public function countEntriesByBereich(): array {
        $counts = [];
        foreach ($this->entries as $list) {
            foreach ($list as $entry) {
                $key = (string)($entry['bereich'] ?? '');
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }
        return $counts;
    }

    public function reassignBereich(string $alt, string $ziel): int {
        $n = 0;
        foreach ($this->entries as $spId => $list) {
            foreach ($list as $i => $entry) {
                if (($entry['bereich'] ?? null) === $alt) {
                    $this->entries[$spId][$i]['bereich'] = $ziel;
                    $n++;
                }
            }
        }
        return $n;
    }

    /** @var array<int, array<string, mixed>> key: anhang_id */
    public array $anhaenge = [];
    private int $nextAnhangId = 1;

    public function insertAnhang(int $eintragId, array $meta): array {
        $meta['id'] = $this->nextAnhangId++;
        $meta['eintrag_id'] = $eintragId;
        $this->anhaenge[$meta['id']] = $meta;
        return $meta;
    }

    public function listAnhaengeForEintrag(int $eintragId): array {
        return array_values(array_filter(
            $this->anhaenge,
            static fn (array $row): bool => (int)$row['eintrag_id'] === $eintragId,
        ));
    }

    public function getAnhangById(int $anhangId): ?array {
        return $this->anhaenge[$anhangId] ?? null;
    }

    public function deleteAnhang(int $anhangId): bool {
        if (!isset($this->anhaenge[$anhangId])) return false;
        unset($this->anhaenge[$anhangId]);
        return true;
    }

    /** @return list<int> */
    public function listAnhangIdsForSprechstunde(int $sprechstundenId): array {
        $ids = [];
        foreach ($this->listEntriesForSprechstunde($sprechstundenId) as $entry) {
            foreach ($this->listAnhaengeForEintrag((int)$entry['id']) as $anhang) {
                $ids[] = (int)$anhang['id'];
            }
        }
        return $ids;
    }

    /** @var array<int, array<string, mixed>> */
    public array $faelle = [];
    private int $nextFallId = 1;

    public function insertFall(int $sprechstundenId, array $fall): array {
        $fall['id'] = $this->nextFallId++;
        $fall['sprechstunden_id'] = $sprechstundenId;
        $fall['sprechstunden_ids'] = $fall['sprechstunden_ids'] ?? [$sprechstundenId];
        $fall['tags'] = $fall['tags'] ?? [];
        $fall['bookmarks'] = $fall['bookmarks'] ?? ''; // Legacy-Spalte, DB-Default ''
        $fall['statusverlauf'] = $fall['statusverlauf'] ?? [];
        $fall['eintrag_ids'] = $fall['eintrag_ids'] ?? [];
        $fall['eintrag_verlauf'] = $fall['eintrag_verlauf'] ?? [];
        $fall['mog'] = (bool)($fall['mog'] ?? false);
        $this->faelle[$fall['id']] = $fall;
        return $fall;
    }

    /** Leseseitige Normalisierung: sprechstunden_ids-Fallback + Bookmarks werden in Tags zusammengeführt. */
    private function normalizeFall(array $fall): array {
        if (!isset($fall['sprechstunden_ids']) || !is_array($fall['sprechstunden_ids']) || $fall['sprechstunden_ids'] === []) {
            $fall['sprechstunden_ids'] = $fall['sprechstunden_id'] !== null ? [$fall['sprechstunden_id']] : [];
        }
        $tags = is_array($fall['tags'] ?? null) ? $fall['tags'] : [];
        if (isset($fall['bookmarks']) && is_string($fall['bookmarks']) && trim($fall['bookmarks']) !== '') {
            foreach (preg_split('/[,;\n]+/u', $fall['bookmarks']) ?: [] as $b) {
                $b = trim((string)$b);
                if ($b !== '' && !in_array($b, $tags, true)) $tags[] = $b;
            }
        }
        $fall['tags'] = $tags;
        return $fall;
    }

    public function getFallById(int $id): ?array {
        return isset($this->faelle[$id]) ? $this->normalizeFall($this->faelle[$id]) : null;
    }

    public function updateFall(int $id, array $changes): array {
        if (!isset($this->faelle[$id])) throw new \DomainException('Fall nicht gefunden.');
        $this->faelle[$id] = array_merge($this->faelle[$id], $changes);
        return $this->faelle[$id];
    }

    public function listFaelleForSprechstunde(int $sprechstundenId): array {
        return array_values(array_map(fn(array $f): array => $this->normalizeFall($f), array_filter($this->faelle, static fn(array $f): bool => (int)$f['sprechstunden_id'] === $sprechstundenId)));
    }

    public function listAllFaelle(): array {
        return array_values(array_map(fn(array $f): array => $this->normalizeFall($f), $this->faelle));
    }

    public function listMogEntries(): array {
        $out = [];
        foreach ($this->entries as $spId => $list) {
            $sp = $this->rows[$spId] ?? [];
            foreach ($list as $entry) {
                if (!($entry['mog'] ?? false)) continue;
                $out[] = [...$entry, 'sprechstunde_date' => $sp['sprechstunde_date'] ?? null, 'member_uid' => $sp['member_uid'] ?? null];
            }
        }
        return $out;
    }

    public function listMogFaelle(): array {
        $out = [];
        foreach ($this->faelle as $fall) {
            if (!($fall['mog'] ?? false)) continue;
            $sp = $fall['sprechstunden_id'] !== null ? ($this->rows[$fall['sprechstunden_id']] ?? []) : [];
            $out[] = [...$this->normalizeFall($fall), 'sprechstunde_date' => $sp['sprechstunde_date'] ?? null];
        }
        return $out;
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
            if (in_array((int)$spId, $spIds, true))
            {
                foreach ($list as $entry)
                {
                    foreach ($this->listAnhaengeForEintrag((int)$entry['id']) as $anhang)
                    {
                        unset($this->anhaenge[(int)$anhang['id']]);
                    }
                }
                unset($this->entries[$spId]);
            }
        }
        foreach ($this->faelle as $i => $fall)
        {
            if (in_array((int)$fall['sprechstunden_id'], $spIds, true)) unset($this->faelle[$i]);
        }
        foreach ($this->editors as $spId => $list)
        {
            if (in_array((int)$spId, $spIds, true)) unset($this->editors[$spId]);
        }
        return count($spIds);
    }

    public function detachFaelleFromSprechstunde(int $sprechstundenId): int
    {
        $entryIds = [];
        $byId = [];
        foreach ($this->entries[$sprechstundenId] ?? [] as $entry)
        {
            $entryIds[] = (int)$entry['id'];
            $byId[(int)$entry['id']] = $entry;
        }
        $spDatum = (string)($this->rows[$sprechstundenId]['sprechstunde_date'] ?? '');
        $affected = 0;
        foreach ($this->faelle as $id => $fall)
        {
            if ((int)$fall['sprechstunden_id'] === $sprechstundenId)
            {
                $this->faelle[$id]['sprechstunden_id'] = null;
                $this->faelle[$id]['eintrag_id'] = null;
                $affected++;
            }
            $ids = array_map('intval', $fall['eintrag_ids'] ?? []);
            $kept = array_values(array_filter($ids, static fn (int $eid): bool => !in_array($eid, $entryIds, true)));
            if ($kept !== $ids)
            {
                $this->faelle[$id]['eintrag_ids'] = $kept;
                // Ehemals verknüpften Einträgen bleibt der Text im chronologischen Verlauf erhalten (removed=true)
                $verlauf = is_array($fall['eintrag_verlauf'] ?? null) ? $fall['eintrag_verlauf'] : [];
                foreach ($verlauf as $i => $v)
                {
                    if (isset($v['eintrag_id']) && in_array((int)$v['eintrag_id'], $entryIds, true))
                    {
                        $verlauf[$i]['removed'] = true;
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
                            'datum' => $spDatum,
                            'removed' => true,
                        ];
                    }
                }
                $this->faelle[$id]['eintrag_verlauf'] = $verlauf;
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
        $spDatum = (string)($this->rows[$sprechstundenId]['sprechstunde_date'] ?? substr((string)($entry['created_at'] ?? ''), 0, 10));
        $affected = 0;
        foreach ($this->faelle as $id => $fall)
        {
            if ((int)($fall['eintrag_id'] ?? 0) === $eintragId)
            {
                $this->faelle[$id]['eintrag_id'] = null;
                $affected++;
            }
            $ids = array_map('intval', $fall['eintrag_ids'] ?? []);
            $kept = array_values(array_filter($ids, static fn (int $eid): bool => $eid !== $eintragId));
            if ($kept !== $ids)
            {
                $this->faelle[$id]['eintrag_ids'] = $kept;
            }
            $verlauf = is_array($fall['eintrag_verlauf'] ?? null) ? $fall['eintrag_verlauf'] : [];
            $found = false;
            foreach ($verlauf as $i => $v)
            {
                if (isset($v['eintrag_id']) && (int)$v['eintrag_id'] === $eintragId)
                {
                    $found = true;
                    $verlauf[$i]['removed'] = true;
                    $verlauf[$i]['kurzinhalt'] = (string)($entry['kurzinhalt'] ?? '');
                    $verlauf[$i]['bereich'] = (string)($entry['bereich'] ?? '');
                    $verlauf[$i]['aktion'] = (string)($entry['aktion'] ?? '');
                    $verlauf[$i]['datum'] = $spDatum;
                }
            }
            if (!$found)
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
            if ($kept !== $ids || !$found)
            {
                $this->faelle[$id]['eintrag_verlauf'] = $verlauf;
            }
        }
        return $affected;
    }

    public function deleteEntry(int $eintragId): bool
    {
        $entry = $this->getEntryById($eintragId);
        if ($entry === null)
        {
            return false;
        }
        $spId = (int)$entry['sprechstunden_id'];
        foreach ($this->anhaenge as $anhangId => $meta)
        {
            if ((int)$meta['eintrag_id'] === $eintragId)
            {
                unset($this->anhaenge[$anhangId]);
            }
        }
        $this->entries[$spId] = array_values(array_filter($this->entries[$spId] ?? [], static fn (array $e): bool => (int)$e['id'] !== $eintragId));
        return true;
    }

    public function closeSprechstunde(int $sprechstundenId, string $abgeschlossenAm): ?array
    {
        if (!isset($this->rows[$sprechstundenId]))
        {
            return null;
        }
        $this->rows[$sprechstundenId]['status'] = 'abgeschlossen';
        $this->rows[$sprechstundenId]['abgeschlossen_am'] = $abgeschlossenAm;
        return $this->rows[$sprechstundenId];
    }

    public function deleteSprechstunde(int $id): bool
    {
        if ($this->failDelete)
        {
            throw new \RuntimeException('Synthetic delete failure.');
        }
        if (!isset($this->rows[$id])) return false;
        unset($this->rows[$id]);
        foreach ($this->listAnhangIdsForSprechstunde($id) as $anhangId)
        {
            unset($this->anhaenge[$anhangId]);
        }
        unset($this->entries[$id]);
        unset($this->editors[$id]);
        foreach ($this->faelle as $i => $fall)
        {
            if ((int)$fall['sprechstunden_id'] === $id) unset($this->faelle[$i]);
        }
        return true;
    }

    public function pseudonymizePersonalReferences(callable $pseudonym): array
    {
        $counts = ['brsprech_sp' => 0, 'brsprech_sp_editoren' => 0, 'brsprech_eintraege' => 0, 'brsprech_anhaenge' => 0, 'brsprech_faelle' => 0];
        foreach ($this->rows as $id => $row)
        {
            $new = $pseudonym((string)($row['member_uid'] ?? ''));
            if ($new !== ($row['member_uid'] ?? ''))
            {
                $this->rows[$id]['member_uid'] = $new;
                $counts['brsprech_sp']++;
            }
        }
        foreach ($this->editors as $spId => $list)
        {
            foreach ($list as $i => $row)
            {
                foreach (['member_uid', 'invited_by'] as $column)
                {
                    $old = (string)($row[$column] ?? '');
                    $new = $pseudonym($old);
                    if ($new !== $old)
                    {
                        $this->editors[$spId][$i][$column] = $new;
                        $counts['brsprech_sp_editoren']++;
                    }
                }
            }
        }
        foreach ($this->entries as $spId => $list)
        {
            foreach ($list as $i => $entry)
            {
                $old = (string)($entry['absender'] ?? '');
                $new = $pseudonym($old);
                if ($new !== $old)
                {
                    $this->entries[$spId][$i]['absender'] = $new;
                    $counts['brsprech_eintraege']++;
                }
                $beteiligte = array_map(static fn ($value) => is_string($value) && $value !== '' ? $pseudonym($value) : $value, (array)($entry['beteiligte'] ?? []));
                if ($beteiligte !== (array)($entry['beteiligte'] ?? []))
                {
                    $this->entries[$spId][$i]['beteiligte'] = $beteiligte;
                    $counts['brsprech_eintraege']++;
                }
            }
        }
        foreach ($this->anhaenge as $id => $anhang)
        {
            $old = (string)($anhang['uploaded_by'] ?? '');
            $new = $pseudonym($old);
            if ($new !== $old)
            {
                $this->anhaenge[$id]['uploaded_by'] = $new;
                $counts['brsprech_anhaenge']++;
            }
        }
        foreach ($this->faelle as $id => $fall)
        {
            foreach (['kontakt_name', 'kontakt_tel', 'kontakt_email', 'weiterleiten_an', 'uebergeben_an'] as $column)
            {
                $old = (string)($fall[$column] ?? '');
                $new = $pseudonym($old);
                if ($new !== $old)
                {
                    $this->faelle[$id][$column] = $new;
                    $counts['brsprech_faelle']++;
                }
            }
        }
        return $counts;
    }
}
