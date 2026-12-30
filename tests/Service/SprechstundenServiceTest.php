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
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessDeniedException;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenDuplicateException;
    use OCA\BrSprechstundenbuch\Service\SprechstundenService;
    use OCA\BrSprechstundenbuch\Service\TagKonfigurationService;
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
    $serviceWith = static function (?BrMembershipSnapshot $snapshot, array $memberships, InMemorySprechstundenStore $store, ?TagKonfigurationService $tagKonfig = null) use ($gatewayWith, $groupsWith): SprechstundenService {
        $access = new SprechstundenAccessService($gatewayWith($snapshot), $groupsWith($memberships));
        return new SprechstundenService($access, $store, new BereichsKonfigurationService(new FakeAppConfig(), new InMemorySprechstundenStore()), new \OCA\BrSprechstundenbuch\Service\AnhangLifecycleService($store, new \OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage()), $tagKonfig);
    };

    $previewGroups = new class implements IGroupManager
    {
        public function isInGroup($uid, $gid): bool
        {
            return $gid === 'br-mitglieder' && in_array($uid, ['member', 'admin-member'], true);
        }
        public function isAdmin(string $uid): bool
        {
            return $uid === 'admin-member';
        }
    };
    $preview = new \OCA\BrSprechstundenbuch\Service\SuiteViewProvider(
        new SprechstundenAccessService($gatewayWith($validSnapshot), $previewGroups),
        $previewGroups,
        new \OCA\BrSprechstundenbuch\Tests\Support\FakeL10N(),
    );
    $member = new \OCA\BrSprechstundenbuch\Tests\Support\FakeUser('member');
    $admin = new \OCA\BrSprechstundenbuch\Tests\Support\FakeUser('admin-member');
    $outsider = new \OCA\BrSprechstundenbuch\Tests\Support\FakeUser('outsider');
    $view = $preview->view($member, true);
    if (array_column($view['sections'], 'label') !== ['Sprechstunden', 'Einzelfälle', 'Monatsgespräch']
        || $view['complete'] || !$view['visible'] || $preview->view($member, false)['sections'] !== []
        || $preview->view($outsider, true)['visible'] || $preview->view($outsider, true)['sections'] !== []
        || $preview->view($admin, true)['sections'][3]['label'] !== 'Einstellungen')
    {
        throw new RuntimeException('OrgSuite muss Mitgliedschaft und Administration für das Zielkonto unterscheiden.');
    }

    $unknown = new \OCA\BrSprechstundenbuch\Service\SuiteViewProvider(
        new SprechstundenAccessService($gatewayWith(null), $previewGroups),
        $previewGroups,
        new \OCA\BrSprechstundenbuch\Tests\Support\FakeL10N(),
    );
    try
    {
        $unknown->view($member, true);
        throw new RuntimeException('Ohne Gremiengruppe darf die Vorschau keine Zugriffsentscheidung melden.');
    }
    catch (DomainException $error)
    {
        if ($error->getMessage() !== 'Gremiengruppe nicht verfügbar.')
        {
            throw $error;
        }
    }

    // Positiv: BR-Mitglied legt eine Sprechstunde an, sie ist persistiert und listbar
    $store = new InMemorySprechstundenStore();
    $service = $serviceWith($validSnapshot, [['alice', 'br-mitglieder']], $store);
    $created = $service->create('alice', '2026-11-30');
    if (($created['member_uid'] ?? null) !== 'alice' || ($created['sprechstunde_date'] ?? null) !== '2026-11-30' || !isset($created['id'])) {
        throw new RuntimeException('Angelegte Sprechstunde ist nicht korrekt persistiert.');
    }
    if (count($service->listVisible('alice')) !== 1) {
        throw new RuntimeException('Eigene Sprechstunde fehlt in der Liste.');
    }

    // Negativ: Nicht-BR-Mitglied wird abgelehnt und es ändert sich nichts
    try {
        $service->create('mallory', '2026-11-30');
        throw new RuntimeException('Nicht-Mitglied darf keine Sprechstunde anlegen.');
    } catch (SprechstundenAccessDeniedException) {
    }
    if (count($store->rows) !== 1) {
        throw new RuntimeException('Eine abgelehnte Aktion hat Daten verändert.');
    }
    try {
        $service->listVisible('mallory');
        throw new RuntimeException('Nicht-Mitglied darf keine Sprechstunden liste.');
    } catch (SprechstundenAccessDeniedException) {
    }

    // Negativ: fail-closed ohne Provider (kein Snapshot)
    $serviceNoProvider = $serviceWith(null, [['alice', 'br-mitglieder']], $store);
    try {
        $serviceNoProvider->create('alice', '2026-12-01');
        throw new RuntimeException('Ohne BR-Rollen-Provider darf nichts möglich sein (fail-closed).');
    } catch (SprechstundenAccessDeniedException) {
    }
    if (count($store->rows) !== 1) {
        throw new RuntimeException('Fail-closed-Pfad hat Daten verändert.');
    }

    // Negativ: ungültiges Datum wird abgelehnt
    try {
        $service->create('alice', '30.11.2026');
        throw new RuntimeException('Ungültiges Datumsformat muss abgelehnt werden.');
    } catch (InvalidArgumentException) {
    }
    if (count($store->rows) !== 1) {
        throw new RuntimeException('Ungültiges Datum hat Daten verändert.');
    }

    // Negativ: doppelte Sprechstunde am selben Tag wird abgelehnt
    try {
        $service->create('alice', '2026-11-30');
        throw new RuntimeException('Doppelte Sprechstunde am selben Tag muss abgelehnt werden.');
    } catch (SprechstundenDuplicateException) {
    }
    if (count($store->rows) !== 1) {
        throw new RuntimeException('Duplikat hat Daten verändert.');
    }

    // Entscheidung 28.11.2026: Alle BR-Mitglieder sehen alle Sprechstunden
    $store->insert(['member_uid' => 'bob', 'sprechstunde_date' => '2026-12-05', 'created_at' => 'now']);
    if (count($service->listVisible('alice')) !== 2) {
        throw new RuntimeException('BR-Mitglied muss alle Sprechstunden sehen.');
    }

    // Grenzfall: anderer Tag ist als BR-Sitzungs-Nachbereitung mit Zeiten erlaubt;
    // fremde Mitgliedschaft allein reicht nicht (andere Gruppe)
    $service->create('alice', '2026-12-01', ['anlass' => 'br_sitzung', 'start_time' => '16:00', 'end_time' => '17:30']);
    if (count($store->rows) !== 3) { // alice 2026-11-30 + alice 2026-12-01 + bob 2026-12-05
        throw new RuntimeException('Zweite Sprechstunde an anderem Tag fehlt.');
    }
    $serviceOtherGroup = $serviceWith($validSnapshot, [['bob', 'andere-gruppe']], $store);
    try {
        $serviceOtherGroup->create('bob', '2026-12-02');
        throw new RuntimeException('Mitgliedschaft in einer Nicht-BR-Gruppe darf nicht berechtigen.');
    } catch (SprechstundenAccessDeniedException) {
    }

    // Manuelles Löschrecht (28.11.2026): Eigentümer löscht eigene Sprechstunde samt Einträgen und Fällen
    $ownId = (int)$service->create('alice', '2026-12-03', ['anlass' => 'sonstiges', 'start_time' => '09:00', 'end_time' => '10:00'])['id'];
    $service->addEntry('alice', $ownId, ['bereich' => 'post', 'absender' => 'Max', 'kurzinhalt' => 'Anfrage', 'aktion' => 'beantwortet']);
    $service->createFall('alice', $ownId, ['thema' => 'Urlaub']);
    $service->delete('alice', $ownId);
    if ($store->getById($ownId) !== null || $store->listEntriesForSprechstunde($ownId) !== [] || $store->listFaelleForSprechstunde($ownId) !== []) {
        throw new RuntimeException('Eigene Sprechstunde muss samt Einträgen und Fällen gelöscht werden.');
    }

    // Negativ: fremdes BR-Mitglied darf nicht löschen (fail-closed, Bestand unverändert)
    $foreignId = (int)$store->rows[array_key_first($store->rows)]['id'];
    $serviceBob = $serviceWith($validSnapshot, [['bob', 'br-mitglieder']], $store);
    try {
        $serviceBob->delete('bob', $foreignId);
        throw new RuntimeException('Fremde Sprechstunde darf nicht gelöscht werden.');
    } catch (SprechstundenAccessDeniedException) {
    }
    if ($store->getById($foreignId) === null) {
        throw new RuntimeException('Verweigerte Löschung hat Daten verändert.');
    }

    // Eintrag an nicht persistierter Sprechstunde: fail-closed (Sprechstunde wird bei Erzeugung gespeichert, spätestens mit erstem Eintrag)
    try {
        $service->addEntry('alice', 999999, ['bereich' => 'post', 'kurzinhalt' => 'X']);
        throw new RuntimeException('addEntry mit unbekannter Sprechstunden-ID muss fehlschlagen.');
    } catch (SprechstundenAccessDeniedException $e) {
        // erwartet
    }
    // Negativ: Nicht-Mitglied darf nicht löschen; unbekannte ID ebenso fail-closed
    try {
        $serviceOtherGroup->delete('bob', $foreignId);
        throw new RuntimeException('Nicht-Mitglied darf nicht löschen.');
    } catch (SprechstundenAccessDeniedException) {
    }
    try {
        $service->delete('alice', 999999);
        throw new RuntimeException('Unbekannte Sprechstunde darf nicht löschbar erscheinen.');
    } catch (SprechstundenAccessDeniedException) {
    }

    // Slot-Defaults: Montag/Freitag 10-13, Mittwoch 12-15; ohne Datum = heute
    {
        $store2 = new InMemorySprechstundenStore();
        $svc = $serviceWith($validSnapshot, [['alice', 'br-mitglieder'], ['bob', 'br-mitglieder']], $store2);
        $mo = $svc->create('alice', '2026-11-30'); // Montag
        if (($mo['anlass'] ?? null) !== 'regel' || $mo['start_time'] !== '10:00' || $mo['end_time'] !== '13:00') {
            throw new RuntimeException('Montag muss den Slot 10-13 mit Anlass regel erhalten.');
        }
        $fr = $svc->create('alice', '2026-12-04'); // Freitag
        if ($fr['start_time'] !== '10:00' || $fr['end_time'] !== '13:00') {
            throw new RuntimeException('Freitag muss den Slot 10-13 erhalten.');
        }
        $mi = $svc->create('alice', '2026-12-02'); // Mittwoch
        if ($mi['start_time'] !== '12:00' || $mi['end_time'] !== '15:00') {
            throw new RuntimeException('Mittwoch muss den Slot 12-15 erhalten.');
        }
        $today = $svc->create('bob', null); // Datumsvorgabe = aktueller Tag
        $expectedToday = (new DateTimeImmutable('today'))->format('Y-m-d');
        if ($today['sprechstunde_date'] !== $expectedToday) {
            throw new RuntimeException('Ohne Datum muss der aktuelle Tag vorgegeben werden.');
        }
        $slotToday = SprechstundenService::defaultSlotForDate($expectedToday);
        if ($slotToday !== null && ($today['start_time'] !== $slotToday['start_time'] || $today['anlass'] !== 'regel')) {
            throw new RuntimeException('Der Slot des aktuellen Tages muss als Vorgabe greifen.');
        }
        if (($mo['vorbereitung'] ?? true) !== false || ($mo['nachbereitung'] ?? true) !== false) {
            throw new RuntimeException('Vor-/Nachbereitung müssen default false sein.');
        }
        $mitPrep = $svc->create('alice', '2026-12-09', ['anlass' => 'br_sitzung', 'start_time' => '16:00', 'end_time' => '18:00', 'vorbereitung' => true, 'nachbereitung' => true]);
        if ($mitPrep['vorbereitung'] !== true || $mitPrep['nachbereitung'] !== true || $mitPrep['anlass'] !== 'br_sitzung') {
            throw new RuntimeException('BR-Sitzungs-Nachbereitung mit Vor-/Nachbereitung muss übernommen werden.');
        }
        // Explicit duplicate test: attempt to create a second entry for alice on 2026-11-30
        try {
            $svc->create('alice', '2026-11-30');
            throw new RuntimeException('Doppelte Sprechstunde für alice am 2026-11-30 muss abgelehnt werden.');
        } catch (SprechstundenDuplicateException) {
        }
        if (count($store2->rows) !== 5) {
            throw new RuntimeException('Abgelehnte Duplikate dürfen keine Daten verändern.');
        }
    }

    // Negativ: regel-Sprechstunde an einem Tag ohne Slot, falsche Slot-Zeiten, fehlende Zeiten, ungültige Zeiten
    {
        $store3 = new InMemorySprechstundenStore();
        $svc = $serviceWith($validSnapshot, [['alice', 'br-mitglieder']], $store3);
        try {
            $svc->create('alice', '2026-12-05', ['anlass' => 'regel']); // Samstag, kein Slot
            throw new RuntimeException('Regulärer Slot an einem Tag ohne Slot muss abgelehnt werden.');
        } catch (InvalidArgumentException) {
        }
        $spSat = $svc->create('alice', '2026-12-05'); // Samstag: sonstiger Anlass ohne Zeiten ist zulässig (z. B. Sitzungs-Nachbereitung)
        if (($spSat['anlass'] ?? null) !== 'sonstiges' || ($spSat['start_time'] ?? null) !== null) {
            throw new RuntimeException('Ohne Slot muss der Anlass sonstiges ohne Zeiten gespeichert werden.');
        }
        try {
            $svc->create('alice', '2026-12-06', ['anlass' => 'sonstiges', 'start_time' => '10:00']);
            throw new RuntimeException('Nur eine Zeit ohne die andere muss abgelehnt werden.');
        } catch (InvalidArgumentException) {
        }
        try {
            $svc->create('alice', '2026-11-30', ['anlass' => 'regel', 'start_time' => '10:00', 'end_time' => '12:00']);
            throw new RuntimeException('Abweichende Slot-Zeiten müssen abgelehnt werden.');
        } catch (InvalidArgumentException) {
        }
        try {
            $svc->create('alice', '2026-12-09', ['anlass' => 'br_sitzung', 'start_time' => '25:00', 'end_time' => '26:00']);
            throw new RuntimeException('Ungültige Uhrzeit muss abgelehnt werden.');
        } catch (InvalidArgumentException) {
        }
        try {
            $svc->create('alice', '2026-12-09', ['anlass' => 'br_sitzung', 'start_time' => '18:00', 'end_time' => '17:00']);
            throw new RuntimeException('Endzeit vor Startzeit muss abgelehnt werden.');
        } catch (InvalidArgumentException) {
        }
        try {
            $svc->create('alice', '2026-12-09', ['anlass' => 'unbekannt', 'start_time' => '10:00', 'end_time' => '11:00']);
            throw new RuntimeException('Unbekannter Anlass muss abgelehnt werden.');
        } catch (InvalidArgumentException) {
        }
        if (count($store3->rows) !== 1) {
            throw new RuntimeException('Abgelehnte Anlagen dürfen keine Daten verändern (nur der zulässige Samstag-Eintrag bleibt).');
        }
    }

    // Bearbeiter: nur der Ersteller lädt ein; Eingeladene dürfen weiterschreiben, nicht löschen/einladen
    {
        $store4 = new InMemorySprechstundenStore();
        $memberships = [['alice', 'br-mitglieder'], ['bob', 'br-mitglieder'], ['carol', 'br-mitglieder']];
        $svcAlice = $serviceWith($validSnapshot, $memberships, $store4);
        $svcBob = $serviceWith($validSnapshot, $memberships, $store4);
        $svcCarol = $serviceWith($validSnapshot, $memberships, $store4);
        $spId = (int)$svcAlice->create('alice', '2026-11-30')['id'];

        $editor = $svcAlice->inviteEditor('alice', $spId, 'bob');
        if (($editor['member_uid'] ?? null) !== 'bob' || ($editor['invited_by'] ?? null) !== 'alice') {
            throw new RuntimeException('Einladung muss Bearbeiter und einladendes Mitglied speichern.');
        }
        $visible = $svcCarol->listVisible('carol');
        $row = null;
        foreach ($visible as $r) { if ((int)$r['id'] === $spId) $row = $r; }
        if ($row === null || $row['bearbeiter'] !== ['bob']) {
            throw new RuntimeException('Bearbeiterliste muss in der sichtbaren Liste stehen.');
        }
        if (!$svcBob->canEdit('bob', $spId) || $svcCarol->canEdit('carol', $spId) || !$svcAlice->canEdit('alice', $spId)) {
            throw new RuntimeException('canEdit muss Ersteller und Bearbeiter true liefern.');
        }

        // Eingeladener Bearbeiter darf Einträge hinzufügen
        $entry = $svcBob->addEntry('bob', $spId, ['bereich' => 'tel', 'absender' => 'Max', 'kurzinhalt' => 'Anruf', 'aktion' => 'Notiz']);
        if (!isset($entry['id'])) {
            throw new RuntimeException('Bearbeiter muss Einträge anlegen dürfen.');
        }
        // Nicht eingeladener BR-Mitglied darf nicht schreiben
        try {
            $svcCarol->addEntry('carol', $spId, ['bereich' => 'tel']);
            throw new RuntimeException('Nicht eingeladener Bearbeiter darf nicht schreiben.');
        } catch (SprechstundenAccessDeniedException) {
        }
        // Bearbeiter darf nicht löschen und nicht selbst einladen
        try {
            $svcBob->delete('bob', $spId);
            throw new RuntimeException('Bearbeiter darf die Sprechstunde nicht löschen.');
        } catch (SprechstundenAccessDeniedException) {
        }
        try {
            $svcBob->inviteEditor('bob', $spId, 'carol');
            throw new RuntimeException('Nur der Ersteller darf Bearbeiter einladen.');
        } catch (SprechstundenAccessDeniedException) {
        }
        // Negativ: Nicht-Mitglied, Selbst-Einladung, Duplikat
        try {
            $svcAlice->inviteEditor('alice', $spId, 'mallory');
            throw new RuntimeException('Nicht-BR-Mitglied darf nicht eingeladen werden.');
        } catch (InvalidArgumentException) {
        }
        try {
            $svcAlice->inviteEditor('alice', $spId, 'alice');
            throw new RuntimeException('Selbst-Einladung muss abgelehnt werden.');
        } catch (InvalidArgumentException) {
        }
        try {
            $svcAlice->inviteEditor('alice', $spId, 'bob');
            throw new RuntimeException('Doppelte Einladung muss abgelehnt werden.');
        } catch (SprechstundenDuplicateException) {
        }
        if (count($store4->listEditorsForSprechstunde($spId)) !== 1) {
            throw new RuntimeException('Abgelehnte Einladungen dürfen keine Daten verändern.');
        }
        // Entfernen: danach kein Schreibrecht mehr
        $svcAlice->removeEditor('alice', $spId, 'bob');
        if ($svcBob->canEdit('bob', $spId)) {
            throw new RuntimeException('Entfernter Bearbeiter darf nicht mehr schreiben.');
        }
        try {
            $svcAlice->removeEditor('alice', $spId, 'bob');
            throw new RuntimeException('Entfernen eines Nicht-Bearbeiters muss abgelehnt werden.');
        } catch (InvalidArgumentException) {
        }
    }

    // Termin am Eintrag: valide ISO-Zeiten werden gespeichert, lückenhafte/umgekehrte abgelehnt
    {
        $store5 = new InMemorySprechstundenStore();
        $svc = $serviceWith($validSnapshot, [['alice', 'br-mitglieder']], $store5);
        $spId = (int)$svc->create('alice', '2026-11-30')['id'];
        $withTermin = $svc->addEntry('alice', $spId, [
            'bereich' => 'besuch',
            'kurzinhalt' => 'Beratungsgespräch',
            'termin_start' => '2026-12-01T10:00:00+00:00',
            'termin_ende' => '2026-12-01T10:30:00+00:00',
        ]);
        if (($withTermin['termin_start'] ?? null) === null || ($withTermin['termin_ende'] ?? null) === null) {
            throw new RuntimeException('Termin muss am Eintrag gespeichert werden.');
        }
        $listed = $svc->listEntries('alice', $spId);
        if (!array_key_exists('anhaenge', $listed[0])) {
            throw new RuntimeException('listEntries muss die Anhänge mitführen.');
        }
        try {
            $svc->addEntry('alice', $spId, ['bereich' => 'besuch', 'termin_start' => '2026-12-01T10:00:00+00:00']);
            throw new RuntimeException('Termin ohne Ende muss abgelehnt werden.');
        } catch (InvalidArgumentException) {
        }
        try {
            $svc->addEntry('alice', $spId, ['bereich' => 'besuch', 'termin_start' => '2026-12-01T10:30:00+00:00', 'termin_ende' => '2026-12-01T10:00:00+00:00']);
            throw new RuntimeException('Termin-Ende vor Termin-Start muss abgelehnt werden.');
        } catch (InvalidArgumentException) {
        }
        try {
            $svc->addEntry('alice', $spId, ['bereich' => 'besuch', 'termin_start' => 'overmorgen']);
            throw new RuntimeException('Ungültiger Termin muss abgelehnt werden.');
        } catch (InvalidArgumentException) {
        }
        // JS-toISOString-Format mit Millisekunden und Z (Browser-Realformat) muss akzeptiert werden
        $isoZ = $svc->addEntry('alice', $spId, [
            'bereich' => 'besuch',
            'termin_start' => '2026-12-01T10:00:00.000Z',
            'termin_ende' => '2026-12-01T10:30:00.000Z',
        ]);
        $start = SprechstundenService::normalizeDateTime($isoZ['termin_start']);
        if ($start === null || $start->format('Y-m-d\TH:i:s\Z') !== '2026-12-01T10:00:00Z') {
            throw new RuntimeException('ISO-8601 mit .000Z muss als UTC geparst werden.');
        }
        try {
            SprechstundenService::normalizeDateTime('2026-12-01 10:00; DROP TABLE x');
            throw new RuntimeException('Manipulierter Termin muss abgelehnt werden.');
        } catch (InvalidArgumentException) {
        }
    }

    // Termin-Titel (termin_titel): wird am Eintrag gespeichert, getrimmt, leer -> null, zu lang -> abgelehnt
    {
        $store7 = new InMemorySprechstundenStore();
        $svc = $serviceWith($validSnapshot, [['alice', 'br-mitglieder']], $store7);
        $spId = (int)$svc->create('alice', '2026-12-02')['id'];
        $e = $svc->addEntry('alice', $spId, [
            'bereich' => 'tel',
            'kurzinhalt' => 'Rückruf',
            'termin_start' => '2026-12-03T10:00:00+00:00',
            'termin_ende' => '2026-12-03T10:30:00+00:00',
            'termin_titel' => '  Jour fixe  ',
        ]);
        if (($e['termin_titel'] ?? null) !== 'Jour fixe') {
            throw new RuntimeException('termin_titel muss getrimmt gespeichert werden: ' . var_export($e['termin_titel'] ?? null, true));
        }
        if ($store7->getEntryById((int)$e['id'])['termin_titel'] !== 'Jour fixe') {
            throw new RuntimeException('termin_titel muss persistiert sein.');
        }
        $u = $svc->updateEntry('alice', (int)$e['id'], ['termin_titel' => '']);
        if (!array_key_exists('termin_titel', $u) || $u['termin_titel'] !== null) {
            throw new RuntimeException('Leerer termin_titel muss null werden.');
        }
        $u2 = $svc->updateEntry('alice', (int)$e['id'], ['termin_titel' => 'Neuer Titel']);
        if (($u2['termin_titel'] ?? null) !== 'Neuer Titel') {
            throw new RuntimeException('termin_titel muss per Update änderbar sein.');
        }
        try {
            $svc->addEntry('alice', $spId, ['bereich' => 'tel', 'termin_titel' => str_repeat('x', 256)]);
            throw new RuntimeException('termin_titel über 255 Zeichen muss abgelehnt werden.');
        } catch (InvalidArgumentException) {
        }
        // Eintrag ohne Termin-Titel: null statt leerer String
        $e2 = $svc->addEntry('alice', $spId, ['bereich' => 'post', 'kurzinhalt' => 'Ohne Termin']);
        if (array_key_exists('termin_titel', $e2) && $e2['termin_titel'] !== null) {
            throw new RuntimeException('termin_titel muss null sein, wenn keiner gesetzt wurde.');
        }
    }

    // Manuell angelegte Tags landen in der Tag-Verwaltung (Pool) — bei Eintrag anlegen/ändern und Fall anlegen/ändern
    {
        $store8 = new InMemorySprechstundenStore();
        $tagConfig = new \OCA\BrSprechstundenbuch\Service\TagKonfigurationService(new FakeAppConfig());
        $access8 = new SprechstundenAccessService($gatewayWith($validSnapshot), $groupsWith([['alice', 'br-mitglieder']]));
        $svc8 = new SprechstundenService($access8, $store8, new BereichsKonfigurationService(new FakeAppConfig(), $store8), new \OCA\BrSprechstundenbuch\Service\AnhangLifecycleService($store8, new \OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage()), $tagConfig);
        $spId8 = (int)$svc8->create('alice', '2026-12-05')['id'];
        $svc8->addEntry('alice', $spId8, ['bereich' => 'tel', 'kurzinhalt' => 'Anruf', 'tags' => ['Stress']]);
        if (!in_array('Stress', $tagConfig->pool(), true)) {
            throw new RuntimeException('manuell angelegter Tag muss nach addEntry in den Pool: ' . json_encode($tagConfig->pool()));
        }
        $e = $svc8->addEntry('alice', $spId8, ['bereich' => 'post', 'kurzinhalt' => 'Brief']);
        $svc8->updateEntry('alice', (int)$e['id'], ['tags' => ['Stress', 'NeuTag']]);
        if (!in_array('NeuTag', $tagConfig->pool(), true) || count(array_keys($tagConfig->pool(), 'Stress', true)) !== 1) {
            throw new RuntimeException('updateEntry muss neue Tags in den Pool mergen, ohne Duplikate: ' . json_encode($tagConfig->pool()));
        }
        $fall = $svc8->createFall('alice', $spId8, ['thema' => 'Urlaub', 'tags' => ['FallTag']]);
        if (!in_array('FallTag', $tagConfig->pool(), true)) {
            throw new RuntimeException('Fall-Tags müssen nach createFall in den Pool: ' . json_encode($tagConfig->pool()));
        }
        $svc8->updateFall('alice', (int)$fall['id'], ['tags' => ['FallTag', 'AndererFallTag']]);
        if (!in_array('AndererFallTag', $tagConfig->pool(), true)) {
            throw new RuntimeException('Fall-Tags müssen nach updateFall in den Pool.');
        }
        // ohne TagKonfig (alte Signatur): kein Fehler, kein Pool-Zugriff
        $svcOhne = $serviceWith($validSnapshot, [['alice', 'br-mitglieder']], new InMemorySprechstundenStore());
        $spAlt = (int)$svcOhne->create('alice', '2026-12-05')['id'];
        $svcOhne->addEntry('alice', $spAlt, ['bereich' => 'tel', 'tags' => ['OhnePool']]);
    }

    // Beteiligte und Tags als Listen (Badge-Felder), absender abgeleitet; Update nur für Schreibberechtigte
    {
        $store6 = new InMemorySprechstundenStore();
        $svc = $serviceWith($validSnapshot, [['alice', 'br-mitglieder'], ['bob', 'br-mitglieder'], ['carol', 'br-mitglieder']], $store6);
        $spId = (int)$svc->create('alice', '2026-11-30')['id'];
        $e1 = $svc->addEntry('alice', $spId, [
            'bereich' => 'tel',
            'beteiligte' => ['Max', 'Erika', ' Max '],
            'tags' => ['Urlaub', 'dringend'],
            'kurzinhalt' => 'Anruf',
            'aktion' => 'Person informiert',
        ]);
        if (($e1['beteiligte'] ?? null) !== ['Max', 'Erika']) {
            throw new RuntimeException('Beteiligte müssen getrimmt und dedupliziert gespeichert werden: ' . json_encode($e1['beteiligte'] ?? null));
        }
        if (($e1['absender'] ?? null) !== 'Max, Erika') {
            throw new RuntimeException('absender muss abgeleitet aus den Beteiligten sein.');
        }
        if (($e1['tags'] ?? null) !== ['Urlaub', 'dringend']) {
            throw new RuntimeException('Tags müssen als Liste gespeichert werden.');
        }
        // Legacy: nur absender-String -> ein Beteiligter
        $e2 = $svc->addEntry('alice', $spId, ['bereich' => 'post', 'absender' => 'Brief von Fa. X']);
        if (($e2['beteiligte'] ?? null) !== ['Brief von Fa. X']) {
            throw new RuntimeException('Legacy-Absender muss als Beteiligter übernommen werden.');
        }
        // Negativ: zu lange/zu viele Listenwerte
        try {
            $svc->addEntry('alice', $spId, ['bereich' => 'post', 'beteiligte' => [str_repeat('x', 65)]]);
            throw new RuntimeException('Zu langer Beteiligter muss abgelehnt werden.');
        } catch (InvalidArgumentException) {
        }
        try {
            $svc->addEntry('alice', $spId, ['bereich' => 'post', 'tags' => array_fill(0, 21, 't')]);
            throw new RuntimeException('Zu viele Tags müssen abgelehnt werden.');
        } catch (InvalidArgumentException) {
        }
        try {
            $svc->addEntry('alice', $spId, ['bereich' => 'post', 'beteiligte' => 'kein-array']);
            throw new RuntimeException('Nicht-Array-Liste muss abgelehnt werden.');
        } catch (InvalidArgumentException) {
        }

        // Update: pen-Icon; nur Schreibberechtigte; Felder werden validiert
        $updated = $svc->updateEntry('alice', (int)$e1['id'], ['kurzinhalt' => 'Anruf nachgehakt', 'tags' => ['Urlaub']]);
        if (($updated['kurzinhalt'] ?? null) !== 'Anruf nachgehakt' || ($updated['tags'] ?? null) !== ['Urlaub'] || ($updated['bereich'] ?? null) !== 'tel') {
            throw new RuntimeException('Update muss Felder übernehmen und Bereich aus dem Bestand behalten.');
        }
        if (($updated['beteiligte'] ?? null) !== ['Max', 'Erika']) {
            throw new RuntimeException('Update ohne beteiligte muss die bestehenden Beteiligten behalten.');
        }
        try {
            $svc->updateEntry('carol', (int)$e1['id'], ['kurzinhalt' => 'gegnerisch']);
            throw new RuntimeException('Nicht-Bearbeiter darf Einträge nicht bearbeiten.');
        } catch (SprechstundenAccessDeniedException) {
        }
        if ($store6->getEntryById((int)$e1['id'])['kurzinhalt'] !== 'Anruf nachgehakt') {
            throw new RuntimeException('Verweigerter Update darf Daten nicht verändern.');
        }
        $svc->inviteEditor('alice', $spId, 'bob');
        $svc->updateEntry('bob', (int)$e1['id'], ['aktion' => 'Weitergabe an Vorsitz']);
        if ($store6->getEntryById((int)$e1['id'])['aktion'] !== 'Weitergabe an Vorsitz') {
            throw new RuntimeException('Eingeladener Bearbeiter muss Einträge bearbeiten dürfen.');
        }
        try {
            $svc->updateEntry('alice', (int)$e1['id'], ['bereich' => 'unbekannt']);
            throw new RuntimeException('Unbekannter Bereich beim Update muss abgelehnt werden.');
        } catch (InvalidArgumentException) {
        }
        try {
            $svc->updateEntry('alice', 999999, ['kurzinhalt' => 'x']);
            throw new RuntimeException('Unbekannter Eintrag darf nicht bearbeitbar erscheinen.');
        } catch (SprechstundenAccessDeniedException) {
        }

        // Vorschläge: bekannte Beteiligte/Tags über alle Einträge; nur für BR-Mitglieder
        $svc->addEntry('alice', $spId, ['bereich' => 'email', 'beteiligte' => ['Neu Person'], 'tags' => ['neu-tag'], 'kurzinhalt' => 'Mail']);
        $v = $svc->vorschlaege('alice');
        if (!in_array('Max', $v['beteiligte'], true) || !in_array('Neu Person', $v['beteiligte'], true) || !in_array('Urlaub', $v['tags'], true) || !in_array('neu-tag', $v['tags'], true)) {
            throw new RuntimeException('Vorschläge müssen bekannte Beteiligte und Tags liefern: ' . json_encode($v));
        }
        try {
            $svc->vorschlaege('mallory');
            throw new RuntimeException('Nicht-Mitglied darf keine Vorschläge abrufen.');
        } catch (SprechstundenAccessDeniedException) {
        }

        // Sortierung nach Eintrags-Typ (Bereich-Reihenfolge), dann Anlage
        $listed = $svc->listEntries('alice', $spId);
        $bereiche = array_map(static fn(array $e): string => (string)$e['bereich'], $listed);
        $expectedOrder = ['tel', 'post', 'email']; // BEREICHE-Reihenfolge: post vor tel — korrigiert unten
        $order = array_flip(SprechstundenService::BEREICHE);
        $sorted = $bereiche;
        usort($sorted, static fn(string $a, string $b): int => ($order[$a] ?? 99) <=> ($order[$b] ?? 99));
        if ($bereiche !== $sorted) {
            throw new RuntimeException('Einträge müssen nach Bereich sortiert sein: ' . json_encode($bereiche));
        }
    }

    // alleTags: eine kanonische Vereinigung aus konfiguriertem Pool + verwendeten Eintrags- und Fall-Tags
    $storeAT = new InMemorySprechstundenStore();
    $configAT = new FakeAppConfig();
    $svcAT = $serviceWith($validSnapshot, [['alice', 'br-mitglieder']], $storeAT, new TagKonfigurationService($configAT));
    $storeAT->insertEntry(1, ['bereich' => 'post', 'kurzinhalt' => 'x', 'tags' => ['smoke']]);
    $storeAT->insertFall(1, ['status' => 'offen', 'tags' => ['falltag', 'smoke']]);
    $alle = $svcAT->alleTags();
    if ($alle !== ['DPA', 'Einzelfall', 'ToDo', 'smoke', 'falltag'])
    {
        throw new RuntimeException('alleTags muss Pool + verwendete Tags liefern: ' . json_encode($alle));
    }

    // tagVerwaltungAktualisieren: löscht entfernte Tags zentral aus Einträgen und Fällen, speichert den Pool
    $res = $svcAT->tagVerwaltungAktualisieren(['DPA', 'ToDo'], ['smoke']);
    if ($res['tag_pool'] !== ['DPA', 'ToDo'] || $res['entfernte_tags'] !== ['smoke' => 2])
    {
        throw new RuntimeException('tagVerwaltungAktualisieren muss Pool + Lösch-Counts liefern: ' . json_encode($res));
    }
    if ($storeAT->getEntryById(1)['tags'] !== [] || $storeAT->getFallById(1)['tags'] !== ['falltag'])
    {
        throw new RuntimeException('Zentrales Löschen muss den Tag aus Eintrag und Fall entfernen.');
    }
    if ((new TagKonfigurationService($configAT))->pool() !== ['DPA', 'ToDo'])
    {
        throw new RuntimeException('Der neue Pool muss persistiert sein.');
    }
    // Validierung ohne Schreibwirkung: ungültige Werte werfen, Bestand bleibt unverändert
    try
    {
        $svcAT->tagVerwaltungAktualisieren(['DPA'], [str_repeat('x', 40)]);
        throw new RuntimeException('Ungültiger Lösch-Tag muss InvalidArgumentException werfen.');
    }
    catch (InvalidArgumentException)
    {
    }
    try
    {
        $svcAT->tagVerwaltungAktualisieren([42], ['falltag']);
        throw new RuntimeException('Ungültiger Pool-Eintrag muss InvalidArgumentException werfen.');
    }
    catch (InvalidArgumentException)
    {
    }
    if ($storeAT->getFallById(1)['tags'] !== ['falltag'])
    {
        throw new RuntimeException('Nach gescheiterter Validierung darf nichts gelöscht worden sein.');
    }

    // deleteEntry: Eintrag löschbar für Ersteller/Bearbeiter; Fall-Verknüpfung wird entkoppelt (Text bleibt im Verlauf); Nicht-Bearbeiter und Fremde dürfen nicht löschen
    {
        $store7 = new InMemorySprechstundenStore();
        $svc = $serviceWith($validSnapshot, [['alice', 'br-mitglieder'], ['bob', 'br-mitglieder'], ['carol', 'br-mitglieder']], $store7);
        $spId = (int)$svc->create('alice', '2026-12-08')['id'];
        $e1 = $svc->addEntry('alice', $spId, ['bereich' => 'tel', 'kurzinhalt' => 'Zu löschender Eintrag', 'beteiligte' => ['Max']]);
        $e2 = $svc->addEntry('alice', $spId, ['bereich' => 'post', 'kurzinhalt' => 'Bleibt bestehen']);
        $fall = $store7->insertFall($spId, ['eintrag_id' => (int)$e1['id'], 'eintrag_ids' => [(int)$e1['id'], (int)$e2['id']], 'eintrag_verlauf' => [
            ['eintrag_id' => (int)$e1['id'], 'sprechstunden_id' => $spId, 'bereich' => 'tel', 'aktion' => '', 'kurzinhalt' => 'Zu löschender Eintrag', 'datum' => '2026-12-08', 'removed' => false],
        ], 'thema' => 'Testfall']);
        // Fremder darf nicht löschen
        try {
            $svc->deleteEntry('carol', (int)$e1['id']);
            throw new RuntimeException('Nicht-Bearbeiter darf Einträge nicht löschen.');
        } catch (SprechstundenAccessDeniedException) {
        }
        if ($store7->getEntryById((int)$e1['id']) === null) {
            throw new RuntimeException('Verweigertes Löschen darf den Eintrag nicht entfernen.');
        }
        // Unbekannter Eintrag -> AccessDenied (fail-closed)
        try {
            $svc->deleteEntry('alice', 9999);
            throw new RuntimeException('Unbekannter Eintrag muss fail-closed abgelehnt werden.');
        } catch (SprechstundenAccessDeniedException) {
        }
        // Ersteller löscht: Eintrag weg, anderer Eintrag bleibt, Fall entkoppelt mit Verlaufstext
        $svc->deleteEntry('alice', (int)$e1['id']);
        if ($store7->getEntryById((int)$e1['id']) !== null) {
            throw new RuntimeException('Gelöschter Eintrag darf nicht mehr abrufbar sein.');
        }
        if ($store7->getEntryById((int)$e2['id']) === null) {
            throw new RuntimeException('Unbeteiligter Eintrag darf nicht mitgelöscht werden.');
        }
        $fallAfter = $store7->getFallById((int)$fall['id']);
        if (($fallAfter['eintrag_id'] ?? null) !== null) {
            throw new RuntimeException('Fall muss vom gelöschten Eintrag entkoppelt werden (eintrag_id null).');
        }
        if (in_array((int)$e1['id'], array_map('intval', $fallAfter['eintrag_ids'] ?? []), true)) {
            throw new RuntimeException('Gelöschter Eintrag darf nicht mehr in eintrag_ids stehen.');
        }
        $verlauf = $fallAfter['eintrag_verlauf'] ?? [];
        $v1 = null;
        foreach ($verlauf as $v) { if ((int)($v['eintrag_id'] ?? 0) === (int)$e1['id']) $v1 = $v; }
        if ($v1 === null || ($v1['removed'] ?? false) !== true || ($v1['kurzinhalt'] ?? '') !== 'Zu löschender Eintrag') {
            throw new RuntimeException('Gelöschter Eintrag muss im Fall-Verlauf mit removed=true und erhaltenem Text stehen: ' . json_encode($verlauf));
        }
    }

    echo "SprechstundenServiceTest: OK\n";
}
