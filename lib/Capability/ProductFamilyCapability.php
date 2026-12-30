<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Capability;

use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCA\BrSprechstundenbuch\ProductFamily\ProductFamily;
use OCA\BrSprechstundenbuch\PublicApi\V1\Contract;
use OCP\Capabilities\ICapability;

/**
 * Veröffentlicht die app-lokale Produktfamilie als Capability (ProductFamily-V1-Vertrag).
 * Payload: ['<appId>' => ['product_family' => ['version' => string, 'family' => string,
 * 'navigationLabel' => string, 'order' => int, 'route' => string, 'menu' => bool]]].
 * 'version' ist der additive Versionshandshake (Contract::VERSION); OrgSuite liest nur aus
 * und verwirft Einträge mit einer deklarierten, nicht unterstützten Version fail-closed.
 */
final class ProductFamilyCapability implements ICapability {
    public function getCapabilities(): array {
        return [
            Application::APP_ID => [
                'product_family' => [
                    'version' => Contract::VERSION,
                    'family' => ProductFamily::FAMILY,
                    'navigationLabel' => ProductFamily::NAVIGATION_LABEL,
                    'order' => ProductFamily::ORDER,
                    'route' => ProductFamily::ROUTE,
                    'menu' => ProductFamily::MENU,
                ],
            ],
        ];
    }
}
