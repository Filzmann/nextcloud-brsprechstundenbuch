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
    use OCA\BrSprechstundenbuch\Service\BrMembershipSnapshot;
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
    $validSnapshot = new BrMembershipSnapshot('br-mitglieder');
    $memberships = [['alice', 'br-mitglieder'], ['bob', 'br-mitglieder'], ['carol', 'br-mitglieder']];

    $setup = static function (InMemorySprechstundenStore $store, InMemoryAnhangStorage $storage) use ($gatewayWith, $groupsWith, $validSnapshot, $memberships): array {
        $access = new SprechstundenAccessService($gatewayWith($validSnapshot), $groupsWith($memberships));
        $sprechstunden = new SprechstundenService($access, $store, new BereichsKonfigurationService(new FakeAppConfig(), new InMemorySprechstundenStore()), new \OCA\BrSprechstundenbuch\Service\AnhangLifecycleService($store, $storage));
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
    // MIME-Type wird serverseitig aus dem Inhalt ermittelt, nicht aus der Client-Angabe übernommen (frischer Eintrag wegen Anhang-Limit)
    $entryMime = $sprechstunden->addEntry('alice', $spId, ['bereich' => 'post', 'kurzinhalt' => 'MIME-Test']);
    $eintragMimeId = (int)$entryMime['id'];
    $metaPdf = $anhang->addAnhang('alice', $eintragMimeId, 'swerbung.html', 'text/html', '%PDF-1.4 binary-definiert-den-typ');
    if (($metaPdf['mime_type'] ?? null) !== 'application/pdf') {
        throw new RuntimeException('Der gespeicherte MIME-Typ muss per finfo aus dem Inhalt erkannt werden, nicht vom Client übernommen werden.');
    }
    $metaText = $anhang->addAnhang('alice', $eintragMimeId, 'notiz.txt', 'application/pdf', 'plain text inhalt');
    if (($metaText['mime_type'] ?? null) !== 'text/plain') {
        throw new RuntimeException('Auch eine falsche Client-Angabe darf nicht als gespeicherter MIME-Typ landen.');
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
    $sprechNo = new SprechstundenService($svcNoMember, $store, new BereichsKonfigurationService(new FakeAppConfig(), new InMemorySprechstundenStore()), new \OCA\BrSprechstundenbuch\Service\AnhangLifecycleService($store, $storage));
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
    if ($anhang->listAnhaenge('alice', $eintragId) !== array_values(array_filter($store->anhaenge, static fn($a) => (int)$a['eintrag_id'] === $eintragId && (int)$a['id'] !== (int)$metaBob['id']))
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

    // Auch ein früheres Uploadfragment ohne Metadaten gehört zum Eintrag.
    $storage->files['anhaenge/' . $eintragId . '/999-fragment.txt'] = 'synthetic fragment';
    // Kaskade: Löschen der Sprechstunde entfernt Anhang-Metadaten
    $sprechstunden->delete('alice', $spId);
    if ($store->listAnhaengeForEintrag($eintragId) !== []) {
        throw new RuntimeException('Anhänge müssen kaskadierend gelöscht werden.');
    }
    if ($storage->files !== []) {
        throw new RuntimeException('Gesamtlöschung muss auch alle Anhang-Binärdateien entfernen.');
    }

    // Ein Ablagefehler erhält sämtliche Metadaten; erneutes Löschen darf
    // bereits entfernte Dateien überspringen, ohne fremde Dateien zu berühren.
    $failureStore = new InMemorySprechstundenStore();
    $failureStorage = new InMemoryAnhangStorage();
    [$failureAttachments, $failureAppointments] = $setup($failureStore, $failureStorage);
    $failureId = (int)$failureAppointments->create('alice', '2026-11-30')['id'];
    $failureEntry = (int)$failureAppointments->addEntry('alice', $failureId, ['bereich' => 'post'])['id'];
    $first = $failureAttachments->addAnhang('alice', $failureEntry, 'first.txt', 'text/plain', 'first');
    $second = $failureAttachments->addAnhang('alice', $failureEntry, 'second.txt', 'text/plain', 'second');
    $failureStorage->files['anhaenge/999/999-foreign.txt'] = 'foreign';
    $failureStorage->failDeletePath = AnhangService::storagePath($failureEntry, (int)$second['id'], 'second.txt');
    try
    {
        $failureAppointments->delete('alice', $failureId);
        throw new RuntimeException('Ablagefehler muss die Gesamtlöschung abbrechen.');
    }
    catch (RuntimeException $error)
    {
        if ($error->getMessage() !== 'Synthetic storage deletion failed.')
        {
            throw $error;
        }
    }
    if ($failureStore->getById($failureId) === null || count($failureStore->listAnhaengeForEintrag($failureEntry)) !== 2)
    {
        throw new RuntimeException('Fehlgeschlagene Löschung muss wiederauffindbare Metadaten erhalten.');
    }
    $failureStorage->failDeletePath = null;
    $failureAppointments->delete('alice', $failureId);
    if ($failureStorage->files !== ['anhaenge/999/999-foreign.txt' => 'foreign'])
    {
        throw new RuntimeException('Erneute Löschung muss eigene Dateien vollständig und ausschließlich entfernen.');
    }
    if ((new \OCA\BrSprechstundenbuch\Service\AnhangLifecycleService($failureStore, $failureStorage))->deleteSprechstunde($failureId))
    {
        throw new RuntimeException('Wiederholte Löschung darf keine gelöschte Sprechstunde behaupten.');
    }

    // Verschwindet die Sprechstunde vor dem Sperrerwerb eines Uploads,
    // muss die erneute Rechte-/Existenzprüfung das Anlegen verhindern.
    $raceId = (int)$failureAppointments->create('alice', '2026-12-01')['id'];
    $raceEntry = (int)$failureAppointments->addEntry('alice', $raceId, ['bereich' => 'post'])['id'];
    $failureStore->beforeLock = static function (int $id) use ($failureStore): void
    {
        $failureStore->deleteSprechstunde($id);
    };
    try
    {
        $failureAttachments->addAnhang('alice', $raceEntry, 'late.txt', 'text/plain', 'late');
        throw new RuntimeException('Upload darf gelöschte Sprechstunde nicht wiederbeleben.');
    }
    catch (SprechstundenAccessDeniedException)
    {
    }
    if ($failureStore->anhaenge !== [] || $failureStorage->files !== ['anhaenge/999/999-foreign.txt' => 'foreign'])
    {
        throw new RuntimeException('Verweigerter verspäteter Upload darf keine Datei oder Metadaten anlegen.');
    }

    // Nach Dateischreiben gescheiterter DB-Commit darf keine verwaiste Datei
    // hinterlassen; die wiederholte Operation muss danach normal gelingen.
    $commitStore = new InMemorySprechstundenStore();
    $commitStorage = new InMemoryAnhangStorage();
    [$commitAttachments, $commitAppointments] = $setup($commitStore, $commitStorage);
    $commitId = (int)$commitAppointments->create('alice', '2026-11-30')['id'];
    $commitEntry = (int)$commitAppointments->addEntry('alice', $commitId, ['bereich' => 'post'])['id'];
    $commitStore->failCommit = true;
    try
    {
        $commitAttachments->addAnhang('alice', $commitEntry, 'commit.txt', 'text/plain', 'synthetic');
        throw new RuntimeException('Fehlgeschlagener Commit muss Upload ablehnen.');
    }
    catch (RuntimeException $error)
    {
        if ($error->getMessage() !== 'Synthetic commit failure.') throw $error;
    }
    if ($commitStore->anhaenge !== [] || $commitStorage->files !== [])
    {
        throw new RuntimeException('Fehlgeschlagener Commit darf weder Metadaten noch Binärdatei hinterlassen.');
    }
    $commitStore->failCommit = false;
    $commitAttachments->addAnhang('alice', $commitEntry, 'commit.txt', 'text/plain', 'synthetic');
    $commitStore->failDelete = true;
    try
    {
        $commitAppointments->delete('alice', $commitId);
        throw new RuntimeException('Fehlgeschlagene DB-Löschung muss sichtbar bleiben.');
    }
    catch (RuntimeException $error)
    {
        if ($error->getMessage() !== 'Synthetic delete failure.') throw $error;
    }
    if ($commitStore->getById($commitId) === null || count($commitStore->anhaenge) !== 1 || $commitStorage->files !== [])
    {
        throw new RuntimeException('DB-Fehler muss Metadaten des begonnenen Löschvorgangs wiederauffindbar halten.');
    }
    $commitStore->failDelete = false;
    $commitAppointments->delete('alice', $commitId);
    if ($commitStore->getById($commitId) !== null || $commitStore->anhaenge !== [])
    {
        throw new RuntimeException('Erneute Löschung muss nach DB-Fehler fortsetzen.');
    }

    // Nach Rollback kann SQLite eine ID erneut vergeben. Ein inzwischen
    // erfolgreicher Upload darf nicht durch die alte Kompensation verschwinden.
    $interleavedStore = new InMemorySprechstundenStore();
    $interleavedStorage = new InMemoryAnhangStorage();
    [$interleavedAttachments, $interleavedAppointments] = $setup($interleavedStore, $interleavedStorage);
    $interleavedId = (int)$interleavedAppointments->create('alice', '2026-11-30')['id'];
    $interleavedEntry = (int)$interleavedAppointments->addEntry('alice', $interleavedId, ['bereich' => 'post'])['id'];
    $interleavedStore->failCommit = true;
    $replacement = null;
    $interleavedStore->afterRollback = static function () use ($interleavedStore, $interleavedAttachments, $interleavedEntry, &$replacement): void
    {
        $interleavedStore->failCommit = false;
        $replacement = $interleavedAttachments->addAnhang('alice', $interleavedEntry, 'same.txt', 'text/plain', 'second committed upload');
    };
    try
    {
        $interleavedAttachments->addAnhang('alice', $interleavedEntry, 'same.txt', 'text/plain', 'first failed upload');
        throw new RuntimeException('Erster Upload muss am Commit scheitern.');
    }
    catch (RuntimeException $error)
    {
        if ($error->getMessage() !== 'Synthetic commit failure.') throw $error;
    }
    if ($replacement === null || (int)$replacement['id'] !== 1
        || $interleavedAttachments->getAnhang('alice', (int)$replacement['id'])['content'] !== 'second committed upload')
    {
        throw new RuntimeException('Kompensation darf einen nach Sperrfreigabe gespeicherten Upload nicht entfernen.');
    }

    echo "AnhangServiceTest: OK\n";
}
