<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager
        {
            public function isInGroup($uid, $gid): bool;
            public function getBackends(): array;
        }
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
            public function getBackends(): array
            {
                return [new class($this)
                {
                    public function __construct(private IGroupManager $groups)
                    {
                    }

                    public function groupExists(string $gid): bool
                    {
                        return $gid === 'BR-Mitglieder';
                    }

                    public function inGroup(string $uid, string $gid): bool
                    {
                        return $this->groups->isInGroup($uid, $gid);
                    }
                }];
            }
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

    // Gremiendaten bleiben auch nach Ausscheiden, altem Fristablauf und
    // Wiedereintritt erhalten. Der neue private Scope ist noch nicht modelliert.
    $store = new InMemorySprechstundenStore();
    $storage = new InMemoryAnhangStorage();
    $config = new FakeAppConfig();
    $t0 = 1800000000;
    foreach (['active', 'former', 'rejoined', 'unmarked'] as $uid)
    {
        $parent = $store->insert(['member_uid' => $uid, 'sprechstunde_date' => '2026-01-01']);
        $entry = $store->insertEntry((int)$parent['id'], ['bereich' => 'post', 'kurzinhalt' => 'synthetic committee record']);
        $store->insertFall((int)$parent['id'], ['eintrag_id' => (int)$entry['id'], 'status' => 'offen', 'notiz' => 'synthetic ongoing proceeding']);
        $attachment = $store->insertAnhang((int)$entry['id'], ['file_name' => 'synthetic.txt']);
        $storage->put(AnhangService::storagePath((int)$entry['id'], (int)$attachment['id'], 'synthetic.txt'), 'synthetic committee attachment');
        if ($uid !== 'unmarked')
        {
            $config->setValueString(Application::APP_ID, RetentionService::MARKER_PREFIX . $uid, '1');
        }
    }
    $before = [$store->rows, $store->entries, $store->faelle, $store->anhaenge, $storage->files, $config->values];
    foreach ([['active'], ['active', 'rejoined'], []] as $members)
    {
        $result = $serviceWith($members, $store, $config, $t0, $storage)->run();
        if ($result !== ['marked' => [], 'deleted' => []]
            || [$store->rows, $store->entries, $store->faelle, $store->anhaenge, $storage->files, $config->values] !== $before
            || $logger->infos !== [])
        {
            throw new RuntimeException('Mitgliedschaftsverlust darf Gremiendaten, laufende Einzelfälle, Anhänge oder alte Marker nicht verändern.');
        }
    }

    echo "RetentionServiceTest: OK\n";
}
