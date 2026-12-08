<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager { public function isInGroup($uid, $gid): bool; }
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Service\AnhangLifecycleService;
    use OCA\BrSprechstundenbuch\Service\BereichsKonfigurationService;
    use OCA\BrSprechstundenbuch\Service\BrMembershipSnapshot;
    use OCA\BrSprechstundenbuch\Service\BrRoleGateway;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessDeniedException;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCP\IGroupManager;

    $gatewayWith = static function (?BrMembershipSnapshot $snapshot): BrRoleGateway {
        return new class($snapshot) extends BrRoleGateway {
            public function __construct(private ?BrMembershipSnapshot $snapshot) {}
            public function snapshot(): ?BrMembershipSnapshot { return $this->snapshot; }
        };
    };
    $groupsWith = static function (array $memberships): IGroupManager {
        return new class($memberships) implements IGroupManager {
            public function __construct(private array $memberships) {}
            public function isInGroup($uid, $gid): bool {
                return in_array([$uid, $gid], $this->memberships, true);
            }
        };
    };
    $serviceWith = static function (InMemorySprechstundenStore $store) use ($gatewayWith, $groupsWith): SprechstundenService {
        $access = new SprechstundenAccessService($gatewayWith(new BrMembershipSnapshot('br-mitglieder')), $groupsWith([['alice', 'br-mitglieder']]));
        return new SprechstundenService($access, $store, new BereichsKonfigurationService(new FakeAppConfig(), $store), new AnhangLifecycleService($store, new InMemoryAnhangStorage()));
    };

    $store = new InMemorySprechstundenStore();
    $service = $serviceWith($store);
    $sp1 = $service->create('alice', '2026-12-01', ['anlass' => 'sonstiges']);
    $sp2 = $service->create('alice', '2026-12-02', ['anlass' => 'sonstiges']);
    $service->addEntry('alice', (int)$sp1['id'], ['bereich' => 'post', 'beteiligte' => ['Erika'], 'kurzinhalt' => 'Urlaubsantrag eingegangen', 'aktion' => 'Ablage digital', 'tags' => ['urlaub'], 'wichtig' => true]);
    $service->addEntry('alice', (int)$sp1['id'], ['bereich' => 'tel', 'kurzinhalt' => 'Anfrage Schichtplan', 'aktion' => 'Beratung']);
    $service->addEntry('alice', (int)$sp2['id'], ['bereich' => 'email', 'beteiligte' => ['Max'], 'kurzinhalt' => 'Dienstplan KW50', 'tags' => ['dienstplan']]);
    $service->addEntry('alice', (int)$sp2['id'], ['bereich' => 'besuch', 'kurzinhalt' => 'Vor Ort', 'termin_start' => '2026-12-03T10:00:00+00:00', 'termin_ende' => '2026-12-03T11:00:00+00:00', 'termin_titel' => 'Jour fixe Werkstor']);

    // Positiv: Volltext über alle Sprechstunden, Kurzinhalt (case-insensitive)
    $treffer = $service->suche('alice', 'urlaub');
    if (count($treffer) !== 1 || (int)$treffer[0]['sprechstunde']['id'] !== (int)$sp1['id']) {
        throw new RuntimeException('Suche nach „urlaub“ muss genau die Sprechstunde 1 liefern.');
    }
    if (count($treffer[0]['eintraege']) !== 1 || $treffer[0]['eintraege'][0]['kurzinhalt'] !== 'Urlaubsantrag eingegangen') {
        throw new RuntimeException('Treffer muss den passenden Eintrag enthalten.');
    }

    // Termin-Titel ist in der Volltextsuche auffindbar ("wann war das nochmal mit …")
    $trefferTitel = $service->suche('alice', 'jour');
    if (count($trefferTitel) !== 1 || (int)$trefferTitel[0]['sprechstunde']['id'] !== (int)$sp2['id']) {
        throw new RuntimeException('Suche nach Termin-Titel „jour“ muss die Sprechstunde 2 liefern.');
    }
    if (($trefferTitel[0]['eintraege'][0]['termin_titel'] ?? null) !== 'Jour fixe Werkstor') {
        throw new RuntimeException('Treffer muss termin_titel mitführen.');
    }
    if (($treffer[0]['sprechstunde']['sprechstunde_date'] ?? null) !== '2026-12-01') {
        throw new RuntimeException('Treffer-Gruppe muss die Sprechstunden-Metadaten (Datum) mitführen.');
    }

    // Case-insensitive über Kurzinhalt
    $treffer = $service->suche('alice', 'SCHICHT');
    if (count($treffer) !== 1 || $treffer[0]['eintraege'][0]['kurzinhalt'] !== 'Anfrage Schichtplan') {
        throw new RuntimeException('Suche muss case-insensitive sein.');
    }

    // Treffer über Beteiligte und Tags
    if (count($service->suche('alice', 'erika')[0]['eintraege'] ?? []) !== 1) {
        throw new RuntimeException('Suche über Beteiligte muss den Eintrag finden.');
    }
    if (count($service->suche('alice', 'dienstplan')[0]['eintraege'] ?? []) !== 1) {
        throw new RuntimeException('Suche über Tags muss den Eintrag finden.');
    }

    // Gruppierung über mehrere Sprechstunden, neueste zuerst: „plan“ trifft sp1 (Schichtplan) und sp2 (Dienstplan KW50)
    $treffer = $service->suche('alice', 'plan');
    if (count($treffer) !== 2) {
        throw new RuntimeException('Suche muss Treffer pro Sprechstunde gruppieren (2 Gruppen erwartet): ' . count($treffer));
    }
    if ((int)$treffer[0]['sprechstunde']['id'] !== (int)$sp2['id'] || (int)$treffer[1]['sprechstunde']['id'] !== (int)$sp1['id']) {
        throw new RuntimeException('Gruppen müssen nach Datum absteigend sortiert sein.');
    }

    // Kein Treffer: leere Liste
    if ($service->suche('alice', 'gibtsnicht') !== []) {
        throw new RuntimeException('Suche ohne Treffer muss eine leere Liste liefern.');
    }

    // Negativ: Nicht-BR-Mitglied wird abgelehnt
    try {
        $service->suche('mallory', 'urlaub');
        throw new RuntimeException('Nicht-Mitglied darf nicht suchen.');
    } catch (SprechstundenAccessDeniedException) {
    }

    // Negativ: zu kurzer/leer Suchbegriff ist ungültig
    foreach (['', ' ', 'x'] as $q) {
        try {
            $service->suche('alice', $q);
            throw new RuntimeException('Suchbegriff „' . $q . '“ muss abgelehnt werden.');
        } catch (InvalidArgumentException) {
        }
    }

    echo "SprechstundenSucheServiceTest: OK\n";
}
