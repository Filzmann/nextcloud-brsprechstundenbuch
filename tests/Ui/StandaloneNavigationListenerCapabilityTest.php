<?php

declare(strict_types=1);

/**
 * TDD tests for SuiteMenuCapability consumer rule in StandaloneNavigationListener
 *
 * Contract (verbindliche Fallback-Regel, Simon 2026-12-01, parent
 * docs/change-report-2026-12-01.md + orgsuite/docs/architecture.md):
 * Consumer apps show their own navigation entry when:
 * (a) orgsuite is NOT enabled for user (existing behavior)
 * (c) orgsuite IS enabled for user AND SuiteMenuCapability reports menu_enabled === false
 * (f) orgsuite IS enabled AND menu_apps['br'] exists but does NOT contain the own app id
 *
 * Consumer apps do NOT show their own navigation entry when:
 * (b) orgsuite IS enabled AND menu_enabled === true AND own id is in menu_apps['br']
 * (d) orgsuite IS enabled AND the capability is missing/throws (defensive default)
 * (g) orgsuite IS enabled AND menu_apps is absent (old orgsuite, backward compatible)
 *
 * The capability is read exclusively through the PUBLIC contract class
 * OCA\OrgSuite\Capability\SuiteMenuCapability (OCP\Capabilities\ICapability);
 * the private \OC\CapabilitiesManager must not be used (Store requirement).
 *
 * Behavior cases a-g are covered in StandaloneNavigationListenerTest.php;
 * this file verifies the wiring structure and syntax.
 */

echo "SuiteMenuCapability consumer tests for brsprechstundenbuch\n";

$listenerContent = file_get_contents(__DIR__ . '/../../lib/Listener/StandaloneNavigationListener.php');
$gatewayContent = file_get_contents(__DIR__ . '/../../lib/Service/SuiteMenuGateway.php');

// The listener must consume the gateway and must not touch private Nextcloud APIs
$listenerRequired = [
    'SuiteMenuGateway' => 'Listener konsumiert den SuiteMenuGateway',
    'menu_enabled' => 'Prueft menu_enabled',
    'menu_apps_br' => 'Prueft menu_apps-Fallback der BR-Suite',
    'registerStandaloneEntry' => 'Registrierungslogik ist gekapselt',
];
$missing = [];
foreach ($listenerRequired as $element => $description) {
    if (strpos($listenerContent, $element) === false) {
        $missing[] = $description;
    }
}
if (strpos($listenerContent, 'CapabilitiesManager') !== false) {
    $missing[] = 'Listener darf die private CapabilitiesManager-API nicht verwenden';
}
if ($missing !== []) {
    throw new \RuntimeException('Listener-Implementierung fehlt: ' . implode(', ', $missing));
}

// The gateway must read the public capability contract class defensively
$gatewayRequired = [
    'OCA\\OrgSuite\\Capability\\SuiteMenuCapability' => 'Konsumiert die oeffentliche Capability-Klasse',
    'class_exists' => 'Optionaler Consumer per class_exists (fehlender Provider gueltig)',
    'ICapability' => 'Prueft das oeffentliche Marker-Interface',
    'getCapabilities' => 'Liest die Capability-Werte',
    'menu_apps' => 'Wertet menu_apps aus',
    'try' => 'Defensiver try-Block',
    'catch' => 'Defensiver catch-Block',
    'Throwable' => 'Fängt Throwable',
    'normalizeCapabilities' => 'Reine Normalisierung als testbarer Kern',
];
$missing = [];
foreach ($gatewayRequired as $element => $description) {
    if (strpos($gatewayContent, $element) === false) {
        $missing[] = $description;
    }
}
if (strpos($gatewayContent, 'CapabilitiesManager') !== false) {
    $missing[] = 'Gateway darf die private CapabilitiesManager-API nicht verwenden';
}
if ($missing !== []) {
    throw new \RuntimeException('Gateway-Implementierung fehlt: ' . implode(', ', $missing));
}

// Verify the app-specific constants and values
$appSpecificChecks = [
    'brsprechstundenbuch' => 'App ID is correct',
    'BR-Sprechstundenbuch' => 'App name is correct',
    '89' => 'Order constant is preserved',
];
foreach ($appSpecificChecks as $element => $description) {
    if (strpos($listenerContent, (string)$element) === false) {
        throw new \RuntimeException('App-specific check failed: ' . $description);
    }
}

// Verify syntax
foreach (['../../lib/Listener/StandaloneNavigationListener.php', '../../lib/Service/SuiteMenuGateway.php'] as $file) {
    $phpCheck = shell_exec('php -l ' . escapeshellarg(__DIR__ . '/' . $file) . ' 2>&1');
    if (strpos($phpCheck, 'No syntax errors detected') === false) {
        throw new \RuntimeException('Syntax errors in ' . $file . ': ' . $phpCheck);
    }
}

echo "* Listener structure (public contract, no private API): PASS\n";
echo "* Gateway structure (SuiteMenuCapability, defensive): PASS\n";
echo "* App-specific checks: PASS\n";
echo "* Syntax validation: PASS\n";
echo "* Consumer contract compliance: PASS\n";
echo "\nSuiteMenuCapability consumer rule tests for brsprechstundenbuch completed successfully.\n";
