<?php

declare(strict_types=1);

namespace OCP\EventDispatcher
{
    class Event
    {
    }
    interface IEventListener
    {
        public function handle(Event $event): void;
    }
}

namespace OCP
{
    interface IGroup
    {
        public function getGID(): string;
    }
    interface IGroupManager
    {
        public function groupExists(string $gid): bool;
    }
}

namespace OCP\Group\Events
{
    class GroupDeletedEvent extends \OCP\EventDispatcher\Event
    {
        public function __construct(private \OCP\IGroup $group)
        {
        }
        public function getGroup(): \OCP\IGroup
        {
            return $this->group;
        }
    }
}

namespace
{
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\AppInfo\Application;
    use OCA\BrSprechstundenbuch\Service\MembershipSettings;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCP\AppFramework\Bootstrap\IRegistrationContext;
    use OCP\EventDispatcher\Event;
    use OCP\Group\Events\GroupDeletedEvent;

    $context = new class implements IRegistrationContext
    {
        public array $listeners = [];

        public function registerServiceAlias(string $alias, string $service): void
        {
        }
        public function registerEventListener(string $event, string $listener): void
        {
            $this->listeners[$event] = $listener;
        }
    };
    (new Application())->register($context);
    if (!isset($context->listeners[GroupDeletedEvent::class]))
    {
        throw new RuntimeException('Gruppenlöschung muss auch vor Neuanlage derselben Kennung die Retention dauerhaft pausieren.');
    }
    $groups = new class implements \OCP\IGroupManager
    {
        public function groupExists(string $gid): bool
        {
            return in_array($gid, ['gremium', 'other'], true);
        }
    };
    $config = new FakeAppConfig();
    $settings = new MembershipSettings($config, $groups, new InMemorySprechstundenStore(), new \OCA\BrSprechstundenbuch\Service\MembershipLock(new \OCA\BrSprechstundenbuch\Tests\Support\FakeLockingProvider(), $config));
    $settings->configure('gremium');
    $listenerClass = $context->listeners[GroupDeletedEvent::class];
    $listener = new $listenerClass($settings);
    $eventFor = static fn (string $gid): GroupDeletedEvent => new GroupDeletedEvent(new class($gid) implements \OCP\IGroup
    {
        public function __construct(private string $gid)
        {
        }
        public function getGID(): string
        {
            return $this->gid;
        }
    });
    $before = $config->values;
    $listener->handle(new Event());
    $listener->handle($eventFor('other'));
    if ($config->values !== $before)
    {
        throw new RuntimeException('Andere Ereignisse und andere Gruppen dürfen die Konfiguration nicht verändern.');
    }
    // The manager already reports a recreated group when state is first read.
    $listener->handle($eventFor('gremium'));
    $state = $settings->state();
    if (!$state['retention_paused'] || $state['reason'] !== 'group-deleted' || $state['active_group_id'] !== 'gremium')
    {
        throw new RuntimeException('Die native Löschbenachrichtigung muss die Pause auch nach Neuanlage derselben Kennung erhalten.');
    }
    $settings->configure('gremium');
    if (!$settings->state()['retention_paused'])
    {
        throw new RuntimeException('Erneutes Speichern darf die Löschpause nicht aufheben.');
    }
    if (class_exists('OCA\\FlzPermissionMatrix\\PublicApi\\V1\\BrRoleSnapshot', false))
    {
        throw new RuntimeException('Der native Bootstrap darf keine Matrix-Rollenklasse laden.');
    }
    echo "MembershipGroupDeletedListenerTest: OK\n";
}
