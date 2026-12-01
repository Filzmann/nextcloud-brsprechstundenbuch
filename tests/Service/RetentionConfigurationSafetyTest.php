<?php

declare(strict_types=1);

namespace OCP
{
    interface IGroupManager
    {
        public function groupExists(string $gid): bool;
        public function isInGroup(string $uid, string $gid): bool;
    }
}

namespace OCP\AppFramework\Utility
{
    interface ITimeFactory
    {
        public function getTime(): int;
    }
}

namespace Psr\Log
{
    interface LoggerInterface
    {
        public function info(string $message, array $context = []): void;
    }
}

namespace
{
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Service\AnhangLifecycleService;
    use OCA\BrSprechstundenbuch\Service\AnhangService;
    use OCA\BrSprechstundenbuch\Service\BrRoleGateway;
    use OCA\BrSprechstundenbuch\Service\MembershipLock;
    use OCA\BrSprechstundenbuch\Service\MembershipSettings;
    use OCA\BrSprechstundenbuch\Service\RetentionService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeLockingProvider;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCP\Lock\ILockingProvider;

    // Gemeinsame Sperrgrenze: Konfigurationsänderung und Retentionlauf acquire'n
    // beide denselben exklusiven Lock; erst danach wird der requestlokale
    // AppConfig-Cache geleert und frisch gelesen. Dadurch sieht ein Retentionlauf,
    // der nach einem Gruppenwechsel startet, garantiert den neuen Pausenstand —
    // auch wenn seine eigene Requestinstanz vorher einen ready-Wert gecacht hatte.
    class_exists(FakeAppConfig::class);
    $shared = new stdClass();
    $shared->values = [];
    $locking = new FakeLockingProvider();
    $cachedConfig = static function () use ($shared, $locking): \OCP\IAppConfig
    {
        return new class($shared, $locking) implements \OCP\IAppConfig
        {
            private array $cache = [];

            public function __construct(private stdClass $shared, private FakeLockingProvider $locking)
            {
            }

            public function getValueString(string $app, string $key, string $default = ''): string
            {
                $id = $app . '/' . $key;
                if (!array_key_exists($id, $this->cache))
                {
                    $this->cache[$id] = $this->shared->values[$id] ?? $default;
                }
                return $this->cache[$id];
            }

            public function setValueString(string $app, string $key, string $value): void
            {
                $this->shared->values[$app . '/' . $key] = $value;
                $this->cache[$app . '/' . $key] = $value;
            }

            public function deleteKey(string $app, string $key): void
            {
                unset($this->shared->values[$app . '/' . $key], $this->cache[$app . '/' . $key]);
            }

            public function clearCache(bool $reload = false): void
            {
                $this->cache = [];
            }
        };
    };
    $groups = new class implements \OCP\IGroupManager
    {
        public function groupExists(string $gid): bool
        {
            return in_array($gid, ['before', 'after'], true);
        }

        public function isInGroup(string $uid, string $gid): bool
        {
            return $uid === 'member' && $gid === 'before';
        }
    };
    $store = new InMemorySprechstundenStore();
    $storage = new InMemoryAnhangStorage();
    $cronConfig = $cachedConfig();
    $adminConfig = $cachedConfig();
    $lockFor = static fn (\OCP\IAppConfig $config): MembershipLock => new MembershipLock($locking, $config);
    // Die Cron-Requestinstanz hat einen früheren ready-Stand gecacht.
    $adminConfig->setValueString('brsprechstundenbuch', MembershipSettings::CONFIG_KEY, json_encode([
        'group_id' => 'before',
        'retention_paused' => false,
        'reason' => 'ready',
    ], JSON_THROW_ON_ERROR));
    $cronSettings = new MembershipSettings($cronConfig, $groups, $store, $lockFor($cronConfig));
    $cronAccess = new SprechstundenAccessService(new BrRoleGateway($cronSettings), $groups);
    if (!$cronAccess->isBrMember('member') || $cronAccess->isBrMember('technical-admin'))
    {
        throw new RuntimeException('Die Sperrgrenze darf gültige Fachrechte weder sperren noch erweitern.');
    }
    foreach (['former-a', 'former-a', 'former-b'] as $uid)
    {
        $parent = $store->insert(['member_uid' => $uid, 'sprechstunde_date' => '2026-12-01']);
        $entry = $store->insertEntry((int)$parent['id'], ['bereich' => 'post']);
        $attachment = $store->insertAnhang((int)$entry['id'], ['file_name' => 'synthetic.txt']);
        $storage->put(AnhangService::storagePath((int)$entry['id'], (int)$attachment['id'], 'synthetic.txt'), 'synthetic');
        $adminConfig->setValueString('brsprechstundenbuch', RetentionService::MARKER_PREFIX . $uid, '1');
    }
    // Gruppenwechsel im Admin-Request: läuft unter dem gemeinsamen Lock.
    (new MembershipSettings($adminConfig, $groups, $store, $lockFor($adminConfig)))->configure('after');
    $beforeValues = $shared->values;
    $beforeRows = [$store->rows, $store->entries, $store->anhaenge];
    $beforeFiles = $storage->files;
    $result = (new RetentionService(
        $cronAccess,
        $store,
        $cronConfig,
        $lockFor($cronConfig),
        new class implements \OCP\AppFramework\Utility\ITimeFactory
        {
            public function getTime(): int
            {
                return 1800000000;
            }
        },
        new class implements \Psr\Log\LoggerInterface
        {
            public function info(string $message, array $context = []): void
            {
            }
        },
        new AnhangLifecycleService($store, $storage),
    ))->run();
    if ($result !== ['marked' => [], 'deleted' => []]
        || [$store->rows, $store->entries, $store->anhaenge] !== $beforeRows
        || $storage->files !== $beforeFiles || $shared->values !== $beforeValues)
    {
        throw new RuntimeException('Retention muss nach synchronisiertem Gruppenwechsel pausieren, auch mit getrennten Requestcaches.');
    }
    // Beide Pfade müssen den gemeinsamen exklusiven Lock gehalten haben.
    $acquires = array_filter($locking->events, static fn (array $e): bool => $e[0] === 'acquire' && $e[1] === MembershipLock::LOCK_KEY && $e[2] === ILockingProvider::LOCK_EXCLUSIVE);
    if (count($acquires) < 2)
    {
        throw new RuntimeException('Konfigurationsänderung und Retentionlauf müssen beide den gemeinsamen Lock acquire\'n.');
    }
    if (!$cronSettings->state()['retention_paused'] || $cronSettings->state()['reason'] === 'ready')
    {
        throw new RuntimeException('Der alte ready-Cache darf nach dem Wechsel nicht mehr als ready gelesen werden.');
    }

    echo "RetentionConfigurationSafetyTest: OK\n";
}
