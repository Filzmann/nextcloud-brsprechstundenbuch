<?php

declare(strict_types=1);

namespace OCP
{
    if (!interface_exists(IGroupManager::class))
    {
        interface IGroupManager { public function isInGroup($uid, $gid): bool; }
    }
}

namespace
{
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Service\AnhangLifecycleService;
    use OCA\BrSprechstundenbuch\Service\BereichsKonfigurationService;
    use OCA\BrSprechstundenbuch\Service\BrMembershipSnapshot;
    use OCA\BrSprechstundenbuch\Service\BrRoleGateway;
    use OCA\BrSprechstundenbuch\Service\CalendarGateway;
    use OCA\BrSprechstundenbuch\Service\KalenderTerminService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessDeniedException;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCP\IGroupManager;

    $setup = static function (): array
    {
        $store = new InMemorySprechstundenStore();
        $gateway = new class extends BrRoleGateway
        {
            public function __construct() {}
            public function snapshot(): ?BrMembershipSnapshot { return new BrMembershipSnapshot('members'); }
        };
        $groups = new class implements IGroupManager
        {
            public function isInGroup($uid, $gid): bool { return $gid === 'members' && in_array($uid, ['alice', 'bob'], true); }
        };
        $service = new SprechstundenService(
            new SprechstundenAccessService($gateway, $groups),
            $store,
            new BereichsKonfigurationService(new FakeAppConfig(), $store),
            new AnhangLifecycleService($store, new InMemoryAnhangStorage()),
        );
        $calendar = new class extends CalendarGateway
        {
            public int $writes = 0;
            public function __construct() {}
            public function createEvent(string $uid, string $summary, string $description, DateTimeImmutable $start, DateTimeImmutable $end, ?string $calendarUri = null): array
            {
                $this->writes++;
                return ['calendar_uri' => 'personal', 'event_uid' => 'synthetic-event'];
            }
        };
        $id = (int)$service->create('alice', '2026-11-30')['id'];
        $entryId = (int)$service->addEntry('alice', $id, ['bereich' => 'post', 'termin_start' => '2026-12-01T10:00:00Z', 'termin_ende' => '2026-12-01T11:00:00Z'])['id'];
        $fallId = (int)$service->createFall('alice', $id, [])['id'];
        $service->inviteEditor('alice', $id, 'bob');
        return [$store, $service, $calendar, new KalenderTerminService($service, $store, $calendar), $id, $entryId, $fallId];
    };

    $operations = [
        'addEntry' => static fn($service, $calendar, $id, $entry, $fall) => $service->addEntry('alice', $id, ['bereich' => 'post']),
        'updateEntry' => static fn($service, $calendar, $id, $entry, $fall) => $service->updateEntry('alice', $entry, ['kurzinhalt' => 'changed']),
        'createFall' => static fn($service, $calendar, $id, $entry, $fall) => $service->createFall('alice', $id, []),
        'updateFall' => static fn($service, $calendar, $id, $entry, $fall) => $service->updateFall('alice', $fall, ['thema' => 'changed']),
        'setFallStatus' => static fn($service, $calendar, $id, $entry, $fall) => $service->setFallStatus('alice', $fall, 'erledigt'),
        'inviteEditor' => static fn($service, $calendar, $id, $entry, $fall) => $service->inviteEditor('alice', $id, 'bob'),
        'removeEditor' => static fn($service, $calendar, $id, $entry, $fall) => $service->removeEditor('alice', $id, 'bob'),
        'calendar' => static fn($service, $calendar, $id, $entry, $fall) => $calendar->createFromEntry('alice', $entry, []),
    ];
    foreach ($operations as $name => $operation)
    {
        [$store, $service, $gateway, $calendar, $id, $entry, $fall] = $setup();
        // Einladung muss bis zur Sperrgrenze gültig vorbereitet werden können.
        if ($name === 'inviteEditor') $store->removeEditor($id, 'bob');
        $store->beforeLock = static function (int $lockedId) use ($store): void
        {
            $store->deleteSprechstunde($lockedId);
        };
        $denied = false;
        try
        {
            $operation($service, $calendar, $id, $entry, $fall);
        }
        catch (SprechstundenAccessDeniedException)
        {
            $denied = true;
        }
        if (!$denied || $store->rows !== [] || $store->entries !== [] || $store->faelle !== [] || $store->editors !== [] || $gateway->writes !== 0)
        {
            throw new RuntimeException($name . ' muss nach konkurrierender Löschung ohne Kinddaten oder Kalenderänderung abgewiesen werden.');
        }
    }

    [$store, $service, $gateway, $calendar, $id, $entry, $fall] = $setup();
    $before = $store->entries;
    $store->beforeLock = static function (int $lockedId) use ($store): void
    {
        $store->removeEditor($lockedId, 'bob');
    };
    try
    {
        $service->addEntry('bob', $id, ['bereich' => 'post']);
        throw new RuntimeException('Entzogene Einladung muss vor dem Schreibzugriff erneut geprüft werden.');
    }
    catch (SprechstundenAccessDeniedException)
    {
    }
    if ($store->entries !== $before)
    {
        throw new RuntimeException('Entzogene Einladung darf keine Einträge verändern.');
    }
    echo "ChildMutationConcurrencyTest: OK\n";
}
