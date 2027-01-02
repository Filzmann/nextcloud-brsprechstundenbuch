<?php

declare(strict_types=1);

namespace OCP\EventDispatcher {
    if (!class_exists(Event::class)) {
        class Event {}
    }
    if (!interface_exists(IEventListener::class)) {
        interface IEventListener { public function handle(Event $event): void; }
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Permission\BrSprechstundenbuchPermissionChangeHandler;
    use OCA\BrSprechstundenbuch\Permission\BrSprechstundenbuchPermissionChangeHandlerListener;
    use OCA\BrSprechstundenbuch\Service\MembershipLock;
    use OCA\BrSprechstundenbuch\Service\MembershipSettings;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeLockingProvider;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionChangeHandlersEvent;
    use OCP\EventDispatcher\Event;
    use OCP\IGroupManager;

    class_exists(FakeAppConfig::class); // deklariert den OCP\IAppConfig-Teststub
    class_exists(\OCA\BrSprechstundenbuch\Tests\Support\FakeGroupManager::class); // deklariert den OCP\IGroupManager-Teststub

    $groups = new class implements IGroupManager {
        public function get(string $gid): ?\OCP\IGroup { return null; }
        public function createGroup(string $gid): ?\OCP\IGroup { return null; }
        public function isAdmin(string $uid): bool { return false; }
        public function groupExists(string $gid): bool { return in_array($gid, ['BR-Mitglieder', 'BR-Vors.'], true); }
    };

    $makeHandler = static function () use ($groups): BrSprechstundenbuchPermissionChangeHandler {
        $config = new FakeAppConfig();
        $settings = new MembershipSettings($config, $groups, new InMemorySprechstundenStore(), new MembershipLock(new FakeLockingProvider(), $config));
        return new BrSprechstundenbuchPermissionChangeHandler($settings);
    };

    // Invariante: gruppenbedingte Sprechstundeneintrag-Zeilen der eigenen App sind schreibbar;
    // grant setzt die native Gremiengruppe, revoke derselben Gruppe sperrt den Fachzugriff
    // (unconfigure), fremde Zeilen (Admin, objektbezogene Einladung, andere Apps) bleiben read-only.

    // 1) Deskriptor
    $handler = $makeHandler();
    $d = $handler->descriptor();
    if ($d->appId() !== 'brsprechstundenbuch' || $d->contractVersion() !== '1.0' || $d->capabilities() !== ['right-change']) {
        throw new RuntimeException('Handler-Deskriptor falsch.');
    }

    // 2) supports: nur eigene gruppenbedingte Sprechstundeneintrag-Zeilen
    if (!$handler->supports('Sprechstundeneintrag', 'Eigene Sprechstunde', 'brsprechstundenbuch')) {
        throw new RuntimeException('Gruppen-Zeile muss unterstützt sein.');
    }
    if ($handler->supports('Administration', 'Gremiengruppe', 'brsprechstundenbuch')
        || $handler->supports('Sprechstundenbuch', 'Eingeladene Bearbeiter', 'brsprechstundenbuch')
        || $handler->supports('Sprechstundeneintrag', 'Eigene Sprechstunde', 'brstunden')) {
        throw new RuntimeException('Admin-/Einladungs-/Fremdapp-Zeilen dürfen nicht unterstützt sein.');
    }

    // 3) grant setzt die native Gremiengruppe mit Vorher/Nachher
    $result = $handler->grant('Eigene Sprechstunde', 'brsprechstundenbuch', 'BR-Mitglieder');
    if ($result !== ['before' => '-', 'after' => 'BR-Mitglieder']) {
        throw new RuntimeException('grant muss Vorher/Nachher der Gremiengruppe liefern: ' . json_encode($result));
    }
    $result = $handler->grant('Alle Sprechstunden', 'brsprechstundenbuch', 'BR-Vors.');
    if ($result !== ['before' => 'BR-Mitglieder', 'after' => 'BR-Vors.']) {
        throw new RuntimeException('grant muss die bestehende Gruppe als Vorher-Wert liefern: ' . json_encode($result));
    }

    // 4) revoke einer nicht konfigurierten Gruppe ist No-Op ohne Schreibzugriff
    $result = $handler->revoke('Eigene Sprechstunde', 'brsprechstundenbuch', 'BR-Mitglieder');
    if ($result !== ['before' => 'BR-Vors.', 'after' => 'BR-Vors.']) {
        throw new RuntimeException('revoke fremder Gruppe muss No-Op sein: ' . json_encode($result));
    }

    // 5) revoke der konfigurierten Gruppe hebt die Gruppenwahl auf (Fachzugriff gesperrt)
    $result = $handler->revoke('Eigene Sprechstunde', 'brsprechstundenbuch', 'BR-Vors.');
    if ($result !== ['before' => 'BR-Vors.', 'after' => '-']) {
        throw new RuntimeException('revoke der aktiven Gruppe muss unconfigure liefern: ' . json_encode($result));
    }

    // 6) grant auf unbekannte Gruppe wird abgelehnt (native Validierung)
    $thrown = false;
    try {
        $handler->grant('Eigene Sprechstunde', 'brsprechstundenbuch', 'Unbekannt');
    } catch (InvalidArgumentException) {
        $thrown = true;
    }
    if (!$thrown) {
        throw new RuntimeException('grant auf unbekannte Gruppe muss InvalidArgumentException werfen.');
    }

    // 7) Listener registriert den Handler am Event
    $listener = new BrSprechstundenbuchPermissionChangeHandlerListener($makeHandler());
    $event = new RegisterPermissionChangeHandlersEvent();
    $listener->handle($event);
    if (!isset($event->handlers()['brsprechstundenbuch'])) {
        throw new RuntimeException('Listener muss den Handler am Event registrieren.');
    }
    $listener->handle(new Event());
    if (count($event->handlers()) !== 1) {
        throw new RuntimeException('Fremde Events dürfen nicht registrieren.');
    }

    echo 'PermissionChangeHandlerTest passed' . PHP_EOL;
}
