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
        'OCA\\BrSprechstundenbuch\\Tests\\' => $appRoot . '/tests/',
        'OCA\\FlzDataProtection\\' => $appRoot . '/tests/stubs/FlzDataProtection/',
        'OCA\\FlzPermissionMatrix\\' => $workspaceRoot . '/flz_permission_matrix/lib/',
        'OCA\\BrSprechstundenbuch\\' => $appRoot . '/lib/',
        'OCA\\LocalBase\\Tests\\' => $workspaceRoot . '/test-harness/',
    ];
    foreach ($prefixes as $prefix => $directory) {
        if (!str_starts_with($class, $prefix)) continue;
        $file = $directory . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) require_once $file;
        return;
    }
});

require_once $appRoot . '/tests/stubs/OCP/AppFramework.php';
require_once $appRoot . '/tests/stubs/OCP/Capabilities/ICapability.php';
require_once $appRoot . '/tests/stubs/OCP/Capabilities/ICapabilitiesManager.php';
