<?php

declare(strict_types=1);

namespace OCP
{
    interface IGroupManager
    {
        public function groupExists(string $gid): bool;
        public function isInGroup(string $uid, string $gid): bool;
        public function getBackends(): array;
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
    use OCA\BrSprechstundenbuch\Service\GremiendatenRetentionSettings;
    use OCA\BrSprechstundenbuch\Service\MembershipLock;
    use OCA\BrSprechstundenbuch\Service\MembershipSettings;
    use OCA\BrSprechstundenbuch\Service\RetentionService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeLockingProvider;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCP\Lock\ILockingProvider;

    // Zwei Requestcaches: ein gespeicherter ready-Wert wird bei vorhandener
    // Gruppe gelesen; die aufgehobene Austrittslöschung bleibt unabhängig davon gesperrt.
    // Fachrechte bleiben verfügbar.
    class_exists(FakeAppConfig::class);
    $shared = new stdClass();
    $shared->values = [];
    // Jeder Retentionlauf schreibt einen Audit-Eintrag; Vergleiche blenden ihn aus.
    $withoutAudit = static function (array $values): array {
        unset($values['brsprechstundenbuch/' . RetentionService::AUDIT_KEY]);
        return $values;
    };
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

        public function getBackends(): array
        {
            return [new class($this)
            {
                public function __construct(private \OCP\IGroupManager $groups)
                {
                }

                public function groupExists(string $gid): bool
                {
                    return $this->groups->groupExists($gid);
                }

                public function inGroup(string $uid, string $gid): bool
                {
                    return $this->groups->isInGroup($uid, $gid);
                }
            }];
        }
    };
    $store = new InMemorySprechstundenStore();
    $storage = new InMemoryAnhangStorage();
    $cronConfig = $cachedConfig();
    $adminConfig = $cachedConfig();
    $lockFor = static fn (\OCP\IAppConfig $config): MembershipLock => new MembershipLock($locking, $config);
    // Die Cron-Requestinstanz hat einen früheren ready-Stand gecacht; die
    // Gruppe existiert noch; eine frühere Freigabe darf Gremiendaten nicht löschen.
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
    $memberPath = null;
    foreach (['former-a', 'former-a', 'former-b', 'member'] as $uid)
    {
        $parent = $store->insert(['member_uid' => $uid, 'sprechstunde_date' => '2026-12-01']);
        $entry = $store->insertEntry((int)$parent['id'], ['bereich' => 'post']);
        $attachment = $store->insertAnhang((int)$entry['id'], ['file_name' => 'synthetic.txt']);
        $path = AnhangService::storagePath((int)$entry['id'], (int)$attachment['id'], 'synthetic.txt');
        $storage->put($path, 'synthetic');
        if ($uid === 'member')
        {
            $memberPath = $path;
        }
        else
        {
            $adminConfig->setValueString('brsprechstundenbuch', RetentionService::MARKER_PREFIX . $uid, '1');
        }
    }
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
        new GremiendatenRetentionSettings($cronConfig),
    );
    $beforeReady = [$shared->values, $store->rows, $store->entries, $store->faelle, $store->anhaenge, $storage->files];
    $readyResult = $retentionFor()->run();
    if (($readyResult['status'] ?? '') !== RetentionService::STATUS_NICHT_KONFIGURIERT
        || ($readyResult['pseudonymisiert'] ?? 1) !== 0
        || [$withoutAudit($shared->values), $store->rows, $store->entries, $store->faelle, $store->anhaenge, $storage->files] !== $beforeReady)
    {
        throw new RuntimeException('Auch gecachtes ready darf keine Gremiendaten oder alten Marker verändern.');
    }
    $readyAudit = json_decode($shared->values['brsprechstundenbuch/' . RetentionService::AUDIT_KEY] ?? '', true);
    if (!is_array($readyAudit) || ($readyAudit['status'] ?? '') !== RetentionService::STATUS_NICHT_KONFIGURIERT)
    {
        throw new RuntimeException('Jeder Retentionlauf muss einen Audit-Eintrag mit Status schreiben.');
    }
    // Gruppenwechsel im Admin-Request: läuft unter dem gemeinsamen Lock.
    (new MembershipSettings($adminConfig, $groups, $store, $lockFor($adminConfig)))->configure('after');
    $beforeValues = $withoutAudit($shared->values);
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
        new GremiendatenRetentionSettings($cronConfig),
    ))->run();
    if (($result['status'] ?? '') !== RetentionService::STATUS_NICHT_KONFIGURIERT
        || ($result['pseudonymisiert'] ?? 1) !== 0
        || [$store->rows, $store->entries, $store->anhaenge] !== $beforeRows
        || $storage->files !== $beforeFiles || $withoutAudit($shared->values) !== $beforeValues)
    {
        throw new RuntimeException('Retention muss nach synchronisiertem Gruppenwechsel pausieren, auch mit getrennten Requestcaches.');
    }
    // Ein veralteter ready-Cache darf weder Nebenwirkungen noch eine
    // sichtbare Freigabe des überholten Löschpfads verursachen.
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

    $resumeConfig = $cachedConfig();
    $resumeSettings = new MembershipSettings($resumeConfig, $groups, $store, $lockFor($resumeConfig));
    $beforeResume = $shared->values;
    if ($resumeSettings->resume() !== false || $shared->values !== $beforeResume
        || !$resumeSettings->state()['retention_paused'])
    {
        throw new RuntimeException('Die aufgehobene Austrittslöschung darf über keine Requestinstanz freigegeben werden.');
    }
    $groups->existing = [];
    $noGroupConfig = $cachedConfig();
    $noGroupSettings = new MembershipSettings($noGroupConfig, $groups, $store, $lockFor($noGroupConfig));
    if ($noGroupSettings->resume() !== false || $shared->values !== $beforeResume
        || !$noGroupSettings->state()['retention_paused'])
    {
        throw new RuntimeException('Fehlende Gruppe darf keine Wiederaufnahme oder Konfigurationsänderung bewirken.');
    }
    $groups->existing = ['after'];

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
    $beforeRecreated = [$withoutAudit($shared->values), $store->rows, $store->entries, $store->anhaenge, $storage->files];
    $recreatedResult = $retentionFor()->run();
    if (($recreatedResult['status'] ?? '') !== RetentionService::STATUS_NICHT_KONFIGURIERT
        || ($recreatedResult['pseudonymisiert'] ?? 1) !== 0
        || [$withoutAudit($shared->values), $store->rows, $store->entries, $store->anhaenge, $storage->files] !== $beforeRecreated)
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

        public function getBackends(): array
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
        new GremiendatenRetentionSettings($cachedConfig()),
    );
    $beforeBroken = [$withoutAudit($shared->values), $store->rows, $store->entries, $store->anhaenge, $storage->files];
    // Backendfehler (Gruppe nicht bestimmbar): die Gremiendaten-Retention hängt nicht
    // vom Gruppenbackend ab und muss ohne Nebenwirkung als nicht konfiguriert laufen.
    $brokenResult = $brokenRetention->run();
    if (($brokenResult['status'] ?? '') !== RetentionService::STATUS_NICHT_KONFIGURIERT
        || ($brokenResult['pseudonymisiert'] ?? 1) !== 0)
    {
        throw new RuntimeException('Backendfehler darf nicht zu Marker- oder Datenveraenderungen fuehren.');
    }
    if ([$withoutAudit($shared->values), $store->rows, $store->entries, $store->anhaenge, $storage->files] !== $beforeBroken)
    {
        throw new RuntimeException('Backendfehler: weder Marker noch Daten duerfen veraendert werden.');
    }

    echo "RetentionConfigurationSafetyTest: OK\n";
}
