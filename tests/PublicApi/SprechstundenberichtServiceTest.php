<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager { public function isInGroup($uid, $gid): bool; }
    }
    interface IUser
    {
        public function getUID(): string;
    }
    interface IUserSession
    {
        public function getUser(): ?IUser;
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\PublicApi\V1\SprechstundenberichtService;
    use OCA\BrSprechstundenbuch\PublicApi\V1\SprechstundenprotokollService;
    use OCA\BrSprechstundenbuch\Service\AnhangLifecycleService;
    use OCA\BrSprechstundenbuch\Service\BereichsKonfigurationService;
    use OCA\BrSprechstundenbuch\Service\BrRoleGateway;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessDeniedException;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCA\BrSprechstundenbuch\Service\BrMembershipSnapshot;
    use OCP\IGroupManager;
    use OCP\IUser;
    use OCP\IUserSession;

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
        };
    };
    $snapshot = new BrMembershipSnapshot('BR-Mitglieder');
    $serviceWith = static function (array $members, InMemorySprechstundenStore $store) use ($gatewayWith, $groupsWith, $snapshot): SprechstundenberichtService {
        $access = new SprechstundenAccessService($gatewayWith($snapshot), $groupsWith($members));
        $fach = new SprechstundenService(
            $access,
            $store,
            new BereichsKonfigurationService(new FakeAppConfig(), new InMemorySprechstundenStore()),
            new AnhangLifecycleService($store, new InMemoryAnhangStorage()),
        );
        return new SprechstundenberichtService($access, $store, $fach);
    };

    $store = new InMemorySprechstundenStore();
    $store->insert(['member_uid' => 'alice', 'sprechstunde_date' => '2026-11-20', 'created_at' => new DateTimeImmutable('2026-11-20 10:00:00')]);
    $spAlt = (int)$store->listForMember('alice')[0]['id'];
    $store->insert(['member_uid' => 'alice', 'sprechstunde_date' => '2026-11-28', 'created_at' => new DateTimeImmutable('2026-11-28 10:00:00')]);
    $spNeu = (int)$store->listForMember('alice')[1]['id'];
    $store->insertEntry($spNeu, ['sprechstunden_id' => $spNeu, 'bereich' => 'tel', 'absender' => 'x', 'kurzinhalt' => 'y', 'aktion' => 'z', 'digital' => true, 'wichtig' => true]);
    $store->insertEntry($spNeu, ['sprechstunden_id' => $spNeu, 'bereich' => 'post', 'absender' => 'a', 'kurzinhalt' => 'b', 'aktion' => 'c', 'digital' => false, 'wichtig' => false]);
    $store->insertFall($spNeu, ['sprechstunden_id' => $spNeu, 'eintrag_id' => null, 'status' => 'offen']);
    $store->insert(['member_uid' => 'bob', 'sprechstunde_date' => '2026-12-01', 'created_at' => new DateTimeImmutable('2026-12-01 09:00:00')]);

    // Positiv: BR-Mitglied erhält nur Sprechstunden nach dem Stichtag, sortiert, mit Anzahlen
    $snap = $serviceWith(['alice', 'bob'], $store)->snapshotSince('alice', '2026-11-27');
    if ($snap->sinceDate() !== '2026-11-27' || $snap->isEmpty()) throw new RuntimeException('Snapshot darf nicht leer sein.');
    $items = $snap->sprechstunden();
    if (count($items) !== 2) throw new RuntimeException('Zwei Sprechstunden nach Stichtag erwartet: ' . json_encode($items));
    if ($items[0]['date'] !== '2026-11-28' || $items[1]['date'] !== '2026-12-01') throw new RuntimeException('Sortierung falsch.');
    if ($items[0]['eintraege'] !== 2 || $items[0]['wichtige'] !== 1 || $items[0]['faelle'] !== 1) throw new RuntimeException('Anzahlen falsch: ' . json_encode($items[0]));
    if ($items[0]['member_uid'] !== 'alice' || $items[1]['member_uid'] !== 'bob') throw new RuntimeException('member_uid falsch.');
    $arr = $snap->toArray();
    if ($arr['since_date'] !== '2026-11-27' || count($arr['sprechstunden']) !== 2) throw new RuntimeException('toArray falsch.');

    // Stichtag exklusive: Sprechstunde am Stichtag selbst fällt nicht hinein
    $snap = $serviceWith(['alice'], $store)->snapshotSince('alice', '2026-11-28');
    if (count($snap->sprechstunden()) !== 1 || $snap->sprechstunden()[0]['date'] !== '2026-12-01') throw new RuntimeException('Stichtag muss exklusiv sein.');

    // Leerer Snapshot
    $snap = $serviceWith(['alice'], $store)->snapshotSince('alice', '2026-12-31');
    if (!$snap->isEmpty() || $snap->sprechstunden() !== []) throw new RuntimeException('Snapshot nach letztem Datum muss leer sein.');

    // Negativ: Nicht-BR-Mitglied wird abgelehnt (fail-closed)
    try {
        $serviceWith(['alice'], $store)->snapshotSince('mallory', '2026-11-27');
        throw new RuntimeException('Nicht-Mitglied darf keinen Bericht abrufen.');
    } catch (SprechstundenAccessDeniedException) {
    }

    // Negativ: Provider unbekannt -> fail-closed
    $unknownAccess = new SprechstundenAccessService($gatewayWith(null), $groupsWith([]));
    $unknown = new SprechstundenberichtService($unknownAccess, $store, new SprechstundenService($unknownAccess, $store, new BereichsKonfigurationService(new FakeAppConfig(), new InMemorySprechstundenStore()), new AnhangLifecycleService($store, new InMemoryAnhangStorage())));
    try {
        $unknown->snapshotSince('alice', '2026-11-27');
        throw new RuntimeException('Ohne gültigen Rollenvertrag muss fail-closed gelten.');
    } catch (SprechstundenAccessDeniedException) {
    }

    // Negativ: ungültiges Datumsformat
    try {
        $serviceWith(['alice'], $store)->snapshotSince('alice', '28.11.2026');
        throw new RuntimeException('Ungültiges Datumsformat muss abgelehnt werden.');
    } catch (InvalidArgumentException) {
    }

    // Der bestehende Bericht bleibt auch für wichtige Einträge frei von Kurztexten.
    if (array_keys($items[0]) !== ['date', 'member_uid', 'eintraege', 'wichtige', 'faelle'])
    {
        throw new RuntimeException('Die Metadatenprojektion hat sich geändert.');
    }
    if (!class_exists(SprechstundenprotokollService::class))
    {
        throw new RuntimeException('Für den Sitzungsentwurf fehlt die getrennte, zeitlich begrenzte Protokollvorlage.');
    }
    $session = new class implements IUserSession
    {
        public ?string $uid = 'alice';

        public function getUser(): ?IUser
        {
            return $this->uid === null ? null : new class($this->uid) implements IUser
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
    $makeProtocol = static function (?BrMembershipSnapshot $group) use ($session, $store, $gatewayWith, $groupsWith): SprechstundenprotokollService
    {
        return new SprechstundenprotokollService(
            $session,
            new SprechstundenAccessService($gatewayWith($group), $groupsWith(['alice', 'bob'])),
            $store,
        );
    };
    $protocol = $makeProtocol($snapshot);
    $store->insertEntry($spAlt, ['wichtig' => true, 'kurzinhalt' => 'Am unteren Stichtag']);
    $store->insertEntry($spNeu, ['wichtig' => true, 'kurzinhalt' => "Text & <Test>\nZeile 2"]);
    $other = $store->insert(['member_uid' => 'bob', 'sprechstunde_date' => '2026-11-28']);
    $store->insertEntry($other['id'], ['wichtig' => false, 'kurzinhalt' => 'Nur intern']);
    $last = $store->insert(['member_uid' => 'alice', 'sprechstunde_date' => '2026-12-01']);
    $store->insertEntry($last['id'], ['wichtig' => true, 'kurzinhalt' => '', 'aktion' => 'Kein Ersatztext']);
    $future = $store->insert(['member_uid' => 'bob', 'sprechstunde_date' => '2026-12-02']);
    $store->insertEntry($future['id'], ['wichtig' => true, 'kurzinhalt' => 'Erst nächste Sitzung']);
    $before = serialize($store);
    $result = $protocol->templatesBetween('alice', '2026-11-20', '2026-12-01');
    $expected = [
        'sprechstunden' => [
            [
                'date' => '2026-11-28',
                'member_uid' => 'alice',
                'eintraege' => [
                    ['kurzinhalt' => 'y'],
                    ['kurzinhalt' => "Text & <Test>\nZeile 2"],
                ],
            ],
            [
                'date' => '2026-11-28',
                'member_uid' => 'bob',
                'eintraege' => [],
            ],
            [
                'date' => '2026-12-01',
                'member_uid' => 'alice',
                'eintraege' => [
                    ['kurzinhalt' => ''],
                ],
            ],
            [
                'date' => '2026-12-01',
                'member_uid' => 'bob',
                'eintraege' => [],
            ],
        ],
    ];
    if ($result->toArray() !== $expected
        || $protocol->templatesBetween('alice', '2026-11-20', '2026-12-01')->toArray() !== $expected
        || $protocol->templatesBetween('alice', '2026-12-02', '2026-12-03')->toArray() !== ['sprechstunden' => []])
    {
        throw new RuntimeException('Die Vorlage muss alle Termine im Sitzungsausschnitt und nur wichtige Kurztexte liefern.');
    }
    foreach ([
        ['2026-11-31', '2026-12-01'],
        ['2026-11-28', '2026-12-32'],
        ['2026-11-28', '2026-12-01 10:00'],
        ['2026-12-01', '2026-11-28'],
        ["2026-11-01\0", '2026-12-01'],
    ] as [$since, $through])
    {
        try
        {
            $protocol->templatesBetween('alice', $since, $through);
            throw new RuntimeException('Ungültiger Sitzungszeitraum wurde akzeptiert.');
        }
        catch (InvalidArgumentException)
        {
        }
    }
    foreach ([
        [null, 'alice', $snapshot],
        ['bob', 'alice', $snapshot],
        ['outside', 'outside', $snapshot],
        ['alice', 'alice', null],
        ['', '', $snapshot],
    ] as [$actor, $requested, $group])
    {
        $session->uid = $actor;
        try
        {
            $makeProtocol($group)->templatesBetween($requested, '2026-11-20', '2026-12-01');
            throw new RuntimeException('Vorlage ohne berechtigte, übereinstimmende Sitzung geliefert.');
        }
        catch (SprechstundenAccessDeniedException)
        {
        }
    }
    if (serialize($store) !== $before)
    {
        throw new RuntimeException('Die Protokollabfrage darf keine Daten verändern.');
    }
    $session->uid = 'alice';
    $store->updateEntry($store->entries[$spNeu][0]['id'], ['wichtig' => false]);
    $reloaded = $protocol->templatesBetween('alice', '2026-11-20', '2026-12-01')->toArray();
    if (count($reloaded['sprechstunden'][0]['eintraege']) !== 1 || $result->toArray() !== $expected)
    {
        throw new RuntimeException('Ein neuer Abruf muss die aktuelle Markierung lesen und frühere Vorlagen unverändert lassen.');
    }

    echo "SprechstundenberichtServiceTest: OK\n";
}
