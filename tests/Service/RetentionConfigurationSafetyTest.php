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
    use OCA\BrSprechstundenbuch\Service\MembershipSettings;
    use OCA\BrSprechstundenbuch\Service\RetentionService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;

    // Load the app-local IAppConfig test contract. Each request below then has
    // its own cache while writes share the same synthetic persistent values.
    class_exists(FakeAppConfig::class);
    $shared = new stdClass();
    $shared->values = [];
    $cachedConfig = static function () use ($shared): \OCP\IAppConfig
    {
        return new class($shared) implements \OCP\IAppConfig
        {
            private array $cache = [];

            public function __construct(private stdClass $shared)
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
    // A previously saved ready state must also be blocked, even when cached
    // in the cron request before another request records a group change.
    $adminConfig->setValueString('brsprechstundenbuch', MembershipSettings::CONFIG_KEY, json_encode([
        'group_id' => 'before',
        'retention_paused' => false,
        'reason' => 'ready',
    ], JSON_THROW_ON_ERROR));
    $cronSettings = new MembershipSettings($cronConfig, $groups, $store);
    $cronAccess = new SprechstundenAccessService(new BrRoleGateway($cronSettings), $groups);
    if (!$cronAccess->isBrMember('member') || $cronAccess->isBrMember('technical-admin'))
    {
        throw new RuntimeException('Die Retentionssperre darf gültige Fachrechte weder sperren noch erweitern.');
    }
    foreach (['former-a', 'former-a', 'former-b'] as $uid)
    {
        $parent = $store->insert(['member_uid' => $uid, 'sprechstunde_date' => '2026-12-01']);
        $entry = $store->insertEntry((int)$parent['id'], ['bereich' => 'post']);
        $attachment = $store->insertAnhang((int)$entry['id'], ['file_name' => 'synthetic.txt']);
        $storage->put(AnhangService::storagePath((int)$entry['id'], (int)$attachment['id'], 'synthetic.txt'), 'synthetic');
        $adminConfig->setValueString('brsprechstundenbuch', RetentionService::MARKER_PREFIX . $uid, '1');
    }
    (new MembershipSettings($adminConfig, $groups, $store))->configure('after');
    $beforeValues = $shared->values;
    $beforeRows = [$store->rows, $store->entries, $store->anhaenge];
    $beforeFiles = $storage->files;
    $result = (new RetentionService(
        $cronAccess,
        $store,
        $cronConfig,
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
        throw new RuntimeException('Native Retention muss bis zur synchronisierten Konfigurationsgrenze auch mit getrennten Requestcaches pausieren.');
    }
    if (!$cronSettings->state()['retention_paused'] || $cronSettings->state()['reason'] !== 'synchronization-required')
    {
        throw new RuntimeException('Die vorläufige Sicherheitspause muss in der Adminprojektion sichtbar sein.');
    }

    echo "RetentionConfigurationSafetyTest: OK\n";
}
