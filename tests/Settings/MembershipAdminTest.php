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
        public function search(string $search = '', int $limit = -1, int $offset = 0): array;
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

    use OCA\BrSprechstundenbuch\Service\GremiendatenRetentionSettings;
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
        public function search(string $search = '', int $limit = -1, int $offset = 0): array
        {
            return array_map(static function (string $gid): object {
                return new class($gid) {
                    public function __construct(private string $gid) {}
                    public function getGID(): string { return $this->gid; }
                };
            }, ['gremium', 'other']);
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
    $admin = new MembershipAdmin($settings, new GremiendatenRetentionSettings($config), $url, $request, $groups);
    $section = new MembershipSection($l, $url);
    if ($admin->getSection() !== 'brsprechstundenbuch' || $section->getID() !== 'brsprechstundenbuch')
    {
        throw new RuntimeException('Mitgliedschaft muss eine eigene native Adminsektion besitzen.');
    }
    $render = static function () use ($admin, $l): string
    {
        $_ = $admin->getForm()->getParams() + ['requesttoken' => 'synthetic-token'];
        ob_start();
        require dirname(__DIR__, 2) . '/templates/partials/frontend/settings-membership.php';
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
    if (!str_contains($html, 'Gremiendaten bleiben beim Gremium.')
        || str_contains($html, 'Private Aufbewahrung')
        || str_contains($html, 'privater Aufbewahrungsumfang')
        || str_contains($html, '.membership_admin.resume')
        || str_contains($html, 'Aufbewahrung wieder aufnehmen'))
    {
        throw new RuntimeException('Die Adminansicht darf private Retention nicht als Appfunktion oder offene Freigabe anbieten.');
    }
    $settings->configure('other');
    $html = $render();
    if (!str_contains($html, 'value="other"') || !str_contains($html, 'Gremiendaten bleiben beim Gremium.'))
    {
        throw new RuntimeException('Nach Gruppenwechsel muss die native Adminmaske die dauerhafte Aufbewahrungspause sichtbar erklären.');
    }
    // Combobox-Vertrag: Gremiendaten-Gruppe als select mit serverseitigen Gruppenoptionen, nie Freitext.
    if (preg_match('/<input[^>]*name="member_group_id"[^>]*type="text"/', $html) === 1
        || preg_match('/<input[^>]*type="text"[^>]*name="member_group_id"/', $html) === 1
        || preg_match('/<select[^>]*name="member_group_id"/', $html) !== 1
        || !str_contains($html, 'value="gremium"') || !str_contains($html, 'value="other" selected'))
    {
        throw new RuntimeException('member_group_id muss als Combobox (select) mit Gruppenoptionen gerendert werden; die gewählte Gruppe muss vorausgewählt sein.');
    }
    if (str_contains($html, 'Sprechstunden-Einträge') || str_contains($html, 'Kurzinhalte'))
    {
        throw new RuntimeException('Technische Konfiguration darf keine fachlichen Inhalte ausgeben.');
    }
    // Gremiendaten-Retention: Admin-Formular mit Modus, Gremiumsende und Pseudonymisierung.
    if (!str_contains($html, 'name="retention_mode"')
        || !str_contains($html, 'name="gremiumsende"')
        || !str_contains($html, 'name="pseudonymisieren"')
        || !str_contains($html, 'membership_admin.save_retention')
        || !str_contains($html, 'Gremiendaten-Aufbewahrung')
        || !str_contains($html, 'value="frist"'))
    {
        throw new RuntimeException('Die Adminmaske muss die konfigurierbare Gremiendaten-Aufbewahrung rendern.');
    }
    $retentionConfig = new GremiendatenRetentionSettings($config);
    $retentionConfig->save(['mode' => 'unbegrenzt', 'gremiumsende' => '', 'pseudonymisieren' => false]);
    $html = $render();
    if (!str_contains($html, 'value="unbegrenzt" selected') || !str_contains($html, 'name="gremiumsende" type="date" value=""'))
    {
        throw new RuntimeException('Die gespeicherte Retention-Konfiguration muss im Formular vorausgewählt sein.');
    }
    echo "MembershipAdminTest: OK\n";
}
