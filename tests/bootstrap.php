<?php

declare(strict_types=1);

$appRoot = dirname(__DIR__);
$workspaceRoot = dirname($appRoot);

// Kategorie-A-Bundle (flz_shared) zuerst registrieren, damit die Vendor-PSR-4-Präfixe
// vor dem app-lokalen Autoloader aufgelöst werden.
if (is_file($appRoot . '/vendor/flz-shared/php/vendor/autoload.php')) {
    require_once $appRoot . '/vendor/flz-shared/php/vendor/autoload.php';
}

spl_autoload_register(static function (string $class) use ($appRoot, $workspaceRoot): void {
    $prefixes = [
        'OCA\\BrSprechstundenbuch\\Tests\\' => [$appRoot . '/tests/'],
        'OCA\\FlzDataProtection\\' => [$appRoot . '/tests/stubs/FlzDataProtection/'],
        // App-lokaler Stub (wie FlzDataProtection): Tests duerfen nicht vom
        // Stand des Sibling-Checkouts abhaengen (CI checkt den Vertrags-Repo
        // separat aus und kann gegenueber lokalen Vertragserweiterungen
        // zurueckliegen).
        'OCA\\FlzPermissionMatrix\\' => [$appRoot . '/tests/stubs/FlzPermissionMatrix/'],
        'OCA\\BrSprechstundenbuch\\' => [$appRoot . '/lib/'],
        'OCA\\LocalBase\\Tests\\' => [$workspaceRoot . '/test-harness/'],
    ];
    foreach ($prefixes as $prefix => $directories) {
        if (!str_starts_with($class, $prefix)) continue;
        $relative = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        foreach ($directories as $directory) {
            if (is_file($directory . $relative)) {
                require_once $directory . $relative;
                return;
            }
        }
        return;
    }
});

require_once $appRoot . '/tests/Support/template_source.php';
require_once $appRoot . '/tests/stubs/OCP/AppFramework.php';
require_once $appRoot . '/tests/stubs/OCP/Capabilities/ICapability.php';
require_once $appRoot . '/tests/stubs/OC/CapabilitiesManager.php';

// Nextcloud-Template-Helfer, die serverseitig global verfügbar sind; in Tests als No-Op.
if (!function_exists('script')) {
    function script(string $app, string $file): void {}
}
if (!function_exists('style')) {
    function style(string $app, string $file): void {}
}
