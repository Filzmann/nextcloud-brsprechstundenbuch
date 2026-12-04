<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IRequest::class)) {
        interface IRequest {
            public function getParam(string $key, $default = null);
            public function getParams(): array;
            public function getUploadedFile(string $key): ?array;
        }
    }
    if (!interface_exists(IUser::class)) {
        interface IUser { public function getUID(): string; }
    }
    if (!interface_exists(IUserSession::class)) {
        interface IUserSession { public function getUser(): ?IUser; }
    }
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager { public function isInGroup($uid, $gid): bool; }
    }
}

namespace OCP\AppFramework {
    if (!class_exists(Controller::class)) {
        abstract class Controller {
            protected \OCP\IRequest $request;
            public function __construct(string $appId, \OCP\IRequest $request) { $this->request = $request; }
        }
    }
    if (!class_exists(Http::class)) {
        final class Http {
            public const STATUS_OK = 200;
            public const STATUS_UNAUTHORIZED = 401;
            public const STATUS_FORBIDDEN = 403;
            public const STATUS_UNPROCESSABLE_ENTITY = 422;
            public const STATUS_CREATED = 201;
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

    use OCA\BrSprechstundenbuch\Controller\ApiController;
    use OCA\BrSprechstundenbuch\Service\AnhangLifecycleService;
    use OCA\BrSprechstundenbuch\Service\AnhangService;
    use OCA\BrSprechstundenbuch\Service\BereichsKonfigurationService;
    use OCA\BrSprechstundenbuch\Service\BrMembershipSnapshot;
    use OCA\BrSprechstundenbuch\Service\BrRoleGateway;
    use OCA\BrSprechstundenbuch\Service\KalenderTerminService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenService;
    use OCA\BrSprechstundenbuch\Service\TagKonfigurationService;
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
            public function getParams(): array { return $this->params; }
            public function getUploadedFile(string $key): ?array { return $this->params['__upload'][$key] ?? null; }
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
    // Pro Szenario frischer Service-Stack mit In-Memory-Store (synthetische Daten).
    $stack = static function () use ($requestWith, $userWith): array {
        $gateway = new class extends BrRoleGateway {
            public function __construct() {}
            public function snapshot(): ?BrMembershipSnapshot { return new BrMembershipSnapshot('members'); }
        };
        $groups = new class implements IGroupManager {
            public array $members = ['synthetic-a', 'synthetic-b'];
            public function isInGroup($uid, $gid): bool { return $gid === 'members' && in_array($uid, $this->members, true); }
        };
        $store = new InMemorySprechstundenStore();
        $access = new SprechstundenAccessService($gateway, $groups);
        $service = new SprechstundenService($access, $store, new BereichsKonfigurationService(new FakeAppConfig(), $store), new AnhangLifecycleService($store, new InMemoryAnhangStorage()));
        $anhangService = new AnhangService($access, $service, $store, new InMemoryAnhangStorage());
        // Wird von den getesteten Endpunkten nicht verwendet.
        $kalender = (new ReflectionClass(KalenderTerminService::class))->newInstanceWithoutConstructor();
        $controller = static fn (?string $uid, array $params = []): ApiController => new ApiController($requestWith($params), $userWith($uid), $service, $anhangService, $kalender, new TagKonfigurationService(new FakeAppConfig()));
        return [$controller, $service, $store, $groups];
    };

    // Abschluss: 401 ohne Anmeldung, 403 für Nicht-Mitglied, 200 für Ersteller, danach 403
    [$controller, $service, $store, $groups] = $stack();
    $a = $service->create('synthetic-a', '2026-12-03');
    if ($controller(null, ['abgeschlossen_am' => '2026-12-04'])->closeSprechstunde((int)$a['id'])->getStatus() !== Http::STATUS_UNAUTHORIZED) {
        throw new RuntimeException('Abschluss ohne Anmeldung muss 401 liefern.');
    }
    if ($controller('outsider', ['abgeschlossen_am' => '2026-12-04'])->closeSprechstunde((int)$a['id'])->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('Abschluss durch Nicht-Mitglied muss 403 liefern.');
    }
    $closed = $controller('synthetic-a', ['abgeschlossen_am' => '2026-12-04'])->closeSprechstunde((int)$a['id']);
    if ($closed->getStatus() !== Http::STATUS_OK || ($closed->getData()['sprechstunde']['status'] ?? null) !== 'abgeschlossen') {
        throw new RuntimeException('Abschluss muss 200 mit status=abgeschlossen liefern.');
    }
    if ($controller('synthetic-a', ['abgeschlossen_am' => '2026-12-05'])->closeSprechstunde((int)$a['id'])->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('Erneuter Abschluss muss 403 liefern.');
    }
    $a2 = $service->create('synthetic-a', '2026-12-08');
    if ($controller('synthetic-a', ['abgeschlossen_am' => 'kein-datum'])->closeSprechstunde((int)$a2['id'])->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY) {
        throw new RuntimeException('Ungültiges Abschlussdatum muss 422 liefern.');
    }

    // Korrektur: 422 ohne Text, 200 mit Text (auch nach Abschluss), 403 für Nicht-Mitglied
    [$controller, $service, $store, $groups] = $stack();
    $a = $service->create('synthetic-a', '2026-12-03');
    $entry = $service->addEntry('synthetic-a', (int)$a['id'], ['bereich' => 'post', 'kurzinhalt' => 'Synthetic original']);
    $service->closeSprechstunde('synthetic-a', (int)$a['id'], '2026-12-04');
    if ($controller('synthetic-a', [])->appendCorrection((int)$entry['id'])->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY) {
        throw new RuntimeException('Korrektur ohne Text muss 422 liefern.');
    }
    if ($controller('outsider', ['text' => 'forbidden'])->appendCorrection((int)$entry['id'])->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('Korrektur durch Nicht-Mitglied muss 403 liefern.');
    }
    $corrected = $controller('synthetic-a', ['text' => 'Synthetic correction'])->appendCorrection((int)$entry['id']);
    $data = $corrected->getData();
    if ($corrected->getStatus() !== Http::STATUS_OK
        || ($data['eintrag']['kurzinhalt'] ?? null) !== 'Synthetic original'
        || ($data['eintrag']['ergaenzungen'][0]['text'] ?? null) !== 'Synthetic correction'
        || ($data['eintrag']['ergaenzungen'][0]['actor_uid'] ?? null) !== 'synthetic-a') {
        throw new RuntimeException('Korrektur muss 200 liefern, Originaltext bewahren und die Ergänzung mit Akteur anhängen.');
    }

    // Fall-Verknüpfung: 200 mit Dedup, 422 bei ungültiger eintrag_id, 403 bei unbekannter Fallakte/Nicht-Mitglied, Liste lesend
    [$controller, $service, $store, $groups] = $stack();
    $a = $service->create('synthetic-a', '2026-12-03');
    $b = $service->create('synthetic-b', '2026-12-04');
    $entryA = $service->addEntry('synthetic-a', (int)$a['id'], ['bereich' => 'post', 'kurzinhalt' => 'Synthetic original']);
    $entryB = $service->addEntry('synthetic-b', (int)$b['id'], ['bereich' => 'post', 'kurzinhalt' => 'Synthetic follow-up']);
    $case = $service->createFall('synthetic-a', (int)$a['id'], ['eintrag_id' => (int)$entryA['id'], 'thema' => 'Synthetic case']);
    $fallId = (int)$case['id'];
    if ($controller(null)->listFallEntries($fallId)->getStatus() !== Http::STATUS_UNAUTHORIZED) {
        throw new RuntimeException('Fall-Liste ohne Anmeldung muss 401 liefern.');
    }
    $assigned = $controller('synthetic-a', ['eintrag_id' => (int)$entryB['id']])->assignEntryToFall($fallId);
    if ($assigned->getStatus() !== Http::STATUS_OK
        || ($assigned->getData()['fall']['eintrag_ids'] ?? null) !== [(int)$entryA['id'], (int)$entryB['id']]
        || count($assigned->getData()['fall']['eintrag_verlauf'] ?? []) !== 2) {
        throw new RuntimeException('Zuordnung muss 200 mit eintrag_ids und chronologischem Verlauf (2 Einträge) liefern.');
    }
    $controller('synthetic-a', ['eintrag_id' => (int)$entryB['id']])->assignEntryToFall($fallId);
    $list = $controller('synthetic-b')->listFallEntries($fallId);
    if ($list->getStatus() !== Http::STATUS_OK || count($list->getData()['eintraege'] ?? []) !== 2
        || count($list->getData()['verlauf'] ?? []) !== 2) {
        throw new RuntimeException('Doppelte Zuordnung darf keine Duplikate erzeugen (2 verknüpfte Einträge, 2 Verlaufseinträge).');
    }
    if ($controller('synthetic-b', ['eintrag_id' => (int)$entryB['id']])->assignEntryToFall($fallId)->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('An eine Sprechstunde gebundene Akte folgt deren Schreibrecht: Zuordnung durch Nicht-Bearbeiter muss 403 liefern.');
    }
    if ($controller('synthetic-a', ['eintrag_id' => 'abc'])->assignEntryToFall($fallId)->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY) {
        throw new RuntimeException('Nicht-numerische eintrag_id muss 422 liefern.');
    }
    if ($controller('synthetic-a', ['eintrag_id' => (int)$entryB['id']])->assignEntryToFall(99999)->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('Unbekannte Fallakte muss 403 liefern.');
    }
    if ($controller('outsider', ['eintrag_id' => (int)$entryB['id']])->assignEntryToFall($fallId)->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('Zuordnung durch Nicht-Mitglied muss 403 liefern.');
    }

    // Vorschlags-Endpunkt: konfigurierte Taglisten (Defaults) vereinigt mit verwendeten Eintrags- und Fall-Tags
    [$controllerV, $serviceV, $storeV] = $stack();
    $spV = $serviceV->create('synthetic-a', '2026-12-03');
    $serviceV->addEntry('synthetic-a', $spV['id'], ['bereich' => 'tel', 'kurzinhalt' => 'x', 'tags' => ['smoke']]);
    $serviceV->createFall('synthetic-a', $spV['id'], ['thema' => 'T', 'tags' => ['falltag']]);
    $vData = $controllerV('synthetic-a')->vorschlaege()->getData();
    if (!is_array($vData['tags']) || !in_array('DPA', $vData['tags'], true) || !in_array('smoke', $vData['tags'], true) || !in_array('falltag', $vData['tags'], true))
    {
        throw new RuntimeException('vorschlaege.tags muss gemeinsamen Pool (Defaults) + verwendete Eintrags- UND Fall-Tags liefern: ' . json_encode($vData));
    }

    // Anhang-Upload: Größenlimit wird vor dem Einlesen in den Speicher geprüft (deklarierte Größe zählt)
    [$controllerU, $serviceU, $storeU] = $stack();
    $spU = $serviceU->create('synthetic-a', '2026-12-03');
    $entryU = $serviceU->addEntry('synthetic-a', (int)$spU['id'], ['bereich' => 'post', 'kurzinhalt' => 'Upload-Test']);
    $tmpFile = tempnam(sys_get_temp_dir(), 'anhang-test-');
    file_put_contents($tmpFile, '%PDF-1.4 klein');
    $oversizedDeclared = $controllerU('synthetic-a', ['__upload' => ['file' => [
        'name' => 'gross.pdf', 'type' => 'application/pdf', 'tmp_name' => $tmpFile,
        'error' => UPLOAD_ERR_OK, 'size' => AnhangService::MAX_SIZE + 1,
    ]]])->addAnhang((int)$entryU['id']);
    unlink($tmpFile);
    if ($oversizedDeclared->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY) {
        throw new RuntimeException('Übergroße Datei muss bereits vor dem Einlesen mit 422 abgelehnt werden.');
    }
    if (count($storeU->listAnhaengeForEintrag((int)$entryU['id'])) !== 0) {
        throw new RuntimeException('Abgelehnter Upload darf keinen Anhang anlegen.');
    }
    $tmpFile2 = tempnam(sys_get_temp_dir(), 'anhang-test-');
    file_put_contents($tmpFile2, '%PDF-1.4 klein');
    $okUpload = $controllerU('synthetic-a', ['__upload' => ['file' => [
        'name' => 'brief.pdf', 'type' => 'text/html', 'tmp_name' => $tmpFile2,
        'error' => UPLOAD_ERR_OK, 'size' => filesize($tmpFile2),
    ]]])->addAnhang((int)$entryU['id']);
    unlink($tmpFile2);
    if ($okUpload->getStatus() !== Http::STATUS_CREATED) {
        throw new RuntimeException('Kleiner gültiger Upload muss 201 liefern.');
    }
    $stored = $storeU->listAnhaengeForEintrag((int)$entryU['id']);
    if (($stored[0]['mime_type'] ?? null) !== 'application/pdf') {
        throw new RuntimeException('Der gespeicherte MIME-Typ muss aus dem Inhalt erkannt werden (finfo), nicht vom Client stammen.');
    }

    echo "ApiControllerTest: OK\n";
}
