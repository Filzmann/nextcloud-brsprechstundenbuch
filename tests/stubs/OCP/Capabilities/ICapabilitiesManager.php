<?php

declare(strict_types=1);

// Gemeinsamer OCP-CapabilitiesManager-Stub für Unit-Tests (guarded).
// Signatur entspricht dem öffentlichen OCP-Vertrag (registerCapability + getCapabilities).

namespace OCP\Capabilities {
    if (!interface_exists(ICapabilitiesManager::class)) {
        interface ICapabilitiesManager {
            public function registerCapability(callable $callable): void;
            /** @return array<string, mixed> */
            public function getCapabilities(): array;
        }
    }
}
