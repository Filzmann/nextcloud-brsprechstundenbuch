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
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCA\BrSprechstundenbuch\Service\BrMembershipSnapshot;
    use OCP\IGroupManager;

    $validSnapshot = new BrMembershipSnapshot('br-mitglieder');
    $gateway = new class($validSnapshot) extends BrRoleGateway {
        public function __construct(private ?BrMembershipSnapshot $snapshot) {}
        public function snapshot(): ?BrMembershipSnapshot { return $this->snapshot; }
    };
    $groups = new class implements IGroupManager {
        public function isInGroup($uid, $gid): bool { return $uid === 'alice' && $gid === 'br-mitglieder'; }
    };
    $service = new SprechstundenService(new SprechstundenAccessService($gateway, $groups), $store = new InMemorySprechstundenStore(), new BereichsKonfigurationService(new FakeAppConfig(), new InMemorySprechstundenStore()), new \OCA\BrSprechstundenbuch\Service\AnhangLifecycleService($store, new \OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage()));
    $sp = $service->create('alice', '2026-11-30');

    // Positiv: Eintrag in jedem konfigurierbaren Bereich
    foreach (['post', 'tel', 'email', 'fax', 'kopano', 'besuch', 'todo'] as $bereich) {
        $entry = $service->addEntry('alice', (int)$sp['id'], [
            'bereich' => $bereich,
            'absender' => 'Max Mustermann',
            'kurzinhalt' => 'Anfrage zu Mehrarbeit',
            'aktion' => 'Beratung, Ablage digital',
            'digital' => true,
            'wichtig' => $bereich === 'besuch',
        ]);
        if (($entry['bereich'] ?? null) !== $bereich || ($entry['wichtig'] ?? null) !== ($bereich === 'besuch')) {
            throw new RuntimeException('Eintrag wurde nicht korrekt gespeichert: ' . $bereich);
        }
    }
    if (count($service->listEntries('alice', (int)$sp['id'])) !== 7) {
        throw new RuntimeException('Alle sieben Bereichs-Einträge fehlen.');
    }

    // Negativ: fremde Sprechstunde (anderer Member) grants no access, no data change
    try {
        $service->addEntry('mallory', (int)$sp['id'], ['bereich' => 'tel', 'absender' => '', 'kurzinhalt' => '', 'aktion' => '', 'digital' => true, 'wichtig' => false]);
        throw new RuntimeException('Fremde Sprechstunde darf nicht beschrieben werden.');
    } catch (SprechstundenAccessDeniedException) {
    }
    if (count($service->listEntries('alice', (int)$sp['id'])) !== 7) {
        throw new RuntimeException('Verweigerteter Eintrag hat Daten verändert.');
    }
    try {
        $service->listEntries('mallory', (int)$sp['id']);
        throw new RuntimeException('Fremde Sprechstunde darf nicht gelesen werden.');
    } catch (SprechstundenAccessDeniedException) {
    }

    // Positiv (Entscheidung 28.11.2026): jedes BR-Mitglied darf Einträge lesen
    $groupsBob = new class implements IGroupManager {
        public function isInGroup($uid, $gid): bool { return in_array($uid, ['alice', 'bob'], true) && $gid === 'br-mitglieder'; }
    };
    $serviceBob = new SprechstundenService(new SprechstundenAccessService($gateway, $groupsBob), $store, new BereichsKonfigurationService(new FakeAppConfig(), new InMemorySprechstundenStore()), new \OCA\BrSprechstundenbuch\Service\AnhangLifecycleService($store, new \OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage()));
    if (count($serviceBob->listEntries('bob', (int)$sp['id'])) !== 7) {
        throw new RuntimeException('BR-Mitglied muss fremde Einträge lesen dürfen.');
    }
    // Schreiben bleibt auf die eigene Sprechstunde beschränkt
    try {
        $serviceBob->addEntry('bob', (int)$sp['id'], ['bereich' => 'tel', 'absender' => '', 'kurzinhalt' => '', 'aktion' => '', 'digital' => true, 'wichtig' => false]);
        throw new RuntimeException('Fremde Sprechstunde darf auch von BR-Mitgliedern nicht beschrieben werden.');
    } catch (SprechstundenAccessDeniedException) {
    }
    if (count($service->listEntries('alice', (int)$sp['id'])) !== 7) {
        throw new RuntimeException('Verweigertes Schreiben hat Daten verändert.');
    }

    // Negativ: unbekannter Bereich
    try {
        $service->addEntry('alice', (int)$sp['id'], ['bereich' => 'privat', 'absender' => '', 'kurzinhalt' => '', 'aktion' => '', 'digital' => true, 'wichtig' => false]);
        throw new RuntimeException('Unbekannter Bereich muss abgelehnt werden.');
    } catch (InvalidArgumentException) {
    }

    // Negativ: deaktivierter Bereich (Admin-Konfiguration) wird abgelehnt, bestehende Einträge bleiben sichtbar
    $configDeaktiviert = new FakeAppConfig();
    $configDeaktiviert->setValueString('brsprechstundenbuch', 'active_bereiche', '["post"]');
    $serviceFaxeAus = new SprechstundenService(new SprechstundenAccessService($gateway, $groups), $store, new BereichsKonfigurationService($configDeaktiviert, $store), new \OCA\BrSprechstundenbuch\Service\AnhangLifecycleService($store, new \OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage()));
    try {
        $serviceFaxeAus->addEntry('alice', (int)$sp['id'], ['bereich' => 'fax', 'absender' => '', 'kurzinhalt' => '', 'aktion' => '', 'digital' => true, 'wichtig' => false]);
        throw new RuntimeException('Deaktivierter Bereich muss abgelehnt werden.');
    } catch (InvalidArgumentException) {
    }
    if (count($serviceFaxeAus->listEntries('alice', (int)$sp['id'])) !== 7) {
        throw new RuntimeException('Bestehende Einträge müssen trotz deaktiviertem Bereich sichtbar bleiben.');
    }
    $entryPost = $serviceFaxeAus->addEntry('alice', (int)$sp['id'], ['bereich' => 'post', 'absender' => 'x', 'kurzinhalt' => 'y', 'aktion' => 'z', 'digital' => false, 'wichtig' => false]);
    if (($entryPost['bereich'] ?? null) !== 'post') {
        throw new RuntimeException('Aktiver Bereich muss weiterhin erfassbar sein.');
    }

    // Negativ: zu lange Felder
    try {
        $service->addEntry('alice', (int)$sp['id'], ['bereich' => 'post', 'absender' => str_repeat('x', 256), 'kurzinhalt' => '', 'aktion' => '', 'digital' => true, 'wichtig' => false]);
        throw new RuntimeException('Zu langer Absender muss abgelehnt werden.');
    } catch (InvalidArgumentException) {
    }
    if (count($service->listEntries('alice', (int)$sp['id'])) !== 8) {
        throw new RuntimeException('Ungültiger Eintrag hat Daten verändert.');
    }

    echo "SprechstundenEintraegeServiceTest: OK\n";
}
