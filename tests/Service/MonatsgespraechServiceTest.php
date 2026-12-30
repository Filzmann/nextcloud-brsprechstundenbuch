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
    use OCA\BrSprechstundenbuch\Service\SprechstundenService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCA\BrSprechstundenbuch\Service\AnhangLifecycleService;
    use OCA\BrSprechstundenbuch\Service\BrMembershipSnapshot;
    use OCP\IGroupManager;

    $validSnapshot = new BrMembershipSnapshot('br-mitglieder');
    $gateway = new class($validSnapshot) extends BrRoleGateway {
        public function __construct(private ?BrMembershipSnapshot $snapshot) {}
        public function snapshot(): ?BrMembershipSnapshot { return $this->snapshot; }
    };
    $groups = new class implements IGroupManager {
        public function isInGroup($uid, $gid): bool { return in_array($uid, ['alice', 'bob'], true) && $gid === 'br-mitglieder'; }
    };
    $service = new SprechstundenService(
        new SprechstundenAccessService($gateway, $groups),
        $store = new InMemorySprechstundenStore(),
        new BereichsKonfigurationService(new FakeAppConfig(), new InMemorySprechstundenStore()),
        new AnhangLifecycleService($store, new InMemoryAnhangStorage()),
    );
    $sp = $service->create('alice', '2026-12-10');
    $spId = (int)$sp['id'];

    // Einträge und ein Einzelfall als Ausgangsdaten
    $e1 = $service->addEntry('alice', $spId, ['bereich' => 'tel', 'kurzinhalt' => 'Anruf', 'aktion' => '', 'wichtig' => false]);
    $e2 = $service->addEntry('alice', $spId, ['bereich' => 'post', 'kurzinhalt' => 'Brief', 'aktion' => '', 'wichtig' => true]);
    $fall = $service->createFall('alice', $spId, ['thema' => 'Urlaub', 'eintrag_id' => (int)$e1['id']]);
    $fallId = (int)$fall['id'];

    // Red: mog existiert noch nicht — Defaults sind false
    if (($e1['mog'] ?? null) !== false || ($fall['mog'] ?? null) !== false) {
        throw new RuntimeException('mog-Default muss false sein.');
    }

    // Positiv: MoG-Markierung am Eintrag setzen und wieder entfernen
    $marked = $service->setEntryMog('alice', (int)$e1['id'], true);
    if (($marked['mog'] ?? null) !== true) throw new RuntimeException('Eintrag muss als MoG markiert sein.');
    $service->setFallMog('alice', $fallId, true);
    $mog = $service->listMog('alice');
    if (count($mog['eintraege']) !== 1 || (int)$mog['eintraege'][0]['id'] !== (int)$e1['id']) {
        throw new RuntimeException('MoG-Liste muss den markierten Eintrag enthalten: ' . json_encode($mog));
    }
    if (count($mog['faelle']) !== 1 || (int)$mog['faelle'][0]['id'] !== $fallId) {
        throw new RuntimeException('MoG-Liste muss den markierten Fall enthalten.');
    }
    // Zweiter Eintrag markieren: Liste wächst, unmarkierter wichtig-Eintrag bleibt draußen
    $service->setEntryMog('alice', (int)$e2['id'], true);
    $mog = $service->listMog('alice');
    if (count($mog['eintraege']) !== 2) throw new RuntimeException('Beide markierten Einträge erwartet.');
    // Entmarkieren entfernt aus der Liste
    $service->setEntryMog('alice', (int)$e2['id'], false);
    $mog = $service->listMog('alice');
    if (count($mog['eintraege']) !== 1 || (int)$mog['eintraege'][0]['id'] !== (int)$e1['id']) {
        throw new RuntimeException('Entmarkierter Eintrag darf nicht mehr in der MoG-Liste sein.');
    }
    $service->setFallMog('alice', $fallId, false);
    $mog = $service->listMog('alice');
    if ($mog['faelle'] !== []) throw new RuntimeException('Entmarkierter Fall darf nicht mehr in der MoG-Liste sein.');

    // updateEntry ohne mog im Payload lässt die Markierung erhalten; mit mog=false setzt sie zurück
    $service->setEntryMog('alice', (int)$e1['id'], true);
    $service->updateEntry('alice', (int)$e1['id'], ['kurzinhalt' => 'Anruf aktualisiert']);
    if (($service->listMog('alice')['eintraege'][0]['kurzinhalt'] ?? null) !== 'Anruf aktualisiert') {
        throw new RuntimeException('MoG-Markierung muss bei Update ohne mog-Feld erhalten bleiben.');
    }
    $service->updateEntry('alice', (int)$e1['id'], ['mog' => false]);
    if (count($service->listMog('alice')['eintraege']) !== 0) throw new RuntimeException('mog=false im Update muss die Markierung entfernen.');

    // updateFall mit mog: Markierung steuerbar, Status bleibt unverändert
    $service->updateFall('alice', $fallId, ['mog' => true]);
    $reloaded = $service->listMog('alice');
    if (count($reloaded['faelle']) !== 1 || $reloaded['faelle'][0]['status'] !== 'offen') {
        throw new RuntimeException('updateFall mit mog muss Status unangetastet lassen.');
    }
    $service->updateFall('alice', $fallId, ['mog' => false]);
    if ($service->listMog('alice')['faelle'] !== []) throw new RuntimeException('updateFall mog=false muss entfernen.');

    // createFall mit mog=true legt markierten Fall an
    $fall2 = $service->createFall('alice', $spId, ['thema' => 'Dienstplan', 'mog' => true]);
    if (($fall2['mog'] ?? null) !== true || count($service->listMog('alice')['faelle']) !== 1) {
        throw new RuntimeException('Neu angelegter Fall muss mog=true übernehmen.');
    }

    // Negativ: Nicht-BR-Mitglied darf weder markieren noch die Liste lesen
    foreach ([
        fn() => $service->setEntryMog('mallory', (int)$e1['id'], true),
        fn() => $service->setFallMog('mallory', $fallId, true),
        fn() => $service->listMog('mallory'),
    ] as $call) {
        try {
            $call();
            throw new RuntimeException('Nicht-Mitglied darf keine MoG-Änderung vornehmen.');
        } catch (SprechstundenAccessDeniedException) {
        }
    }
    if (count($service->listMog('alice')['eintraege']) !== 0 || count($service->listMog('alice')['faelle']) !== 1) {
        throw new RuntimeException('Verweigerte Zugriffe dürfen keine Daten ändern.');
    }

    // Negativ: fremder Eintrag/Fall (andere Sprechstunde) bleibt unzugreifbar
    $spBob = $service->create('bob', '2026-12-11');
    $eBob = $service->addEntry('bob', (int)$spBob['id'], ['bereich' => 'tel', 'kurzinhalt' => 'fremd', 'aktion' => '']);
    try {
        $service->setEntryMog('alice', (int)$eBob['id'], true);
        throw new RuntimeException('Fremder Eintrag darf nicht markierbar sein.');
    } catch (SprechstundenAccessDeniedException) {
    }

    echo "MonatsgespraechServiceTest: OK\n";
}
