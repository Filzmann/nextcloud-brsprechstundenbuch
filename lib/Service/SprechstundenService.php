<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;

/**
 * Fachlogik der Sprechstunden: Anlegen und Auflisten eigener Sprechstunden,
 * serverseitig auf BR-Mitglieder beschränkt (deny by default, fail-closed).
 */
final class SprechstundenService
{
    /** Konfigurierbare Bereiche der Sprechstunde (Spec: Post, Tel, E-Mail, Fax, Kopano, Besuch, TODOs). */
    public const BEREICHE = ['post', 'tel', 'email', 'fax', 'kopano', 'besuch', 'todo'];

    private const LIMITS = [
        'absender' => 255,
        'kurzinhalt' => 2000,
        'aktion' => 255,
    ];

    public function __construct(
        private SprechstundenAccessService $access,
        private SprechstundenStore $store,
        private BereichsKonfigurationService $bereiche,
    )
    {
    }

    /** @return array<string, mixed> */
    public function create(string $memberUid, string $date): array
    {
        $this->assertBrMember($memberUid);
        $normalized = self::normalizeDate($date);
        if ($this->store->existsForMemberDate($memberUid, $normalized))
        {
            throw new SprechstundenDuplicateException('Für dieses Datum existiert bereits eine Sprechstunde.');
        }
        return $this->store->insert([
            'member_uid' => $memberUid,
            'sprechstunde_date' => $normalized,
            'created_at' => new DateTimeImmutable('now', new DateTimeZone('UTC')),
        ]);
    }

    /**
     * Sichtbarkeit (fachliche Entscheidung Simon, 28.11.2026): Alle BR-Mitglieder
     * sehen alle Sprechstunden; Schreiben bleibt auf eigene Sprechstunden beschränkt.
     * @return list<array<string, mixed>>
     */
    public function listVisible(string $memberUid): array
    {
        $this->assertBrMember($memberUid);
        return $this->store->listAll();
    }

    /**
     * Manuelles Löschrecht (Entscheidung Simon, 28.11.2026): Das BR-Mitglied
     * kann eine eigene Sprechstunde samt Einträgen und Fällen vor Ablauf der
     * Retention-Frist löschen. Nur eigene Sprechstunden, fail-closed.
     */
    public function delete(string $memberUid, int $sprechstundenId): void
    {
        $this->assertOwnSprechstunde($memberUid, $sprechstundenId);
        $this->store->deleteSprechstunde($sprechstundenId);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function addEntry(string $memberUid, int $sprechstundenId, array $data): array
    {
        $this->assertOwnSprechstunde($memberUid, $sprechstundenId);
        $bereich = $data['bereich'] ?? null;
        if (!is_string($bereich) || !in_array($bereich, $this->bereiche->activeBereiche(), true))
        {
            throw new InvalidArgumentException('Der Bereich ist nicht zulässig.');
        }
        $entry = ['bereich' => $bereich];
        foreach (['absender', 'kurzinhalt', 'aktion'] as $field)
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
        $entry['created_at'] = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        return $this->store->insertEntry($sprechstundenId, $entry);
    }

    /** @return list<array<string, mixed>> */
    public function listEntries(string $memberUid, int $sprechstundenId): array
    {
        // Lesen: jedes BR-Mitglied (Entscheidung 28.11.2026); Schreiben: nur eigene Sprechstunde (addEntry).
        $this->assertBrMember($memberUid);
        return $this->store->listEntriesForSprechstunde($sprechstundenId);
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
        'bookmarks' => 2000,
        'massnahmen' => 4000,
    ];

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function createFall(string $memberUid, int $sprechstundenId, array $data): array
    {
        $this->assertOwnSprechstunde($memberUid, $sprechstundenId);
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
        $fall['created_at'] = $now;
        $fall['updated_at'] = $now;
        return $this->store->insertFall($sprechstundenId, $fall);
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

    /** @param array<string, mixed> $changes @return array<string, mixed> */
    public function updateFall(string $memberUid, int $fallId, array $changes): array
    {
        $fall = $this->assertOwnFall($memberUid, $fallId);
        $allowed = array_keys(self::FALL_LIMITS);
        $filtered = [];
        foreach ($allowed as $field)
        {
            if (array_key_exists($field, $changes))
            {
                $filtered[$field] = $changes[$field];
            }
        }
        $validated = $this->validateFallFields($filtered);
        $validated['updated_at'] = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        return $this->store->updateFall((int)$fall['id'], $validated);
    }

    public function setFallStatus(string $memberUid, int $fallId, string $status): array
    {
        $fall = $this->assertOwnFall($memberUid, $fallId);
        if (!in_array($status, self::FALL_STATUSES, true))
        {
            throw new InvalidArgumentException('Der Status ist nicht zulässig.');
        }
        $current = (string)$fall['status'];
        if (!in_array($status, self::FALL_TRANSITIONS[$current] ?? [], true))
        {
            throw new InvalidArgumentException('Dieser Statusübergang ist nicht zulässig.');
        }
        return $this->store->updateFall((int)$fall['id'], [
            'status' => $status,
            'updated_at' => new DateTimeImmutable('now', new DateTimeZone('UTC')),
        ]);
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

    /** @return array<string, mixed> */
    private function assertOwnFall(string $memberUid, int $fallId): array
    {
        $this->assertBrMember($memberUid);
        $fall = $this->store->getFallById($fallId);
        if ($fall === null)
        {
            throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen Sprechstunden erfassen.');
        }
        $sprechstunde = $this->store->getById((int)$fall['sprechstunden_id']);
        if ($sprechstunde === null || ($sprechstunde['member_uid'] ?? null) !== $memberUid)
        {
            throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen Sprechstunden erfassen.');
        }
        return $fall;
    }

    private function assertBrMember(string $memberUid): void
    {
        if (!$this->access->isBrMember($memberUid))
        {
            throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen Sprechstunden erfassen.');
        }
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
}
