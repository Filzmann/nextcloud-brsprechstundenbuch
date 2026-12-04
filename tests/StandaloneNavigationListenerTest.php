<?php

declare(strict_types=1);

namespace OCP\EventDispatcher {
    class Event {}
    interface IEventListener { public function handle(Event $event): void; }
}
namespace OCP\Navigation\Events {
    class LoadAdditionalEntriesEvent extends \OCP\EventDispatcher\Event {}
}
namespace OCP {
    interface IUser {}
    interface IUserSession { public function getUser(): ?IUser; }
    interface IURLGenerator {
        public function linkToRoute(string $routeName, array $arguments = []): string;
        public function imagePath(string $appName, string $file): string;
    }
    interface INavigationManager {
        public const TYPE_APPS = 'link';
        public function add(callable $entry): void;
    }
}
namespace OCP\App {
    interface IAppManager { public function isEnabledForUser($appId, $user = null); }
}

namespace {
    use OCA\BrSprechstundenbuch\Listener\StandaloneNavigationListener;
    use OCA\BrSprechstundenbuch\Service\SuiteMenuGateway;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeL10N;
    use OCP\App\IAppManager;
    use OCP\EventDispatcher\Event;
    use OCP\INavigationManager;
    use OCP\IURLGenerator;
    use OCP\IUser;
    use OCP\IUserSession;
    use OCP\Navigation\Events\LoadAdditionalEntriesEvent;

    require_once __DIR__ . '/bootstrap.php';

    /**
     * Baut einen Listener mit frischer Navigation und einschaltbarer
     * OrgSuite-/Capability-Sicht. $menuState === null simuliert eine fehlende
     * oder fehlerhafte SuiteMenuCapability (alte OrgSuite, Provider-Fehler).
     */
    $makeListener = static function (bool $suiteEnabled, ?array $menuState): array {
        $user = new class implements IUser {};
        $session = new class($user) implements IUserSession {
            public function __construct(private ?IUser $user) {}
            public function getUser(): ?IUser { return $this->user; }
        };
        $apps = new class implements IAppManager {
            public bool $suiteEnabled = false;
            public function isEnabledForUser($appId, $user = null): bool {
                return $appId === 'orgsuite' && $this->suiteEnabled;
            }
        };
        $apps->suiteEnabled = $suiteEnabled;
        $navigation = new class implements INavigationManager {
            public array $entries = [];
            public function add(callable $entry): void { $this->entries[] = $entry; }
        };
        $url = new class implements IURLGenerator {
            public function linkToRoute(string $routeName, array $arguments = []): string {
                return '/route/' . $routeName;
            }
            public function imagePath(string $appName, string $file): string {
                return '/image/' . $appName . '/' . $file;
            }
        };
        $gateway = new class($menuState) extends SuiteMenuGateway {
            public function __construct(private ?array $state) {}
            public function suiteMenu(): ?array { return $this->state; }
        };
        return [new StandaloneNavigationListener($session, $apps, $navigation, $url, new FakeL10N(), $gateway), $navigation];
    };

    // Fall a: fremdes Event registriert nichts
    [$listener, $navigation] = $makeListener(false, null);
    $listener->handle(new Event());
    if ($navigation->entries !== []) {
        throw new RuntimeException('Ein fremdes Event registriert die Sprechstundenbuch-Navigation.');
    }

    // Fall b: OrgSuite deaktiviert -> eigener Standalone-Eintrag mit korrekten Feldern
    [$listener, $navigation] = $makeListener(false, null);
    $listener->handle(new LoadAdditionalEntriesEvent());
    $entry = ($navigation->entries[0] ?? static fn(): array => [])();
    if (($entry['id'] ?? null) !== 'brsprechstundenbuch'
        || ($entry['href'] ?? null) !== '/route/brsprechstundenbuch.page.index'
        || ($entry['icon'] ?? null) !== '/image/brsprechstundenbuch/app.svg'
        || ($entry['name'] ?? null) !== 'BR-Sprechstundenbuch'
        || ($entry['order'] ?? null) !== 89) {
        throw new RuntimeException('BR-Sprechstundenbuch erhält keinen app-lokalen Standalone-Einstieg.');
    }

    // Fall c: OrgSuite aktiv, Capability fehlt/fehlerhaft (alte Version) -> kein eigener Eintrag
    [$listener, $navigation] = $makeListener(true, null);
    $listener->handle(new LoadAdditionalEntriesEvent());
    if ($navigation->entries !== []) {
        throw new RuntimeException('Fehlende SuiteMenuCapability muss den Standalone-Einstieg unterdrücken.');
    }

    // Fall d: OrgSuite aktiv, menu_enabled === false -> eigener Eintrag
    [$listener, $navigation] = $makeListener(true, ['menu_enabled' => false, 'menu_apps_br' => ['brsprechstundenbuch']]);
    $listener->handle(new LoadAdditionalEntriesEvent());
    if (count($navigation->entries) !== 1) {
        throw new RuntimeException('menu_enabled === false muss den Standalone-Einstieg registrieren.');
    }

    // Fall e: OrgSuite aktiv, menu_enabled === true, eigene ID in menu_apps.br -> kein eigener Eintrag
    [$listener, $navigation] = $makeListener(true, ['menu_enabled' => true, 'menu_apps_br' => ['brtop', 'brsprechstundenbuch']]);
    $listener->handle(new LoadAdditionalEntriesEvent());
    if ($navigation->entries !== []) {
        throw new RuntimeException('Eigene ID in menu_apps.br muss den Standalone-Einstieg unterdrücken.');
    }

    // Fall f: OrgSuite aktiv, menu_enabled === true, menu_apps.br ohne eigene ID -> eigener Eintrag (Fallback)
    [$listener, $navigation] = $makeListener(true, ['menu_enabled' => true, 'menu_apps_br' => ['brtop', 'brstunden']]);
    $listener->handle(new LoadAdditionalEntriesEvent());
    if (count($navigation->entries) !== 1) {
        throw new RuntimeException('menu_apps.br ohne eigene ID muss den Standalone-Einstieg als Fallback registrieren.');
    }

    // Fall g: OrgSuite aktiv, menu_enabled === true, menu_apps fehlt (alte OrgSuite) -> kein eigener Eintrag
    [$listener, $navigation] = $makeListener(true, ['menu_enabled' => true, 'menu_apps_br' => null]);
    $listener->handle(new LoadAdditionalEntriesEvent());
    if ($navigation->entries !== []) {
        throw new RuntimeException('Fehlendes menu_apps muss das bisherige Verhalten beibehalten (kein eigener Eintrag).');
    }

    $info = (string)file_get_contents(dirname(__DIR__) . '/appinfo/info.xml');
    if (str_contains($info, '<navigations>')) {
        throw new RuntimeException('Statische Navigation würde den dynamischen Standalone-Vertrag duplizieren.');
    }

    echo "brsprechstundenbuch standalone navigation tests passed\n";
}
