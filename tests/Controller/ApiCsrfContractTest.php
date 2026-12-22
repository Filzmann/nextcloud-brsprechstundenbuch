<?php

declare(strict_types=1);

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    $root = dirname(__DIR__, 2);
    $api = (string)file_get_contents($root . '/lib/Controller/ApiController.php');
    $page = (string)file_get_contents($root . '/lib/Controller/PageController.php');
    $routes = require $root . '/appinfo/routes.php';

    $attributesFor = static function (string $source, string $method): string {
        $pattern = '/(?<attributes>(?:#\\[[^\\]]*\\]\\s*)*)public function ' . preg_quote($method, '/') . '\\(/s';
        if (preg_match($pattern, $source, $matches) !== 1) {
            throw new RuntimeException("Controller-Methode {$method} fehlt.");
        }
        return $matches['attributes'];
    };

    $routeMap = [];
    foreach ($routes['routes'] ?? [] as $route) {
        if (isset($route['name'])) $routeMap[$route['name']] = $route;
    }

    if (($routeMap['page#index']['verb'] ?? null) !== 'GET' || !str_contains($attributesFor($page, 'index'), 'NoCSRFRequired')) {
        throw new RuntimeException('Der lesende App-Einstieg muss GET + NoCSRFRequired bleiben.');
    }
    if (($routeMap['api#list']['verb'] ?? null) !== 'GET' || !str_contains($attributesFor($api, 'list'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#list muss lesend (GET, NoCSRFRequired) sein.');
    }
    if (($routeMap['api#create']['verb'] ?? null) !== 'POST') {
        throw new RuntimeException('api#create muss POST sein.');
    }
    if (str_contains($attributesFor($api, 'create'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#create darf den CSRF-Schutz nicht umgehen.');
    }
    if (!str_contains($api, 'SprechstundenAccessDeniedException') || !str_contains($api, 'STATUS_FORBIDDEN')) {
        throw new RuntimeException('api#create muss verweigerte Zugriffe serverseitig mit 403 beantworten.');
    }
    if (($routeMap['api#list_entries']['verb'] ?? null) !== 'GET' || ($routeMap['api#list_entries']['requirements']['id'] ?? null) !== '\\d+') {
        throw new RuntimeException('api#list_entries muss GET mit id \\d+ sein.');
    }
    if (!str_contains($attributesFor($api, 'listEntries'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#list_entries muss lesend sein.');
    }
    if (($routeMap['api#create_entry']['verb'] ?? null) !== 'POST' || str_contains($attributesFor($api, 'createEntry'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#create_entry muss schreibend (POST, CSRF aktiv) sein.');
    }
    if (($routeMap['api#create_dpa_veraengerung']['verb'] ?? null) !== 'POST' || str_contains($attributesFor($api, 'createDpaVerlaengerung'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#create_dpa_veraengerung muss schreibend (POST, CSRF aktiv) sein.');
    }
    if (($routeMap['api#user_search']['verb'] ?? null) !== 'GET' || !str_contains($attributesFor($api, 'userSearch'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#user_search muss lesend (GET, NoCSRFRequired) sein.');
    }

    if (($routeMap['api#list_faelle']['verb'] ?? null) !== 'GET' || !str_contains($attributesFor($api, 'listFaelle'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#list_faelle (Sprechstunde) muss lesend sein.');
    }
    if (($routeMap['api#create_fall']['verb'] ?? null) !== 'POST' || str_contains($attributesFor($api, 'createFall'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#create_fall muss schreibend (POST, CSRF aktiv) sein.');
    }
    if (($routeMap['api#list_all_faelle']['verb'] ?? null) !== 'GET' || ($routeMap['api#list_all_faelle']['url'] ?? null) !== '/api/faelle') {
        throw new RuntimeException('api#list_all_faelle muss GET /api/faelle sein.');
    }
    if (($routeMap['api#update_fall']['verb'] ?? null) !== 'PUT' || str_contains($attributesFor($api, 'updateFall'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#update_fall muss PUT mit CSRF sein.');
    }
    if (($routeMap['api#set_fall_status']['verb'] ?? null) !== 'POST' || str_contains($attributesFor($api, 'setFallStatus'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#set_fall_status muss POST mit CSRF sein.');
    }
    if (($routeMap['api#delete']['verb'] ?? null) !== 'DELETE' || ($routeMap['api#delete']['url'] ?? null) !== '/api/sprechstunden/{id}') {
        throw new RuntimeException('api#delete muss DELETE /api/sprechstunden/{id} sein.');
    }
    if (str_contains($attributesFor($api, 'delete'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#delete (Löschrecht) muss CSRF-geschützt bleiben.');
    }
    if (!str_contains($attributesFor($api, 'delete'), 'NoAdminRequired')) {
        throw new RuntimeException('api#delete muss für BR-Mitglieder (NoAdminRequired) erreichbar sein.');
    }

    // Bearbeiter-Verwaltung: nur der Ersteller lädt ein/entfernt (schreibend, CSRF)
    if (($routeMap['api#add_bearbeiter']['verb'] ?? null) !== 'POST' || str_contains($attributesFor($api, 'addBearbeiter'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#add_bearbeiter muss schreibend (POST, CSRF aktiv) sein.');
    }
    if (($routeMap['api#add_bearbeiter']['url'] ?? null) !== '/api/sprechstunden/{id}/bearbeiter' || ($routeMap['api#add_bearbeiter']['requirements']['id'] ?? null) !== '\\d+') {
        throw new RuntimeException('api#add_bearbeiter muss POST /api/sprechstunden/{id}/bearbeiter mit id \\d+ sein.');
    }
    if (($routeMap['api#remove_bearbeiter']['verb'] ?? null) !== 'DELETE' || str_contains($attributesFor($api, 'removeBearbeiter'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#remove_bearbeiter muss DELETE mit CSRF sein.');
    }
    if (($routeMap['api#remove_bearbeiter']['url'] ?? null) !== '/api/sprechstunden/{id}/bearbeiter/{uid}') {
        throw new RuntimeException('api#remove_bearbeiter muss DELETE /api/sprechstunden/{id}/bearbeiter/{uid} sein.');
    }

    // Anhänge: Upload/Löschen schreibend mit CSRF, Download lesend
    if (($routeMap['api#add_anhang']['verb'] ?? null) !== 'POST' || str_contains($attributesFor($api, 'addAnhang'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#add_anhang muss POST mit CSRF sein (Upload).');
    }
    if (($routeMap['api#add_anhang']['url'] ?? null) !== '/api/eintraege/{id}/anhaenge') {
        throw new RuntimeException('api#add_anhang muss POST /api/eintraege/{id}/anhaenge sein.');
    }
    if (($routeMap['api#get_anhang']['verb'] ?? null) !== 'GET' || !str_contains($attributesFor($api, 'getAnhang'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#get_anhang muss lesend (GET, NoCSRFRequired) sein.');
    }
    if (($routeMap['api#remove_anhang']['verb'] ?? null) !== 'DELETE' || str_contains($attributesFor($api, 'removeAnhang'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#remove_anhang muss DELETE mit CSRF sein.');
    }

    // Kalendertermin: schreibend mit CSRF
    if (($routeMap['api#create_kalendertermin']['verb'] ?? null) !== 'POST' || str_contains($attributesFor($api, 'createKalendertermin'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#create_kalendertermin muss POST mit CSRF sein.');
    }
    if (($routeMap['api#create_kalendertermin']['url'] ?? null) !== '/api/eintraege/{id}/kalendertermin') {
        throw new RuntimeException('api#create_kalendertermin muss POST /api/eintraege/{id}/kalendertermin sein.');
    }
    if (!str_contains($api, 'KalenderEventException') || !str_contains($api, 'STATUS_BAD_GATEWAY')) {
        throw new RuntimeException('Kalender-Fehler müssen als 502 mit Fehlermeldung beantwortet werden.');
    }

    // Eintrag aktualisieren (Stift-Icon): schreibend mit CSRF, PUT /api/eintraege/{id}
    $digitReq = chr(92) . 'd+';
    if (($routeMap['api#update_entry']['verb'] ?? null) !== 'PUT' || str_contains($attributesFor($api, 'updateEntry'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#update_entry muss schreibend (PUT, CSRF aktiv) sein.');
    }
    if (($routeMap['api#update_entry']['url'] ?? null) !== '/api/eintraege/{id}' || ($routeMap['api#update_entry']['requirements']['id'] ?? null) !== $digitReq) {
        throw new RuntimeException('api#update_entry muss PUT /api/eintraege/{id} mit id ' . $digitReq . ' sein.');
    }

    // Vorschlags-Werte für Badge-Felder: lesend (GET, NoCSRFRequired)
    if (($routeMap['api#vorschlaege']['verb'] ?? null) !== 'GET' || ($routeMap['api#vorschlaege']['url'] ?? null) !== '/api/vorschlaege') {
        throw new RuntimeException('api#vorschlaege muss GET /api/vorschlaege sein.');
    }
    if (!str_contains($attributesFor($api, 'vorschlaege'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#vorschlaege muss lesend (NoCSRFRequired) sein.');
    }

    // Volltextsuche über alle Sprechstunden: lesend (GET, NoCSRFRequired), serverseitig auf BR-Mitglieder beschränkt
    if (($routeMap['api#suche']['verb'] ?? null) !== 'GET' || ($routeMap['api#suche']['url'] ?? null) !== '/api/suche') {
        throw new RuntimeException('api#suche muss GET /api/suche sein.');
    }
    if (!str_contains($attributesFor($api, 'suche'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#suche muss lesend (NoCSRFRequired) sein.');
    }
    if (!str_contains($attributesFor($api, 'suche'), 'NoAdminRequired') || !str_contains($api, "getParam('q')")) {
        throw new RuntimeException('api#suche muss für BR-Mitglieder erreichbar sein und q serverseitig lesen.');
    }

    // PDF-Export der Ereignisse einer Sprechstunde: lesender Download (GET, NoCSRFRequired)
    if (($routeMap['api#export_pdf']['verb'] ?? null) !== 'GET' || ($routeMap['api#export_pdf']['url'] ?? null) !== '/api/sprechstunden/{id}/export/pdf' || ($routeMap['api#export_pdf']['requirements']['id'] ?? null) !== $digitReq) {
        throw new RuntimeException('api#export_pdf muss GET /api/sprechstunden/{id}/export/pdf mit id ' . $digitReq . ' sein.');
    }
    if (!str_contains($attributesFor($api, 'exportPdf'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#export_pdf muss lesend (NoCSRFRequired) sein.');
    }
    if (!str_contains($attributesFor($api, 'exportPdf'), 'NoAdminRequired') || !str_contains($api, 'DataDownloadResponse')) {
        throw new RuntimeException('api#export_pdf muss für BR-Mitglieder erreichbar sein und ein DataDownloadResponse liefern.');
    }

    // Abschluss einer Sprechstunde: schreibend mit CSRF, für BR-Mitglieder erreichbar
    if (($routeMap['api#close_sprechstunde']['verb'] ?? null) !== 'POST' || str_contains($attributesFor($api, 'closeSprechstunde'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#close_sprechstunde muss POST mit CSRF sein.');
    }
    if (($routeMap['api#close_sprechstunde']['url'] ?? null) !== '/api/sprechstunden/{id}/abschluss' || ($routeMap['api#close_sprechstunde']['requirements']['id'] ?? null) !== $digitReq) {
        throw new RuntimeException('api#close_sprechstunde muss POST /api/sprechstunden/{id}/abschluss mit id ' . $digitReq . ' sein.');
    }
    if (!str_contains($attributesFor($api, 'closeSprechstunde'), 'NoAdminRequired')) {
        throw new RuntimeException('api#close_sprechstunde muss für BR-Mitglieder (NoAdminRequired) erreichbar sein.');
    }

    // Additive Korrektur an einem Eintrag: schreibend mit CSRF
    if (($routeMap['api#append_correction']['verb'] ?? null) !== 'POST' || str_contains($attributesFor($api, 'appendCorrection'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#append_correction muss POST mit CSRF sein.');
    }
    if (($routeMap['api#append_correction']['url'] ?? null) !== '/api/eintraege/{id}/korrektur' || ($routeMap['api#append_correction']['requirements']['id'] ?? null) !== $digitReq) {
        throw new RuntimeException('api#append_correction muss POST /api/eintraege/{id}/korrektur mit id ' . $digitReq . ' sein.');
    }

    // Eintrag einer Fallakte zuordnen (schreibend, CSRF) bzw. Liste lesen (GET, NoCSRFRequired)
    if (($routeMap['api#assign_entry_to_fall']['verb'] ?? null) !== 'POST' || str_contains($attributesFor($api, 'assignEntryToFall'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#assign_entry_to_fall muss POST mit CSRF sein.');
    }
    if (($routeMap['api#assign_entry_to_fall']['url'] ?? null) !== '/api/faelle/{id}/eintraege' || ($routeMap['api#assign_entry_to_fall']['requirements']['id'] ?? null) !== $digitReq) {
        throw new RuntimeException('api#assign_entry_to_fall muss POST /api/faelle/{id}/eintraege mit id ' . $digitReq . ' sein.');
    }
    if (($routeMap['api#list_fall_entries']['verb'] ?? null) !== 'GET' || !str_contains($attributesFor($api, 'listFallEntries'), 'NoCSRFRequired')) {
        throw new RuntimeException('api#list_fall_entries muss lesend (GET, NoCSRFRequired) sein.');
    }
    if (($routeMap['api#list_fall_entries']['url'] ?? null) !== '/api/faelle/{id}/eintraege' || ($routeMap['api#list_fall_entries']['requirements']['id'] ?? null) !== $digitReq) {
        throw new RuntimeException('api#list_fall_entries muss GET /api/faelle/{id}/eintraege mit id ' . $digitReq . ' sein.');
    }

    $admin = (string)file_get_contents($root . '/lib/Controller/AdminController.php');
    if (($routeMap['admin#list_bereiche']['verb'] ?? null) !== 'GET' || !str_contains($attributesFor($admin, 'listBereiche'), 'NoCSRFRequired')) {
        throw new RuntimeException('admin#list_bereiche muss lesend (GET, NoCSRFRequired) sein.');
    }
    if (($routeMap['admin#set_bereiche']['verb'] ?? null) !== 'POST' || str_contains($attributesFor($admin, 'setBereiche'), 'NoCSRFRequired')) {
        throw new RuntimeException('admin#set_bereiche muss schreibend (POST, CSRF aktiv) sein.');
    }
    if (str_contains($attributesFor($admin, 'setBereiche'), 'NoAdminRequired')) {
        throw new RuntimeException('admin#set_bereiche darf nicht für Nicht-Admins freigegeben sein.');
    }
    if (!str_contains($admin, 'isAdmin') || !str_contains($admin, 'STATUS_FORBIDDEN')) {
        throw new RuntimeException('AdminController muss Admin-Rechte explizit serverseitig prüfen (403).');
    }

    echo "ApiCsrfContractTest: OK\n";
}
