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
    use OCA\BrSprechstundenbuch\Service\BrMembershipSnapshot;
    use OCA\BrSprechstundenbuch\Service\BrRoleGateway;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessDeniedException;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCP\IGroupManager;

    $snapshot = new BrMembershipSnapshot('br-mitglieder');
    $gateway = new class($snapshot) extends BrRoleGateway {
        public function __construct(private ?BrMembershipSnapshot $snapshot) {}
        public function snapshot(): ?BrMembershipSnapshot { return $this->snapshot; }
    };
    $groups = new class implements IGroupManager {
        public function isInGroup($uid, $gid): bool { return in_array($uid, ['alice', 'bob'], true) && $gid === 'br-mitglieder'; }
    };

    $store = new InMemorySprechstundenStore();
    $access = new SprechstundenAccessService($gateway, $groups);
    $fachService = new SprechstundenService(
        $access,
        $store,
        new BereichsKonfigurationService(new FakeAppConfig(), new InMemorySprechstundenStore()),
        new AnhangLifecycleService($store, new InMemoryAnhangStorage()),
    );
    $serviceWith = static function () use ($access, $store, $fachService): SprechstundenberichtService {
        return new SprechstundenberichtService($access, $store, $fachService);
    };

    $sp = $fachService->create('alice', '2026-12-10');
    $spId = (int)$sp['id'];
    $e1 = $fachService->addEntry('alice', $spId, ['bereich' => 'tel', 'kurzinhalt' => 'Anruf', 'aktion' => '', 'wichtig' => false]);
    $eintragId = (int)$e1['id'];
    $fall = $fachService->createFall('alice', $spId, ['thema' => 'Urlaub', 'eintrag_id' => $eintragId]);
    $fallId = (int)$fall['id'];

    // Positiv: Eintrag als MoG markieren (BR-Mitglied mit Bearbeitungsrecht)
    $result = $serviceWith()->setMogMarkierung('alice', 'eintrag', $eintragId, true);
    if (($result['typ'] ?? null) !== 'eintrag' || (int)($result['id'] ?? 0) !== $eintragId || ($result['mog'] ?? null) !== true) {
        throw new RuntimeException('setMogMarkierung muss {typ,id,mog} des Eintrags liefern: ' . json_encode($result));
    }
    $mog = $serviceWith()->monatsgespraechListe('alice');
    if (count($mog['eintraege']) !== 1 || (int)$mog['eintraege'][0]['id'] !== $eintragId) {
        throw new RuntimeException('Markierter Eintrag muss in der MoG-Liste erscheinen.');
    }

    // Positiv: Fall als MoG markieren
    $resultFall = $serviceWith()->setMogMarkierung('alice', 'fall', $fallId, true);
    if (($resultFall['mog'] ?? null) !== true || ($resultFall['typ'] ?? null) !== 'fall') {
        throw new RuntimeException('setMogMarkierung muss den Fall als MoG melden: ' . json_encode($resultFall));
    }
    $mog = $serviceWith()->monatsgespraechListe('alice');
    if (count($mog['faelle']) !== 1 || (int)$mog['faelle'][0]['id'] !== $fallId) {
        throw new RuntimeException('Markierter Fall muss in der MoG-Liste erscheinen.');
    }

    // Positiv: Entmarkieren in der Sitzung entfernt den Eintrag aus der Liste
    $serviceWith()->setMogMarkierung('alice', 'eintrag', $eintragId, false);
    $mog = $serviceWith()->monatsgespraechListe('alice');
    if (count($mog['eintraege']) !== 0 || count($mog['faelle']) !== 1) {
        throw new RuntimeException('Entmarkierter Eintrag darf nicht mehr in der MoG-Liste sein: ' . json_encode($mog));
    }

    // Negativ: Nicht-BR-Mitglied darf nicht ändern
    try {
        $serviceWith()->setMogMarkierung('mallory', 'eintrag', $eintragId, true);
        throw new RuntimeException('Nicht-BR-Mitglied darf MoG-Markierung nicht ändern.');
    } catch (SprechstundenAccessDeniedException) {
    }

    // Negativ: BR-Mitglied ohne Bearbeitungsrecht (nicht Ersteller/Bearbeiter) darf nicht ändern
    try {
        $serviceWith()->setMogMarkierung('bob', 'eintrag', $eintragId, true);
        throw new RuntimeException('BR-Mitglied ohne Bearbeitungsrecht darf MoG-Markierung nicht ändern.');
    } catch (SprechstundenAccessDeniedException) {
    }

    // Negativ: unbekannter Typ wird abgelehnt
    try {
        $serviceWith()->setMogMarkierung('alice', 'sonstiges', $eintragId, true);
        throw new RuntimeException('Unbekannter MoG-Typ muss abgelehnt werden.');
    } catch (InvalidArgumentException) {
    }

    echo "MogMarkierungWriteTest OK\n";
}
