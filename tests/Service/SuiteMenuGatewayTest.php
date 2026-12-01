<?php

declare(strict_types=1);

namespace {
    use OCA\BrSprechstundenbuch\Service\SuiteMenuGateway;

    require_once __DIR__ . '/../bootstrap.php';

    // Reine Normalisierung des oeffentlichen SuiteMenuCapability-Vertrags
    // (['orgsuite' => ['menu_enabled' => bool, 'menu_apps' => ['br' => list<string>, ...]]]).

    $full = SuiteMenuGateway::normalizeCapabilities([
        'orgsuite' => [
            'menu_enabled' => false,
            'menu_apps' => ['flz' => ['flzrooms'], 'br' => ['brtop', 'brsprechstundenbuch']],
        ],
    ]);
    if ($full !== ['menu_enabled' => false, 'menu_apps_br' => ['brtop', 'brsprechstundenbuch']]) {
        throw new RuntimeException('Vollstaendige Capability wird nicht korrekt normalisiert.');
    }

    $missingMenuApps = SuiteMenuGateway::normalizeCapabilities([
        'orgsuite' => ['menu_enabled' => true],
    ]);
    if ($missingMenuApps !== ['menu_enabled' => true, 'menu_apps_br' => null]) {
        throw new RuntimeException('Fehlendes menu_apps muss als null gemeldet werden (alte OrgSuite).');
    }

    $nonStringEntries = SuiteMenuGateway::normalizeCapabilities([
        'orgsuite' => [
            'menu_enabled' => true,
            'menu_apps' => ['br' => ['brtop', 42, null, 'brsprechstundenbuch']],
        ],
    ]);
    if ($nonStringEntries !== ['menu_enabled' => true, 'menu_apps_br' => ['brtop', 'brsprechstundenbuch']]) {
        throw new RuntimeException('menu_apps.br muss auf String-IDs gefiltert werden.');
    }

    // menu_apps.br vorhanden, aber kein Array: wie "menu_apps fehlt" behandeln
    $garbageMenuApps = SuiteMenuGateway::normalizeCapabilities([
        'orgsuite' => ['menu_enabled' => true, 'menu_apps' => ['br' => 'brtop']],
    ]);
    if ($garbageMenuApps !== ['menu_enabled' => true, 'menu_apps_br' => null]) {
        throw new RuntimeException('Nicht-Array menu_apps.br muss wie fehlendes menu_apps behandelt werden.');
    }

    $badCases = [
        'leeres Array' => [],
        'orgsuite fehlt' => ['files' => ['sharing' => []]],
        'menu_enabled kein bool' => ['orgsuite' => ['menu_enabled' => '0', 'menu_apps' => ['br' => []]]],
        'menu_enabled fehlt' => ['orgsuite' => ['menu_apps' => ['br' => []]]],
        'orgsuite kein Array' => ['orgsuite' => 'x'],
    ];
    foreach ($badCases as $label => $input) {
        if (SuiteMenuGateway::normalizeCapabilities($input) !== null) {
            throw new RuntimeException('Ungueltige Capability-Struktur darf nicht als gueltig normalisiert werden: ' . $label);
        }
    }

    echo "SuiteMenuGatewayTest: OK\n";
}
