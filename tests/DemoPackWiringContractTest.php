<?php

declare(strict_types=1);

namespace {
    require_once __DIR__ . '/bootstrap.php';

    $root = dirname(__DIR__);
    $service = (string)file_get_contents($root . '/lib/Service/BrSprechstundenbuchDemoPackService.php');
    $controller = (string)file_get_contents($root . '/lib/Controller/DemoAdminController.php');
    $seed = (string)file_get_contents($root . '/lib/Command/SeedDemoCommand.php');
    $cleanupCmd = (string)file_get_contents($root . '/lib/Command/CleanupDemoCommand.php');
    $listener = (string)file_get_contents($root . '/lib/Listener/DemoContentStateChangedListener.php');
    $routes = (string)file_get_contents($root . '/appinfo/routes.php');
    $info = (string)file_get_contents($root . '/appinfo/info.xml');
    $application = (string)file_get_contents($root . '/lib/AppInfo/Application.php');
    $settings = (string)file_get_contents($root . '/lib/Settings/MembershipAdmin.php');
    $template = (string)file_get_contents($root . '/templates/partials/frontend/settings-membership.php');
    $panel = (string)file_get_contents($root . '/templates/partials/frontend/settings-demo.php');
    $js = (string)file_get_contents($root . '/js/admin-demo.js');
    foreach (['service' => $service, 'controller' => $controller, 'seed' => $seed, 'cleanupCmd' => $cleanupCmd, 'listener' => $listener, 'panel' => $panel, 'js' => $js] as $name => $src) {
        if ($src === '') throw new RuntimeException("Demo-Pack-Datei fehlt oder ist leer: {$name}");
    }

    // Pack-Vertrag V1.
    foreach (['DemoContentPackInterface', 'function packId(', 'function install(', 'function cleanup(', 'function isActive(', 'function setActive(', "'brsprechstundenbuch-demo'", 'demo_content_active', 'DemoAccountProvisioningService', 'flz-demo-sprechstunde-'] as $contract) {
        if (!str_contains($service, $contract)) throw new RuntimeException("Demo-Pack-Vertrag fehlt im Service: {$contract}");
    }
    // Deny by default: kein SQL aus Requestdaten, nur synthetische Daten.
    if (preg_match('/\$_(GET|POST|REQUEST)/', $service . $controller)) throw new RuntimeException('Request-Superglobals sind verboten.');
    if (str_contains($controller, 'NoCSRFRequired')) throw new RuntimeException('Demo-Routen dürfen CSRF nicht deaktivieren.');
    foreach (['isAdmin(', 'Http::STATUS_FORBIDDEN', 'Http::STATUS_BAD_REQUEST', '$confirmed !== true'] as $contract) {
        if (!str_contains($controller, $contract)) throw new RuntimeException("Admin-/CSRF-Schutz fehlt im Controller: {$contract}");
    }
    // occ-Commands delegieren an das Pack.
    foreach (['brsprechstundenbuch:demo:seed', '->install()'] as $contract) {
        if (!str_contains($seed, $contract)) throw new RuntimeException("Seed-Command-Vertrag fehlt: {$contract}");
    }
    foreach (['brsprechstundenbuch:demo:cleanup', '->cleanup()'] as $contract) {
        if (!str_contains($cleanupCmd, $contract)) throw new RuntimeException("Cleanup-Command-Vertrag fehlt: {$contract}");
    }
    // Routen additiv, Info-Registrierung, Listener-Registrierung.
    foreach (['demo_admin#install', 'demo_admin#cleanup', '/api/admin/demo-pack/install', '/api/admin/demo-pack/cleanup'] as $contract) {
        if (!str_contains($routes, $contract)) throw new RuntimeException("Demo-Route fehlt: {$contract}");
    }
    foreach (['<command>OCA\\BrSprechstundenbuch\\Command\\SeedDemoCommand</command>', '<command>OCA\\BrSprechstundenbuch\\Command\\CleanupDemoCommand</command>'] as $contract) {
        if (!str_contains($info, $contract)) throw new RuntimeException("occ-Command-Registrierung fehlt in info.xml: {$contract}");
    }
    foreach (['DemoContentStateChangedEvent::class', 'DemoContentStateChangedListener::class'] as $contract) {
        if (!str_contains($application, $contract)) throw new RuntimeException("Event-Listener-Registrierung fehlt in Application.php: {$contract}");
    }
    foreach (['DemoContentStateChangedEvent', 'setActive('] as $contract) {
        if (!str_contains($listener, $contract)) throw new RuntimeException("Listener-Vertrag fehlt: {$contract}");
    }
    // Admin-Oberfläche: Demo-Sektion mit Statusanzeige, Buttons, aria-live, Tastatur.
    foreach (['demoActive', 'demo_install_url', 'demo_cleanup_url', 'settings-demo.php'] as $contract) {
        if (!str_contains($settings . $template, $contract)) throw new RuntimeException("Admin-Oberfläche (Settings/Template) fehlt: {$contract}");
    }
    foreach (['brsprech-demo-status', 'brsprech-demo-install', 'brsprech-demo-cleanup', 'aria-live', 'role="status"', 'type="checkbox"', 'type="button"'] as $contract) {
        if (!str_contains($panel, $contract)) throw new RuntimeException("Demo-Panel fehlt: {$contract}");
    }
    if (!str_contains($template, "script('brsprechstundenbuch', 'admin-demo')")) throw new RuntimeException('admin-demo.js wird nicht geladen.');
    foreach (['brsprech-demo-install', 'brsprech-demo-cleanup', '/api/admin/demo-pack/install', '/api/admin/demo-pack/cleanup', 'confirmed', 'requesttoken'] as $contract) {
        if (!str_contains($js, $contract)) throw new RuntimeException("Admin-JS-Vertrag fehlt: {$contract}");
    }
    if (preg_match('/\b(prompt|alert)\s*\(|\bconfirm\s*\(/', $js)) throw new RuntimeException('Browser-Prompts sind im Admin-JS verboten.');

    echo "DemoPackWiringContractTest: OK\n";
}
