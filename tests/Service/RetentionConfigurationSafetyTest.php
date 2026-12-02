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

    // Zwei Requestcaches: auch ein alter ready-Wert darf die ungesicherte
    // automatische Retention nicht freigeben. Fachrechte bleiben verfügbar.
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
        public array $existing = ['before', 'after'];

        public function groupExists(string $gid): bool
        {
            return in_array($gid, $this->existing, true);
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
    $beforeReadyValues = $shared->values;
    $beforeReadyRows = [$store->rows, $store->entries, $store->anhaenge];
    $beforeReadyFiles = $storage->files;
    $retentionFor = static fn (): RetentionService => new RetentionService(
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
    );
    $readyResult = $retentionFor()->run();
    if ($readyResult !== ['marked' => [], 'deleted' => []]
        || [$store->rows, $store->entries, $store->anhaenge] !== $beforeReadyRows
        || $storage->files !== $beforeReadyFiles || $shared->values !== $beforeReadyValues)
    {
        throw new RuntimeException('Ohne sichere Gruppenlöschgrenze darf auch ein früherer ready-Stand weder Marker noch Daten verändern.');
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
    // Nur die ausdrückliche Konfigurationsänderung benötigt den Lock.
    $acquires = array_filter($locking->events, static fn (array $e): bool => $e[0] === 'acquire' && $e[1] === MembershipLock::LOCK_KEY && $e[2] === ILockingProvider::LOCK_EXCLUSIVE);
    if (count($acquires) !== 1)
    {
        throw new RuntimeException('Gesperrte Retention darf keine weitere Konfigurations- oder Sperraktion ausführen.');
    }
    if (!$cronSettings->state()['retention_paused'] || $cronSettings->state()['reason'] === 'ready')
    {
        throw new RuntimeException('Der alte ready-Cache darf nach dem Wechsel nicht mehr als ready gelesen werden.');
    }

    $staleConfig = $cachedConfig();
    $currentConfig = $cachedConfig();
    $currentConfig->setValueString('brsprechstundenbuch', MembershipSettings::CONFIG_KEY, json_encode([
        'group_id' => 'before',
        'retention_paused' => false,
        'reason' => 'ready',
    ], JSON_THROW_ON_ERROR));
    $staleSettings = new MembershipSettings($staleConfig, $groups, $store, $lockFor($staleConfig));
    $staleSettings->state();
    (new MembershipSettings($currentConfig, $groups, $store, $lockFor($currentConfig)))->configure('after');
    $groups->existing = ['after'];
    $storedBeforeRead = $shared->values;
    $missingState = $staleSettings->state();
    if ($missingState['active_group_id'] !== null || !$missingState['retention_paused']
        || $shared->values !== $storedBeforeRead)
    {
        throw new RuntimeException('Ein lesender Request mit altem Gruppencache darf eine neuere Gruppenwahl nicht überschreiben.');
    }

    // Wiederaufnahme-Versuch ueber getrennte Requestinstanz: bleibt gesperrt,
    // ohne die Konfiguration zu veraendern.
    $resumeConfig = $cachedConfig();
    $resumeSettings = new MembershipSettings($resumeConfig, $groups, $store, $lockFor($resumeConfig));
    $beforeResume = $shared->values;
    if ($resumeSettings->resume() !== false || $shared->values !== $beforeResume
        || $resumeSettings->state()['retention_paused'] !== true)
    {
        throw new RuntimeException('Wiederaufnahme darf ohne belastbaren Synchronisierungsvertrag nicht moeglich sein.');
    }

    // Loeschung und Neuanlage derselben Gruppenkennung ueber getrennte Requests:
    // die Pause darf weder durch die Neuanlage noch durch einen stale-Cache
    // aufgehoben werden; Retentionlauf bleibt wirkungslos.
    $groups->existing = ['after', 'before'];
    $delConfig = $cachedConfig();
    (new MembershipSettings($delConfig, $groups, $store, $lockFor($delConfig)))->configure('before');
    $groups->existing = ['after']; // native Gruppe geloescht
    $staleAfterDelete = $cachedConfig();
    $staleSettings = new MembershipSettings($staleAfterDelete, $groups, $store, $lockFor($staleAfterDelete));
    $deletedState = $staleSettings->state();
    if ($deletedState['active_group_id'] !== null || !$deletedState['retention_paused'])
    {
        throw new RuntimeException('Geloeschte Gruppe darf weder Rechte noch Retention ermoeglichen.');
    }
    $groups->existing = ['after', 'before']; // Neuanlage derselben Kennung
    $recreatedState = $staleSettings->state();
    if (!$recreatedState['retention_paused'] || $recreatedState['reason'] === 'ready')
    {
        throw new RuntimeException('Neuanlage derselben Kennung darf die Pause nicht aufheben.');
    }
    $beforeRecreated = [$shared->values, $store->rows, $store->entries, $store->anhaenge, $storage->files];
    $recreatedResult = $retentionFor()->run();
    if ($recreatedResult !== ['marked' => [], 'deleted' => []]
        || [$shared->values, $store->rows, $store->entries, $store->anhaenge, $storage->files] !== $beforeRecreated)
    {
        throw new RuntimeException('Nach Loeschung/Neuanlage darf Retention weder Marker noch Daten veraendern.');
    }

    // Backendfehler (Gruppe nicht bestimmbar): Retentionlauf muss laut fehlschlagen
    // bzw. wirkungslos bleiben, ohne Marker oder Daten zu veraendern.
    $brokenGroups = new class implements \OCP\IGroupManager
    {
        public function groupExists(string $gid): bool
        {
            throw new \RuntimeException('simulierter Backendfehler');
        }

        public function isInGroup(string $uid, string $gid): bool
        {
            throw new \RuntimeException('simulierter Backendfehler');
        }
    };
    $brokenSettings = new MembershipSettings($cachedConfig(), $brokenGroups, $store, $lockFor($cachedConfig()));
    $brokenAccess = new SprechstundenAccessService(new BrRoleGateway($brokenSettings), $brokenGroups);
    $brokenRetention = new RetentionService(
        $brokenAccess,
        $store,
        $cachedConfig(),
        $lockFor($cachedConfig()),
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
    );
    $beforeBroken = [$shared->values, $store->rows, $store->entries, $store->anhaenge, $storage->files];
    $thrown = false;
    try
    {
        $brokenRetention->run();
    }
    catch (\Throwable)
    {
        $thrown = true;
    }
    if (!$thrown && $brokenRetention->run() !== ['marked' => [], 'deleted' => []])
    {
        throw new RuntimeException('Backendfehler darf nicht zu Marker- oder Datenveraenderungen fuehren.');
    }
    if ([$shared->values, $store->rows, $store->entries, $store->anhaenge, $storage->files] !== $beforeBroken)
    {
        throw new RuntimeException('Backendfehler: weder Marker noch Daten duerfen veraendert werden.');
    }

    echo "RetentionConfigurationSafetyTest: OK\n";
}
