<?php

declare(strict_types=1);

// Gemeinsamer OCP-Capabilities-Stub für Unit-Tests (guarded).

namespace OCP\Capabilities {
    if (!interface_exists(ICapability::class)) {
        interface ICapability {
            /** @return array<string, mixed> */
            public function getCapabilities(): array;
        }
    }
}
