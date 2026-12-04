<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCP\Calendar\ICalendar;
use OCP\Calendar\ICalendarIsShared;
use OCP\Calendar\ICalendarIsWritable;
use OCP\Calendar\ICreateFromString;
use OCP\Calendar\IManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Native Nextcloud-Kalender-Schreibzugriff über die öffentliche OCP-API:
 * Kalender des anfragenden Nutzers über IManager::getCalendarsForPrincipal,
 * Event als VEVENT (ICS) über ICreateFromString::createFromString im persönlichen
 * Kalender. Kein direkter CalDAV-/Tabellenzugriff.
 */
class CalendarGateway
{
    public function __construct(
        private IManager $calendarManager,
        private LoggerInterface $logger,
    )
    {
    }

    /**
     * Listet die beschreibbaren Kalender des Nutzers (inkl. geteilter) für die Ziel-Auswahl.
     * Persönlicher Kalender zuerst, dann alphabetisch.
     * @return list<array{uri: string, display_name: string, shared: bool}>
     */
    public function listWritableCalendars(string $uid): array
    {
        $principalUri = 'principals/users/' . $uid;
        try
        {
            $calendars = $this->calendarManager->getCalendarsForPrincipal($principalUri);
        }
        catch (Throwable $error)
        {
            $this->logger->warning('Kalenderliste nicht verfügbar', [
                'app' => 'brsprechstundenbuch',
                'exceptionClass' => $error::class,
            ]);
            return [];
        }
        $list = [];
        foreach ($calendars as $calendar)
        {
            if (!$calendar instanceof ICalendar || !$calendar instanceof ICreateFromString)
            {
                continue;
            }
            if ($calendar instanceof ICalendarIsWritable && !$calendar->isWritable())
            {
                continue;
            }
            $list[] = [
                'uri' => $calendar->getUri(),
                'display_name' => (string)($calendar->getDisplayName() ?? $calendar->getUri()),
                'shared' => $calendar instanceof ICalendarIsShared && $calendar->isShared(),
                'color' => (string)($calendar->getDisplayColor() ?? ''),
            ];
        }
        usort($list, static function (array $a, array $b): int {
            if ($a['uri'] === 'personal') return -1;
            if ($b['uri'] === 'personal') return 1;
            return strcasecmp($a['display_name'], $b['display_name']);
        });
        return $list;
    }

    /**
     * Legt ein Event im gewählten (oder persönlichen) Kalender des Nutzers an.
     * @return array{calendar_uri: string, event_uid: string}
     */
    public function createEvent(string $uid, string $summary, string $description, DateTimeImmutable $start, DateTimeImmutable $end, ?string $calendarUri = null): array
    {
        $principalUri = 'principals/users/' . $uid;
        $target = $this->pickWritableCalendar($principalUri, $calendarUri);
        if ($target === null)
        {
            throw new KalenderEventException('Der gewählte Kalender ist nicht verfügbar oder nicht beschreibbar.');
        }
        $eventUid = bin2hex(random_bytes(16)) . '@brsprechstundenbuch';
        $ics = self::buildVevent($eventUid, $summary, $description, $start, $end);
        try
        {
            $target->createFromString($eventUid . '.ics', $ics);
        }
        catch (Throwable $error)
        {
            $this->logger->warning('Kalender-Event konnte nicht angelegt werden', [
                'app' => 'brsprechstundenbuch',
                'exceptionClass' => $error::class,
            ]);
            throw new KalenderEventException('Der Termin konnte nicht im Kalender angelegt werden.');
        }
        return ['calendar_uri' => $target->getUri(), 'event_uid' => $eventUid];
    }

    private function pickWritableCalendar(string $principalUri, ?string $wantedUri = null): ?ICreateFromString
    {
        try
        {
            $calendars = $this->calendarManager->getCalendarsForPrincipal($principalUri);
        }
        catch (Throwable $error)
        {
            $this->logger->warning('Kalenderliste nicht verfügbar', [
                'app' => 'brsprechstundenbuch',
                'exceptionClass' => $error::class,
            ]);
            return null;
        }
        $fallback = null;
        foreach ($calendars as $calendar)
        {
            if (!$calendar instanceof ICalendar)
            {
                continue;
            }
            if ($calendar instanceof ICalendarIsWritable && !$calendar->isWritable())
            {
                continue;
            }
            if (!$calendar instanceof ICreateFromString)
            {
                continue;
            }
            if ($wantedUri !== null && $wantedUri !== '')
            {
                if ($calendar->getUri() === $wantedUri)
                {
                    return $calendar;
                }
                continue;
            }
            if ($calendar->getUri() === 'personal')
            {
                return $calendar;
            }
            $fallback ??= $calendar;
        }
        return $wantedUri !== null && $wantedUri !== '' ? null : $fallback;
    }

    /** Baut ein valides VEVENT (RFC 5545) mit Escaping und 75-Octet-Faltung; Zeiten in UTC. */
    public static function buildVevent(string $eventUid, string $summary, string $description, DateTimeImmutable $start, DateTimeImmutable $end): string
    {
        $utc = new DateTimeZone('UTC');
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Filzmann//BR-Sprechstundenbuch//DE',
            'BEGIN:VEVENT',
            'UID:' . self::escapeText($eventUid),
            'DTSTAMP:' . (new DateTimeImmutable('now', $utc))->format('Ymd\THis\Z'),
            'DTSTART:' . $start->setTimezone($utc)->format('Ymd\THis\Z'),
            'DTEND:' . $end->setTimezone($utc)->format('Ymd\THis\Z'),
            'SUMMARY:' . self::escapeText($summary),
            'DESCRIPTION:' . self::escapeText($description),
            'END:VEVENT',
            'END:VCALENDAR',
        ];
        $folded = [];
        foreach ($lines as $line)
        {
            foreach (self::foldLine($line) as $foldedLine)
            {
                $folded[] = $foldedLine;
            }
        }
        return implode("\r\n", $folded) . "\r\n";
    }

    private static function escapeText(string $value): string
    {
        return str_replace(
            ['\\', ';', ',', "\n", "\r"],
            ['\\\\', '\\;', '\\,', '\\n', ''],
            $value,
        );
    }

    /** @return list<string> */
    private static function foldLine(string $line): array
    {
        if (strlen($line) <= 75)
        {
            return [$line];
        }
        $result = [];
        $current = '';
        foreach (preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char)
        {
            $limit = $current === '' ? 75 : 74;
            if (strlen($current) + strlen($char) > $limit)
            {
                $result[] = $current;
                $current = ' ' . $char;
            }
            else
            {
                $current .= $char;
            }
        }
        if ($current !== '')
        {
            $result[] = $current;
        }
        return $result;
    }
}
