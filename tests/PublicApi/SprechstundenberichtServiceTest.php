<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager { public function isInGroup($uid, $gid): bool; }
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\PublicApi\V1\SprechstundenberichtService;
    use OCA\BrSprechstundenbuch\Service\BrRoleGateway;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessDeniedException;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCA\FlzPermissionMatrix\PublicApi\V1\BrRoleSnapshot;
    use OCP\IGroupManager;

    $gatewayWith = static function (?BrRoleSnapshot $snapshot): BrRoleGateway {
        return new class($snapshot) extends BrRoleGateway {
            public function __construct(private ?BrRoleSnapshot $snapshot) {}
            public function snapshot(): ?BrRoleSnapshot { return $this->snapshot; }
        };
    };
    $groupsWith = static function (array $members): IGroupManager {
        return new class($members) implements IGroupManager {
            public function __construct(private array $members) {}
            public function isInGroup($uid, $gid): bool { return $gid === 'BR-Mitglieder' && in_array($uid, $this->members, true); }
        };
    };
    $snapshot = new BrRoleSnapshot(true, 1, 1, 'BR-Mitglieder', 'BR-Vorsitzende', 'BR-Stellvertreter');
    $serviceWith = static function (array $members, InMemorySprechstundenStore $store) use ($gatewayWith, $groupsWith, $snapshot): SprechstundenberichtService {
        return new SprechstundenberichtService(new SprechstundenAccessService($gatewayWith($snapshot), $groupsWith($members)), $store);
    };

    $store = new InMemorySprechstundenStore();
    $store->insert(['member_uid' => 'alice', 'sprechstunde_date' => '2026-11-20', 'created_at' => new DateTimeImmutable('2026-11-20 10:00:00')]);
    $spAlt = (int)$store->listForMember('alice')[0]['id'];
    $store->insert(['member_uid' => 'alice', 'sprechstunde_date' => '2026-11-28', 'created_at' => new DateTimeImmutable('2026-11-28 10:00:00')]);
    $spNeu = (int)$store->listForMember('alice')[1]['id'];
    $store->insertEntry($spNeu, ['sprechstunden_id' => $spNeu, 'bereich' => 'tel', 'absender' => 'x', 'kurzinhalt' => 'y', 'aktion' => 'z', 'digital' => true, 'wichtig' => true]);
    $store->insertEntry($spNeu, ['sprechstunden_id' => $spNeu, 'bereich' => 'post', 'absender' => 'a', 'kurzinhalt' => 'b', 'aktion' => 'c', 'digital' => false, 'wichtig' => false]);
    $store->insertFall($spNeu, ['sprechstunden_id' => $spNeu, 'eintrag_id' => null, 'status' => 'offen']);
    $store->insert(['member_uid' => 'bob', 'sprechstunde_date' => '2026-12-01', 'created_at' => new DateTimeImmutable('2026-12-01 09:00:00')]);

    // Positiv: BR-Mitglied erhält nur Sprechstunden nach dem Stichtag, sortiert, mit Anzahlen
    $snap = $serviceWith(['alice', 'bob'], $store)->snapshotSince('alice', '2026-11-27');
    if ($snap->sinceDate() !== '2026-11-27' || $snap->isEmpty()) throw new RuntimeException('Snapshot darf nicht leer sein.');
    $items = $snap->sprechstunden();
    if (count($items) !== 2) throw new RuntimeException('Zwei Sprechstunden nach Stichtag erwartet: ' . json_encode($items));
    if ($items[0]['date'] !== '2026-11-28' || $items[1]['date'] !== '2026-12-01') throw new RuntimeException('Sortierung falsch.');
    if ($items[0]['eintraege'] !== 2 || $items[0]['wichtige'] !== 1 || $items[0]['faelle'] !== 1) throw new RuntimeException('Anzahlen falsch: ' . json_encode($items[0]));
    if ($items[0]['member_uid'] !== 'alice' || $items[1]['member_uid'] !== 'bob') throw new RuntimeException('member_uid falsch.');
    $arr = $snap->toArray();
    if ($arr['since_date'] !== '2026-11-27' || count($arr['sprechstunden']) !== 2) throw new RuntimeException('toArray falsch.');

    // Stichtag exklusive: Sprechstunde am Stichtag selbst fällt nicht hinein
    $snap = $serviceWith(['alice'], $store)->snapshotSince('alice', '2026-11-28');
    if (count($snap->sprechstunden()) !== 1 || $snap->sprechstunden()[0]['date'] !== '2026-12-01') throw new RuntimeException('Stichtag muss exklusiv sein.');

    // Leerer Snapshot
    $snap = $serviceWith(['alice'], $store)->snapshotSince('alice', '2026-12-31');
    if (!$snap->isEmpty() || $snap->sprechstunden() !== []) throw new RuntimeException('Snapshot nach letztem Datum muss leer sein.');

    // Negativ: Nicht-BR-Mitglied wird abgelehnt (fail-closed)
    try {
        $serviceWith(['alice'], $store)->snapshotSince('mallory', '2026-11-27');
        throw new RuntimeException('Nicht-Mitglied darf keinen Bericht abrufen.');
    } catch (SprechstundenAccessDeniedException) {
    }

    // Negativ: Provider unbekannt -> fail-closed
    $unknown = new SprechstundenberichtService(new SprechstundenAccessService($gatewayWith(null), $groupsWith([])), $store);
    try {
        $unknown->snapshotSince('alice', '2026-11-27');
        throw new RuntimeException('Ohne gültigen Rollenvertrag muss fail-closed gelten.');
    } catch (SprechstundenAccessDeniedException) {
    }

    // Negativ: ungültiges Datumsformat
    try {
        $serviceWith(['alice'], $store)->snapshotSince('alice', '28.11.2026');
        throw new RuntimeException('Ungültiges Datumsformat muss abgelehnt werden.');
    } catch (InvalidArgumentException) {
    }

    echo "SprechstundenberichtServiceTest: OK\n";
}
