<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use InvalidArgumentException;
use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCP\IAppConfig;

/**
 * Admin-konfigurierbare Menge aktiver Bereiche (fachliche Entscheidung
 * 28.11.2026: alle 7 Default; Deaktivierung betrifft nur neue Einträge,
 * bestehende Einträge bleiben sichtbar). Ungültige gespeicherte Werte fallen
 * auf den Default (alle Bereiche) zurück.
 */
final class BereichsKonfigurationService
{
    public const CONFIG_KEY = 'active_bereiche';

    public function __construct(
        private IAppConfig $config,
    )
    {
    }

    /** @return list<string> */
    public function activeBereiche(): array
    {
        $raw = $this->config->getValueString(Application::APP_ID, self::CONFIG_KEY, '');
        if ($raw === '')
        {
            return SprechstundenService::BEREICHE;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded))
        {
            return SprechstundenService::BEREICHE;
        }
        $active = array_filter($decoded, 'is_string');
        $clean = $this->nurBekannte($active);
        return $clean === [] ? SprechstundenService::BEREICHE : $clean;
    }

    /**
     * @param list<mixed> $bereiche
     * @return list<string>
     */
    public function setActiveBereiche(array $bereiche): array
    {
        $clean = $this->nurBekannte(array_filter($bereiche, 'is_string'));
        if ($clean === [])
        {
            throw new InvalidArgumentException('Mindestens ein Bereich muss aktiv bleiben.');
        }
        $this->config->setValueString(Application::APP_ID, self::CONFIG_KEY, (string)json_encode($clean));
        return $clean;
    }

    /** @param array<mixed> $werte @return list<string> in Kanon-Reihenfolge */
    private function nurBekannte(array $werte): array
    {
        return array_values(array_filter(
            SprechstundenService::BEREICHE,
            static fn (string $bereich): bool => in_array($bereich, $werte, true),
        ));
    }
}
