<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use OCA\OrgSuite\Capability\SuiteMenuCapability;
use OCP\Capabilities\ICapability;
use OCP\Server;
use Throwable;

/**
 * Optionaler Consumer des öffentlichen orgsuite-Capability-Vertrags
 * (SuiteMenuCapability, OCP\Capabilities\ICapability; verbindliche
 * Fallback-Regel Simon 2026-12-01, orgsuite/docs/architecture.md).
 * Es wird ausschließlich die öffentliche Vertragsklasse gelesen; private
 * Nextcloud-Manager-APIs werden nicht verwendet. Fehlende Klasse, fehlender
 * Provider oder Fehler sind ein gültiger Standalone-Zustand und liefern null.
 */
class SuiteMenuGateway
{
    /**
     * @return array{menu_enabled: bool, menu_apps_br: ?list<string>}|null
     */
    public function suiteMenu(): ?array
    {
        if (!class_exists(SuiteMenuCapability::class))
        {
            return null;
        }
        try
        {
            $capability = Server::get(SuiteMenuCapability::class);
            if (!$capability instanceof ICapability)
            {
                return null;
            }
            return self::normalizeCapabilities($capability->getCapabilities());
        }
        catch (Throwable)
        {
            return null;
        }
    }

    /**
     * Normalisiert die Capability-Rohstruktur des Vertrags
     * ['orgsuite' => ['menu_enabled' => bool, 'menu_apps' => array{flz: list<string>, br: list<string>}]].
     *
     * @param array<mixed> $capabilities
     * @return array{menu_enabled: bool, menu_apps_br: ?list<string>}|null
     */
    public static function normalizeCapabilities(array $capabilities): ?array
    {
        $orgsuite = $capabilities['orgsuite'] ?? null;
        if (!is_array($orgsuite)
            || !array_key_exists('menu_enabled', $orgsuite)
            || !is_bool($orgsuite['menu_enabled']))
        {
            return null;
        }
        $menuApps = $orgsuite['menu_apps']['br'] ?? null;
        $menuAppsBr = is_array($menuApps)
            ? array_values(array_filter($menuApps, 'is_string'))
            : null;
        return ['menu_enabled' => $orgsuite['menu_enabled'], 'menu_apps_br' => $menuAppsBr];
    }
}
