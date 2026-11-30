<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager { public function isInGroup($uid, $gid): bool; }
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Service\AnhangService;
    use OCA\BrSprechstundenbuch\Service\BereichsKonfigurationService;
    use OCA\BrSprechstundenbuch\Service\BrRoleGateway;
    use OCA\BrSprechstundenbuch\Service\KalenderEventException;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessDeniedException;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCA\FlzPermissionMatrix\PublicApi\V1\BrRoleSnapshot;
    use OCP\IGroupManager;

    $gatewayWith = static function (?BrRoleSnapshot $snapshot): BrRoleGateway {
        return new class($snapshot) extends BrRoleGateway {
            public function __construct(private ?BrRoleSnapshot $snapshot) {}
            public function snapshot(): ?BrRoleSnapshot { return $this->snapshot; }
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
    $validSnapshot = new BrRoleSnapshot(true, 1, 1, 'br-mitglieder', 'br-vorsitz', 'br-stellv');
    $memberships = [['alice', 'br-mitglieder'], ['bob', 'br-mitglieder'], ['carol', 'br-mitglieder']];

    $setup = static function (InMemorySprechstundenStore $store, InMemoryAnhangStorage $storage) use ($gatewayWith, $groupsWith, $validSnapshot, $memberships): array {
        $access = new SprechstundenAccessService($gatewayWith($validSnapshot), $groupsWith($memberships));
        $sprechstunden = new SprechstundenService($access, $store, new BereichsKonfigurationService(new FakeAppConfig(), new InMemorySprechstundenStore()));
        return [new AnhangService($access, $sprechstunden, $store, $storage), $sprechstunden];
    };

    // Positiv: Ersteller hängt ein Dokument an, liest es zurück, findet es in der Liste
    $store = new InMemorySprechstundenStore();
    $storage = new InMemoryAnhangStorage();
    [$anhang, $sprechstunden] = $setup($store, $storage);
    $spId = (int)$sprechstunden->create('alice', '2026-11-30')['id'];
    $entry = $sprechstunden->addEntry('alice', $spId, ['bereich' => 'post', 'kurzinhalt' => 'Brief']);
    $eintragId = (int)$entry['id'];

    $meta = $anhang->addAnhang('alice', $eintragId, 'brief.pdf', 'application/pdf', '%PDF-1.4 test');
    if (($meta['file_name'] ?? null) !== 'brief.pdf' || (int)$meta['size'] !== strlen('%PDF-1.4 test') || ($meta['uploaded_by'] ?? null) !== 'alice') {
        throw new RuntimeException('Anhang-Metadaten falsch.');
    }
    $read = $anhang->getAnhang('bob', (int)$meta['id']); // jedes BR-Mitglied darf lesen
    if ($read['content'] !== '%PDF-1.4 test' || $read['meta']['file_name'] !== 'brief.pdf') {
        throw new RuntimeException('Anhang-Inhalt muss aus der Ablage kommen.');
    }
    $listed = $anhang->listAnhaenge('carol', $eintragId);
    if (count($listed) !== 1) {
        throw new RuntimeException('Anhang muss in der Liste stehen.');
    }
    // listEntries führt die Anhänge mit
    $entries = $sprechstunden->listEntries('alice', $spId);
    if (count($entries[0]['anhaenge'] ?? []) !== 1) {
        throw new RuntimeException('listEntries muss anhaenge mitführen.');
    }

    // Dateiname wird sanitizt (Pfadanteile und Steuerzeichen entfernt)
    $meta2 = $anhang->addAnhang('alice', $eintragId, '../../etc/passwd', 'text/plain', 'x');
    if (str_contains($meta2['file_name'], '/') || str_contains($meta2['file_name'], '..')) {
        throw new RuntimeException('Dateiname muss Pfadanteile verlieren.');
    }
    try {
        $anhang->addAnhang('alice', $eintragId, '', 'text/plain', 'x');
        throw new RuntimeException('Leerer Dateiname muss abgelehnt werden.');
    } catch (InvalidArgumentException) {
    }
    try {
        $anhang->addAnhang('alice', $eintragId, 'leer.txt', 'text/plain', '');
        throw new RuntimeException('Leere Datei muss abgelehnt werden.');
    } catch (InvalidArgumentException) {
    }
    try {
        $anhang->addAnhang('alice', $eintragId, 'gross.bin', 'application/octet-stream', str_repeat('a', AnhangService::MAX_SIZE + 1));
        throw new RuntimeException('Übergroße Datei muss abgelehnt werden.');
    } catch (InvalidArgumentException) {
    }

    // Negativ: Nicht-Mitglied und Nicht-Bearbeiter dürfen nicht anhängen/lesen/löschen
    $svcNoMember = new SprechstundenAccessService($gatewayWith($validSnapshot), $groupsWith([]));
    $sprechNo = new SprechstundenService($svcNoMember, $store, new BereichsKonfigurationService(new FakeAppConfig(), new InMemorySprechstundenStore()));
    $anhangNo = new AnhangService($svcNoMember, $sprechNo, $store, $storage);
    try {
        $anhangNo->addAnhang('mallory', $eintragId, 'x.txt', 'text/plain', 'x');
        throw new RuntimeException('Nicht-Mitglied darf keine Anhänge anlegen.');
    } catch (SprechstundenAccessDeniedException) {
    }
    try {
        $anhangNo->getAnhang('mallory', (int)$meta['id']);
        throw new RuntimeException('Nicht-Mitglied darf keine Anhänge lesen.');
    } catch (SprechstundenAccessDeniedException) {
    }
    try {
        $anhang->addAnhang('carol', $eintragId, 'x.txt', 'text/plain', 'x');
        throw new RuntimeException('Nicht eingeladener BR-Mitglied darf keine Anhänge anlegen.');
    } catch (SprechstundenAccessDeniedException) {
    }
    try {
        $anhang->getAnhang('carol', 999999);
        throw new RuntimeException('Unbekannter Anhang darf nicht lesbar erscheinen.');
    } catch (SprechstundenAccessDeniedException) {
    }

    // Eingeladener Bearbeiter darf anhängen und löschen
    $sprechstunden->inviteEditor('alice', $spId, 'bob');
    $metaBob = $anhang->addAnhang('bob', $eintragId, 'notiz.txt', 'text/plain', 'bob war hier');
    if (($metaBob['uploaded_by'] ?? null) !== 'bob') {
        throw new RuntimeException('Bearbeiter muss als hochladende Person gespeichert werden.');
    }
    $anhang->removeAnhang('bob', (int)$metaBob['id']);
    if ($anhang->listAnhaenge('alice', $eintragId) !== array_values(array_filter($store->anhaenge, static fn($a) => (int)$a['id'] !== (int)$metaBob['id']))
        || $storage->get(AnhangService::storagePath($eintragId, (int)$metaBob['id'], 'notiz.txt')) !== null) {
        throw new RuntimeException('Gelöschter Anhang muss aus Ablage und Metadaten entfernt sein.');
    }
    try {
        $anhang->removeAnhang('carol', (int)$meta['id']);
        throw new RuntimeException('Nicht-Bearbeiter darf Anhänge nicht löschen.');
    } catch (SprechstundenAccessDeniedException) {
    }
    if ($store->getAnhangById((int)$meta['id']) === null) {
        throw new RuntimeException('Verweigerte Löschung hat Daten verändert.');
    }

    // Maximal 10 Anhänge pro Eintrag
    for ($i = 0; $i < AnhangService::MAX_PER_ENTRY - 2; $i++) { // 2 existieren bereits (meta, meta2)
        $anhang->addAnhang('alice', $eintragId, "d{$i}.txt", 'text/plain', 'x');
    }
    try {
        $anhang->addAnhang('alice', $eintragId, 'zu viel.txt', 'text/plain', 'x');
        throw new RuntimeException('Mehr als 10 Anhänge pro Eintrag müssen abgelehnt werden.');
    } catch (InvalidArgumentException) {
    }

    // Kaskade: Löschen der Sprechstunde entfernt Anhang-Metadaten
    $sprechstunden->delete('alice', $spId);
    if ($store->listAnhaengeForEintrag($eintragId) !== []) {
        throw new RuntimeException('Anhänge müssen kaskadierend gelöscht werden.');
    }

    echo "AnhangServiceTest: OK\n";
}
