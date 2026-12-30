<?php

declare(strict_types=1);

namespace {
    use OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\SuiteNavigation\SuiteMenuReader;
    use OC\CapabilitiesManager;

    require_once __DIR__ . '/../bootstrap.php';

    // Normalisierung des oeffentlichen SuiteMenuCapability-Vertrags ueber den
    // Vendor-SuiteMenuReader (flz_shared 0.10.0, SuiteNavigation):
    // (['orgsuite' => ['menu_enabled' => bool, 'menu_apps' => ['br' => list<string>, ...]]]).

    $makeReader = static function (?array $capabilities, bool $throws = false): SuiteMenuReader {
        return new SuiteMenuReader(new class($capabilities, $throws) extends CapabilitiesManager {
            public function __construct(private ?array $capabilities, private bool $throws) {}
            public function registerCapability(callable $callable): void {}
            public function getCapabilities(bool $public = false, bool $initialState = false): array {
                if ($this->throws) {
                    throw new RuntimeException('capabilities broken');
                }
                return $this->capabilities ?? [];
            }
        });
    };

    $full = $makeReader([
        'orgsuite' => [
            'menu_enabled' => false,
            'menu_apps' => ['flz' => ['flzrooms'], 'br' => ['brtop', 'brsprechstundenbuch']],
        ],
    ])->read('br');
    if ($full !== ['menu_enabled' => false, 'menu_apps' => ['brtop', 'brsprechstundenbuch']]) {
        throw new RuntimeException('Vollstaendige Capability wird nicht korrekt normalisiert.');
    }

    $missingMenuApps = $makeReader([
        'orgsuite' => ['menu_enabled' => true],
    ])->read('br');
    if ($missingMenuApps !== ['menu_enabled' => true, 'menu_apps' => null]) {
        throw new RuntimeException('Fehlendes menu_apps muss als null gemeldet werden (alte OrgSuite).');
    }

    $nonStringEntries = $makeReader([
        'orgsuite' => [
            'menu_enabled' => true,
            'menu_apps' => ['br' => ['brtop', 42, null, 'brsprechstundenbuch']],
        ],
    ])->read('br');
    if ($nonStringEntries !== ['menu_enabled' => true, 'menu_apps' => ['brtop', 'brsprechstundenbuch']]) {
        throw new RuntimeException('menu_apps.br muss auf String-IDs gefiltert werden.');
    }

    // menu_apps.br vorhanden, aber kein Array: wie "menu_apps fehlt" behandeln
    $garbageMenuApps = $makeReader([
        'orgsuite' => ['menu_enabled' => true, 'menu_apps' => ['br' => 'brtop']],
    ])->read('br');
    if ($garbageMenuApps !== ['menu_enabled' => true, 'menu_apps' => null]) {
        throw new RuntimeException('Nicht-Array menu_apps.br muss wie fehlendes menu_apps behandelt werden.');
    }

    // andere Suite (flz) wird unabhaengig von br gelesen
    $otherSuite = $makeReader([
        'orgsuite' => [
            'menu_enabled' => true,
            'menu_apps' => ['flz' => ['flzurlaub'], 'br' => ['brtop']],
        ],
    ])->read('flz');
    if ($otherSuite !== ['menu_enabled' => true, 'menu_apps' => ['flzurlaub']]) {
        throw new RuntimeException('menu_apps der Suite flz muss unabhaengig von br gelesen werden.');
    }

    // Capability-Zugriff wirft: gueltiger Standalone-Zustand (null)
    if ($makeReader(null, throws: true)->read('br') !== null) {
        throw new RuntimeException('Fehlerhafte Capability-Quelle muss null liefern.');
    }

    $badCases = [
        'leeres Array' => [],
        'orgsuite fehlt' => ['files' => ['sharing' => []]],
        'menu_enabled kein bool' => ['orgsuite' => ['menu_enabled' => '0', 'menu_apps' => ['br' => []]]],
        'menu_enabled fehlt' => ['orgsuite' => ['menu_apps' => ['br' => []]]],
        'orgsuite kein Array' => ['orgsuite' => 'x'],
    ];
    foreach ($badCases as $label => $input) {
        if ($makeReader($input)->read('br') !== null) {
            throw new RuntimeException('Ungueltige Capability-Struktur darf nicht als gueltig normalisiert werden: ' . $label);
        }
    }

    echo "SuiteMenuReaderTest: OK\n";
}
