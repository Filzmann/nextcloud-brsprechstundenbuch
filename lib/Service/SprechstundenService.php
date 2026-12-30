<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use InvalidArgumentException;
use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;
use OCP\IUserManager;

/**
 * Fachlogik der Sprechstunden: Anlegen und Auflisten eigener Sprechstunden,
 * serverseitig auf BR-Mitglieder beschränkt (deny by default, fail-closed).
 */
final class SprechstundenService
{
    /** Konfigurierbare Bereiche der Sprechstunde (Spec: Post, Tel, E-Mail, Fax, Kopano, Besuch, TODOs). */
    public const BEREICHE = ['post', 'tel', 'email', 'fax', 'kopano', 'besuch', 'todo', 'dpa_verlaengerung'];

    /** Anlässe einer Sprechstunde: regulärer Slot, Nachbereitung der BR-Sitzung oder sonstiger Anlass. */
    public const ANLAESSE = ['regel', 'br_sitzung', 'sonstiges'];

    /** Optionale Eintragsarten; NULL/leer bedeutet regulärer Eintrag. */
    public const ARTEN = ['dpa_veraengerung'];

    private const LIMITS = [
        'absender' => 255,
        'kurzinhalt' => 2000,
        'aktion' => 255,
        'termin_titel' => 255,
    ];

    public function __construct(
        private SprechstundenAccessService $access,
        private SprechstundenStore $store,
        private BereichsKonfigurationService $bereiche,
        private AnhangLifecycleService $anhaenge,
        private ?TagKonfigurationService $tagKonfig = null,
        private ?IUserManager $users = null,
        private ?DpaExtensionGateway $dpaGateway = null,
    )
    {
    }

    /**
     * Manuell angelegte Tags landen in der Tag-Verwaltung (Pool), damit sie als
     * Vorschläge wieder auftauchen. Ohne konfiguriertes TagKonfig (z. B. Tests) no-op.
     *
     * @param list<mixed> $tags
     */
    private function mergeTagsIntoPool(array $tags): void
    {
        if ($this->tagKonfig === null || $tags === [])
        {
            return;
        }
        $this->tagKonfig->mergeIntoPool($tags);
    }

    /**
     * Regulärer Sprechstunden-Slot je Wochentag: montags und freitags 10-13 Uhr,
     * mittwochs 12-15 Uhr; an den anderen Tagen gibt es keinen regulären Slot.
     * @return array{anlass: string, start_time: string, end_time: string}|null
     */
    public static function defaultSlotForDate(string $date): ?array
    {
        $weekday = (int)(new DateTimeImmutable($date))->format('N');
        return match ($weekday)
        {
            1, 5 => ['anlass' => 'regel', 'start_time' => '10:00', 'end_time' => '13:00'],
            3 => ['anlass' => 'regel', 'start_time' => '12:00', 'end_time' => '15:00'],
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $options anlass, start_time, end_time, vorbereitung, nachbereitung
     * @return array<string, mixed>
     */
    public function create(string $memberUid, ?string $date = null, array $options = []): array
    {
        $this->assertBrMember($memberUid);
        $normalized = self::normalizeDate($date ?? (new DateTimeImmutable('today'))->format('Y-m-d'));
        if ($this->store->existsForMemberDate($memberUid, $normalized))
        {
            throw new SprechstundenDuplicateException('Für dieses Datum existiert bereits eine Sprechstunde.');
        }
        $slot = self::defaultSlotForDate($normalized);
        $anlass = $options['anlass'] ?? ($slot['anlass'] ?? 'sonstiges');
        if (!is_string($anlass) || !in_array($anlass, self::ANLAESSE, true))
        {
            throw new InvalidArgumentException('Der Anlass ist nicht zulässig.');
        }
        $startTime = $options['start_time'] ?? ($slot['start_time'] ?? null);
        $endTime = $options['end_time'] ?? ($slot['end_time'] ?? null);
        if ($anlass === 'regel')
        {
            if ($slot === null)
            {
                throw new InvalidArgumentException('Reguläre Sprechstunden sind nur montags und freitags 10-13 Uhr sowie mittwochs 12-15 Uhr vorgesehen.');
            }
            if ($startTime !== $slot['start_time'] || $endTime !== $slot['end_time'])
            {
                throw new InvalidArgumentException('Reguläre Sprechstunden finden montags und freitags 10-13 Uhr sowie mittwochs 12-15 Uhr statt.');
            }
        }
        else
        {
            // Außerhalb des regulären Slots (z. B. Nachbereitung der BR-Sitzung) sind
            // Zeiten optional, aber Start und Ende müssen gemeinsam angegeben werden.
            if (($startTime === null) !== ($endTime === null))
            {
                throw new InvalidArgumentException('Zu einer Sprechstunde müssen Start- und Endzeit gemeinsam angegeben werden.');
            }
        }
        if ($startTime !== null && $endTime !== null)
        {
            self::assertValidTimes($startTime, $endTime);
        }
        return $this->store->insert([
            'member_uid' => $memberUid,
            'sprechstunde_date' => $normalized,
            'anlass' => $anlass,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'vorbereitung' => (bool)($options['vorbereitung'] ?? false),
            'nachbereitung' => (bool)($options['nachbereitung'] ?? false),
            'created_at' => new DateTimeImmutable('now', new DateTimeZone('UTC')),
        ]);
    }

    /**
     * Sichtbarkeit (fachliche Entscheidung Simon, 28.11.2026): Alle BR-Mitglieder
     * sehen alle Sprechstunden samt Bearbeiterliste.
     * @return list<array<string, mixed>>
     */
    public function listVisible(string $memberUid): array
    {
        $this->assertBrMember($memberUid);
        $rows = $this->store->listAll();
        foreach ($rows as $i => $row)
        {
            $rows[$i]['bearbeiter'] = $this->store->listEditorsForSprechstunde((int)$row['id']);
        }
        return $rows;
    }

    /**
     * Schreibrecht (Entscheidung 28.11.2026, erweitert): Nur der Ersteller oder
     * vom Ersteller eingeladene Bearbeiter dürfen eine Sprechstunde weiterschreiben.
     */
    public function canEdit(string $memberUid, int $sprechstundenId): bool
    {
        return $this->canEditOwn($memberUid, $sprechstundenId)
            || $this->canEditInvited($memberUid, $sprechstundenId);
    }

    /** Ersteller-Schreibrecht (brsprechstundenbuch.sprechstunde.write-own): eigene, offene Sprechstunde. */
    public function canEditOwn(string $memberUid, int $sprechstundenId): bool
    {
        if (!$this->access->isBrMember($memberUid))
        {
            return false;
        }
        $sprechstunde = $this->store->getById($sprechstundenId);
        if ($sprechstunde === null || ($sprechstunde['status'] ?? 'offen') === 'abgeschlossen')
        {
            return false;
        }
        return ($sprechstunde['member_uid'] ?? null) === $memberUid;
    }

    /** Bearbeiter-Schreibrecht (brsprechstundenbuch.sprechstunde.write-invited): objektbezogene Einladung. */
    public function canEditInvited(string $memberUid, int $sprechstundenId): bool
    {
        if (!$this->access->isBrMember($memberUid))
        {
            return false;
        }
        $sprechstunde = $this->store->getById($sprechstundenId);
        if ($sprechstunde === null || ($sprechstunde['status'] ?? 'offen') === 'abgeschlossen')
        {
            return false;
        }
        return ($sprechstunde['member_uid'] ?? null) !== $memberUid
            && $this->store->isEditor($sprechstundenId, $memberUid);
    }

    /** Einladungsrecht (brsprechstundenbuch.sprechstunde.invite): nur eigene Sprechstunde. */
    public function canInviteEditor(string $memberUid, int $sprechstundenId): bool
    {
        if (!$this->access->isBrMember($memberUid))
        {
            return false;
        }
        $sprechstunde = $this->store->getById($sprechstundenId);
        return $sprechstunde !== null && ($sprechstunde['member_uid'] ?? null) === $memberUid;
    }

    /** @return array<string, mixed> die Sprechstunde; wirft sonst SprechstundenAccessDeniedException */
    public function assertCanEdit(string $memberUid, int $sprechstundenId): array
    {
        $this->assertBrMember($memberUid);
        $sprechstunde = $this->store->getById($sprechstundenId);
        if ($sprechstunde === null
            || ($sprechstunde['status'] ?? 'offen') === 'abgeschlossen'
            || (($sprechstunde['member_uid'] ?? null) !== $memberUid && !$this->store->isEditor($sprechstundenId, $memberUid)))
        {
            throw new SprechstundenAccessDeniedException('Nur der Ersteller oder eingeladene Bearbeiter dürfen diese Sprechstunde bearbeiten.');
        }
        return $sprechstunde;
    }

    /**
     * Der Ersteller lädt einen weiteren Bearbeiter ein (Sprechstunde zu zweit,
     * Einarbeitung neuer Mitglieder). Nur BR-Mitglieder können eingeladen werden.
     * @return array<string, mixed>
     */
    public function inviteEditor(string $memberUid, int $sprechstundenId, string $editorUid): array
    {
        return $this->store->withSprechstundeLock($sprechstundenId, function () use ($memberUid, $sprechstundenId, $editorUid): array
        {
            $this->assertOwnSprechstunde($memberUid, $sprechstundenId);
            $editorUid = trim($editorUid);
            if ($editorUid === '' || $editorUid === $memberUid)
            {
                throw new InvalidArgumentException('Der eingeladene Bearbeiter ist ungültig.');
            }
            if (!$this->access->isBrMember($editorUid))
            {
                throw new InvalidArgumentException('Nur BR-Mitglieder können als Bearbeiter eingeladen werden.');
            }
            if ($this->store->isEditor($sprechstundenId, $editorUid))
            {
                throw new SprechstundenDuplicateException('Dieser Nutzer ist bereits Bearbeiter dieser Sprechstunde.');
            }
            return $this->store->addEditor($sprechstundenId, $editorUid, $memberUid, new DateTimeImmutable('now', new DateTimeZone('UTC')));
        });
    }

    public function removeEditor(string $memberUid, int $sprechstundenId, string $editorUid): void
    {
        $this->store->withSprechstundeLock($sprechstundenId, function () use ($memberUid, $sprechstundenId, $editorUid): void
        {
            $this->assertOwnSprechstunde($memberUid, $sprechstundenId);
            if (!$this->store->removeEditor($sprechstundenId, trim($editorUid)))
            {
                throw new InvalidArgumentException('Dieser Nutzer ist kein Bearbeiter dieser Sprechstunde.');
            }
        });
    }

    /**
     * Manuelles Löschrecht (Entscheidung Simon, 28.11.2026): Das BR-Mitglied
     * kann eine eigene Sprechstunde samt Einträgen löschen. Nur eigene
     * Sprechstunden, fail-closed. Fallakten gehören dem Gremium und werden von
     * der Ursprungssprechstunde entkoppelt (NULL-Referenzen), nicht gelöscht.
     */
    public function delete(string $memberUid, int $sprechstundenId): void
    {
        $this->assertOwnSprechstunde($memberUid, $sprechstundenId);
        $this->anhaenge->deleteSprechstunde($sprechstundenId);
    }

    /**
     * Löscht einen einzelnen Eintrag (Ereignis) samt Anhängen. Wie beim
     * Bearbeiten: nur Ersteller oder eingeladene Bearbeiter der Sprechstunde,
     * nicht nach Abschluss. Fallakten werden entkoppelt, nicht gelöscht.
     */
    public function deleteEntry(string $memberUid, int $eintragId): void
    {
        $existing = $this->store->getEntryById($eintragId);
        if ($existing === null)
        {
            throw new SprechstundenAccessDeniedException('Nur der Ersteller oder eingeladene Bearbeiter dürfen diese Sprechstunde bearbeiten.');
        }
        $this->assertCanEdit($memberUid, (int)$existing['sprechstunden_id']);
        $this->anhaenge->deleteEntry($eintragId);
    }

    /**
     * Abschluss einer Sprechstunde: danach sind Inhaltsänderungen (Anlegen/
     * Überschreiben von Einträgen) gesperrt; additive Korrekturen bleiben
     * als nachvollziehbare Ergänzungen zulässig.
     * @return array<string, mixed> die abgeschlossene Sprechstunde
     */
    public function closeSprechstunde(string $memberUid, int $sprechstundenId, string $abgeschlossenAm): array
    {
        return $this->store->withSprechstundeLock($sprechstundenId, function () use ($memberUid, $sprechstundenId, $abgeschlossenAm): array
        {
            $this->assertCanEdit($memberUid, $sprechstundenId);
            $date = self::normalizeDate($abgeschlossenAm);
            $closed = $this->store->closeSprechstunde($sprechstundenId, $date);
            if ($closed === null)
            {
                throw new SprechstundenAccessDeniedException('Nur der Ersteller oder eingeladene Bearbeiter dürfen diese Sprechstunde bearbeiten.');
            }
            return $closed;
        });
    }

    /**
     * Additive Korrektur an einem Eintrag: bewahrt den Originaltext, hängt die
     * Korrektur mit Akteur und Zeitpunkt als nachvollziehbare Ergänzung an.
     * Jedes BR-Mitglied darf korrigieren (auch nach Abschluss der Sprechstunde).
     * @return array<string, mixed> der aktualisierte Eintrag
     */
    public function appendEntryCorrection(string $memberUid, int $eintragId, string $text): array
    {
        $text = trim($text);
        if ($text === '' || strlen($text) > 2000)
        {
            throw new InvalidArgumentException('Die Korrektur ist ungültig oder zu lang.');
        }
        $existing = $this->store->getEntryById($eintragId);
        if ($existing === null)
        {
            throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen Einträge korrigieren.');
        }
        return $this->store->withSprechstundeLock((int)$existing['sprechstunden_id'], function () use ($memberUid, $eintragId, $text): array
        {
            $this->assertBrMember($memberUid);
            $entry = $this->store->getEntryById($eintragId);
            if ($entry === null)
            {
                throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen Einträge korrigieren.');
            }
            $ergaenzungen = is_array($entry['ergaenzungen'] ?? null) ? $entry['ergaenzungen'] : [];
            $ergaenzungen[] = [
                'text' => $text,
                'actor_uid' => $memberUid,
                'created_at' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DATE_ATOM),
            ];
            return $this->store->updateEntry($eintragId, ['ergaenzungen' => $ergaenzungen])
                ?? throw new \DomainException('Eintrag nicht gefunden.');
        });
    }

    private const LIST_LIMITS = ['beteiligte' => 20, 'tags' => 20];
    private const LIST_ITEM_LIMITS = ['beteiligte' => 64, 'tags' => 32];

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function addEntry(string $memberUid, int $sprechstundenId, array $data): array
    {
        return $this->store->withSprechstundeLock($sprechstundenId, function () use ($memberUid, $sprechstundenId, $data): array
        {
            $this->assertCanEdit($memberUid, $sprechstundenId);
            $entry = $this->validateEntryFields($data);
            $entry['kalender_event_uid'] = null;
            $entry['created_at'] = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $stored = $this->store->insertEntry($sprechstundenId, $entry);
            $this->mergeTagsIntoPool($stored['tags'] ?? []);
            return $stored;
        });
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function updateEntry(string $memberUid, int $eintragId, array $data): array
    {
        $existing = $this->store->getEntryById($eintragId);
        if ($existing === null)
        {
            throw new SprechstundenAccessDeniedException('Nur der Ersteller oder eingeladene Bearbeiter dürfen diese Sprechstunde bearbeiten.');
        }
        return $this->store->withSprechstundeLock((int)$existing['sprechstunden_id'], function () use ($memberUid, $eintragId, $data): array
        {
            if (!$this->access->isBrMember($memberUid))
            {
                throw new SprechstundenAccessDeniedException('Nur der Ersteller oder eingeladene Bearbeiter dürfen diese Sprechstunde bearbeiten.');
            }
            $existing = $this->store->getEntryById($eintragId);
            if ($existing === null)
            {
                throw new SprechstundenAccessDeniedException('Nur der Ersteller oder eingeladene Bearbeiter dürfen diese Sprechstunde bearbeiten.');
            }
            $this->assertCanEdit($memberUid, (int)$existing['sprechstunden_id']);
            $merged = array_merge($existing, $data);
            $entry = $this->validateEntryFields($merged);
            $entry['kalender_event_uid'] = $existing['kalender_event_uid'] ?? null;
            $updated = $this->store->updateEntry($eintragId, $entry)
                ?? throw new \DomainException('Eintrag nicht gefunden.');
            $this->mergeTagsIntoPool($updated['tags'] ?? []);
            return $updated;
        });
    }

    /**
     * Validiert die Felder eines Ereignisses (Eintrags). Beteiligte und Tags sind
     * Listen (Badge-Felder); absender bleibt als abgeleitete Anzeige-Zeichenkette erhalten.
     * @param array<string, mixed> $data @return array<string, mixed>
     */
    private function validateEntryFields(array $data): array
    {
        $bereich = $data['bereich'] ?? null;
        if (!is_string($bereich) || !in_array($bereich, $this->bereiche->activeBereiche(), true))
        {
            throw new InvalidArgumentException('Der Bereich ist nicht zulässig.');
        }
        $entry = ['bereich' => $bereich];
        $art = $data['art'] ?? null;
        if ($art !== null && $art !== '' && (!is_string($art) || !in_array($art, self::ARTEN, true)))
        {
            throw new InvalidArgumentException('Die Eintragsart ist nicht zulässig.');
        }
        $entry['art'] = is_string($art) && $art !== '' ? $art : null;
        $beteiligte = self::normalizeStringList($data['beteiligte'] ?? null, 'beteiligte');
        if ($beteiligte === [] && is_string($data['absender'] ?? null) && trim($data['absender']) !== '')
        {
            // Legacy: einzelnes Absender-Feld wird als ein Beteiligter übernommen
            $beteiligte = self::normalizeStringList([$data['absender']], 'beteiligte');
        }
        $entry['beteiligte'] = $beteiligte;
        $entry['absender'] = substr(implode(', ', $beteiligte), 0, self::LIMITS['absender']);
        $entry['tags'] = self::normalizeStringList($data['tags'] ?? null, 'tags');
        foreach (['kurzinhalt', 'aktion'] as $field)
        {
            $value = $data[$field] ?? '';
            if (!is_string($value) || strlen($value) > self::LIMITS[$field])
            {
                throw new InvalidArgumentException('Ein Feld ist ungültig oder zu lang.');
            }
            $entry[$field] = $value;
        }
        $entry['digital'] = (bool)($data['digital'] ?? true);
        $entry['wichtig'] = (bool)($data['wichtig'] ?? false);
        $entry['mog'] = (bool)($data['mog'] ?? false);
        $terminStart = self::normalizeDateTime($data['termin_start'] ?? null);
        $terminEnde = self::normalizeDateTime($data['termin_ende'] ?? null);
        if (($terminStart === null) !== ($terminEnde === null))
        {
            throw new InvalidArgumentException('Zu einem Termin müssen Start und Ende angegeben werden.');
        }
        if ($terminStart !== null && $terminEnde <= $terminStart)
        {
            throw new InvalidArgumentException('Das Termin-Ende muss nach dem Termin-Start liegen.');
        }
        $entry['termin_start'] = $terminStart;
        $entry['termin_ende'] = $terminEnde;
        // Optionaler Betreff des Termins (aus dem Kalender-Overlay); leer -> null
        $terminTitel = $data['termin_titel'] ?? null;
        if ($terminTitel !== null && (!is_string($terminTitel) || strlen($terminTitel) > self::LIMITS['termin_titel']))
        {
            throw new InvalidArgumentException('Ein Feld ist ungültig oder zu lang.');
        }
        $terminTitel = is_string($terminTitel) ? trim($terminTitel) : null;
        $entry['termin_titel'] = $terminTitel === '' ? null : $terminTitel;
        return $entry;
    }

    /** @return list<string> */
    private static function normalizeStringList(mixed $value, string $field): array
    {
        if ($value === null || $value === '' || $value === [])
        {
            return [];
        }
        if (!is_array($value))
        {
            throw new InvalidArgumentException('Ein Feld ist ungültig oder zu lang.');
        }
        if (count($value) > self::LIST_LIMITS[$field])
        {
            throw new InvalidArgumentException('Zu viele Einträge in einem Listenfeld.');
        }
        $list = [];
        foreach ($value as $item)
        {
            if (!is_string($item) || trim($item) === '' || strlen($item) > self::LIST_ITEM_LIMITS[$field])
            {
                throw new InvalidArgumentException('Ein Feld ist ungültig oder zu lang.');
            }
            $trimmed = trim($item);
            if (!in_array($trimmed, $list, true))
            {
                $list[] = $trimmed;
            }
        }
        return $list;
    }

    /** @return list<array<string, mixed>> */
    public function listEntries(string $memberUid, int $sprechstundenId): array
    {
        // Lesen: jedes BR-Mitglied (Entscheidung 28.11.2026); Schreiben: Ersteller oder eingeladene Bearbeiter (addEntry).
        $this->assertBrMember($memberUid);
        $entries = $this->store->listEntriesForSprechstunde($sprechstundenId);
        foreach ($entries as $i => $entry)
        {
            $entries[$i]['anhaenge'] = $this->store->listAnhaengeForEintrag((int)$entry['id']);
        }
        // Ereignisse nach Eintrags-Typ (Bereich, konfigurierte Reihenfolge) sortiert, dann nach Anlage; unbekannte (archivierte) zuletzt
        $order = array_flip($this->bereiche->activeBereiche());
        usort($entries, static function (array $a, array $b) use ($order): int {
            $oa = $order[$a['bereich']] ?? 99;
            $ob = $order[$b['bereich']] ?? 99;
            return $oa === $ob ? ((int)$a['id'] <=> (int)$b['id']) : $oa <=> $ob;
        });
        return $entries;
    }

    /**
     * Volltextsuche über alle Sprechstunden („wann war das nochmal mit …“):
     * BR-Mitglieder durchsuchen Kurzinhalt, Aktion, Absender, Beteiligte und
     * Tags aller Einträge. Ergebnis gruppiert pro Sprechstunde (neueste zuerst),
     * jede Gruppe mit Sprechstunden-Metadaten und den treffenden Einträgen.
     * @return list<array{sprechstunde: array<string, mixed>, eintraege: list<array<string, mixed>>}>
     */
    public function suche(string $memberUid, string $q): array
    {
        $this->assertBrMember($memberUid);
        $q = trim($q);
        if (strlen($q) < 2)
        {
            throw new InvalidArgumentException('Die Suche benötigt mindestens 2 Zeichen.');
        }
        $gruppen = [];
        foreach ($this->store->searchEntries($q) as $row)
        {
            $spId = (int)$row['sprechstunden_id'];
            if (!isset($gruppen[$spId]))
            {
                $sp = $this->store->getById($spId);
                $gruppen[$spId] = [
                    'sprechstunde' => [
                        'id' => $spId,
                        'sprechstunde_date' => (string)($row['sprechstunde_date'] ?? ($sp['sprechstunde_date'] ?? '')),
                        'member_uid' => (string)($row['member_uid'] ?? ($sp['member_uid'] ?? '')),
                        'anlass' => (string)($row['anlass'] ?? ($sp['anlass'] ?? 'sonstiges')),
                        'start_time' => $sp['start_time'] ?? null,
                        'end_time' => $sp['end_time'] ?? null,
                        'bearbeiter' => $this->store->listEditorsForSprechstunde($spId),
                    ],
                    'eintraege' => [],
                ];
            }
            $entry = $row;
            $entry['anhaenge'] = $this->store->listAnhaengeForEintrag((int)$entry['id']);
            $gruppen[$spId]['eintraege'][] = $entry;
        }
        return array_values($gruppen);
    }

    /** @return array{beteiligte: list<string>, tags: list<string>, aktionen: list<string>} bekannte Werte für Badge-/Kombifelder */
    public function vorschlaege(string $memberUid): array
    {
        $this->assertBrMember($memberUid);
        return [
            'beteiligte' => $this->store->listAllBeteiligte(),
            'tags' => $this->store->listAllTags(),
            'aktionen' => $this->store->listAllAktionen(),
        ];
    }

    /** @return list<string> alle bekannten Tags über alle Fallakten (Vorschläge) */
    public function listAllFallTags(): array
    {
        return $this->store->listAllFallTags();
    }

    /**
     * Alle Tags aller Sprechstunden: konfigurierter Pool plus tatsächlich
     * verwendete Tags aus Einträgen und Fallakten. Das ist die eine kanonische
     * Vereinigung für Einstellungen (Tag-Verwaltung), Filter und Badge-Vorschläge.
     *
     * @return list<string>
     */
    public function alleTags(): array
    {
        $used = array_merge($this->store->listAllTags(), $this->store->listAllFallTags());
        if ($this->tagKonfig === null)
        {
            $clean = [];
            foreach ($used as $tag)
            {
                if (is_string($tag) && $tag !== '')
                {
                    $clean[$tag] = true;
                }
            }
            $list = array_keys($clean);
            sort($list, SORT_STRING | SORT_FLAG_CASE);
            return $list;
        }
        return $this->tagKonfig->vorschlaege($used);
    }

    /**
     * Tag-Verwaltung (Einstellungen): speichert den Pool und löscht die explizit
     * entfernten Tags zentral aus allen Einträgen und Fallakten aller Sprechstunden.
     * Darf nur über admin-geschützte Endpunkte aufgerufen werden (deny by default
     * liegt im AdminController). Validiert zuerst ohne Schreibwirkung; schlägt die
     * Validierung fehl, bleibt der Datenbestand unverändert.
     *
     * @param list<mixed> $tags neuer Tag-Pool
     * @param list<mixed> $geloeschte Tags, die in den Einstellungen entfernt wurden
     * @return array{tag_pool: list<string>, entfernte_tags: array<string, int>}
     */
    public function tagVerwaltungAktualisieren(array $tags, array $geloeschte): array
    {
        if ($this->tagKonfig === null)
        {
            throw new InvalidArgumentException('Die Tag-Verwaltung ist nicht konfiguriert.');
        }
        $pool = $this->tagKonfig->validatePool($tags);
        $clean = [];
        foreach ($geloeschte as $tag)
        {
            if (!is_string($tag) || trim($tag) === '' || strlen($tag) > TagKonfigurationService::MAX_ITEM)
            {
                throw new InvalidArgumentException('Ein Tag ist ungültig.');
            }
            $clean[trim($tag)] = true;
        }
        $entfernt = [];
        foreach (array_keys($clean) as $tag)
        {
            $entfernt[$tag] = $this->store->removeTagGlobal($tag);
        }
        return ['tag_pool' => $this->tagKonfig->speichernPool($pool), 'entfernte_tags' => $entfernt];
    }

    /** Erlaubte Statuswerte der Einzelfall-Akte. */
    public const FALL_STATUSES = ['offen', 'in_bearbeitung', 'erledigt'];

    /** Fachlich eingeschränkte Statusübergänge (gekapselt, nicht frei setzbar). */
    private const FALL_TRANSITIONS = [
        'offen' => ['in_bearbeitung', 'erledigt'],
        'in_bearbeitung' => ['erledigt'],
        'erledigt' => ['in_bearbeitung'],
    ];

    private const FALL_LIMITS = [
        'kontakt_name' => 255,
        'kontakt_tel' => 64,
        'kontakt_email' => 255,
        'betriebszugehoerigkeit' => 64,
        'einsaetze' => 255,
        'buero' => 64,
        'einsatzbegleitung' => 255,
        'thema' => 500,
        'weiterleiten_an' => 255,
        'uebergeben_an' => 255,
        'notiz' => 4000,
        'information' => 4000,
        'bisherige_massnahmen' => 4000,
        'massnahmen' => 4000,
    ];

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function createFall(string $memberUid, int $sprechstundenId, array $data): array
    {
        return $this->store->withSprechstundeLock($sprechstundenId, function () use ($memberUid, $sprechstundenId, $data): array
        {
            $this->assertCanEdit($memberUid, $sprechstundenId);
            $fall = $this->validateFallFields($data);
            $eintragId = $data['eintrag_id'] ?? null;
            if ($eintragId !== null && $eintragId !== '')
            {
                if (!is_numeric($eintragId) || !in_array((int)$eintragId, array_map(static fn(array $e): int => (int)$e['id'], $this->store->listEntriesForSprechstunde($sprechstundenId)), true))
                {
                    throw new InvalidArgumentException('Der verknüpfte Eintrag gehört nicht zu dieser Sprechstunde.');
                }
                $fall['eintrag_id'] = (int)$eintragId;
            }
            else
            {
                $fall['eintrag_id'] = null;
            }
            $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $fall['status'] = 'offen';
            $fall['mog'] = (bool)($data['mog'] ?? false);
            $fall['tags'] = array_key_exists('tags', $data) ? $this->validateTags($data['tags']) : [];
            $fall['statusverlauf'] = [];
            $fall['eintrag_ids'] = [];
            $fall['eintrag_verlauf'] = [];
            // Verknüpfung zur Sprechstunde: Liste, startet mit der anlegenden Sprechstunde
            $fall['sprechstunden_ids'] = [$sprechstundenId];
            if ($fall['eintrag_id'] !== null)
            {
                $entry = $this->store->getEntryById((int)$fall['eintrag_id']);
                if ($entry !== null)
                {
                    $fall['eintrag_ids'] = [(int)$entry['id']];
                    $fall['eintrag_verlauf'] = [$this->entryVerlaufSnapshot($entry, $now)];
                }
            }
            $fall['created_at'] = $now;
            $fall['updated_at'] = $now;
            $storedFall = $this->store->insertFall($sprechstundenId, $fall);
            $this->mergeTagsIntoPool($storedFall['tags'] ?? []);
            return $storedFall;
        });
    }

    /** @return list<array<string, mixed>> */
    public function listFaelle(string $memberUid, int $sprechstundenId): array
    {
        $this->assertBrMember($memberUid);
        return $this->store->listFaelleForSprechstunde($sprechstundenId);
    }

    /** @return list<array<string, mixed>> */
    public function listAllFaelle(string $memberUid): array
    {
        $this->assertBrMember($memberUid);
        return $this->store->listAllFaelle();
    }

    /**
     * Setzt die MoG-Markierung (Monatsgespräch) eines Eintrags. Nur Ersteller
     * oder eingeladene Bearbeiter der zugehörigen Sprechstunde dürfen markieren.
     * @return array<string, mixed> der aktualisierte Eintrag
     */
    public function setEntryMog(string $memberUid, int $eintragId, bool $mog): array
    {
        $existing = $this->store->getEntryById($eintragId);
        if ($existing === null)
        {
            throw new SprechstundenAccessDeniedException('Nur der Ersteller oder eingeladene Bearbeiter dürfen diese Sprechstunde bearbeiten.');
        }
        $sprechstundenId = (int)$existing['sprechstunden_id'];
        return $this->store->withSprechstundeLock($sprechstundenId, function () use ($memberUid, $sprechstundenId, $eintragId, $mog): array
        {
            $this->assertCanEdit($memberUid, $sprechstundenId);
            $updated = $this->store->updateEntry($eintragId, ['mog' => $mog])
                ?? throw new \DomainException('Eintrag nicht gefunden.');
            return $updated;
        });
    }

    /**
     * Setzt die MoG-Markierung (Monatsgespräch) eines Einzelfalls.
     * @return array<string, mixed> der aktualisierte Fall
     */
    public function setFallMog(string $memberUid, int $fallId, bool $mog): array
    {
        $existing = $this->assertFallAccess($memberUid, $fallId);
        $work = function () use ($fallId, $mog): array
        {
            return $this->store->updateFall($fallId, [
                'mog' => $mog,
                'updated_at' => new DateTimeImmutable('now', new DateTimeZone('UTC')),
            ]);
        };
        if ($existing['sprechstunden_id'] !== null)
        {
            return $this->store->withSprechstundeLock((int)$existing['sprechstunden_id'], $work);
        }
        return $work();
    }

    /**
     * MoG-Liste für das Monatsgespräch zwischen BR und GF: alle mit MoG
     * markierten Einträge und Einzelfälle (lesender Zugriff für BR-Mitglieder).
     * @return array{eintraege: list<array<string, mixed>>, faelle: list<array<string, mixed>>}
     */
    public function listMog(string $memberUid): array
    {
        $this->assertBrMember($memberUid);
        return [
            'eintraege' => $this->store->listMogEntries(),
            'faelle' => $this->store->listMogFaelle(),
        ];
    }

    /** @param array<string, mixed> $changes @return array<string, mixed> */
    public function updateFall(string $memberUid, int $fallId, array $changes): array
    {
        $existing = $this->assertFallAccess($memberUid, $fallId);
        $work = function () use ($memberUid, $fallId, $changes): array
        {
            $fall = $this->assertFallAccess($memberUid, $fallId);
            // Bookmarks sind Tags: Legacy-Bookmarks-Feld wird in die Tags zusammengeführt
            if (array_key_exists('bookmarks', $changes))
            {
                $extra = [];
                if (is_string($changes['bookmarks']))
                {
                    foreach (preg_split('/[,;\n]+/u', $changes['bookmarks']) ?: [] as $b)
                    {
                        $b = trim((string)$b);
                        if ($b !== '')
                        {
                            $extra[] = $b;
                        }
                    }
                }
                $base = is_array($changes['tags'] ?? null) ? $changes['tags'] : (is_array($fall['tags'] ?? null) ? $fall['tags'] : []);
                $changes['tags'] = array_merge($base, $extra);
                unset($changes['bookmarks']);
            }
            $allowed = array_keys(self::FALL_LIMITS);
            $filtered = [];
            foreach ($allowed as $field)
            {
                if (array_key_exists($field, $changes))
                {
                    $filtered[$field] = $changes[$field];
                }
            }
            $validated = array_intersect_key($this->validateFallFields($filtered), $filtered);
            if (array_key_exists('tags', $changes))
            {
                $validated['tags'] = $this->validateTags($changes['tags']);
            }
            if (array_key_exists('mog', $changes))
            {
                $validated['mog'] = (bool)$changes['mog'];
            }
            $validated['updated_at'] = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $updatedFall = $this->store->updateFall((int)$fall['id'], $validated);
            $this->mergeTagsIntoPool($updatedFall['tags'] ?? []);
            return $updatedFall;
        };
        if ($existing['sprechstunden_id'] !== null)
        {
            return $this->store->withSprechstundeLock((int)$existing['sprechstunden_id'], $work);
        }
        return $work();
    }

    public function setFallStatus(string $memberUid, int $fallId, string $status): array
    {
        $existing = $this->assertFallAccess($memberUid, $fallId);
        $work = function () use ($memberUid, $fallId, $status): array
        {
            $fall = $this->assertFallAccess($memberUid, $fallId);
            if (!in_array($status, self::FALL_STATUSES, true))
            {
                throw new InvalidArgumentException('Der Status ist nicht zulässig.');
            }
            $current = (string)$fall['status'];
            if (!in_array($status, self::FALL_TRANSITIONS[$current] ?? [], true))
            {
                throw new InvalidArgumentException('Dieser Statusübergang ist nicht zulässig.');
            }
            $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $verlauf = is_array($fall['statusverlauf'] ?? null) ? $fall['statusverlauf'] : [];
            $verlauf[] = [
                'status' => $status,
                'actor_uid' => $memberUid,
                'changed_at' => $now->format(DATE_ATOM),
            ];
            return $this->store->updateFall((int)$fall['id'], [
                'status' => $status,
                'statusverlauf' => $verlauf,
                'updated_at' => $now,
            ]);
        };
        if ($existing['sprechstunden_id'] !== null)
        {
            return $this->store->withSprechstundeLock((int)$existing['sprechstunden_id'], $work);
        }
        return $work();
    }

    /**
     * Verknüpft einen Eintrag und/oder eine Sprechstunde mit einer Fallakte
     * (idempotent, ohne Duplikate). Die Verknüpfung zur Sprechstunde kommt über die
     * Sprechstunde, aus der geöffnet wird: Wird ein alter Einzelfall aus einer neuen
     * Sprechstunde geöffnet, wird diese zur Verknüpfungsliste (sprechstunden_ids)
     * hinzugefügt. Dabei wandern Maßnahmen aus älteren Sprechstunden nach
     * "Bisherige Maßnahmen" (massnahmen wird dafür geleert). Analog wird der
     * verknüpfte Eintrag in eintrag_ids/eintrag_verlauf aufgenommen.
     *
     * @return array<string, mixed> die aktualisierte Fallakte
     */
    public function assignEntryToFall(string $memberUid, ?int $eintragId, int $fallId, ?int $sprechstundenId = null): array
    {
        $fall = $this->assertFallAccess($memberUid, $fallId);
        if ($eintragId === null && $sprechstundenId === null)
        {
            throw new InvalidArgumentException('Es muss ein Eintrag oder eine Sprechstunde verknüpft werden.');
        }
        $entry = $eintragId !== null ? $this->store->getEntryById($eintragId) : null;
        if ($eintragId !== null && $entry === null)
        {
            throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen Fälle bearbeiten.');
        }
        $spId = $sprechstundenId ?? ($entry !== null ? (int)$entry['sprechstunden_id'] : null);
        if ($sprechstundenId !== null)
        {
            $this->assertCanEdit($memberUid, $sprechstundenId);
            if ($entry !== null && (int)$entry['sprechstunden_id'] !== $sprechstundenId)
            {
                throw new InvalidArgumentException('Der Eintrag gehört nicht zu dieser Sprechstunde.');
            }
        }
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        // Verknüpfungsliste der Sprechstunden (sprechstunden_id bleibt die Ursprungs-Sprechstunde)
        $spIds = array_map('intval', is_array($fall['sprechstunden_ids'] ?? null) ? $fall['sprechstunden_ids'] : []);
        if ($fall['sprechstunden_id'] !== null)
        {
            $spIds[] = (int)$fall['sprechstunden_id'];
        }
        $spIds = array_values(array_unique($spIds));
        $neueSprechstunde = $spId !== null && !in_array($spId, $spIds, true);
        if ($neueSprechstunde)
        {
            $spIds[] = $spId;
        }
        $changes = [
            'sprechstunden_ids' => $spIds,
            'updated_at' => $now,
        ];
        if ($neueSprechstunde)
        {
            // Maßnahmen aus älteren Sprechstunden wandern nach "Bisherige Maßnahmen"
            $massnahmen = trim((string)($fall['massnahmen'] ?? ''));
            if ($massnahmen !== '')
            {
                $bisherige = trim((string)($fall['bisherige_massnahmen'] ?? ''));
                $changes['bisherige_massnahmen'] = $bisherige === '' ? $massnahmen : $bisherige . "\n" . $massnahmen;
                $changes['massnahmen'] = '';
            }
        }
        if ($entry !== null)
        {
            $ids = array_map('intval', is_array($fall['eintrag_ids'] ?? null) ? $fall['eintrag_ids'] : []);
            if (!in_array($eintragId, $ids, true))
            {
                $ids[] = $eintragId;
            }
            // Chronologischer Verlauf: Text des Eintrags mit Datum bleibt in der Fallakte erhalten
            $verlauf = is_array($fall['eintrag_verlauf'] ?? null) ? $fall['eintrag_verlauf'] : [];
            $found = false;
            foreach ($verlauf as $i => $v)
            {
                if (isset($v['eintrag_id']) && (int)$v['eintrag_id'] === $eintragId)
                {
                    $verlauf[$i]['removed'] = false;
                    $verlauf[$i]['kurzinhalt'] = (string)($entry['kurzinhalt'] ?? ($v['kurzinhalt'] ?? ''));
                    $verlauf[$i]['bereich'] = (string)($entry['bereich'] ?? ($v['bereich'] ?? ''));
                    $verlauf[$i]['aktion'] = (string)($entry['aktion'] ?? ($v['aktion'] ?? ''));
                    $verlauf[$i]['verknuepft_am'] = $now->format(DATE_ATOM);
                    $found = true;
                }
            }
            if (!$found)
            {
                $verlauf[] = $this->entryVerlaufSnapshot($entry, $now);
            }
            $changes['eintrag_ids'] = $ids;
            $changes['eintrag_verlauf'] = $verlauf;
        }
        return $this->store->updateFall((int)$fall['id'], $changes);
    }

    /**
     * Chronologischer Verlauf aller verknüpften und ehemals verknüpften
     * Sprechstundenbucheinträge der Fallakte (lesend: jedes BR-Mitglied).
     * @return list<array<string, mixed>>
     */
    public function listFallVerlauf(string $memberUid, int $fallId): array
    {
        $this->assertBrMember($memberUid);
        $fall = $this->store->getFallById($fallId);
        if ($fall === null)
        {
            throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen Fälle bearbeiten.');
        }
        $verlauf = is_array($fall['eintrag_verlauf'] ?? null) ? $fall['eintrag_verlauf'] : [];
        usort($verlauf, static function (array $a, array $b): int {
            $da = (string)($a['datum'] ?? '');
            $db = (string)($b['datum'] ?? '');
            if ($da !== $db)
            {
                return $da <=> $db;
            }
            return (string)($a['verknuepft_am'] ?? '') <=> (string)($b['verknuepft_am'] ?? '');
        });
        return array_values($verlauf);
    }

    /** Snapshot eines Sprechstundenbucheintrags für den chronologischen Fallverlauf. @return array<string, mixed> */
    private function entryVerlaufSnapshot(array $entry, DateTimeImmutable $now): array
    {
        $datum = '';
        $sp = $this->store->getById((int)($entry['sprechstunden_id'] ?? 0));
        if (is_array($sp) && !empty($sp['sprechstunde_date']))
        {
            $datum = (string)$sp['sprechstunde_date'];
        }
        elseif (!empty($entry['created_at']))
        {
            $datum = $entry['created_at'] instanceof \DateTimeInterface
                ? $entry['created_at']->format('Y-m-d')
                : substr((string)$entry['created_at'], 0, 10);
        }
        return [
            'eintrag_id' => (int)$entry['id'],
            'sprechstunden_id' => isset($entry['sprechstunden_id']) ? (int)$entry['sprechstunden_id'] : null,
            'bereich' => (string)($entry['bereich'] ?? ''),
            'aktion' => (string)($entry['aktion'] ?? ''),
            'kurzinhalt' => (string)($entry['kurzinhalt'] ?? ''),
            'datum' => $datum,
            'verknuepft_am' => $now->format(DATE_ATOM),
            'removed' => false,
        ];
    }

    /** @return list<array<string, mixed>> mit der Fallakte verknüpften Einträge (lesend: jedes BR-Mitglied) */
    public function listFallEntries(string $memberUid, int $fallId): array
    {
        $this->assertBrMember($memberUid);
        $fall = $this->store->getFallById($fallId);
        if ($fall === null)
        {
            throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen Fälle bearbeiten.');
        }
        $entries = [];
        foreach ((array)($fall['eintrag_ids'] ?? []) as $eintragId)
        {
            $entry = $this->store->getEntryById((int)$eintragId);
            if ($entry !== null)
            {
                $entries[] = $entry;
            }
        }
        return $entries;
    }

    /** @return list<string> deduplizierte, getrimmte Tags */
    private function validateTags(mixed $tags): array
    {
        if (!is_array($tags))
        {
            throw new InvalidArgumentException('Tags müssen eine Liste sein.');
        }
        $clean = [];
        foreach ($tags as $tag)
        {
            if (!is_string($tag) || trim($tag) === '' || strlen($tag) > 64)
            {
                throw new InvalidArgumentException('Ein Tag ist ungültig.');
            }
            $clean[] = trim($tag);
        }
        if (count($clean) > self::LIST_ITEM_LIMITS['tags'])
        {
            throw new InvalidArgumentException('Zu viele Tags.');
        }
        return array_values(array_unique($clean));
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function validateFallFields(array $data): array
    {
        $fall = [];
        foreach (self::FALL_LIMITS as $field => $limit)
        {
            $value = $data[$field] ?? '';
            if (!is_string($value) || strlen($value) > $limit)
            {
                throw new InvalidArgumentException('Ein Feld ist ungültig oder zu lang.');
            }
            $fall[$field] = $value;
        }
        if ($fall['kontakt_email'] !== '' && filter_var($fall['kontakt_email'], FILTER_VALIDATE_EMAIL) === false)
        {
            throw new InvalidArgumentException('Die E-Mail-Adresse ist ungültig.');
        }
        return $fall;
    }

    /**
     * Fallakten gehören dem Gremium: an eine Sprechstunde gebundene Akten
     * folgen deren Schreibrecht (Ersteller/Bearbeiter); von der Ursprungs-
     * sprechstunde entkoppelte Akten darf jedes aktuelle BR-Mitglied fortführen.
     * @return array<string, mixed>
     */
    private function assertFallAccess(string $memberUid, int $fallId): array
    {
        $this->assertBrMember($memberUid);
        $fall = $this->store->getFallById($fallId);
        if ($fall === null)
        {
            throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen Fälle bearbeiten.');
        }
        if ($fall['sprechstunden_id'] !== null)
        {
            $this->assertCanEdit($memberUid, (int)$fall['sprechstunden_id']);
        }
        return $fall;
    }

    /**
     * DPA-Verlängerung (Eintragsart dpa_veraengerung): erfasst „bitte um weitere
     * Absicherung ergänzen" über den öffentlichen V1-Vertrag direkt im offenen
     * DPA-Fall der Assistenzkraft und legt den Sprechstundeneintrag an. BR-only;
     * ohne erreichbaren Vertrag (fail-closed null) wird kein Eintrag angelegt.
     *
     * @return array<string, mixed> der gespeicherte Eintrag
     */
    public function addDpaVerlaengerung(string $memberUid, int $sprechstundenId, string $asUid, string $notiz, ?string $bereich = null): array
    {
        if ($this->users === null || $this->dpaGateway === null)
        {
            throw new DomainException('Die DPA-Verlängerung ist ohne angebundene DPA-Fallsteuerung nicht verfügbar.');
        }
        return $this->store->withSprechstundeLock($sprechstundenId, function () use ($memberUid, $sprechstundenId, $asUid, $notiz, $bereich): array
        {
            $this->assertCanEdit($memberUid, $sprechstundenId);
            $asUid = trim($asUid);
            $notiz = trim($notiz);
            if ($asUid === '' || strlen($asUid) > 64)
            {
                throw new InvalidArgumentException('Die betroffene Assistenzkraft ist ungültig.');
            }
            if ($notiz === '' || strlen($notiz) > self::LIMITS['kurzinhalt'])
            {
                throw new InvalidArgumentException('Die Notiz ist ungültig oder zu lang.');
            }
            $user = $this->users->get($asUid);
            if ($user === null || !$user->isEnabled())
            {
                throw new InvalidArgumentException('Die betroffene Person muss ein aktives natives Benutzerkonto besitzen.');
            }
            $result = $this->dpaGateway->requestExtension($asUid, $notiz);
            if ($result === null)
            {
                throw new InvalidArgumentException('Für diese Person ist kein offener DPA-Fall vorhanden oder die DPA-Fallsteuerung ist nicht verfügbar.');
            }
            $entry = $this->validateEntryFields([
                'bereich' => $bereich ?? ($this->bereiche->activeBereiche()[0] ?? ''),
                'art' => 'dpa_veraengerung',
                'beteiligte' => [$asUid],
                'tags' => [],
                'kurzinhalt' => $notiz,
                'aktion' => 'DPA-Verlängerung erfasst (Fall #' . (int)$result['case_id'] . ', gültig ab ' . (string)$result['applies_month'] . ')',
                'digital' => true,
                'wichtig' => false,
                'mog' => false,
            ]);
            $entry['kalender_event_uid'] = null;
            $entry['created_at'] = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            return $this->store->insertEntry($sprechstundenId, $entry);
        });
    }

    private function assertBrMember(string $memberUid): void
    {
        if (!$this->access->isBrMember($memberUid))
        {
            throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen Sprechstunden erfassen.');
        }
    }

    public function assertBrMembership(string $memberUid): void
    {
        $this->assertBrMember($memberUid);
    }

    private function assertOwnSprechstunde(string $memberUid, int $sprechstundenId): void
    {
        $this->assertBrMember($memberUid);
        $sprechstunde = $this->store->getById($sprechstundenId);
        if ($sprechstunde === null || ($sprechstunde['member_uid'] ?? null) !== $memberUid)
        {
            throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen Sprechstunden erfassen.');
        }
    }

    private static function normalizeDate(string $date): string
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date)
        {
            throw new InvalidArgumentException('Das Datum muss im Format JJJJ-MM-TT angegeben werden.');
        }
        return $date;
    }

    /** Parst ISO-8601-/SQL-Zeitstempel aus Requestdaten (inkl. Millisekunden und Z); null/leer ergibt null. */
    public static function normalizeDateTime(mixed $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '')
        {
            return null;
        }
        if ($value instanceof DateTimeImmutable)
        {
            return $value->setTimezone(new DateTimeZone('UTC'));
        }
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:?\d{2})?$/', $value) !== 1)
        {
            throw new InvalidArgumentException('Der Termin ist ungültig.');
        }
        $parsed = DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s.vP', $value)
            ?: DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s.v\Z', $value)
            ?: DateTimeImmutable::createFromFormat(DATE_ATOM, $value)
            ?: DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s\Z', $value)
            ?: DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s', $value)
            ?: DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $value)
            ?: DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value)
            ?: DateTimeImmutable::createFromFormat('Y-m-d H:i', $value);
        if ($parsed === false)
        {
            throw new InvalidArgumentException('Der Termin ist ungültig.');
        }
        return $parsed->setTimezone(new DateTimeZone('UTC'));
    }

    private static function assertValidTimes(mixed $startTime, mixed $endTime): void
    {
        foreach ([$startTime, $endTime] as $time)
        {
            if (!is_string($time) || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1)
            {
                throw new InvalidArgumentException('Die Uhrzeit muss im Format SS:MM angegeben werden.');
            }
        }
        if (strcmp((string)$endTime, (string)$startTime) <= 0)
        {
            throw new InvalidArgumentException('Die Endzeit muss nach der Startzeit liegen.');
        }
    }
}
