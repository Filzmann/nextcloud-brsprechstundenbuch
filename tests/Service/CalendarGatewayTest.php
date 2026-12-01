<?php

declare(strict_types=1);

namespace OCP\Calendar
{
    interface ICalendar
    {
        public function getUri(): string;
    }

    interface ICreateFromString extends ICalendar
    {
        public function createFromString(string $name, string $calendarData): void;
    }

    interface ICalendarIsWritable
    {
        public function isWritable(): bool;
    }

    interface IManager
    {
        public function getCalendarsForPrincipal(string $principalUri, array $calendarUris = []): array;
    }
}

namespace Psr\Log
{
    interface LoggerInterface
    {
        public function warning(string $message, array $context = []): void;
    }
}

namespace
{
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Service\CalendarGateway;
    use OCA\BrSprechstundenbuch\Service\KalenderEventException;
    use OCP\Calendar\ICalendarIsWritable;
    use OCP\Calendar\ICreateFromString;
    use OCP\Calendar\IManager;
    use Psr\Log\LoggerInterface;

    $calendar = static function (string $uri, bool $writable = true): ICreateFromString
    {
        return new class($uri, $writable) implements ICreateFromString, ICalendarIsWritable
        {
            public array $events = [];

            public function __construct(private string $uri, private bool $writable)
            {
            }

            public function getUri(): string
            {
                return $this->uri;
            }

            public function isWritable(): bool
            {
                return $this->writable;
            }

            public function createFromString(string $name, string $calendarData): void
            {
                $this->events[$name] = $calendarData;
            }
        };
    };
    $personal = $calendar('personal');
    $team = $calendar('team');
    $readonly = $calendar('readonly', false);
    $manager = new class([$personal, $team, $readonly]) implements IManager
    {
        public array $principals = [];

        public function __construct(private array $calendars)
        {
        }

        public function getCalendarsForPrincipal(string $principalUri, array $calendarUris = []): array
        {
            $this->principals[] = $principalUri;
            return $this->calendars;
        }
    };
    $logger = new class implements LoggerInterface
    {
        public function warning(string $message, array $context = []): void
        {
        }
    };
    $gateway = new CalendarGateway($manager, $logger);
    $start = new DateTimeImmutable('2026-12-01T10:00:00Z');
    $end = new DateTimeImmutable('2026-12-01T11:00:00Z');

    $result = $gateway->createEvent('synthetic-member', 'Synthetischer Termin', '', $start, $end, 'team');
    if ($result['calendar_uri'] !== 'team' || count($team->events) !== 1 || $personal->events !== [])
    {
        throw new RuntimeException('Ein ausdrücklich gewählter Kalender muss den persönlichen Kalender übersteuern.');
    }
    if ($manager->principals !== ['principals/users/synthetic-member'])
    {
        throw new RuntimeException('Die Auswahl darf nur Kalender des ausführenden Nutzers abfragen.');
    }

    foreach (['missing', 'readonly'] as $uri)
    {
        try
        {
            $gateway->createEvent('synthetic-member', 'Abgewiesen', '', $start, $end, $uri);
            throw new RuntimeException('Ein nicht verfügbares Ziel darf keinen anderen Kalender verändern.');
        }
        catch (KalenderEventException)
        {
        }
    }
    if (count($team->events) !== 1 || $personal->events !== [] || $readonly->events !== [])
    {
        throw new RuntimeException('Ein abgewiesenes Kalenderziel muss ohne Schreibzugriff bleiben.');
    }

    $default = $gateway->createEvent('synthetic-member', 'Persönlicher Termin', '', $start, $end);
    if ($default['calendar_uri'] !== 'personal' || count($personal->events) !== 1)
    {
        throw new RuntimeException('Ohne ausdrückliches Ziel bleibt der persönliche Kalender die Vorgabe.');
    }

    echo "CalendarGatewayTest: OK\n";
}
