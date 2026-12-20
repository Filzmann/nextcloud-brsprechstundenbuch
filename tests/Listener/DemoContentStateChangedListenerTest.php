<?php

declare(strict_types=1);

namespace OCP\EventDispatcher {
    if (!class_exists(Event::class)) {
        class Event {}
        interface IEventListener { public function handle(Event $event): void; }
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\AppInfo\Application;
    use OCA\BrSprechstundenbuch\Listener\DemoContentStateChangedListener;
    use OCA\BrSprechstundenbuch\Service\BrSprechstundenbuchDemoPackService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeGroupManager;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeUserManager;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\Event\DemoContentStateChangedEvent;
    use OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\Service\DemoAccountProvisioningService;
    use OCP\EventDispatcher\Event;

    $config = new FakeAppConfig();
    $store = new InMemorySprechstundenStore();
    $pack = new BrSprechstundenbuchDemoPackService(
        new DemoAccountProvisioningService(new FakeUserManager(), new FakeGroupManager(), $config),
        $store,
        $config,
    );
    $listener = new DemoContentStateChangedListener($pack);

    // Fremd-Event wird ignoriert.
    $listener->handle(new Event());
    if ($pack->isActive()) {
        throw new RuntimeException('Der Listener darf fremde Events nicht auf den Demo-Status abbilden.');
    }

    // 1:1-Abbildung des Suite-Events auf den app-eigenen AppConfig-Status.
    $listener->handle(new DemoContentStateChangedEvent(true));
    if (!$pack->isActive() || !in_array($config->getValueString(Application::APP_ID, 'demo_content_active', 'false'), ['1', 'true'], true)) {
        throw new RuntimeException('DemoContentStateChangedEvent(true) muss demo_content_active auf true setzen.');
    }
    $listener->handle(new DemoContentStateChangedEvent(false));
    $raw = $config->getValueString(Application::APP_ID, 'demo_content_active', 'true');
    if ($pack->isActive() || in_array($raw, ['1', 'true'], true)) {
        throw new RuntimeException('DemoContentStateChangedEvent(false) muss demo_content_active auf false setzen.');
    }

    // Der Listener darf keine fachlichen Daten anlegen oder entfernen.
    $listener->handle(new DemoContentStateChangedEvent(true));
    if (count($store->listAll()) !== 0 || count($store->listAllFaelle()) !== 0) {
        throw new RuntimeException('Der Listener darf ausschließlich den Status setzen, keine fachlichen Daten ändern.');
    }

    echo "DemoContentStateChangedListenerTest: OK\n";
}
