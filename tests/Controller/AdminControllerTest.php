<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IRequest::class)) {
        interface IRequest { public function getParam(string $key, $default = null); }
    }
    if (!interface_exists(IUser::class)) {
        interface IUser { public function getUID(): string; }
    }
    if (!interface_exists(IUserSession::class)) {
        interface IUserSession { public function getUser(): ?IUser; }
    }
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager { public function isAdmin(string $uid): bool; }
    }
}

namespace OCP\AppFramework {
    if (!class_exists(App::class)) {
        class App {
            public function __construct(protected string $appId, array $urlParams = []) {}
        }
    }
    if (!class_exists(Controller::class)) {
        abstract class Controller {
            protected \OCP\IRequest $request;
            public function __construct(string $appId, \OCP\IRequest $request) { $this->request = $request; }
        }
    }
}

namespace OCP\AppFramework\Bootstrap {
    if (!interface_exists(IBootstrap::class)) { interface IBootstrap {} }
    if (!interface_exists(IBootContext::class)) { interface IBootContext {} }
    if (!interface_exists(IRegistrationContext::class)) { interface IRegistrationContext {
    public function registerCapability(string $capability): void;} }
}

namespace OCP\AppFramework {
    if (!class_exists(Http::class)) {
        final class Http {
            public const STATUS_UNAUTHORIZED = 401;
            public const STATUS_FORBIDDEN = 403;
            public const STATUS_UNPROCESSABLE_ENTITY = 422;
        }
    }
}

namespace OCP\AppFramework\Http {
    if (!class_exists(JSONResponse::class)) {
        class JSONResponse {
            public function __construct(private $data = [], private int $status = 200) {}
            public function getData() { return $this->data; }
            public function getStatus(): int { return $this->status; }
        }
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Controller\AdminController;
    use OCA\BrSprechstundenbuch\Service\AnhangLifecycleService;
    use OCA\BrSprechstundenbuch\Service\TagKonfigurationService;
    use OCA\BrSprechstundenbuch\Service\BereichsKonfigurationService;
    use OCA\BrSprechstundenbuch\Service\BrMembershipSnapshot;
    use OCA\BrSprechstundenbuch\Service\BrRoleGateway;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCP\AppFramework\Http;
    use OCP\IGroupManager;
    use OCP\IRequest;
    use OCP\IUser;
    use OCP\IUserSession;

    $requestWith = static function (array $params): IRequest {
        return new class($params) implements IRequest {
            public function __construct(private array $params) {}
            public function getParam(string $key, $default = null) { return $this->params[$key] ?? $default; }
        };
    };
    $userWith = static function (?string $uid): IUserSession {
        return new class($uid) implements IUserSession {
            public function __construct(private ?string $uid) {}
            public function getUser(): ?IUser {
                if ($this->uid === null) return null;
                return new class($this->uid) implements IUser {
                    public function __construct(private string $uid) {}
                    public function getUID(): string { return $this->uid; }
                };
            }
        };
    };
    $groupsWith = static function (array $admins): IGroupManager {
        return new class($admins) implements IGroupManager {
            public function __construct(private array $admins) {}
            public function isAdmin(string $uid): bool { return in_array($uid, $this->admins, true); }
        };
    };
    $controllerWith = static function (?string $uid, array $admins, array $params, FakeAppConfig $config, ?InMemorySprechstundenStore $store = null) use ($requestWith, $userWith, $groupsWith): AdminController {
        $store ??= new InMemorySprechstundenStore();
        $gateway = new class extends BrRoleGateway {
            public function __construct() {}
            public function snapshot(): ?BrMembershipSnapshot { return null; }
        };
        $accessGroups = new class implements IGroupManager {
            public function isAdmin(string $uid): bool { return false; }
            public function isInGroup($uid, $gid): bool { return false; }
        };
        $sprechstunden = new SprechstundenService(
            new SprechstundenAccessService($gateway, $accessGroups),
            $store,
            new BereichsKonfigurationService($config, $store),
            new AnhangLifecycleService($store, new InMemoryAnhangStorage()),
            new TagKonfigurationService($config),
        );
        return new AdminController($requestWith($params), $userWith($uid), $groupsWith($admins), new BereichsKonfigurationService($config, $store), new TagKonfigurationService($config), $sprechstunden);
    };

    // Positiv: Admin liest und setzt Bereiche
    $config = new FakeAppConfig();
    $admin = $controllerWith('admin', ['admin'], [], $config);
    $list = $admin->listBereiche();
    if ($list->getStatus() !== 200 || $list->getData()['aktive_bereiche'] !== SprechstundenService::BEREICHE) {
        throw new RuntimeException('Admin-List muss Default-Bereiche liefern.');
    }
    $set = $controllerWith('admin', ['admin'], ['bereiche' => ['tel', 'post']], $config)->setBereiche();
    if ($set->getStatus() !== 200 || $set->getData()['aktive_bereiche'] !== ['post', 'tel']) {
        throw new RuntimeException('Admin-Set muss Kanon-Reihenfolge liefern: ' . json_encode($set->getData()));
    }

    // Negativ: Nicht-Admin erhält 403 und es ändert sich nichts
    $config2 = new FakeAppConfig();
    $nonAdmin = $controllerWith('bob', ['admin'], ['bereiche' => ['tel']], $config2);
    if ($nonAdmin->setBereiche()->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('Nicht-Admin muss 403 erhalten.');
    }
    if ($nonAdmin->listBereiche()->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('Nicht-Admin darf Bereiche nicht lesen.');
    }
    if ($config2->values !== []) {
        throw new RuntimeException('Verweigertes Setzen hat AppConfig verändert.');
    }

    // Negativ: nicht angemeldet erhält 401
    $anon = $controllerWith(null, ['admin'], ['bereiche' => ['tel']], new FakeAppConfig());
    if ($anon->setBereiche()->getStatus() !== Http::STATUS_UNAUTHORIZED) {
        throw new RuntimeException('Anonymer Aufruf muss 401 liefern.');
    }

    // Negativ: fehlende/ungültige Bereichsliste und leere Menge → 422
    $admin2 = $controllerWith('admin', ['admin'], [], $config);
    if ($admin2->setBereiche()->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY) {
        throw new RuntimeException('Fehlende Bereichsliste muss 422 liefern.');
    }
    $admin3 = $controllerWith('admin', ['admin'], ['bereiche' => 'tel'], $config);
    if ($admin3->setBereiche()->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY) {
        throw new RuntimeException('Skalare Bereichsliste muss 422 liefern.');
    }
    $admin4 = $controllerWith('admin', ['admin'], ['bereiche' => []], $config);
    if ($admin4->setBereiche()->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY) {
        throw new RuntimeException('Leere Bereichsmenge muss 422 liefern.');
    }

    // Detail-Liste: GET liefert Bereiche mit Label und Eintrags-Anzahl sowie archivierte Labels
    $configB = new FakeAppConfig();
    $storeB = new InMemorySprechstundenStore();
    $storeB->insertEntry(1, ['bereich' => 'tel', 'kurzinhalt' => 'x']);
    $listB = $controllerWith('admin', ['admin'], [], $configB, $storeB)->listBereiche();
    $dataB = $listB->getData();
    if ($listB->getStatus() !== 200 || !isset($dataB['bereiche']) || !is_array($dataB['bereiche'])) {
        throw new RuntimeException('GET muss bereiche-Detailfeld liefern: ' . json_encode($dataB));
    }
    $telRow = null;
    foreach ($dataB['bereiche'] as $row) {
        if ($row['key'] === 'tel') { $telRow = $row; }
    }
    if ($telRow === null || $telRow['label'] !== 'Telefon' || $telRow['anzahl_eintraege'] !== 1) {
        throw new RuntimeException('GET muss Label + Anzahl je Bereich liefern: ' . json_encode($telRow));
    }
    if (!array_key_exists('archivierte_labels', $dataB)) {
        throw new RuntimeException('GET muss archivierte_labels liefern.');
    }

    // Anlegen per Objektliste: custom Bereich erscheint in der Liste
    $configC = new FakeAppConfig();
    $neu = array_map(static fn(string $k): array => ['key' => $k, 'label' => $k], SprechstundenService::BEREICHE);
    $neu[] = ['key' => 'rundgang', 'label' => 'Rundgang'];
    $setC = $controllerWith('admin', ['admin'], ['bereiche' => $neu], $configC)->setBereiche();
    if ($setC->getStatus() !== 200 || !in_array('rundgang', $setC->getData()['aktive_bereiche'], true)) {
        throw new RuntimeException('Anlegen eines custom Bereichs muss 200 liefern: ' . json_encode($setC->getData()));
    }
    $listC = $controllerWith('admin', ['admin'], [], $configC)->listBereiche()->getData();
    $rg = null;
    foreach ($listC['bereiche'] as $row) { if ($row['key'] === 'rundgang') { $rg = $row; } }
    if ($rg === null || $rg['label'] !== 'Rundgang') {
        throw new RuntimeException('Custom-Bereich muss mit Label gelistet werden: ' . json_encode($listC['bereiche']));
    }

    // Löschen eines Bereichs MIT Einträgen ohne Verfahren -> 422 mit Anzahl (UI fragt nach)
    $configD = new FakeAppConfig();
    $storeD = new InMemorySprechstundenStore();
    $storeD->insertEntry(1, ['bereich' => 'fax', 'kurzinhalt' => 'alt']);
    $listeOhneFax = array_map(static fn(string $k): array => ['key' => $k, 'label' => $k], array_values(array_filter(SprechstundenService::BEREICHE, static fn(string $k): bool => $k !== 'fax')));
    $delD = $controllerWith('admin', ['admin'], ['bereiche' => $listeOhneFax], $configD, $storeD)->setBereiche();
    $dataD = $delD->getData();
    if ($delD->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY || ($dataD['key'] ?? null) !== 'fax' || ($dataD['anzahl_eintraege'] ?? null) !== 1) {
        throw new RuntimeException('Löschen mit Einträgen ohne Verfahren muss 422 + key + anzahl liefern: ' . json_encode($dataD));
    }
    if (in_array('fax', (new BereichsKonfigurationService($configD, $storeD))->activeBereiche(), true) === false) {
        throw new RuntimeException('Nach 422 muss der Bereich noch aktiv sein.');
    }

    // Löschen mit Verfahren "zuordnen": 200, umgebucht, Einträge migriert
    $configE = new FakeAppConfig();
    $storeE = new InMemorySprechstundenStore();
    $storeE->insertEntry(1, ['bereich' => 'fax', 'kurzinhalt' => 'alt']);
    $storeE->insertEntry(1, ['bereich' => 'fax', 'kurzinhalt' => 'alt2']);
    $delE = $controllerWith('admin', ['admin'], ['bereiche' => $listeOhneFax, 'loeschungen' => ['fax' => ['verfahren' => 'zuordnen', 'ziel' => 'post']]], $configE, $storeE)->setBereiche();
    if ($delE->getStatus() !== 200 || ($delE->getData()['umgebucht']['fax'] ?? null) !== 2) {
        throw new RuntimeException('Zuordnen muss 200 + umgebucht=2 liefern: ' . json_encode($delE->getData()));
    }
    $faxLeft = array_filter($storeE->entries[1], static fn(array $e): bool => $e['bereich'] === 'fax');
    if (count($faxLeft) !== 0) {
        throw new RuntimeException('Einträge müssen nach post migriert sein.');
    }
    $listE = $controllerWith('admin', ['admin'], [], $configE, $storeE)->listBereiche()->getData();
    if (($listE['archivierte_labels']['fax'] ?? null) !== null) {
        throw new RuntimeException('Bei Zuordnen darf kein Label archiviert werden.');
    }

    // Löschen mit Verfahren "behalten": 200, Label archiviert, Einträge unverändert
    $configF = new FakeAppConfig();
    $storeF = new InMemorySprechstundenStore();
    $storeF->insertEntry(1, ['bereich' => 'fax', 'kurzinhalt' => 'alt']);
    $delF = $controllerWith('admin', ['admin'], ['bereiche' => $listeOhneFax, 'loeschungen' => ['fax' => ['verfahren' => 'behalten']]], $configF, $storeF)->setBereiche();
    if ($delF->getStatus() !== 200) {
        throw new RuntimeException('Behalten muss 200 liefern: ' . json_encode($delF->getData()));
    }
    $listF = $controllerWith('admin', ['admin'], [], $configF, $storeF)->listBereiche()->getData();
    if (($listF['archivierte_labels']['fax'] ?? null) !== 'Fax') {
        throw new RuntimeException('Behalten muss das Label archivieren: ' . json_encode($listF['archivierte_labels']));
    }
    $faxLeftF = array_filter($storeF->entries[1], static fn(array $e): bool => $e['bereich'] === 'fax');
    if (count($faxLeftF) !== 1) {
        throw new RuntimeException('Behalten darf Einträge nicht verändern.');
    }

    // Gemeinsamer Tag-Pool: Admin liest Defaults, speichert eigene Pool-Liste (Roundtrip über AppConfig)
    $configT = new FakeAppConfig();
    $tagsList = $controllerWith('admin', ['admin'], [], $configT)->listTags();
    if ($tagsList->getStatus() !== 200 || $tagsList->getData()['tag_pool'] !== ['DPA', 'Einzelfall', 'ToDo'])
    {
        throw new RuntimeException('Tag-Pool-Default muss DPA/Einzelfall/ToDo liefern: ' . json_encode($tagsList->getData()));
    }
    $tagsSet = $controllerWith('admin', ['admin'], ['tags' => ['A', 'B']], $configT)->setTags();
    if ($tagsSet->getStatus() !== 200 || $tagsSet->getData()['tag_pool'] !== ['A', 'B'])
    {
        throw new RuntimeException('setTags muss den gespeicherten Pool liefern: ' . json_encode($tagsSet->getData()));
    }
    $tagsList2 = $controllerWith('admin', ['admin'], [], $configT)->listTags()->getData();
    if ($tagsList2['tag_pool'] !== ['A', 'B'])
    {
        throw new RuntimeException('Gespeicherter Tag-Pool muss persistiert sein: ' . json_encode($tagsList2));
    }

    // Tag-Pool negativ: Nicht-Admin 403 ohne Schreibwirkung, anonym 401, fehlender tags-Param 422
    $configN = new FakeAppConfig();
    $nonAdminT = $controllerWith('bob', ['admin'], ['tags' => ['X']], $configN);
    if ($nonAdminT->setTags()->getStatus() !== Http::STATUS_FORBIDDEN)
    {
        throw new RuntimeException('Nicht-Admin muss beim Pool-Setzen 403 erhalten.');
    }
    if ($nonAdminT->listTags()->getStatus() !== Http::STATUS_FORBIDDEN)
    {
        throw new RuntimeException('Nicht-Admin darf den Tag-Pool nicht lesen.');
    }
    if ($configN->values !== [])
    {
        throw new RuntimeException('Verweigertes Pool-Setzen hat AppConfig verändert.');
    }
    if ($controllerWith(null, ['admin'], ['tags' => ['X']], new FakeAppConfig())->setTags()->getStatus() !== Http::STATUS_UNAUTHORIZED)
    {
        throw new RuntimeException('Anonymes Pool-Setzen muss 401 liefern.');
    }
    if ($controllerWith('admin', ['admin'], [], $configT)->setTags()->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY)
    {
        throw new RuntimeException('setTags ohne tags-Param muss 422 liefern.');
    }

    // Tag-Verwaltung: alle_tags vereinigt Pool mit verwendeten Eintrags- und Fall-Tags (eine Quelle für Einstellungen + Filter)
    $configG = new FakeAppConfig();
    $storeG = new InMemorySprechstundenStore();
    $storeG->insertEntry(1, ['bereich' => 'post', 'kurzinhalt' => 'Smoke', 'tags' => ['smoke', 'DPA']]);
    $storeG->insertEntry(2, ['bereich' => 'post', 'kurzinhalt' => 'Zwei', 'tags' => ['zeile']]);
    $storeG->insertFall(1, ['status' => 'offen', 'tags' => ['smoke', 'falltag']]);
    $listG = $controllerWith('admin', ['admin'], [], $configG, $storeG)->listTags();
    if ($listG->getStatus() !== 200 || ($listG->getData()['tag_pool'] ?? null) !== ['DPA', 'Einzelfall', 'ToDo'])
    {
        throw new RuntimeException('listTags muss weiterhin den reinen Pool unter tag_pool liefern: ' . json_encode($listG->getData()));
    }
    if (($listG->getData()['alle_tags'] ?? null) !== ['DPA', 'Einzelfall', 'ToDo', 'smoke', 'zeile', 'falltag'])
    {
        throw new RuntimeException('alle_tags muss Pool + verwendete Eintrags-/Fall-Tags liefern: ' . json_encode($listG->getData()));
    }

    // setTags mit geloeschte: entfernt den Tag zentral aus allen Einträgen und Fällen, speichert den Pool
    $setG = $controllerWith('admin', ['admin'], ['tags' => ['DPA', 'ToDo'], 'geloeschte' => ['smoke']], $configG, $storeG)->setTags();
    if ($setG->getStatus() !== 200 || $setG->getData()['tag_pool'] !== ['DPA', 'ToDo'] || ($setG->getData()['entfernte_tags'] ?? null) !== ['smoke' => 2])
    {
        throw new RuntimeException('setTags muss Pool speichern und zentral gelöschte Tags zählen: ' . json_encode($setG->getData()));
    }
    $e1 = $storeG->getEntryById(1);
    $e2 = $storeG->getEntryById(2);
    $f1 = $storeG->getFallById(1);
    if ($e1['tags'] !== ['DPA'] || $e2['tags'] !== ['zeile'] || $f1['tags'] !== ['falltag'])
    {
        throw new RuntimeException('Zentrales Löschen muss den Tag aus allen Einträgen und Fällen entfernen: ' . json_encode([$e1['tags'], $e2['tags'], $f1['tags']]));
    }
    // idempotent: erneutes Löschen desselben Tags ändert nichts mehr
    $setG2 = $controllerWith('admin', ['admin'], ['tags' => ['DPA', 'ToDo'], 'geloeschte' => ['smoke']], $configG, $storeG)->setTags();
    if (($setG2->getData()['entfernte_tags'] ?? null) !== ['smoke' => 0])
    {
        throw new RuntimeException('Erneutes zentrales Löschen muss 0 liefern (idempotent): ' . json_encode($setG2->getData()));
    }
    // Validierung ohne Schreibwirkung: ungültige Löschliste oder ungültiger Pool -> 422, Datenbestand unverändert
    $setBad = $controllerWith('admin', ['admin'], ['tags' => ['DPA'], 'geloeschte' => 'smoke'], $configG, $storeG)->setTags();
    if ($setBad->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY)
    {
        throw new RuntimeException('setTags mit nicht-array geloeschte muss 422 liefern.');
    }
    $setBad2 = $controllerWith('admin', ['admin'], ['tags' => [str_repeat('x', 40)], 'geloeschte' => ['zeile']], $configG, $storeG)->setTags();
    if ($setBad2->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY)
    {
        throw new RuntimeException('setTags mit ungültigem Pool muss 422 liefern.');
    }
    if ($storeG->getEntryById(2)['tags'] !== ['zeile'])
    {
        throw new RuntimeException('Bei 422 darf kein Tag gelöscht worden sein (Validierung vor Schreibwirkung).');
    }
    // Nicht-Admin: 403 ohne Schreibwirkung auf den Bestand
    $storeN = new InMemorySprechstundenStore();
    $storeN->insertEntry(1, ['bereich' => 'post', 'kurzinhalt' => 'x', 'tags' => ['smoke']]);
    $nonAdminG = $controllerWith('bob', ['admin'], ['tags' => [], 'geloeschte' => ['smoke']], new FakeAppConfig(), $storeN)->setTags();
    if ($nonAdminG->getStatus() !== Http::STATUS_FORBIDDEN)
    {
        throw new RuntimeException('Nicht-Admin muss beim zentralen Tag-Löschen 403 erhalten.');
    }
    if ($storeN->getEntryById(1)['tags'] !== ['smoke'])
    {
        throw new RuntimeException('Verweigertes zentrales Löschen darf den Bestand nicht verändern.');
    }

    echo "AdminControllerTest: OK\n";
}
