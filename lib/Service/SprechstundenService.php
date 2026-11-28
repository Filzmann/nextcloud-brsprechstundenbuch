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

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function addEntry(string $memberUid, int $sprechstundenId, array $data): array
    {
        $this->assertOwnSprechstunde($memberUid, $sprechstundenId);
        $bereich = $data['bereich'] ?? null;
        if (!is_string($bereich) || !in_array($bereich, self::BEREICHE, true))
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
