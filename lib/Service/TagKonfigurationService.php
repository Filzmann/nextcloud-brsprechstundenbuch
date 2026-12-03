<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use InvalidArgumentException;
use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCP\IAppConfig;

/**
 * Admin-konfigurierbare Taglisten (Einstellungen-Tab): eine Liste für
 * Eintrags-Tags, eine für Fall-Tags. Beim Klick ins Tagfeld erscheinen die
 * Vorschläge als Badges; Freitext-Tags bleiben möglich und werden als Badge
 * im Feld gesammelt. Bereits verwendete Tags werden serverseitig als
 * zusätzliche Vorschläge angehängt (voir vorschlaege()).
 *
 * Persistiert als JSON in AppConfig `tag_vorschlaege_v1`
 * ({"eintrag":[...],"fall":[...]}); ohne gespeicherten Wert gelten die
 * Start-Vorschläge DEFAULT_TAGS für beide Listen. Ungültige gespeicherte
 * Werte fallen auf die Defaults zurück.
 */
final class TagKonfigurationService
{
    public const CONFIG_KEY = 'tag_vorschlaege_v1';
    public const LISTEN = ['eintrag', 'fall'];
    public const DEFAULT_TAGS = ['DPA', 'Einzelfall', 'ToDo'];
    public const MAX_ITEM = 32;
    public const MAX_LIST = 100;

    public function __construct(
        private IAppConfig $config,
    )
    {
    }

    /** @return array{eintrag: list<string>, fall: list<string>} */
    public function listen(): array
    {
        $out = [];
        $raw = $this->config->getValueString(Application::APP_ID, self::CONFIG_KEY, '');
        $decoded = $raw !== '' ? json_decode($raw, true) : null;
        foreach (self::LISTEN as $key)
        {
            $items = is_array($decoded) && is_array($decoded[$key] ?? null) ? $decoded[$key] : self::DEFAULT_TAGS;
            try
            {
                $out[$key] = $this->normalize($items);
            }
            catch (InvalidArgumentException)
            {
                // kaputter gespeicherter Wert: auf Default zurückfallen
                $out[$key] = self::DEFAULT_TAGS;
            }
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $listen partielle Liste; fehlende Keys behalten den Stand
     * @return array{eintrag: list<string>, fall: list<string>}
     */
    public function speichern(array $listen): array
    {
        $aktuell = $this->listen();
        $neu = [];
        foreach (self::LISTEN as $key)
        {
            if (!array_key_exists($key, $listen))
            {
                $neu[$key] = $aktuell[$key];
                continue;
            }
            if (!is_array($listen[$key]))
            {
                throw new InvalidArgumentException('Die Taglisten fehlen oder sind ungültig.');
            }
            $neu[$key] = $this->normalize($listen[$key]);
        }
        $this->config->setValueString(Application::APP_ID, self::CONFIG_KEY, (string)json_encode($neu, JSON_UNESCAPED_UNICODE));
        return $neu;
    }

    /**
     * Vorschläge für ein Tagfeld: konfigurierte Liste zuerst, verwendete
     * Werte ohne Duplikat angehängt.
     *
     * @param list<string> $used
     * @return list<string>
     */
    public function vorschlaege(string $liste, array $used): array
    {
        $out = $this->listen()[$liste] ?? self::DEFAULT_TAGS;
        foreach ($used as $wert)
        {
            if (is_string($wert) && $wert !== '' && !in_array($wert, $out, true))
            {
                $out[] = $wert;
            }
        }
        return $out;
    }

    /** @return list<string> @param list<mixed> $items */
    private function normalize(array $items): array
    {
        $clean = [];
        foreach ($items as $item)
        {
            if (!is_string($item) || trim($item) === '' || strlen($item) > self::MAX_ITEM)
            {
                throw new InvalidArgumentException('Ein Tag ist ungültig.');
            }
            $clean[] = trim($item);
        }
        if (count($clean) > self::MAX_LIST)
        {
            throw new InvalidArgumentException('Zu viele Tags.');
        }
        return array_values(array_unique($clean));
    }
}
