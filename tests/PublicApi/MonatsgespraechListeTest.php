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
    use OCA\BrSprechstundenbuch\Service\AnhangLifecycleService;
    use OCA\BrSprechstundenbuch\Service\BereichsKonfigurationService;
    use OCA\BrSprechstundenbuch\Service\BrRoleGateway;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessDeniedException;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCA\BrSprechstundenbuch\Service\BrMembershipSnapshot;
    use OCP\IGroupManager;

    $gatewayWith = static function (?BrMembershipSnapshot $snapshot): BrRoleGateway {
        return new class($snapshot) extends BrRoleGateway {
            public function __construct(private ?BrMembershipSnapshot $snapshot) {}
            public function snapshot(): ?BrMembershipSnapshot { return $this->snapshot; }
        };
    };
    $groupsWith = static function (array $members): IGroupManager {
        return new class($members) implements IGroupManager {
            public function __construct(private array $members) {}
            public function isInGroup($uid, $gid): bool { return $gid === 'BR-Mitglieder' && in_array($uid, $this->members, true); }
        };
    };
    $snapshot = new BrMembershipSnapshot('BR-Mitglieder');
    $serviceWith = static function (array $members, InMemorySprechstundenStore $store) use ($gatewayWith, $groupsWith, $snapshot): SprechstundenberichtService {
        $access = new SprechstundenAccessService($gatewayWith($snapshot), $groupsWith($members));
        $fach = new SprechstundenService(
            $access,
            $store,
            new BereichsKonfigurationService(new FakeAppConfig(), new InMemorySprechstundenStore()),
            new AnhangLifecycleService($store, new InMemoryAnhangStorage()),
        );
        return new SprechstundenberichtService($access, $store, $fach);
    };

    $store = new InMemorySprechstundenStore();
    $store->insert(['member_uid' => 'alice', 'sprechstunde_date' => '2026-12-05', 'created_at' => new DateTimeImmutable('2026-12-05 10:00:00')]);
    $sp = (int)$store->listForMember('alice')[0]['id'];
    $store->insertEntry($sp, ['sprechstunden_id' => $sp, 'bereich' => 'tel', 'absender' => 'Max', 'kurzinhalt' => 'MoG-Thema', 'aktion' => 'Beratung', 'digital' => true, 'wichtig' => false, 'mog' => true]);
    $store->insertEntry($sp, ['sprechstunden_id' => $sp, 'bereich' => 'post', 'absender' => 'Erika', 'kurzinhalt' => 'Nicht MoG', 'aktion' => '', 'digital' => false, 'wichtig' => true, 'mog' => false]);
    $store->insertFall($sp, ['sprechstunden_id' => $sp, 'eintrag_id' => null, 'status' => 'offen', 'thema' => 'MoG-Fall', 'kontakt_name' => 'Max', 'mog' => true]);
    $store->insertFall($sp, ['sprechstunden_id' => $sp, 'eintrag_id' => null, 'status' => 'offen', 'thema' => 'Anderer Fall', 'kontakt_name' => 'Erika', 'mog' => false]);

    // Positiv: BR-Mitglied erhält die MoG-Liste mit markierten Einträgen und Fällen
    $liste = $serviceWith(['alice'], $store)->monatsgespraechListe('alice');
    if (count($liste['eintraege']) !== 1 || $liste['eintraege'][0]['kurzinhalt'] !== 'MoG-Thema') {
        throw new RuntimeException('MoG-Liste muss genau den markierten Eintrag liefern: ' . json_encode($liste));
    }
    if ($liste['eintraege'][0]['date'] !== '2026-12-05' || $liste['eintraege'][0]['member_uid'] !== 'alice') {
        throw new RuntimeException('MoG-Eintrag braucht Sprechstunden-Metadaten.');
    }
    if (count($liste['faelle']) !== 1 || $liste['faelle'][0]['thema'] !== 'MoG-Fall' || $liste['faelle'][0]['status'] !== 'offen') {
        throw new RuntimeException('MoG-Liste muss genau den markierten Fall liefern.');
    }

    // Leer, wenn nichts markiert ist
    $store->updateEntry($store->entries[$sp][0]['id'], ['mog' => false]);
    $store->updateFall(1, ['mog' => false]);
    $liste = $serviceWith(['alice'], $store)->monatsgespraechListe('alice');
    if ($liste !== ['eintraege' => [], 'faelle' => []]) throw new RuntimeException('Ohne Markierungen muss die Liste leer sein.');

    // Negativ: Nicht-BR-Mitglied wird fail-closed abgelehnt
    try {
        $serviceWith(['alice'], $store)->monatsgespraechListe('mallory');
        throw new RuntimeException('Nicht-Mitglied darf die MoG-Liste nicht abrufen.');
    } catch (SprechstundenAccessDeniedException) {
    }

    echo "MonatsgespraechListeTest: OK\n";
}
