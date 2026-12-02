<?php

declare(strict_types=1);

namespace OCP
{
    interface IGroupManager
    {
        public function groupExists(string $gid): bool;
        public function isInGroup(string $uid, string $gid): bool;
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

    use OCA\BrSprechstundenbuch\Service\BrRoleGateway;
    use OCA\BrSprechstundenbuch\Service\AnhangLifecycleService;
    use OCA\BrSprechstundenbuch\Service\MembershipSettings;
    use OCA\BrSprechstundenbuch\Service\RetentionService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeLockingProvider;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCA\BrSprechstundenbuch\Service\MembershipLock;
    use OCP\IGroupManager;

    $lockFor = static fn (FakeAppConfig $config): MembershipLock => new MembershipLock(new FakeLockingProvider(), $config);

    $groups = new class implements IGroupManager
    {
        public array $existing = ['gremium-a', 'gremium-b'];

        public function groupExists(string $gid): bool
        {
            return in_array($gid, $this->existing, true);
        }

        public function isInGroup(string $uid, string $gid): bool
        {
            return in_array([$uid, $gid], [['member-a', 'gremium-a'], ['member-b', 'gremium-b']], true);
        }
    };
    $config = new FakeAppConfig();
    $store = new InMemorySprechstundenStore();
    $settings = new MembershipSettings($config, $groups, $store, $lockFor($config));
    $access = new SprechstundenAccessService(new BrRoleGateway($settings), $groups);

    if ($access->membershipState('member-a') !== 'unknown' || $access->isBrMember('admin') || $access->retentionAllowed())
    {
        throw new RuntimeException('Ohne ausdrückliche native Gruppenwahl müssen Zugriff und Retention gesperrt bleiben.');
    }
    $settings->configure('gremium-a');
    if (!$access->isBrMember('member-a') || $access->isBrMember('member-b') || $access->isBrMember('admin') || $access->retentionAllowed())
    {
        throw new RuntimeException('Die native Gruppenwahl muss ohne Matrix nur Fachrechte gewähren; automatische Retention bleibt vorläufig pausiert.');
    }
    $before = $config->values;
    try
    {
        $settings->configure('missing');
        throw new RuntimeException('Eine nicht vorhandene Gruppe darf nicht übernommen werden.');
    }
    catch (InvalidArgumentException)
    {
    }
    if ($config->values !== $before)
    {
        throw new RuntimeException('Eine abgewiesene Gruppenwahl darf keine Konfiguration ändern.');
    }
    $settings->configure('gremium-a');
    if ($access->retentionAllowed())
    {
        throw new RuntimeException('Unverändertes Speichern darf die vorläufige Synchronisierungspause nicht aufheben.');
    }

    $settings->configure('gremium-b');
    if (!$access->isBrMember('member-b') || $access->isBrMember('member-a') || $access->retentionAllowed()
        || $settings->state()['reason'] !== 'group-changed')
    {
        throw new RuntimeException('Gruppenwechsel muss neue Rechte verwenden und Aufbewahrung mit Hinweis anhalten.');
    }
    $settings->configure('gremium-a');
    if ($access->retentionAllowed())
    {
        throw new RuntimeException('Zurückwechseln darf eine bestehende Retentionspause nicht automatisch aufheben.');
    }

    $config2 = new FakeAppConfig();
    $settings2 = new MembershipSettings($config2, $groups, $store, $lockFor($config2));
    $settings2->configure('gremium-a');
    $groups->existing = ['gremium-b'];
    if ($settings2->state()['active_group_id'] !== null || !$settings2->state()['retention_paused'])
    {
        throw new RuntimeException('Eine gelöschte Gremiengruppe darf weder Rechte noch Retention ermöglichen.');
    }
    $groups->existing[] = 'gremium-a';
    if (!$settings2->state()['retention_paused'])
    {
        throw new RuntimeException('Neuanlage derselben Gruppenkennung darf die Pause nicht aufheben.');
    }

    $config3 = new FakeAppConfig();
    $store3 = new InMemorySprechstundenStore();
    $store3->insert([
        'member_uid' => 'former-member',
        'sprechstunde_date' => '2026-12-01',
    ]);
    $settings3 = new MembershipSettings($config3, $groups, $store3, $lockFor($config3));
    $settings3->configure('gremium-a');
    if (!$settings3->state()['retention_paused'])
    {
        throw new RuntimeException('Erstkonfiguration bei vorhandenen Fachdaten darf alte Mitgliedschaftsmarker nicht zur Löschung freigeben.');
    }

    $config3->setValueString('brsprechstundenbuch', RetentionService::MARKER_PREFIX . 'former-member', '1');
    $before = $config3->values;
    $retention = new RetentionService(
        new SprechstundenAccessService(new BrRoleGateway($settings3), $groups),
        $store3,
        $config3,
        $lockFor($config3),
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
        new AnhangLifecycleService($store3, new InMemoryAnhangStorage()),
    );
    if ($retention->run() !== ['marked' => [], 'deleted' => []] || count($store3->rows) !== 1 || $config3->values !== $before)
    {
        throw new RuntimeException('Angehaltene Retention darf weder Daten löschen noch Amtszeitmarker verändern.');
    }

    $invalidConfig = new FakeAppConfig();
    $invalidConfig->setValueString('brsprechstundenbuch', MembershipSettings::CONFIG_KEY, json_encode([
        'group_id' => 'gremium-a',
        'retention_paused' => false,
        'reason' => 'group-deleted',
    ], JSON_THROW_ON_ERROR));
    $invalidSettings = new MembershipSettings($invalidConfig, $groups, new InMemorySprechstundenStore(), $lockFor($invalidConfig));
    $invalidAccess = new SprechstundenAccessService(new BrRoleGateway($invalidSettings), $groups);
    if ($invalidAccess->retentionAllowed() || $invalidAccess->isBrMember('member-a'))
    {
        throw new RuntimeException('Widersprüchliche Pausenkonfiguration muss fail-closed bleiben.');
    }

    // Wiederaufnahmevertrag (Zwei-Läufe-Prinzip, freigegeben 02.12.2026): ohne
    // Gruppenwahl bleibt resume() gesperrt; bei vorhandener Gruppe wird ready
    // gesetzt — die Löschung selbst bleibt durch Marker-Vortag + Backend-Recheck
    // auf einen späteren Lauf begrenzt.
    $resumeConfig = new FakeAppConfig();
    $resumeSettings = new MembershipSettings($resumeConfig, $groups, new InMemorySprechstundenStore(), $lockFor($resumeConfig));
    if ($resumeSettings->resume() !== false || $resumeSettings->state()['retention_paused'] !== true)
    {
        throw new RuntimeException('Wiederaufnahme ohne Gruppenwahl darf nicht möglich sein.');
    }
    $resumeSettings->configure('gremium-a');
    if ($resumeSettings->state()['retention_paused'] !== true)
    {
        throw new RuntimeException('Konfiguration allein darf die Aufbewahrung nicht freigeben.');
    }
    if ($resumeSettings->resume() !== true
        || $resumeSettings->state()['reason'] !== 'ready'
        || $resumeSettings->state()['retention_paused'] !== false)
    {
        throw new RuntimeException('Wiederaufnahme muss bei vorhandener Gruppe auf ready setzen (Zwei-Läufe-Vertrag).');
    }
    $resumeAccess = new SprechstundenAccessService(new BrRoleGateway($resumeSettings), $groups);
    if (!$resumeAccess->retentionAllowed())
    {
        throw new RuntimeException('Nach Wiederaufnahme bei gültiger Gruppe muss Retention freigegeben sein.');
    }
    $groups->existing = ['gremium-b'];
    if ($resumeSettings->resume() !== false || $resumeSettings->state()['retention_paused'] !== true)
    {
        throw new RuntimeException('Wiederaufnahme bei gelöschter Gruppe darf nicht möglich sein.');
    }

    echo "MembershipSettingsTest: OK\n";
}
