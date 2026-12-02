<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager { public function isInGroup($uid, $gid): bool; }
    }
}

namespace OCP\AppFramework\Utility {
    if (!interface_exists(ITimeFactory::class)) {
        interface ITimeFactory { public function getTime(): int; }
    }
}

namespace Psr\Log {
    if (!interface_exists(LoggerInterface::class)) {
        interface LoggerInterface { public function info($message, array $context = []): void; }
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\AppInfo\Application;
    use OCA\BrSprechstundenbuch\Service\BrRoleGateway;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage;
    use OCA\BrSprechstundenbuch\Service\AnhangService;
    use OCA\BrSprechstundenbuch\Service\RetentionService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCA\BrSprechstundenbuch\Service\BrMembershipSnapshot;
    use OCP\AppFramework\Utility\ITimeFactory;
    use OCP\IGroupManager;
    use Psr\Log\LoggerInterface;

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
    $timeWith = static function (int $now): ITimeFactory {
        return new class($now) implements ITimeFactory {
            public function __construct(private int $now) {}
            public function getTime(): int { return $this->now; }
        };
    };
    $logger = new class implements LoggerInterface {
        public array $infos = [];
        public function info($message, array $context = []): void { $this->infos[] = [$message, $context]; }
    };
    $snapshot = new BrMembershipSnapshot('BR-Mitglieder');
    $serviceWith = static function (array $members, InMemorySprechstundenStore $store, FakeAppConfig $config, int $now, ?InMemoryAnhangStorage $storage = null) use ($gatewayWith, $groupsWith, $timeWith, $logger, $snapshot): RetentionService {
        return new RetentionService(
            new SprechstundenAccessService($gatewayWith($snapshot), $groupsWith($members)),
            $store,
            $config,
            new \OCA\BrSprechstundenbuch\Service\MembershipLock(new \OCA\BrSprechstundenbuch\Tests\Support\FakeLockingProvider(), $config),
            $timeWith($now),
            $logger,
            new \OCA\BrSprechstundenbuch\Service\AnhangLifecycleService($store, $storage ?? new InMemoryAnhangStorage()),
        );
    };

    // Setup: alice ist aktives BR-Mitglied, bob ausgetreten
    $store = new InMemorySprechstundenStore();
    $config = new FakeAppConfig();
    $t0 = 1800000000;
    $mk = static function (string $uid) use ($store): int {
        $store->insert(['member_uid' => $uid, 'sprechstunde_date' => '2026-11-28', 'created_at' => new DateTimeImmutable('@' . 1800000000)]);
        $spId = (int)$store->listForMember($uid)[0]['id'];
        $store->insertEntry($spId, ['sprechstunden_id' => $spId, 'bereich' => 'tel', 'absender' => 'x', 'kurzinhalt' => 'y', 'aktion' => 'z', 'digital' => true, 'wichtig' => false]);
        $store->insertFall($spId, ['sprechstunden_id' => $spId, 'eintrag_id' => null, 'status' => 'offen']);
        return $spId;
    };
    $mk('alice');
    $mk('bob');

    // 1. Aktives Mitglied: nichts markiert, nichts gelöscht
    $r = $serviceWith(['alice', 'bob'], $store, $config, $t0)->run();
    if ($r !== ['marked' => [], 'deleted' => []]) throw new RuntimeException('Aktive Mitglieder dürfen nicht angefasst werden: ' . json_encode($r));

    // 2. bob tritt aus: erster Lauf setzt nur den Amtszeitende-Marker
    $r = $serviceWith(['alice'], $store, $config, $t0)->run();
    if ($r['marked'] !== ['bob'] || $r['deleted'] !== []) throw new RuntimeException('Erster Lauf nach Austritt muss markieren: ' . json_encode($r));
    $marker = $config->getValueString(Application::APP_ID, RetentionService::MARKER_PREFIX . 'bob', '');
    if ($marker !== (string)$t0) throw new RuntimeException('Marker muss jetzt gesetzt sein.');
    if (count($store->listForMember('bob')) !== 1) throw new RuntimeException('Bob darf vor Fristablauf nicht gelöscht werden.');

    // 3. Vor Ablauf von 1 Jahr: weiterhin nichts gelöscht
    $r = $serviceWith(['alice'], $store, $config, $t0 + RetentionService::RETENTION_SECONDS - 10)->run();
    if ($r !== ['marked' => [], 'deleted' => []]) throw new RuntimeException('Vor Fristablauf darf nicht gelöscht werden.');
    if (count($store->listForMember('bob')) !== 1) throw new RuntimeException('Bob muss vor Fristablauf bestehen bleiben.');

    // 4. Nach Ablauf von 1 Jahr: alle Daten von bob gelöscht (Sprechstunde + Eintrag + Fall), Marker entfernt
    $r = $serviceWith(['alice'], $store, $config, $t0 + RetentionService::RETENTION_SECONDS + 5)->run();
    if ($r['deleted'] !== ['bob'] || $r['marked'] !== []) throw new RuntimeException('Nach Fristablauf muss gelöscht werden: ' . json_encode($r));
    if ($store->listForMember('bob') !== []) throw new RuntimeException('Sprechstunden von bob müssen gelöscht sein.');
    if ($store->listEntriesForSprechstunde(2) !== [] || $store->listFaelleForSprechstunde(2) !== []) throw new RuntimeException('Einträge und Fälle von bob müssen kaskadiert gelöscht sein.');
    if (count($store->listAllFaelle()) !== 1) throw new RuntimeException('Nur alices Fall darf übrig bleiben.');
    if ($config->getValueString(Application::APP_ID, RetentionService::MARKER_PREFIX . 'bob', '') !== '') throw new RuntimeException('Marker muss nach Löschung entfernt sein.');
    if (count($store->listForMember('alice')) !== 1) throw new RuntimeException('Alice darf nicht betroffen sein.');
    if (count($logger->infos) !== 1) throw new RuntimeException('Löschung muss geloggt werden.');

    // 5. Wiedereintritt: Marker wird entfernt, keine Löschung
    $store2 = new InMemorySprechstundenStore();
    $config2 = new FakeAppConfig();
    $mk2 = $mk;
    $spCarol = null;
    $store2->insert(['member_uid' => 'carol', 'sprechstunde_date' => '2026-11-28', 'created_at' => new DateTimeImmutable('@' . $t0)]);
    $config2->setValueString(Application::APP_ID, RetentionService::MARKER_PREFIX . 'carol', (string)($t0 - 10));
    $r = $serviceWith(['carol'], $store2, $config2, $t0 + RetentionService::RETENTION_SECONDS + 100)->run();
    if ($r !== ['marked' => [], 'deleted' => []]) throw new RuntimeException('Wiedereintritt darf nicht löschen: ' . json_encode($r));
    if ($config2->getValueString(Application::APP_ID, RetentionService::MARKER_PREFIX . 'carol', 'x') !== 'x') throw new RuntimeException('Marker muss bei Wiedereintritt entfernt werden.');
    if (count($store2->listForMember('carol')) !== 1) throw new RuntimeException('Carol muss nach Wiedereintritt bestehen bleiben.');

    // 6. Fail-safe: Provider unbekannt -> nie löschen, auch nach Frist
    $store3 = new InMemorySprechstundenStore();
    $config3 = new FakeAppConfig();
    $store3->insert(['member_uid' => 'dave', 'sprechstunde_date' => '2026-11-28', 'created_at' => new DateTimeImmutable('@' . $t0)]);
    $config3->setValueString(Application::APP_ID, RetentionService::MARKER_PREFIX . 'dave', (string)($t0 - 10));
    $r = (new RetentionService(
        new SprechstundenAccessService($gatewayWith(null), $groupsWith([])),
        $store3,
        $config3,
        new \OCA\BrSprechstundenbuch\Service\MembershipLock(new \OCA\BrSprechstundenbuch\Tests\Support\FakeLockingProvider(), $config3),
        $timeWith($t0 + RetentionService::RETENTION_SECONDS + 100),
        $logger,
        new \OCA\BrSprechstundenbuch\Service\AnhangLifecycleService($store3, new \OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage()),
    ))->run();
    if ($r !== ['marked' => [], 'deleted' => []]) throw new RuntimeException('Bei unknown darf nicht gelöscht werden: ' . json_encode($r));
    if (count($store3->listForMember('dave')) !== 1) throw new RuntimeException('Fail-safe: Daten müssen bei unknown bestehen bleiben.');

    // 7. Kaputter Marker (nicht numerisch) wird neu gesetzt statt zu löschen
    $store4 = new InMemorySprechstundenStore();
    $config4 = new FakeAppConfig();
    $store4->insert(['member_uid' => 'erin', 'sprechstunde_date' => '2026-11-28', 'created_at' => new DateTimeImmutable('@' . $t0)]);
    $config4->setValueString(Application::APP_ID, RetentionService::MARKER_PREFIX . 'erin', 'kaputt');
    $r = $serviceWith(['alice'], $store4, $config4, $t0 + RetentionService::RETENTION_SECONDS + 100)->run();
    if ($r['marked'] !== ['erin'] || $r['deleted'] !== []) throw new RuntimeException('Kaputter Marker muss neu gesetzt werden: ' . json_encode($r));
    if (count($store4->listForMember('erin')) !== 1) throw new RuntimeException('Bei kaputtem Marker darf nicht gelöscht werden.');

    // Retention muss dieselbe Binärdatenbereinigung nutzen und bei Fehlern
    // den fälligen Marker für den nächsten Lauf erhalten.
    $fileStore = new InMemorySprechstundenStore();
    $fileStorage = new InMemoryAnhangStorage();
    $fileConfig = new FakeAppConfig();
    $parent = $fileStore->insert(['member_uid' => 'former', 'sprechstunde_date' => '2026-11-28']);
    $entry = $fileStore->insertEntry((int)$parent['id'], ['bereich' => 'post']);
    $meta = $fileStore->insertAnhang((int)$entry['id'], ['file_name' => 'retained.txt']);
    $path = AnhangService::storagePath((int)$entry['id'], (int)$meta['id'], 'retained.txt');
    $fileStorage->put($path, 'synthetic');
    $fileStorage->failDeletePath = $path;
    $fileConfig->setValueString(Application::APP_ID, RetentionService::MARKER_PREFIX . 'former', (string)$t0);
    try
    {
        $serviceWith([], $fileStore, $fileConfig, $t0 + RetentionService::RETENTION_SECONDS, $fileStorage)->run();
        throw new RuntimeException('Retention darf fehlgeschlagene Dateilöschung nicht als Erfolg melden.');
    }
    catch (RuntimeException $error)
    {
        if ($error->getMessage() !== 'Synthetic storage deletion failed.')
        {
            throw $error;
        }
    }
    if ($fileStore->getById((int)$parent['id']) === null || $fileConfig->getValueString(Application::APP_ID, RetentionService::MARKER_PREFIX . 'former', '') !== (string)$t0)
    {
        throw new RuntimeException('Fehlgeschlagene Retention muss Sprechstunde und Marker für Wiederholung erhalten.');
    }
    $fileStorage->failDeletePath = null;
    $result = $serviceWith([], $fileStore, $fileConfig, $t0 + RetentionService::RETENTION_SECONDS, $fileStorage)->run();
    if ($result['deleted'] !== ['former'] || $fileStorage->files !== [] || $fileStore->anhaenge !== [])
    {
        throw new RuntimeException('Erneuter Retentionlauf muss Binärdaten und Metadaten vollständig entfernen.');
    }

    // Zwei-Läufe-Vertrag: Backend-Recheck direkt vor der Löschung.
    // Fall 8: Mitgliedschaft zwischen erstem Read und Recheck wiederhergestellt
    // -> keine Löschung, Marker wird entfernt.
    $flipStore = new InMemorySprechstundenStore();
    $flipConfig = new FakeAppConfig();
    $flipStore->insert(['member_uid' => 'frank', 'sprechstunde_date' => '2026-11-28', 'created_at' => new DateTimeImmutable('@' . $t0)]);
    $flipConfig->setValueString(Application::APP_ID, RetentionService::MARKER_PREFIX . 'frank', (string)($t0 - 10));
    $flipGroups = new class implements IGroupManager {
        public int $calls = 0;
        public function isInGroup($uid, $gid): bool {
            $this->calls++;
            // erster Read (Loop): non-member; Recheck vor Löschung: member
            return $uid === 'frank' && $gid === 'BR-Mitglieder' && $this->calls > 1;
        }
    };
    $flipService = new RetentionService(
        new SprechstundenAccessService($gatewayWith($snapshot), $flipGroups),
        $flipStore,
        $flipConfig,
        new \OCA\BrSprechstundenbuch\Service\MembershipLock(new \OCA\BrSprechstundenbuch\Tests\Support\FakeLockingProvider(), $flipConfig),
        $timeWith($t0 + RetentionService::RETENTION_SECONDS + 100),
        $logger,
        new \OCA\BrSprechstundenbuch\Service\AnhangLifecycleService($flipStore, new \OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage()),
    );
    $flipResult = $flipService->run();
    if ($flipResult !== ['marked' => [], 'deleted' => []]
        || $flipStore->listForMember('frank') === []
        || $flipConfig->getValueString(Application::APP_ID, RetentionService::MARKER_PREFIX . 'frank', 'x') !== 'x')
    {
        throw new RuntimeException('Recheck member: keine Löschung, Marker entfernt.');
    }

    // Fall 9: Recheck liefert unknown (Backend kann die Konfiguration nach dem
    // Loop-Read nicht mehr auflösen) -> keine Löschung, Marker bleibt erhalten.
    $unknownStore = new InMemorySprechstundenStore();
    $unknownConfig = new FakeAppConfig();
    $unknownStore->insert(['member_uid' => 'gina', 'sprechstunde_date' => '2026-11-28', 'created_at' => new DateTimeImmutable('@' . $t0)]);
    $unknownConfig->setValueString(Application::APP_ID, RetentionService::MARKER_PREFIX . 'gina', (string)($t0 - 10));
    $unknownGateway = new class($snapshot) extends BrRoleGateway {
        public bool $resolvable = true;
        public function __construct(private ?BrMembershipSnapshot $snap) {}
        public function snapshot(): ?BrMembershipSnapshot { return $this->resolvable ? $this->snap : null; }
    };
    $unknownGroups = new class($unknownGateway) implements IGroupManager {
        public function __construct(private BrRoleGateway $gw) {}
        public function isInGroup($uid, $gid): bool {
            // Nach dem ersten Loop-Read ist die Konfiguration backendseitig nicht mehr auflösbar.
            $this->gw->resolvable = false;
            return false;
        }
    };
    $unknownService = new RetentionService(
        new SprechstundenAccessService($unknownGateway, $unknownGroups),
        $unknownStore,
        $unknownConfig,
        new \OCA\BrSprechstundenbuch\Service\MembershipLock(new \OCA\BrSprechstundenbuch\Tests\Support\FakeLockingProvider(), $unknownConfig),
        $timeWith($t0 + RetentionService::RETENTION_SECONDS + 100),
        $logger,
        new \OCA\BrSprechstundenbuch\Service\AnhangLifecycleService($unknownStore, new InMemoryAnhangStorage()),
    );
    $unknownResult = $unknownService->run();
    if ($unknownResult !== ['marked' => [], 'deleted' => []]
        || $unknownStore->listForMember('gina') === []
        || $unknownConfig->getValueString(Application::APP_ID, RetentionService::MARKER_PREFIX . 'gina', '') === '')
    {
        throw new RuntimeException('Recheck unknown: keine Löschung, Marker bleibt erhalten.');
    }

    echo "RetentionServiceTest: OK\n";
}
