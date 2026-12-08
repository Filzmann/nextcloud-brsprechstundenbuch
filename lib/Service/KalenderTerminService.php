<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use InvalidArgumentException;
use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;

/**
 * Überträgt einen Termin aus einem Sprechstunden-Eintrag über das Overflow-Formular
 * in den Nextcloud-Kalender des ausführenden Nutzers. Nur Ersteller oder
 * eingeladene Bearbeiter dürfen übertragen; die Event-UID wird am Eintrag vermerkt.
 */
final class KalenderTerminService
{
    public const MAX_SUMMARY = 255;
    public const MAX_DESCRIPTION = 4000;

    public function __construct(
        private SprechstundenService $sprechstunden,
        private SprechstundenStore $store,
        private CalendarGateway $calendar,
    )
    {
    }

    /** @param array<string, mixed> $data summary?, description?, start?, ende? @return array{event: array<string, mixed>, eintrag: array<string, mixed>} */
    public function createFromEntry(string $memberUid, int $eintragId, array $data): array
    {
        $existing = $this->store->getEntryById($eintragId);
        if ($existing === null)
        {
            throw new SprechstundenAccessDeniedException('Nur der Ersteller oder eingeladene Bearbeiter dürfen diese Sprechstunde bearbeiten.');
        }
        return $this->store->withSprechstundeLock((int)$existing['sprechstunden_id'], function () use ($memberUid, $eintragId, $data): array
        {
            $entry = $this->store->getEntryById($eintragId);
            if ($entry === null)
            {
                throw new SprechstundenAccessDeniedException('Nur der Ersteller oder eingeladene Bearbeiter dürfen diese Sprechstunde bearbeiten.');
            }
            $this->sprechstunden->assertCanEdit($memberUid, (int)$entry['sprechstunden_id']);

            $summary = trim((string)($data['summary'] ?? ''));
            if ($summary === '')
            {
                $summary = trim((string)($entry['kurzinhalt'] ?? ''));
            }
            if ($summary === '')
            {
                $summary = 'Sprechstunden-Termin';
            }
            if (strlen($summary) > self::MAX_SUMMARY)
            {
                throw new InvalidArgumentException('Der Betreff ist zu lang.');
            }
            $description = (string)($data['description'] ?? '');
            if (strlen($description) > self::MAX_DESCRIPTION)
            {
                throw new InvalidArgumentException('Die Beschreibung ist zu lang.');
            }
            $start = SprechstundenService::normalizeDateTime($data['start'] ?? null)
                ?? SprechstundenService::normalizeDateTime($entry['termin_start'] ?? null);
            if ($start === null)
            {
                throw new InvalidArgumentException('Zum Kalendertermin muss ein Start angegeben werden.');
            }
            $ende = SprechstundenService::normalizeDateTime($data['ende'] ?? null)
                ?? SprechstundenService::normalizeDateTime($entry['termin_ende'] ?? null)
                ?? $start->modify('+1 hour');
            if ($ende <= $start)
            {
                throw new InvalidArgumentException('Das Termin-Ende muss nach dem Termin-Start liegen.');
            }
            $calendarUri = trim((string)($data['calendar_uri'] ?? ''));
            $calendarUri = $calendarUri === '' ? null : $calendarUri;
            if ($calendarUri !== null)
            {
                $writable = array_column($this->calendar->listWritableCalendars($memberUid), 'uri');
                if (!in_array($calendarUri, $writable, true))
                {
                    throw new InvalidArgumentException('Der gewählte Kalender ist nicht verfügbar oder nicht beschreibbar.');
                }
            }
            $event = $this->calendar->createEvent($memberUid, $summary, $description, $start, $ende, $calendarUri);
            $this->store->setEntryKalenderEventUid($eintragId, $event['event_uid']);
            // Betreff am Eintrag persistieren, damit die Lese-Ansicht den Termin als
            // "dd.mm.YY HH:ii <Titel>" anzeigen kann, ohne den Kalender abzufragen
            $updated = $this->store->setEntryTerminTitel($eintragId, $summary) ?? $entry;
            return ['event' => $event, 'eintrag' => $updated];
        });
    }

    /**
     * Ziel-Kalender-Auswahl für das Overlay: eigene beschreibbare Kalender (inkl. geteilter).
     * Nur für BR-Mitglieder (fail-closed).
     * @return list<array{uri: string, display_name: string, shared: bool}>
     */
    public function listCalendars(string $memberUid): array
    {
        $this->sprechstunden->assertBrMembership($memberUid);
        return $this->calendar->listWritableCalendars($memberUid);
    }
}
