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
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCA\FlzPermissionMatrix\PublicApi\V1\BrRoleSnapshot;
    use OCP\IGroupManager;

    $gatewayWith = static function (?BrRoleSnapshot $snapshot): BrRoleGateway {
        return new class($snapshot) extends BrRoleGateway {
            public function __construct(private ?BrRoleSnapshot $snapshot) {}
            public function snapshot(): ?BrRoleSnapshot { return $this->snapshot; }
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
    $validSnapshot = new BrRoleSnapshot(true, 1, 1, 'br-mitglieder', 'br-vorsitz', 'br-stellv');
    $serviceWith = static function (?BrRoleSnapshot $snapshot, array $memberships, InMemorySprechstundenStore $store) use ($gatewayWith, $groupsWith): SprechstundenService {
        $access = new SprechstundenAccessService($gatewayWith($snapshot), $groupsWith($memberships));
        return new SprechstundenService($access, $store, new BereichsKonfigurationService(new FakeAppConfig()));
    };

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

    // Grenzfall: anderer Tag ist erlaubt; fremde Mitgliedschaft allein reicht nicht (andere Gruppe)
    $service->create('alice', '2026-12-01');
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
    $ownId = (int)$service->create('alice', '2026-12-03')['id'];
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

    echo "SprechstundenServiceTest: OK\n";
}
