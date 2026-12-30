<?php

declare(strict_types=1);

namespace OCP\Capabilities {
    if (!interface_exists(ICapability::class)) {
        interface ICapability {
            /** @return array<string, mixed> */
            public function getCapabilities(): array;
        }
    }
}

namespace OCP\AppFramework {
    if (!class_exists(App::class)) {
        class App {
            public function __construct(protected string $appId, array $urlParams = []) {}
        }
    }
}

namespace OCP\AppFramework\Bootstrap {
    if (!interface_exists(IBootstrap::class)) {
        interface IBootstrap {}
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Capability\ProductFamilyCapability;
    use OCA\BrSprechstundenbuch\ProductFamily\ProductFamily;
    use OCA\BrSprechstundenbuch\PublicApi\V1\Contract;

    $fail = static function (string $message): void {
        throw new RuntimeException('PublicApi-V1-Vertrag verletzt (brsprechstundenbuch): ' . $message);
    };
    $assertTrue = static function (bool $condition, string $message) use ($fail): void {
        if (!$condition) $fail($message);
    };
    $assertSame = static function (mixed $expected, mixed $actual, string $message) use ($fail): void {
        if ($expected !== $actual) $fail($message . ' Erwartet: ' . var_export($expected, true) . '; erhalten: ' . var_export($actual, true));
    };

    // --- Versionshandshake: Vertrags-Identität und Version ---
    $assertSame('brsprechstundenbuch', Contract::APP_ID, 'Contract::APP_ID muss die App-ID sein.');
    $assertSame('1.0', Contract::VERSION, 'Contract::VERSION muss 1.0 sein.');
    $assertTrue(Contract::supports('1.0'), 'Contract::supports muss 1.0 unterstützen.');
    $assertTrue(!Contract::supports('2.0'), 'Contract::supports darf 2.0 nicht unterstützen.');
    $assertTrue(!Contract::supports('0.9'), 'Contract::supports darf 0.9 nicht unterstützen.');
    $assertTrue(!Contract::supports(''), 'Contract::supports darf leere Version nicht unterstützen.');

    // --- ProductFamilyCapability: additive Version im V1-Payload ---
    $payload = (new ProductFamilyCapability())->getCapabilities();
    $assertSame(['brsprechstundenbuch'], array_keys($payload), 'Capability-Payload muss genau den Top-Level-Key <appId> haben.');
    $assertSame(['product_family'], array_keys($payload['brsprechstundenbuch']), 'Unter dem App-Key darf nur product_family liegen.');
    $pf = $payload['brsprechstundenbuch']['product_family'];
    $assertTrue(is_array($pf), 'product_family-Payload fehlt.');
    $assertSame(Contract::VERSION, $pf['version'] ?? null, 'product_family muss das additive Feld version = Contract::VERSION führen (Handshake).');
    // Bestehende V1-Felder bleiben unverändert (additive Kompatibilität).
    $assertSame(ProductFamily::FAMILY, $pf['family'] ?? null, 'family muss aus der ProductFamily-Deklaration stammen.');
    $assertSame(ProductFamily::NAVIGATION_LABEL, $pf['navigationLabel'] ?? null, 'navigationLabel muss aus der Deklaration stammen.');
    $assertSame(ProductFamily::ORDER, $pf['order'] ?? null, 'order muss aus der Deklaration stammen.');
    $assertSame(ProductFamily::ROUTE, $pf['route'] ?? null, 'route muss aus der Deklaration stammen.');
    $assertSame(ProductFamily::MENU, $pf['menu'] ?? null, 'menu muss aus der Deklaration stammen.');
    $sortedKeys = array_keys($pf);
    sort($sortedKeys);
    $assertSame(['family', 'menu', 'navigationLabel', 'order', 'route', 'version'], $sortedKeys, 'Die V1-Oberfläche von product_family ist exakt [family, menu, navigationLabel, order, route, version].');

    echo "brsprechstundenbuch PublicApi-V1-Vertrag (Contract-Handshake + ProductFamilyCapability-Version) geprüft\n";
}
