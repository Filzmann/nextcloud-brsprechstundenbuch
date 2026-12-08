<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager { public function isInGroup($uid, $gid): bool; }
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Service\BereichsKonfigurationService;
    use OCA\BrSprechstundenbuch\Service\BrRoleGateway;
    use OCA\BrSprechstundenbuch\Service\CalendarGateway;
    use OCA\BrSprechstundenbuch\Service\KalenderEventException;
    use OCA\BrSprechstundenbuch\Service\KalenderTerminService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessDeniedException;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCA\BrSprechstundenbuch\Service\BrMembershipSnapshot;
    use OCP\IGroupManager;

    $gatewayWith = static function (?BrMembershipSnapshot $snapshot): BrRoleGateway {
        return new class($snapshot) extends BrRoleGateway {
            public function __construct(private ?BrMembershipSnapshot $snapshot) {}
            public function snapshot(): ?BrMembershipSnapshot { return $this->snapshot; }
        };
    };
    $groupsWith = static function (array $memberships): IGroupManager {
        return new class($memberships) implements IGroupManager {
            public function __construct(private array $memberships) {}
            public function isInGroup($uid, $gid): bool {
                return in_array([$uid, $gid], $this->memberships, true);
            }
        };
    };
    $validSnapshot = new BrMembershipSnapshot('br-mitglieder');
    $memberships = [['alice', 'br-mitglieder'], ['bob', 'br-mitglieder'], ['carol', 'br-mitglieder']];

    // Gateway-Fake: zeichnet Aufrufe auf und liefert eine Event-UID
    $fakeCalendar = static function (?Throwable $fail = null) use (&$calendarCalls): CalendarGateway {
        return new class($fail) extends CalendarGateway {
            public array $calls = [];
            public function __construct(private ?Throwable $fail) {}
            public function createEvent(string $uid, string $summary, string $description, DateTimeImmutable $start, DateTimeImmutable $end, ?string $calendarUri = null): array {
                $this->calls[] = ['uid' => $uid, 'summary' => $summary, 'description' => $description, 'start' => $start, 'end' => $end, 'calendar_uri' => $calendarUri];
                if ($this->fail !== null) throw $this->fail;
                return ['calendar_uri' => $calendarUri ?? 'personal', 'event_uid' => 'event-' . count($this->calls) . '@brsprechstundenbuch'];
            }
            public function listWritableCalendars(string $uid): array {
                return [
                    ['uri' => 'personal', 'display_name' => 'Persönlich', 'shared' => false, 'color' => '#0082c9'],
                    ['uri' => 'team', 'display_name' => 'Teamkalender', 'shared' => true, 'color' => '#ff8800'],
                ];
            }
        };
    };

    $setup = static function (InMemorySprechstundenStore $store, CalendarGateway $calendar) use ($gatewayWith, $groupsWith, $validSnapshot, $memberships): array {
        $access = new SprechstundenAccessService($gatewayWith($validSnapshot), $groupsWith($memberships));
        $sprechstunden = new SprechstundenService($access, $store, new BereichsKonfigurationService(new FakeAppConfig(), new InMemorySprechstundenStore()), new \OCA\BrSprechstundenbuch\Service\AnhangLifecycleService($store, new \OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage()));
        return [new KalenderTerminService($sprechstunden, $store, $calendar), $sprechstunden];
    };

    // Positiv: Termin aus dem Eintrag wird mit Kurzinhalt als Betreff in den Kalender übertragen, UID am Eintrag vermerkt
    $store = new InMemorySprechstundenStore();
    $calendar = $fakeCalendar();
    [$kalender, $sprechstunden] = $setup($store, $calendar);
    $spId = (int)$sprechstunden->create('alice', '2026-11-30')['id'];
    $entry = $sprechstunden->addEntry('alice', $spId, [
        'bereich' => 'besuch',
        'kurzinhalt' => 'Beratung zum Thema Urlaub',
        'termin_start' => '2026-12-01T10:00:00+00:00',
        'termin_ende' => '2026-12-01T10:30:00+00:00',
    ]);
    $eintragId = (int)$entry['id'];
    $result = $kalender->createFromEntry('alice', $eintragId, []);
    if (count($calendar->calls) !== 1) {
        throw new RuntimeException('Kalender-Gateway muss genau einmal aufgerufen werden.');
    }
    $call = $calendar->calls[0];
    if ($call['summary'] !== 'Beratung zum Thema Urlaub' || $call['start']->format('Y-m-d\TH:i:s\Z') !== '2026-12-01T10:00:00Z' || $call['end']->format('Y-m-d\TH:i:s\Z') !== '2026-12-01T10:30:00Z') {
        throw new RuntimeException('Termin-Daten müssen aus dem Eintrag vorbelegt werden.');
    }
    if (($result['event']['event_uid'] ?? null) === null || ($store->getEntryById($eintragId)['kalender_event_uid'] ?? null) !== $result['event']['event_uid']) {
        throw new RuntimeException('Event-UID muss am Eintrag vermerkt werden.');
    }
    // Der effektive Betreff (hier: Fallback Kurzinhalt) wird als termin_titel am Eintrag persistiert
    if (($store->getEntryById($eintragId)['termin_titel'] ?? null) !== 'Beratung zum Thema Urlaub') {
        throw new RuntimeException('termin_titel muss am Eintrag gespeichert werden (Fallback Kurzinhalt).');
    }
    if (($result['eintrag']['termin_titel'] ?? null) !== 'Beratung zum Thema Urlaub') {
        throw new RuntimeException('Rückgabe muss den gespeicherten termin_titel enthalten.');
    }

    // Override aus dem Overflow-Formular: eigene Zeiten und Beschreibung gewinnen
    $result2 = $kalender->createFromEntry('alice', $eintragId, [
        'summary' => 'Nachbesprechung',
        'description' => 'Protokoll besprechen',
        'start' => '2026-12-02T09:00:00+01:00',
        'ende' => '2026-12-02T09:45:00+01:00',
    ]);
    $call2 = $calendar->calls[1];
    if ($call2['summary'] !== 'Nachbesprechung' || $call2['start']->format('Y-m-d\TH:i:s\Z') !== '2026-12-02T08:00:00Z') {
        throw new RuntimeException('Überschriebene Zeiten müssen in UTC umgerechnet werden.');
    }
    if (($store->getEntryById($eintragId)['termin_titel'] ?? null) !== 'Nachbesprechung') {
        throw new RuntimeException('Neuer Betreff muss termin_titel am Eintrag aktualisieren.');
    }

    // Eintrag ohne Termin: Start muss geliefert werden
    $entryNoTermin = $sprechstunden->addEntry('alice', $spId, ['bereich' => 'todo', 'kurzinhalt' => 'Ohne Termin']);
    try {
        $kalender->createFromEntry('alice', (int)$entryNoTermin['id'], []);
        throw new RuntimeException('Ohne Termin-Start muss abgelehnt werden.');
    } catch (InvalidArgumentException) {
    }
    // Ende vor Start
    try {
        $kalender->createFromEntry('alice', $eintragId, ['start' => '2026-12-03T10:00:00Z', 'ende' => '2026-12-03T09:00:00Z']);
        throw new RuntimeException('Ende vor Start muss abgelehnt werden.');
    } catch (InvalidArgumentException) {
    }
    // Unbekannter Eintrag: fail-closed
    try {
        $kalender->createFromEntry('alice', 999999, ['start' => '2026-12-03T10:00:00Z']);
        throw new RuntimeException('Unbekannter Eintrag darf nicht bearbeitbar erscheinen.');
    } catch (SprechstundenAccessDeniedException) {
    }
    // Nicht-Bearbeiter (anderes BR-Mitglied): 403, kein Kalender-Aufruf
    $callsBefore = count($calendar->calls);
    try {
        $kalender->createFromEntry('carol', $eintragId, []);
        throw new RuntimeException('Nicht-Bearbeiter darf keinen Kalendertermin anlegen.');
    } catch (SprechstundenAccessDeniedException) {
    }
    if (count($calendar->calls) !== $callsBefore) {
        throw new RuntimeException('Verweigerter Übertrag darf den Kalender nicht verändern.');
    }
    // Eingeladener Bearbeiter darf übertragen
    $sprechstunden->inviteEditor('alice', $spId, 'bob');
    $kalender->createFromEntry('bob', $eintragId, []);
    if (count($calendar->calls) !== $callsBefore + 1 || $calendar->calls[$callsBefore]['uid'] !== 'bob') {
        throw new RuntimeException('Bearbeiter muss in seinem eigenen Kalender eintragen.');
    }

    // Gateway-Fehler: KalenderEventException, kein Eintrag-Update
    $store2 = new InMemorySprechstundenStore();
    $failCalendar = $fakeCalendar(new KalenderEventException('Der Termin konnte nicht im Kalender angelegt werden.'));
    [$kalender2, $sprechstunden2] = $setup($store2, $failCalendar);
    $spId2 = (int)$sprechstunden2->create('alice', '2026-12-02')['id'];
    $entry2 = $sprechstunden2->addEntry('alice', $spId2, ['bereich' => 'tel', 'kurzinhalt' => 'Rückruf', 'termin_start' => '2026-12-03T10:00:00Z', 'termin_ende' => '2026-12-03T10:15:00Z']);
    try {
        $kalender2->createFromEntry('alice', (int)$entry2['id'], []);
        throw new RuntimeException('Gateway-Fehler muss als KalenderEventException durchgereicht werden.');
    } catch (KalenderEventException) {
    }
    if (($store2->getEntryById((int)$entry2['id'])['kalender_event_uid'] ?? null) !== null) {
        throw new RuntimeException('Bei Fehler darf keine Event-UID am Eintrag stehen.');
    }

    // Ziel-Kalender: gültige URI wird an das Gateway durchgereicht und im Ergebnis gespiegelt
    $store3 = new InMemorySprechstundenStore();
    $calendar3 = $fakeCalendar();
    [$kalender3, $sprechstunden3] = $setup($store3, $calendar3);
    $spId3 = (int)$sprechstunden3->create('alice', '2026-12-05')['id'];
    $entry3 = $sprechstunden3->addEntry('alice', $spId3, ['bereich' => 'besuch', 'kurzinhalt' => 'Teamtermin', 'termin_start' => '2026-12-06T10:00:00Z', 'termin_ende' => '2026-12-06T11:00:00Z']);
    $result3 = $kalender3->createFromEntry('alice', (int)$entry3['id'], ['calendar_uri' => 'team']);
    $call3 = $calendar3->calls[0];
    if (($call3['calendar_uri'] ?? null) !== 'team' || $result3['event']['calendar_uri'] !== 'team') {
        throw new RuntimeException('Gewählter Kalender muss an createEvent durchgereicht werden.');
    }
    // Leere URI = Default (persönlich)
    $kalender3->createFromEntry('alice', (int)$entry3['id'], ['calendar_uri' => '  ']);
    $callLeer = $calendar3->calls[1];
    if (!array_key_exists('calendar_uri', $callLeer) || $callLeer['calendar_uri'] !== null) {
        throw new RuntimeException('Leere calendar_uri muss als null (Default) übergeben werden.');
    }
    // Fremde/unbekannte URI: 422 (InvalidArgumentException), kein Kalender-Aufruf, keine UID vermerkt
    $callsBefore3 = count($calendar3->calls);
    try {
        $kalender3->createFromEntry('alice', (int)$entry3['id'], ['calendar_uri' => 'fremd-verteilt']);
        throw new RuntimeException('Unbekannter Kalender darf nicht akzeptiert werden.');
    } catch (InvalidArgumentException) {
    }
    if (count($calendar3->calls) !== $callsBefore3) {
        throw new RuntimeException('Bei abgelehntem Kalender darf kein Event angelegt werden.');
    }
    // Kalenderliste: nur eigene beschreibbare Kalender, Nicht-Mitglied fail-closed
    $list = $kalender3->listCalendars('alice');
    if (count($list) !== 2 || $list[0]['uri'] !== 'personal' || $list[1]['shared'] !== true || $list[0]['color'] !== '#0082c9') {
        throw new RuntimeException('listCalendars muss die Gateway-Liste inkl. Farbe durchreichen.');
    }
    try {
        $kalender3->listCalendars('mallory');
        throw new RuntimeException('Nicht-BR-Mitglied darf keine Kalenderliste erhalten.');
    } catch (SprechstundenAccessDeniedException) {
    }

    // ICS-Aufbau: Escaping, UTC-Zeiten, Faltung auf 75 Octets
    $ics = CalendarGateway::buildVevent(
        'uid-1@brsprechstundenbuch',
        'Betreff, mit; Sonderzeichen\\ und' . "\n" . 'Zeilenumbruch',
        'Beschreibung',
        new DateTimeImmutable('2026-12-01T10:00:00+01:00'),
        new DateTimeImmutable('2026-12-01T10:30:00+01:00'),
    );
    if (!str_contains($ics, 'DTSTART:20261201T090000Z') || !str_contains($ics, 'DTEND:20261201T093000Z')) {
        throw new RuntimeException('ICS muss UTC-Zeiten (Z) enthalten.');
    }
    if (!str_contains($ics, 'SUMMARY:Betreff\\, mit\\; Sonderzeichen\\\\ und\\nZeilenumbruch')) {
        throw new RuntimeException('ICS muss RFC-5545-Escaping anwenden.');
    }
    foreach (explode("\r\n", $ics) as $line) {
        if (strlen($line) > 75) {
            throw new RuntimeException('ICS-Zeilen müssen auf 75 Octets gefaltet sein: ' . $line);
        }
    }
    if (!str_starts_with($ics, "BEGIN:VCALENDAR\r\n") || !str_ends_with($ics, "END:VCALENDAR\r\n")) {
        throw new RuntimeException('ICS muss VCALENDAR/VEVENT umschließen.');
    }

    echo "KalenderTerminServiceTest: OK\n";
}
