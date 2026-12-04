<?php

declare(strict_types=1);

namespace OCP
{
    interface IGroupManager
    {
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
    use OCA\BrSprechstundenbuch\Service\BrMembershipSnapshot;
    use OCA\BrSprechstundenbuch\Service\BrRoleGateway;
    use OCA\BrSprechstundenbuch\Service\GremiendatenRetentionSettings;
    use OCA\BrSprechstundenbuch\Service\MembershipLock;
    use OCA\BrSprechstundenbuch\Service\RetentionService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeLockingProvider;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;

    $runWith = static function (string $backendState): array
    {
        $store = new InMemorySprechstundenStore();
        $storage = new InMemoryAnhangStorage();
        $config = new FakeAppConfig();
        $parent = $store->insert(['member_uid' => 'synthetic-member', 'sprechstunde_date' => '2026-01-01']);
        $entry = $store->insertEntry((int)$parent['id'], ['bereich' => 'post']);
        $attachment = $store->insertAnhang((int)$entry['id'], ['file_name' => 'synthetic.txt']);
        $path = AnhangService::storagePath((int)$entry['id'], (int)$attachment['id'], 'synthetic.txt');
        $storage->put($path, 'synthetic attachment');
        $key = RetentionService::MARKER_PREFIX . 'synthetic-member';
        $config->setValueString('brsprechstundenbuch', $key, '1');
        $backend = new class($backendState)
        {
            public bool $member = false;
            public int $calls = 0;

            public function __construct(private string $state)
            {
            }

            public function groupExists(string $gid): bool
            {
                if ($this->state === 'error')
                {
                    throw new RuntimeException('Synthetic group backend unavailable.');
                }
                return $gid === 'synthetic-group' && $this->state !== 'missing';
            }

            public function inGroup(string $uid, string $gid): bool
            {
                $this->calls++;
                if ($this->state === 'membership-error')
                {
                    throw new RuntimeException('Synthetic group backend unavailable.');
                }
                return $uid === 'synthetic-member' && $gid === 'synthetic-group' && $this->member;
            }
        };
        // Core Group\Manager caches getUserIdGroupIds() for the request.
        // The backend changes after that first observation; a second manager
        // call deliberately returns the same cached negative result.
        $groups = new class($backend, $backendState) implements \OCP\IGroupManager
        {
            private ?bool $cached = null;

            public function __construct(private object $backend, private string $state)
            {
            }

            public function isInGroup(string $uid, string $gid): bool
            {
                if ($this->cached === null)
                {
                    $this->cached = false;
                    $this->backend->member = in_array($this->state, ['member', 'union-member'], true);
                }
                return $this->cached;
            }

            public function getBackends(): array
            {
                if ($this->state === 'empty')
                {
                    return [];
                }
                if ($this->state === 'union-member')
                {
                    return [
                        new class
                        {
                            public function groupExists(string $gid): bool
                            {
                                return $gid === 'synthetic-group';
                            }

                            public function inGroup(string $uid, string $gid): bool
                            {
                                return false;
                            }
                        },
                        $this->backend,
                    ];
                }
                return [$this->backend];
            }
        };
        $gateway = new class extends BrRoleGateway
        {
            public function __construct()
            {
            }

            public function snapshot(): ?BrMembershipSnapshot
            {
                return new BrMembershipSnapshot('synthetic-group');
            }
        };
        $service = new RetentionService(
            new SprechstundenAccessService($gateway, $groups),
            $store,
            $config,
            new MembershipLock(new FakeLockingProvider(), $config),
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
            new GremiendatenRetentionSettings($config),
        );
        $error = null;
        try
        {
            $result = $service->run();
        }
        catch (RuntimeException $caught)
        {
            $error = $caught;
            $result = ['status' => 'error', 'pseudonymisiert' => -1];
        }
        return [$result, $store, $storage, $config->getValueString('brsprechstundenbuch', $key, ''), $error, $backend->calls];
    };

    // Auch unterschiedliche oder fehlerhafte Backendzustände dürfen keine
    // Gremiendaten in eine private Retention umdeuten. Der gesperrte Pfad
    // erreicht weder Backendoperation noch Dateilöschung.
    foreach (['member', 'union-member', 'missing', 'empty', 'error', 'membership-error', 'non-member'] as $state)
    {
        [$result, $store, $storage, $marker, $error, $backendCalls] = $runWith($state);
        if (($result['status'] ?? '') !== RetentionService::STATUS_NICHT_KONFIGURIERT
            || ($result['pseudonymisiert'] ?? 1) !== 0 || count($store->rows) !== 1
            || count($store->entries) !== 1 || count($storage->files) !== 1 || $marker !== '1'
            || $error !== null || $backendCalls !== 0)
        {
            throw new RuntimeException('Der private Retentionsscope darf über keinen Backendzustand Gremiendaten oder Marker ändern: ' . $state);
        }
    }

    echo "RetentionBackendRecheckTest: OK\n";
}
