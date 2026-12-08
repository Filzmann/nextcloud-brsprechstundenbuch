<?php

declare(strict_types=1);

// Gemeinsamer OC\CapabilitiesManager-Stub für Unit-Tests (guarded).
// NC 35 bietet keine oeffentliche OCP-Reader-Schnittstelle; OC\CapabilitiesManager
// ist der DI-registrierte native Service (wird auch vom NC-Kern injiziert).

namespace OC {
    if (!class_exists(CapabilitiesManager::class)) {
        class CapabilitiesManager {
            public function registerCapability(callable $callable): void {}
            /** @return array<string, mixed> */
            public function getCapabilities(bool $public = false, bool $initialState = false): array { return []; }
        }
    }
}