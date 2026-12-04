<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Capability;

use OCA\BrSprechstundenbuch\Service\TagKonfigurationService;
use OCP\Capabilities\ICapability;

/**
 * Veröffentlicht den gemeinsamen Tag-Pool als öffentliche Capability.
 * Vertrag: ['brsprechstundenbuch' => ['tag_pool' => list<string>]] —
 * Einträge und Einzelfälle nutzen denselben Pool als Badge-Vorschläge;
 * künftige Verbraucher (z. B. Protokolle/Berichte) lesen ihn über die
 * Capabilities-API, ohne auf App-Tabellen zuzugreifen.
 */
final class TagPoolCapability implements ICapability
{
    public function __construct(
        private TagKonfigurationService $tagKonfig,
    )
    {
    }

    public function getCapabilities(): array
    {
        return [
            'brsprechstundenbuch' => [
                'tag_pool' => $this->tagKonfig->pool(),
            ],
        ];
    }
}
