<?php

declare(strict_types=1);

namespace OCP\Settings
{
    interface ISettings
    {
        public function getForm();
        public function getSection();
        public function getPriority();
    }
    interface IIconSection
    {
        public function getID();
        public function getName();
        public function getPriority();
        public function getIcon();
    }
}

namespace OCP
{
    interface IRequest
    {
        public function getParam(string $key, mixed $default = null): mixed;
    }
    interface IGroupManager
    {
        public function groupExists(string $gid): bool;
    }
    interface IURLGenerator
    {
        public function linkToRoute(string $routeName, array $arguments = []): string;
        public function imagePath(string $appName, string $file): string;
    }
}

namespace
{
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Service\MembershipSettings;
    use OCA\BrSprechstundenbuch\Settings\MembershipAdmin;
    use OCA\BrSprechstundenbuch\Settings\MembershipSection;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeL10N;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;

    function p(mixed $value): void
    {
        echo htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
    $groups = new class implements \OCP\IGroupManager
    {
        public function groupExists(string $gid): bool
        {
            return in_array($gid, ['gremium', 'other'], true);
        }
    };
    $url = new class implements \OCP\IURLGenerator
    {
        public function linkToRoute(string $routeName, array $arguments = []): string
        {
            return '/route/' . $routeName;
        }
        public function imagePath(string $appName, string $file): string
        {
            return '/image/' . $appName . '/' . $file;
        }
    };
    $request = new class implements \OCP\IRequest
    {
        public function getParam(string $key, mixed $default = null): mixed
        {
            return $key === 'membership_status' ? 'saved' : $default;
        }
    };
    $l = new FakeL10N();
    $config = new FakeAppConfig();
    $settings = new MembershipSettings($config, $groups, new InMemorySprechstundenStore(), new \OCA\BrSprechstundenbuch\Service\MembershipLock(new \OCA\BrSprechstundenbuch\Tests\Support\FakeLockingProvider(), $config));
    $admin = new MembershipAdmin($settings, $url, $request);
    $section = new MembershipSection($l, $url);
    if ($admin->getSection() !== 'brsprechstundenbuch' || $section->getID() !== 'brsprechstundenbuch')
    {
        throw new RuntimeException('Mitgliedschaft muss eine eigene native Adminsektion besitzen.');
    }
    $render = static function () use ($admin, $l): string
    {
        $_ = $admin->getForm()->getParams() + ['requesttoken' => 'synthetic-token'];
        ob_start();
        require dirname(__DIR__, 2) . '/templates/settings-membership.php';
        return (string)ob_get_clean();
    };
    $html = $render();
    if (!str_contains($html, 'name="requesttoken" value="synthetic-token"')
        || !str_contains($html, 'method="post"')
        || !str_contains($html, 'for="brsprech-member-group"')
        || !str_contains($html, 'Noch keine Gremiengruppe konfiguriert.'))
    {
        throw new RuntimeException('Die native Adminmaske muss beschriftetes Formular, CSRF-Token und Konfigurationshinweis rendern.');
    }
    $settings->configure('gremium');
    $html = $render();
    if (!str_contains($html, 'Aufbewahrung angehalten')
        || !str_contains($html, 'Die automatische Aufbewahrung ist angehalten. Die Wiederaufnahme ist eine explizite Admin-Aktion und wird protokolliert.')
        || !str_contains($html, '.membership_admin.resume')
        || !str_contains($html, 'Aufbewahrung wieder aufnehmen'))
    {
        throw new RuntimeException('Nach Erstkonfiguration muss die Adminmaske die Pause erklären und die explizite Wiederaufnahme als Admin-Aktion anbieten.');
    }
    $settings->configure('other');
    $html = $render();
    if (!str_contains($html, 'value="other"') || !str_contains($html, 'Aufbewahrung angehalten'))
    {
        throw new RuntimeException('Nach Gruppenwechsel muss die native Adminmaske die dauerhafte Aufbewahrungspause sichtbar erklären.');
    }
    if (str_contains($html, 'Sprechstunden-Einträge') || str_contains($html, 'Kurzinhalte'))
    {
        throw new RuntimeException('Technische Konfiguration darf keine fachlichen Inhalte ausgeben.');
    }
    echo "MembershipAdminTest: OK\n";
}
