<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager
        {
            public function isInGroup($uid, $gid): bool;
            public function getBackends(): array;
        }
    }
}

namespace OCP\AppFramework\Utility {
    if (!interface_exists(ITimeFactory::class)) {
        interface ITimeFactory { public function getTime(): int; }
    }
}

namespace Psr\Log {
    if (!interface_exists(LoggerInterface::class)) {
        interface LoggerInterface { public function info($message, array $context = []): void; }
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\AppInfo\Application;
    use OCA\BrSprechstundenbuch\Service\AnhangLifecycleService;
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
    use OCP\AppFramework\Utility\ITimeFactory;
    use OCP\IGroupManager;
    use Psr\Log\LoggerInterface;

    $gatewayWith = static function (?BrMembershipSnapshot $snapshot): BrRoleGateway {
        return new class($snapshot) extends BrRoleGateway {
            public function __construct(private ?BrMembershipSnapshot $snapshot) {}
            public function snapshot(): ?BrMembershipSnapshot { return $this->snapshot; }
        };
    };
    $groupsWith = static function (array $members): IGroupManager {
        return new class($members) implements IGroupManager {
            public function __construct(private array $members) {}
            public function isInGroup($uid, $gid): bool { return $gid === 'BR-Mitglieder' && in_array($uid, $this->members, true); }
            public function getBackends(): array
            {
                return [new class($this)
                {
                    public function __construct(private IGroupManager $groups)
                    {
                    }

                    public function groupExists(string $gid): bool
                    {
                        return $gid === 'BR-Mitglieder';
                    }

                    public function inGroup(string $uid, string $gid): bool
                    {
                        return $this->groups->isInGroup($uid, $gid);
                    }
                }];
            }
        };
    };
    $timeWith = static function (int $now): ITimeFactory {
        return new class($now) implements ITimeFactory {
            public function __construct(private int $now) {}
            public function getTime(): int { return $this->now; }
        };
    };
    $logger = new class implements LoggerInterface {
        public array $infos = [];
        public function info($message, array $context = []): void { $this->infos[] = [$message, $context]; }
    };
    $snapshot = new BrMembershipSnapshot('BR-Mitglieder');
    $serviceWith = static function (InMemorySprechstundenStore $store, FakeAppConfig $config, GremiendatenRetentionSettings $retentionSettings, int $now) use ($gatewayWith, $groupsWith, $timeWith, $logger, $snapshot): RetentionService {
        return new RetentionService(
            new SprechstundenAccessService($gatewayWith($snapshot), $groupsWith(['active'])),
            $store,
            $config,
            new MembershipLock(new FakeLockingProvider(), $config),
            $timeWith($now),
            $logger,
            new AnhangLifecycleService($store, new InMemoryAnhangStorage()),
            $retentionSettings,
        );
    };
    $seed = static function (InMemorySprechstundenStore $store): array {
        $parent = $store->insert(['member_uid' => 'simon.beyer', 'sprechstunde_date' => '2026-01-05']);
        $store->addEditor((int)$parent['id'], 'leonie.frank', 'simon.beyer', new DateTimeImmutable('2026-01-05T10:00:00+00:00'));
        $entry = $store->insertEntry((int)$parent['id'], ['bereich' => 'post', 'absender' => 'Max Mustermann', 'beteiligte' => ['Max Mustermann', 'Erika Musterfrau'], 'kurzinhalt' => 'synthetic committee record']);
        $store->insertAnhang((int)$entry['id'], ['file_name' => 'synthetic.txt', 'uploaded_by' => 'simon.beyer']);
        $store->insertFall((int)$parent['id'], ['eintrag_id' => (int)$entry['id'], 'status' => 'offen', 'kontakt_name' => 'Max Mustermann', 'kontakt_tel' => '0123/456789', 'kontakt_email' => 'max@example.org', 'weiterleiten_an' => 'Leonie Frank', 'uebergeben_an' => 'Simon Beyer', 'notiz' => 'synthetic ongoing proceeding']);
        return $parent;
    };
    $auditOf = static function (FakeAppConfig $config): array {
        return json_decode($config->getValueString(Application::APP_ID, RetentionService::AUDIT_KEY, ''), true, 512, JSON_THROW_ON_ERROR);
    };
    // Zeitstempel 2027-06-01 (UTC) und Gremiumsende 2026-01-01: Fristende 2027-01-01.
    $nowMid = strtotime('2027-06-01T12:00:00+00:00');
    $nowEarly = strtotime('2026-06-01T12:00:00+00:00');

    // 1. Nicht konfiguriert: keine Aktion, keine Datenänderung, Audit wird geschrieben.
    $store = new InMemorySprechstundenStore();
    $seed($store);
    $config = new FakeAppConfig();
    $settings = new GremiendatenRetentionSettings($config);
    $before = [$store->rows, $store->entries, $store->editors, $store->faelle, $store->anhaenge];
    $result = $serviceWith($store, $config, $settings, $nowMid)->run();
    if ($result['status'] !== RetentionService::STATUS_NICHT_KONFIGURIERT || $result['pseudonymisiert'] !== 0 || $result['gehalten'] !== 0
        || [$store->rows, $store->entries, $store->editors, $store->faelle, $store->anhaenge] !== $before
        || $auditOf($config)['status'] !== RetentionService::STATUS_NICHT_KONFIGURIERT)
    {
        throw new RuntimeException('Ohne Gremiumsende darf nichts pseudonymisiert oder gehalten gemeldet werden; der Lauf muss auditiert sein.');
    }

    // 2. Frist läuft: noch keine Pseudonymisierung.
    $store = new InMemorySprechstundenStore();
    $seed($store);
    $config = new FakeAppConfig();
    $settings = new GremiendatenRetentionSettings($config);
    $settings->save(['mode' => 'frist', 'gremiumsende' => '2026-01-01', 'pseudonymisieren' => true]);
    $before = [$store->rows, $store->entries, $store->editors, $store->faelle, $store->anhaenge];
    $result = $serviceWith($store, $config, $settings, $nowEarly)->run();
    if ($result['status'] !== RetentionService::STATUS_FRIST_LAEUFT || $result['frist_ende'] !== '2027-01-01'
        || $result['pseudonymisiert'] !== 0
        || [$store->rows, $store->entries, $store->editors, $store->faelle, $store->anhaenge] !== $before)
    {
        throw new RuntimeException('Vor Fristablauf darf nichts verändert werden; das Fristende muss gemeldet werden.');
    }

    // 3. Frist abgelaufen: persönliche Referenzen werden pseudonymisiert, fachliche Inhalte und Dateiname bleiben.
    $result = $serviceWith($store, $config, $settings, $nowMid)->run();
    $row = $store->rows[1];
    $entry = $store->listEntriesForSprechstunde(1)[0];
    $anhang = $store->anhaenge[1];
    $fall = $store->faelle[1];
    $editor = $store->editors[1][0];
    $isPseudo = static fn (string $v): bool => str_starts_with($v, GremiendatenRetentionSettings::PSEUDONYM_PREFIX);
    if ($result['status'] !== RetentionService::STATUS_PSEUDONYMISIERT || $result['frist_ende'] !== '2027-01-01' || $result['pseudonymisiert'] < 9
        || !$isPseudo((string)$row['member_uid'])
        || !$isPseudo((string)$editor['member_uid']) || !$isPseudo((string)$editor['invited_by'])
        || !$isPseudo((string)$entry['absender'])
        || $entry['beteiligte'] !== array_map([$settings, 'pseudonymFor'], ['Max Mustermann', 'Erika Musterfrau'])
        || !$isPseudo((string)$anhang['uploaded_by'])
        || !$isPseudo((string)$fall['kontakt_name']) || !$isPseudo((string)$fall['kontakt_tel'])
        || !$isPseudo((string)$fall['kontakt_email']) || !$isPseudo((string)$fall['weiterleiten_an'])
        || !$isPseudo((string)$fall['uebergeben_an'])
        || $anhang['file_name'] !== 'synthetic.txt'
        || $entry['kurzinhalt'] !== 'synthetic committee record'
        || $fall['notiz'] !== 'synthetic ongoing proceeding'
        || $auditOf($config)['status'] !== RetentionService::STATUS_PSEUDONYMISIERT
        || $auditOf($config)['pseudonymisiert'] !== $result['pseudonymisiert'])
    {
        throw new RuntimeException('Nach Fristablauf müssen alle persönlichen Referenzen pseudonymisiert sein; fachliche Inhalte und Dateinamen bleiben erhalten.');
    }
    // Pseudonyme sind deterministisch und nicht vom Klartext ableitbar.
    if ($row['member_uid'] === 'pseudonym-' . substr(hash('sha256', 'simon.beyer'), 0, 12)
        || $settings->pseudonymFor('simon.beyer') !== $row['member_uid'])
    {
        throw new RuntimeException('Pseudonyme müssen app-lokal über SHA-256 mit App-ID berechnet werden.');
    }

    // 4. Idempotenz: zweiter Lauf nach Fristablauf ändert nichts mehr.
    $before = [$store->rows, $store->entries, $store->editors, $store->faelle, $store->anhaenge];
    $again = $serviceWith($store, $config, $settings, $nowMid)->run();
    if ($again['status'] !== RetentionService::STATUS_PSEUDONYMISIERT || $again['pseudonymisiert'] !== 0
        || [$store->rows, $store->entries, $store->editors, $store->faelle, $store->anhaenge] !== $before)
    {
        throw new RuntimeException('Bereits pseudonymisierte Werte dürfen nicht erneut verändert werden (idempotent).');
    }

    // 5. Frist abgelaufen, Pseudonymisierung deaktiviert: Daten werden gehalten, nichts verändert.
    $store = new InMemorySprechstundenStore();
    $seed($store);
    $config = new FakeAppConfig();
    $settings = new GremiendatenRetentionSettings($config);
    $settings->save(['mode' => 'frist', 'gremiumsende' => '2026-01-01', 'pseudonymisieren' => false]);
    $before = [$store->rows, $store->entries, $store->editors, $store->faelle, $store->anhaenge];
    $result = $serviceWith($store, $config, $settings, $nowMid)->run();
    if ($result['status'] !== RetentionService::STATUS_GEHALTEN || $result['gehalten'] !== 1 || $result['pseudonymisiert'] !== 0
        || [$store->rows, $store->entries, $store->editors, $store->faelle, $store->anhaenge] !== $before
        || $auditOf($config)['status'] !== RetentionService::STATUS_GEHALTEN)
    {
        throw new RuntimeException('Bei deaktivierter Pseudonymisierung müssen Gremiendaten gehalten und auditiert werden.');
    }

    // 6. Unbegrenzte Speicherung: keine Aktion.
    $store = new InMemorySprechstundenStore();
    $seed($store);
    $config = new FakeAppConfig();
    $settings = new GremiendatenRetentionSettings($config);
    $settings->save(['mode' => 'unbegrenzt', 'gremiumsende' => '', 'pseudonymisieren' => true]);
    $before = [$store->rows, $store->entries, $store->editors, $store->faelle, $store->anhaenge];
    $result = $serviceWith($store, $config, $settings, $nowMid)->run();
    if ($result['status'] !== RetentionService::STATUS_UNBEGRENZT || $result['pseudonymisiert'] !== 0
        || [$store->rows, $store->entries, $store->editors, $store->faelle, $store->anhaenge] !== $before
        || $auditOf($config)['status'] !== RetentionService::STATUS_UNBEGRENZT)
    {
        throw new RuntimeException('Unbegrenzte Speicherung darf keine Pseudonymisierung auslösen.');
    }

    // 7. Mitgliedschaftsverlust berührt Gremiendaten nicht (Schutz des alten Löschpfads bleibt wirkungslos).
    $config = new FakeAppConfig();
    $config->setValueString(Application::APP_ID, RetentionService::MARKER_PREFIX . 'former', '1');
    $store = new InMemorySprechstundenStore();
    $store->insert(['member_uid' => 'former', 'sprechstunde_date' => '2026-01-01']);
    $settings = new GremiendatenRetentionSettings($config);
    $before = [$store->rows, $config->getValueString(Application::APP_ID, RetentionService::MARKER_PREFIX . 'former', '')];
    $result = $serviceWith($store, $config, $settings, $nowMid)->run();
    if ($result['status'] !== RetentionService::STATUS_NICHT_KONFIGURIERT || count($store->rows) !== 1
        || $before[1] !== '1')
    {
        throw new RuntimeException('Mitgliedschaftsverlust darf Gremiendaten und alte Marker nicht verändern.');
    }

    echo "RetentionServiceTest: OK\n";
}
