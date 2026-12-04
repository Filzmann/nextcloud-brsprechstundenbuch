<?php

declare(strict_types=1);

namespace OCP
{
    interface IRequest
    {
        public function getParam(string $key, mixed $default = null): mixed;
    }
    interface IUser
    {
        public function getUID(): string;
    }
    interface IUserSession
    {
        public function getUser(): ?IUser;
    }
    interface IGroupManager
    {
        public function isAdmin(string $uid): bool;
        public function groupExists(string $gid): bool;
    }
    interface IURLGenerator
    {
        public function linkToRoute(string $routeName, array $arguments = []): string;
    }
}

namespace OCP\AppFramework\Http
{
    class RedirectResponse
    {
        public function __construct(private string $url)
        {
        }
        public function getRedirectURL(): string
        {
            return $this->url;
        }
    }
}

namespace
{
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Controller\MembershipAdminController;
    use OCA\BrSprechstundenbuch\Service\GremiendatenRetentionSettings;
    use OCA\BrSprechstundenbuch\Service\MembershipSettings;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;

    $groups = new class implements \OCP\IGroupManager
    {
        public function isAdmin(string $uid): bool
        {
            return $uid === 'technical-admin';
        }
        public function groupExists(string $gid): bool
        {
            return $gid === 'gremium';
        }
    };
    $url = new class implements \OCP\IURLGenerator
    {
        public function linkToRoute(string $routeName, array $arguments = []): string
        {
            return '/' . $routeName . '?' . http_build_query($arguments);
        }
    };
    $config = new FakeAppConfig();
    $settings = new MembershipSettings($config, $groups, new InMemorySprechstundenStore(), new \OCA\BrSprechstundenbuch\Service\MembershipLock(new \OCA\BrSprechstundenbuch\Tests\Support\FakeLockingProvider(), $config));
    $controller = static function (?string $uid, mixed $group) use ($groups, $url, $settings, $config): MembershipAdminController
    {
        $request = new class($group) implements \OCP\IRequest
        {
            public function __construct(private mixed $group)
            {
            }
            public function getParam(string $key, mixed $default = null): mixed
            {
                return $key === 'member_group_id' ? $this->group : $default;
            }
        };
        $session = new class($uid) implements \OCP\IUserSession
        {
            public function __construct(private ?string $uid)
            {
            }
            public function getUser(): ?\OCP\IUser
            {
                return $this->uid === null ? null : new class($this->uid) implements \OCP\IUser
                {
                    public function __construct(private string $uid)
                    {
                    }
                    public function getUID(): string
                    {
                        return $this->uid;
                    }
                };
            }
        };
        return new MembershipAdminController($request, $session, $groups, $settings, new GremiendatenRetentionSettings($config), $url);
    };
    foreach ([[null, 401], ['member', 403]] as [$uid, $status])
    {
        if ($controller($uid, 'gremium')->save()->getStatus() !== $status || $config->values !== [])
        {
            throw new RuntimeException('Anonyme und Nicht-Admins dürfen die native Gruppenwahl nicht verändern.');
        }
    }
    $saved = $controller('technical-admin', 'gremium')->save();
    if (!$saved instanceof \OCP\AppFramework\Http\RedirectResponse || $settings->state()['active_group_id'] !== 'gremium')
    {
        throw new RuntimeException('Technische Admins müssen die Gruppe ohne fachlichen Mitgliedszugriff konfigurieren können.');
    }
    if (!str_contains($saved->getRedirectURL(), 'section=brsprechstundenbuch') || !str_contains($saved->getRedirectURL(), 'membership_status=saved'))
    {
        throw new RuntimeException('Speichern muss in die eigene native Adminsektion zurückführen.');
    }
    $before = $config->values;
    foreach (['missing', [], null] as $invalid)
    {
        $result = $controller('technical-admin', $invalid)->save();
        if (!str_contains($result->getRedirectURL(), 'membership_status=invalid') || $config->values !== $before)
        {
            throw new RuntimeException('Ungültige Gruppenwahl muss ohne Konfigurationsänderung zurückgemeldet werden.');
        }
    }
    $method = new ReflectionMethod(MembershipAdminController::class, 'save');
    foreach ($method->getAttributes() as $attribute)
    {
        if (in_array($attribute->getName(), [
            'OCP\\AppFramework\\Http\\Attribute\\NoAdminRequired',
            'OCP\\AppFramework\\Http\\Attribute\\NoCSRFRequired',
        ], true))
        {
            throw new RuntimeException('Gruppenkonfiguration darf keine Admin-/CSRF-Ausnahme erhalten.');
        }
    }
    // Wiederaufnahme der Aufbewahrung: nur technische Admins, nur bei gueltiger Gruppe
    foreach ([[null, 401], ['member', 403]] as [$uid, $status])
    {
        if ($controller($uid, null)->resume()->getStatus() !== $status)
        {
            throw new RuntimeException('Anonyme und Nicht-Admins duerfen die Aufbewahrung nicht wiederaufnehmen.');
        }
    }
    // Wiederaufnahme bleibt unabhängig von der Gruppenwahl gesperrt.
    $emptyConfig = new FakeAppConfig();
    $emptySettings = new MembershipSettings($emptyConfig, $groups, new InMemorySprechstundenStore(), new \OCA\BrSprechstundenbuch\Service\MembershipLock(new \OCA\BrSprechstundenbuch\Tests\Support\FakeLockingProvider(), $emptyConfig));
    $emptyController = (static function (?string $uid) use ($groups, $url, $emptySettings, $emptyConfig): MembershipAdminController {
        $request = new class implements \OCP\IRequest {
            public function getParam(string $key, mixed $default = null): mixed { return $default; }
        };
        $session = new class($uid) implements \OCP\IUserSession {
            public function __construct(private ?string $uid) {}
            public function getUser(): ?\OCP\IUser {
                return $this->uid === null ? null : new class($this->uid) implements \OCP\IUser {
                    public function __construct(private string $uid) {}
                    public function getUID(): string { return $this->uid; }
                };
            }
        };
        return new MembershipAdminController($request, $session, $groups, $emptySettings, new GremiendatenRetentionSettings($emptyConfig), $url);
    });
    $rejected = $emptyController('technical-admin')->resume();
    if (!str_contains($rejected->getRedirectURL(), 'retention_status=blocked') || $emptySettings->state()['retention_paused'] !== true)
    {
        throw new RuntimeException('Wiederaufnahme ohne gueltige Gruppenwahl muss abgelehnt werden.');
    }
    $controller('technical-admin', 'gremium')->save();
    $beforeResume = $config->values;
    $resumed = $controller('technical-admin', null)->resume();
    if (!str_contains($resumed->getRedirectURL(), 'retention_status=blocked')
        || $settings->state()['retention_paused'] !== true || $config->values !== $beforeResume)
    {
        throw new RuntimeException('Auch technische Admins dürfen den überholten Gremiendaten-Löschpfad nicht freigeben.');
    }
    $missingGroups = new class implements \OCP\IGroupManager
    {
        public function isAdmin(string $uid): bool
        {
            return $uid === 'technical-admin';
        }
        public function groupExists(string $gid): bool
        {
            return false;
        }
    };
    $missingConfig = new FakeAppConfig();
    $missingSettings = new MembershipSettings($missingConfig, $missingGroups, new InMemorySprechstundenStore(), new \OCA\BrSprechstundenbuch\Service\MembershipLock(new \OCA\BrSprechstundenbuch\Tests\Support\FakeLockingProvider(), $missingConfig));
    // Konfiguration mit Gruppenkennung, die im Backend nicht mehr existiert.
    $missingConfig->setValueString('brsprechstundenbuch', MembershipSettings::CONFIG_KEY, json_encode([
        'group_id' => 'gremium',
        'retention_paused' => true,
        'reason' => 'group-changed',
    ], JSON_THROW_ON_ERROR));
    $missingController = (static function (?string $uid) use ($missingGroups, $url, $missingSettings, $missingConfig): MembershipAdminController {
        $request = new class implements \OCP\IRequest {
            public function getParam(string $key, mixed $default = null): mixed { return $default; }
        };
        $session = new class($uid) implements \OCP\IUserSession {
            public function __construct(private ?string $uid) {}
            public function getUser(): ?\OCP\IUser {
                return $this->uid === null ? null : new class($this->uid) implements \OCP\IUser {
                    public function __construct(private string $uid) {}
                    public function getUID(): string { return $this->uid; }
                };
            }
        };
        return new MembershipAdminController($request, $session, $missingGroups, $missingSettings, new GremiendatenRetentionSettings($missingConfig), $url);
    });
    $blocked = $missingController('technical-admin')->resume();
    if (!str_contains($blocked->getRedirectURL(), 'retention_status=blocked')
        || $missingSettings->state()['retention_paused'] !== true)
    {
        throw new RuntimeException('Wiederaufnahme bei gelöschter Gruppe muss abgelehnt werden.');
    }
    $method = new ReflectionMethod(MembershipAdminController::class, 'resume');
    foreach ($method->getAttributes() as $attribute)
    {
        if (in_array($attribute->getName(), [
            'OCP\\AppFramework\\Http\\Attribute\\NoAdminRequired',
            'OCP\\AppFramework\\Http\\Attribute\\NoCSRFRequired',
        ], true))
        {
            throw new RuntimeException('Wiederaufnahme darf keine Admin-/CSRF-Ausnahme erhalten.');
        }
    }
    // Gremiendaten-Retention: nur Admins, CSRF bleibt aktiv, ungültige Eingaben ändern nichts.
    $retentionController = static function (?string $uid, array $params) use ($groups, $url, $config): MembershipAdminController {
        $request = new class($params) implements \OCP\IRequest
        {
            public function __construct(private array $params)
            {
            }
            public function getParam(string $key, mixed $default = null): mixed
            {
                return $this->params[$key] ?? $default;
            }
        };
        $session = new class($uid) implements \OCP\IUserSession
        {
            public function __construct(private ?string $uid)
            {
            }
            public function getUser(): ?\OCP\IUser
            {
                return $this->uid === null ? null : new class($this->uid) implements \OCP\IUser
                {
                    public function __construct(private string $uid)
                    {
                    }
                    public function getUID(): string
                    {
                        return $this->uid;
                    }
                };
            }
        };
        return new MembershipAdminController($request, $session, $groups, new MembershipSettings($config, $groups, new InMemorySprechstundenStore(), new \OCA\BrSprechstundenbuch\Service\MembershipLock(new \OCA\BrSprechstundenbuch\Tests\Support\FakeLockingProvider(), $config)), new GremiendatenRetentionSettings($config), $url);
    };
    foreach ([[null, 401], ['member', 403]] as [$uid, $status])
    {
        $response = $retentionController($uid, ['retention_mode' => 'unbegrenzt', 'gremiumsende' => '', 'pseudonymisieren' => '1'])->saveRetention();
        if ($response->getStatus() !== $status || isset($config->values['brsprechstundenbuch/' . GremiendatenRetentionSettings::CONFIG_KEY]))
        {
            throw new RuntimeException('Anonyme und Nicht-Admins dürfen die Gremiendaten-Aufbewahrung nicht ändern.');
        }
    }
    $beforeRetention = $config->values;
    $invalid = $retentionController('technical-admin', ['retention_mode' => 'frist', 'gremiumsende' => 'kein-datum', 'pseudonymisieren' => '1'])->saveRetention();
    if (!str_contains($invalid->getRedirectURL(), 'retention_config_status=invalid') || $config->values !== $beforeRetention)
    {
        throw new RuntimeException('Ungültige Retention-Eingaben müssen ohne Konfigurationsänderung zurückgemeldet werden.');
    }
    $savedRetention = $retentionController('technical-admin', ['retention_mode' => 'frist', 'gremiumsende' => '2026-12-03', 'pseudonymisieren' => '1'])->saveRetention();
    $storedRetention = json_decode($config->values['brsprechstundenbuch/' . GremiendatenRetentionSettings::CONFIG_KEY] ?? '', true);
    if (!str_contains($savedRetention->getRedirectURL(), 'retention_config_status=saved')
        || $storedRetention !== ['mode' => 'frist', 'gremiumsende' => '2026-12-03', 'pseudonymisieren' => true])
    {
        throw new RuntimeException('Gültige Retention-Eingaben müssen gespeichert und in die Adminsektion zurückgeführt werden.');
    }
    $method = new ReflectionMethod(MembershipAdminController::class, 'saveRetention');
    foreach ($method->getAttributes() as $attribute)
    {
        if (in_array($attribute->getName(), [
            'OCP\\AppFramework\\Http\\Attribute\\NoAdminRequired',
            'OCP\\AppFramework\\Http\\Attribute\\NoCSRFRequired',
        ], true))
        {
            throw new RuntimeException('Die Gremiendaten-Aufbewahrung darf keine Admin-/CSRF-Ausnahme erhalten.');
        }
    }
    echo "MembershipAdminControllerTest: OK\n";
}
