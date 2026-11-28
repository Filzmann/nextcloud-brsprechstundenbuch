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
