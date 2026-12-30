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
        $tagKonfig = new TagKonfigurationService(new FakeAppConfig());
        $userManager = new \OCA\BrSprechstundenbuch\Tests\Support\FakeUserManager();
        $userManager->createUser('as-demo', 'synthetic')->displayName = 'As Demo';
        $dpaGateway = new class extends \OCA\BrSprechstundenbuch\Service\DpaExtensionGateway {
            public function __construct() {}
            public function requestExtension(string $employeeUid, string $note): ?array
            {
                return $employeeUid === 'as-demo'
                    ? ['case_id' => 7, 'revision' => 3, 'applies_month' => '2026-12', 'note' => $note]
                    : null;
            }
        };
        $service = new SprechstundenService($access, $store, new BereichsKonfigurationService(new FakeAppConfig(), $store), new AnhangLifecycleService($store, new InMemoryAnhangStorage()), $tagKonfig, $userManager, $dpaGateway);
        $anhangService = new AnhangService($access, $service, $store, new InMemoryAnhangStorage());
        // Wird von den getesteten Endpunkten nicht verwendet.
        $kalender = (new ReflectionClass(KalenderTerminService::class))->newInstanceWithoutConstructor();
        $pdf = new \OCA\BrSprechstundenbuch\Service\SprechstundenPdfService($access, $store, new BereichsKonfigurationService(new FakeAppConfig(), $store));
        $controller = static fn (?string $uid, array $params = []): ApiController => new ApiController($requestWith($params), $userWith($uid), $service, $anhangService, $kalender, $pdf, $userManager, $access);
        return [$controller, $service, $store, $groups, $userManager];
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

    // Termin-Titel: PUT /api/eintraege/{id} mit termin_titel wird gespeichert und in der Antwort mitgeführt
    [$controllerT, $serviceT, $storeT] = $stack();
    $spT = $serviceT->create('synthetic-a', '2026-12-03');
    $entryT = $serviceT->addEntry('synthetic-a', (int)$spT['id'], ['bereich' => 'tel', 'kurzinhalt' => 'Synthetic termin', 'termin_start' => '2026-12-04T10:00:00+00:00', 'termin_ende' => '2026-12-04T11:00:00+00:00']);
    $updT = $controllerT('synthetic-a', ['termin_titel' => 'Jour fixe'])->updateEntry((int)$entryT['id']);
    if ($updT->getStatus() !== Http::STATUS_OK || ($updT->getData()['eintrag']['termin_titel'] ?? null) !== 'Jour fixe') {
        throw new RuntimeException('PUT mit termin_titel muss 200 liefern und termin_titel in der Antwort enthalten.');
    }
    if ($storeT->getEntryById((int)$entryT['id'])['termin_titel'] !== 'Jour fixe') {
        throw new RuntimeException('termin_titel muss persistiert sein.');
    }
    if ($controllerT('synthetic-a', ['termin_titel' => str_repeat('x', 256)])->updateEntry((int)$entryT['id'])->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY) {
        throw new RuntimeException('Zu langer termin_titel muss 422 liefern.');
    }
    if ($controllerT('outsider', ['termin_titel' => 'gegnerisch'])->updateEntry((int)$entryT['id'])->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('termin_titel durch Nicht-Mitglied muss 403 liefern.');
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
    // Verknüpfung zur Sprechstunde: sprechstunden_id ergänzt die Verknüpfungsliste (alter Fall aus neuer Sprechstunde)
    $store->addEditor((int)$b['id'], 'synthetic-a', 'synthetic-b', new DateTimeImmutable('2026-12-04T10:00:00+00:00'));
    $spLinked = $controller('synthetic-a', ['sprechstunden_id' => (int)$b['id']])->assignEntryToFall($fallId);
    if ($spLinked->getStatus() !== Http::STATUS_OK
        || !in_array((int)$a['id'], $spLinked->getData()['fall']['sprechstunden_ids'] ?? [], true)
        || !in_array((int)$b['id'], $spLinked->getData()['fall']['sprechstunden_ids'] ?? [], true)) {
        throw new RuntimeException('sprechstunden_id muss die Verknüpfung zur Sprechstunde hinzufügen (Liste mit Ursprung + neu): ' . json_encode($spLinked->getData()['fall']['sprechstunden_ids'] ?? null));
    }
    if ($controller('synthetic-a', ['sprechstunden_id' => 'abc'])->assignEntryToFall($fallId)->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY) {
        throw new RuntimeException('Nicht-numerische sprechstunden_id muss 422 liefern.');
    }
    if ($controller('synthetic-a', [])->assignEntryToFall($fallId)->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY) {
        throw new RuntimeException('Weder eintrag_id noch sprechstunden_id muss 422 liefern.');
    }

    // Vorschlags-Endpunkt: konfigurierte Taglisten (Defaults) vereinigt mit verwendeten Eintrags- und Fall-Tags
    [$controllerV, $serviceV, $storeV] = $stack();
    $spV = $serviceV->create('synthetic-a', '2026-12-03');
    $serviceV->addEntry('synthetic-a', $spV['id'], ['bereich' => 'tel', 'kurzinhalt' => 'x', 'tags' => ['smoke'], 'aktion' => 'Beratung']);
    $serviceV->createFall('synthetic-a', $spV['id'], ['thema' => 'T', 'tags' => ['falltag']]);
    $vData = $controllerV('synthetic-a')->vorschlaege()->getData();
    if (!is_array($vData['tags']) || !in_array('DPA', $vData['tags'], true) || !in_array('smoke', $vData['tags'], true) || !in_array('falltag', $vData['tags'], true))
    {
        throw new RuntimeException('vorschlaege.tags muss gemeinsamen Pool (Defaults) + verwendete Eintrags- UND Fall-Tags liefern: ' . json_encode($vData));
    }
    if (!is_array($vData['aktionen'] ?? null) || !in_array('Beratung', $vData['aktionen'], true))
    {
        throw new RuntimeException('vorschlaege.aktionen muss die verwendeten Aktions-Werte liefern (für das Aktions-Kombifeld): ' . json_encode($vData));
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

    // Suche über alle Sprechstunden: 401 ohne Anmeldung, 422 ohne/zu kurzem q, 403 für Nicht-Mitglied, 200 mit gruppierten Treffern
    [$controllerS, $serviceS] = $stack();
    $spS = $serviceS->create('synthetic-a', '2026-12-03', ['anlass' => 'sonstiges']);
    $serviceS->addEntry('synthetic-a', (int)$spS['id'], ['bereich' => 'post', 'kurzinhalt' => 'Synthetic urlaubsantrag', 'tags' => ['urlaub'], 'wichtig' => true]);
    $serviceS->addEntry('synthetic-a', (int)$spS['id'], ['bereich' => 'tel', 'kurzinhalt' => 'Synthetic andere Anfrage']);
    if ($controllerS(null, ['q' => 'urlaub'])->suche()->getStatus() !== Http::STATUS_UNAUTHORIZED) {
        throw new RuntimeException('Suche ohne Anmeldung muss 401 liefern.');
    }
    if ($controllerS('synthetic-a', [])->suche()->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY) {
        throw new RuntimeException('Suche ohne q muss 422 liefern.');
    }
    if ($controllerS('synthetic-a', ['q' => 'x'])->suche()->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY) {
        throw new RuntimeException('Zu kurzer Suchbegriff muss 422 liefern.');
    }
    if ($controllerS('outsider', ['q' => 'urlaub'])->suche()->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('Suche durch Nicht-Mitglied muss 403 liefern.');
    }
    $suchData = $controllerS('synthetic-a', ['q' => 'URLAUB'])->suche();
    $treffer = $suchData->getData()['treffer'] ?? null;
    if ($suchData->getStatus() !== Http::STATUS_OK || !is_array($treffer) || count($treffer) !== 1
        || (int)$treffer[0]['sprechstunde']['id'] !== (int)$spS['id']
        || count($treffer[0]['eintraege']) !== 1
        || ($treffer[0]['eintraege'][0]['kurzinhalt'] ?? null) !== 'Synthetic urlaubsantrag') {
        throw new RuntimeException('Suche muss 200 mit einer Gruppe und dem treffenden Eintrag liefern (case-insensitive): ' . json_encode($suchData->getData()));
    }

    // PDF-Export pro Sprechstunde: 401 ohne Anmeldung, 403 für Nicht-Mitglied/unbekannte ID, 422 bei ungültigem Modus, 200 mit PDF-Download
    [$controllerP, $serviceP] = $stack();
    $spP = $serviceP->create('synthetic-a', '2026-12-03', ['anlass' => 'sonstiges']);
    $spP2 = $serviceP->create('synthetic-a', '2026-12-04', ['anlass' => 'sonstiges']);
    $serviceP->addEntry('synthetic-a', (int)$spP['id'], ['bereich' => 'post', 'kurzinhalt' => 'Synthetic export wichtig', 'wichtig' => true]);
    $serviceP->addEntry('synthetic-a', (int)$spP['id'], ['bereich' => 'tel', 'kurzinhalt' => 'Synthetic export normal']);
    $serviceP->addEntry('synthetic-a', (int)$spP2['id'], ['bereich' => 'email', 'kurzinhalt' => 'Synthetic andere sprechstunde']);
    if ($controllerP(null, ['modus' => 'alle'])->exportPdf((int)$spP['id'])->getStatus() !== Http::STATUS_UNAUTHORIZED) {
        throw new RuntimeException('PDF-Export ohne Anmeldung muss 401 liefern.');
    }
    if ($controllerP('outsider', ['modus' => 'alle'])->exportPdf((int)$spP['id'])->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('PDF-Export durch Nicht-Mitglied muss 403 liefern.');
    }
    if ($controllerP('synthetic-a', ['modus' => 'alle'])->exportPdf(99999)->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('Unbekannte Sprechstunde muss 403 liefern.');
    }
    if ($controllerP('synthetic-a', ['modus' => 'kaputt'])->exportPdf((int)$spP['id'])->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY) {
        throw new RuntimeException('Ungültiger Export-Modus muss 422 liefern.');
    }
    $pdfAlle = $controllerP('synthetic-a', ['modus' => 'alle'])->exportPdf((int)$spP['id']);
    if (!($pdfAlle instanceof \OCP\AppFramework\Http\DataDownloadResponse)
        || $pdfAlle->getContentType() !== 'application/pdf'
        || !str_starts_with($pdfAlle->render(), '%PDF-')
        || !str_contains($pdfAlle->render(), 'Synthetic export wichtig')
        || !str_contains($pdfAlle->render(), 'Synthetic export normal')
        || str_contains($pdfAlle->render(), 'Synthetic andere sprechstunde')
        || !str_ends_with($pdfAlle->getFileName(), '.pdf')) {
        throw new RuntimeException('PDF-Export „alle“ muss ein PDF mit genau den Einträgen dieser Sprechstunde liefern.');
    }
    $pdfWichtig = $controllerP('synthetic-a', ['modus' => 'wichtig'])->exportPdf((int)$spP['id']);
    if (!($pdfWichtig instanceof \OCP\AppFramework\Http\DataDownloadResponse)
        || !str_contains($pdfWichtig->render(), 'Synthetic export wichtig')
        || str_contains($pdfWichtig->render(), 'Synthetic export normal')) {
        throw new RuntimeException('PDF-Export „wichtig“ darf nur wichtige Einträge enthalten.');
    }

    // MoG-Endpunkte: Markierung setzen/entfernen (200), Liste lesen (200), 422 bei ungültigem mog, 401/403 bei fehlenden Rechten
    [$controllerM, $serviceM, $storeM] = $stack();
    $spM = $serviceM->create('synthetic-a', '2026-12-10');
    $entryM = $serviceM->addEntry('synthetic-a', (int)$spM['id'], ['bereich' => 'tel', 'kurzinhalt' => 'Synthetic MoG-Eintrag']);
    $fallM = $serviceM->createFall('synthetic-a', (int)$spM['id'], ['thema' => 'Synthetic MoG-Fall']);
    if ($controllerM(null, ['mog' => true])->setEntryMog((int)$entryM['id'])->getStatus() !== Http::STATUS_UNAUTHORIZED) {
        throw new RuntimeException('MoG ohne Anmeldung muss 401 liefern.');
    }
    if ($controllerM('outsider', ['mog' => true])->setEntryMog((int)$entryM['id'])->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('MoG durch Nicht-Mitglied muss 403 liefern.');
    }
    if ($controllerM('synthetic-a', ['mog' => 'ja'])->setEntryMog((int)$entryM['id'])->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY) {
        throw new RuntimeException('Ungültiger mog-Wert muss 422 liefern.');
    }
    $markiert = $controllerM('synthetic-a', ['mog' => true])->setEntryMog((int)$entryM['id']);
    if ($markiert->getStatus() !== Http::STATUS_OK || ($markiert->getData()['eintrag']['mog'] ?? null) !== true) {
        throw new RuntimeException('MoG-Markierung muss 200 mit mog=true liefern.');
    }
    $fallMarkiert = $controllerM('synthetic-a', ['mog' => true])->setFallMog((int)$fallM['id']);
    if ($fallMarkiert->getStatus() !== Http::STATUS_OK || ($fallMarkiert->getData()['fall']['mog'] ?? null) !== true) {
        throw new RuntimeException('MoG-Fall-Markierung muss 200 mit mog=true liefern.');
    }
    $liste = $controllerM('synthetic-a')->listMog();
    $listeData = $liste->getData();
    if ($liste->getStatus() !== Http::STATUS_OK
        || count($listeData['eintraege'] ?? []) !== 1
        || count($listeData['faelle'] ?? []) !== 1) {
        throw new RuntimeException('MoG-Liste muss genau den markierten Eintrag und Fall liefern.');
    }
    if ($controllerM('outsider')->listMog()->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('MoG-Liste durch Nicht-Mitglied muss 403 liefern.');
    }
    $entmarkiert = $controllerM('synthetic-a', ['mog' => false])->setEntryMog((int)$entryM['id']);
    if (($entmarkiert->getData()['eintrag']['mog'] ?? null) !== false || count($controllerM('synthetic-a')->listMog()->getData()['eintraege']) !== 0) {
        throw new RuntimeException('MoG-Entmarkierung muss mog=false liefern und die Liste leeren.');
    }

    // DPA-Verlängerung: 401 ohne Anmeldung, 403 für Nicht-Mitglied, 422 bei fehlendem Gateway,
    // 201 mit art=dpa_veraengerung bei gültiger AS; Nutzersuche nur für BR-Mitglieder.
    [$controllerD, $serviceD, $storeD] = $stack();
    $spD = $serviceD->create('synthetic-a', '2026-12-22');
    $spDId = (int)$spD['id'];
    if ($controllerD(null, ['as_uid' => 'as-demo', 'notiz' => 'Notiz'])->createDpaVerlaengerung($spDId)->getStatus() !== Http::STATUS_UNAUTHORIZED) {
        throw new RuntimeException('DPA-Verlängerung ohne Anmeldung muss 401 liefern.');
    }
    if ($controllerD('outsider', ['as_uid' => 'as-demo', 'notiz' => 'Notiz'])->createDpaVerlaengerung($spDId)->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('DPA-Verlängerung durch Nicht-Mitglied muss 403 liefern.');
    }
    $created = $controllerD('synthetic-a', ['as_uid' => 'as-demo', 'notiz' => 'Synthetische Notiz'])->createDpaVerlaengerung($spDId);
    if ($created->getStatus() !== Http::STATUS_CREATED || ($created->getData()['eintrag']['art'] ?? null) !== 'dpa_veraengerung') {
        throw new RuntimeException('Gültige DPA-Verlängerung muss 201 mit art=dpa_veraengerung liefern.');
    }
    if ($controllerD('synthetic-a', ['as_uid' => 'gibts-nicht', 'notiz' => 'Notiz'])->createDpaVerlaengerung($spDId)->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY) {
        throw new RuntimeException('Unbekannte AS muss 422 liefern.');
    }
    if ($controllerD('synthetic-a', ['as_uid' => 'as-demo', 'notiz' => '  '])->createDpaVerlaengerung($spDId)->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY) {
        throw new RuntimeException('Leere Notiz muss 422 liefern.');
    }
    // Nutzersuche: 401/403/200 mit uid+displayName.
    if ($controllerD(null, ['q' => 'as'])->userSearch()->getStatus() !== Http::STATUS_UNAUTHORIZED) {
        throw new RuntimeException('Nutzersuche ohne Anmeldung muss 401 liefern.');
    }
    if ($controllerD('outsider', ['q' => 'as'])->userSearch()->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('Nutzersuche durch Nicht-Mitglied muss 403 liefern.');
    }
    $search = $controllerD('synthetic-a', ['q' => 'demo'])->userSearch();
    $users = $search->getData()['users'] ?? [];
    if ($search->getStatus() !== Http::STATUS_OK || count($users) !== 1 || ($users[0]['uid'] ?? null) !== 'as-demo' || ($users[0]['displayName'] ?? null) !== 'As Demo') {
        throw new RuntimeException('Nutzersuche muss uid und Anzeigename des Treffers liefern.');
    }
    if (($controllerD('synthetic-a', ['q' => ''])->userSearch()->getData()['users'] ?? null) !== []) {
        throw new RuntimeException('Leere Suche muss eine leere Liste liefern.');
    }

    echo "ApiControllerTest: OK\n";
}
