<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use InvalidArgumentException;
use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCP\IAppConfig;

/**
 * Gemeinsamer Tag-Pool (Einstellungen-Tab): eine Liste, die von Eintrags-Tagfeldern
 * UND Fall-Tagfeldern gleichermaßen als Badge-Vorschläge genutzt wird. Beim Klick
 * ins Tagfeld erscheinen die Vorschläge als Badges; Freitext-Tags bleiben möglich
 * und werden als Badge im Feld gesammelt. Bereits verwendete Tags (Einträge und
 * Fälle) werden serverseitig als zusätzliche Vorschläge angehängt (siehe vorschlaege()).
 *
 * Der Pool wird außerdem über die öffentliche Capability `TagPoolCapability`
 * veröffentlicht, damit künftige Verbraucher (z. B. Protokolle/Berichte) ihn
 * ohne Direktzugriff auf App-Tabellen auslesen können.
 *
 * Persistiert als JSON-Liste in AppConfig `tag_pool_v1`; ohne Wert gelten die
 * Start-Vorschläge DEFAULT_TAGS. Der Legacy-Key `tag_vorschlaege_v1`
 * ({"eintrag":[...],"fall":[...]}) wird nur lesend gemergt, nie zurückgeschrieben.
 * Ungültige gespeicherte Werte fallen auf die Defaults zurück.
 */
final class TagKonfigurationService
{
    public const CONFIG_KEY = 'tag_pool_v1';
    public const LEGACY_KEY = 'tag_vorschlaege_v1';
    public const DEFAULT_TAGS = ['DPA', 'Einzelfall', 'ToDo'];
    public const MAX_ITEM = 32;
    public const MAX_LIST = 100;

    public function __construct(
        private IAppConfig $config,
    )
    {
    }

    /** @return list<string> gemeinsamer Tag-Pool */
    public function pool(): array
    {
        $raw = $this->config->getValueString(Application::APP_ID, self::CONFIG_KEY, '');
        if ($raw !== '')
        {
            $decoded = json_decode($raw, true);
            if (is_array($decoded))
            {
                try
                {
                    return $this->normalize($decoded);
                }
                catch (InvalidArgumentException)
                {
                    // kaputter Wert: auf Legacy/Default zurückfallen
                }
            }
        }
        $legacy = $this->config->getValueString(Application::APP_ID, self::LEGACY_KEY, '');
        if ($legacy !== '')
        {
            $decoded = json_decode($legacy, true);
            if (is_array($decoded))
            {
                $merged = [];
                foreach (['eintrag', 'fall'] as $key)
                {
                    if (is_array($decoded[$key] ?? null))
                    {
                        $merged = array_merge($merged, $decoded[$key]);
                    }
                }
                try
                {
                    return $this->normalize($merged);
                }
                catch (InvalidArgumentException)
                {
                    // kaputter Legacy-Wert: auf Default zurückfallen
                }
            }
        }
        return self::DEFAULT_TAGS;
    }

    /**
     * Validiert eine Pool-Liste ohne Schreibwirkung (wirft InvalidArgumentException).
     *
     * @param list<mixed> $tags
     * @return list<string>
     */
    public function validatePool(array $tags): array
    {
        return $this->normalize($tags);
    }

    /**
     * @param list<mixed> $tags
     * @return list<string>
     */
    public function speichernPool(array $tags): array
    {
        $clean = $this->normalize($tags);
        $this->config->setValueString(Application::APP_ID, self::CONFIG_KEY, (string)json_encode($clean, JSON_UNESCAPED_UNICODE));
        return $clean;
    }

    /**
     * Mergt verwendete Tags in den Pool (Tag-Verwaltung), damit manuell angelegte
     * Tags dort landen. Ungültige/zu lange Werte werden übersprungen, das Limit
     * MAX_LIST wird nicht überschritten. Persistiert nur bei Änderung.
     *
     * @param list<mixed> $tags
     * @return list<string> der Pool nach dem Merge
     */
    public function mergeIntoPool(array $tags): array
    {
        $pool = $this->pool();
        $before = $pool;
        foreach ($tags as $tag)
        {
            if (!is_string($tag))
            {
                continue;
            }
            $clean = trim($tag);
            if ($clean === '' || strlen($clean) > self::MAX_ITEM || in_array($clean, $pool, true))
            {
                continue;
            }
            if (count($pool) >= self::MAX_LIST)
            {
                break;
            }
            $pool[] = $clean;
        }
        if ($pool !== $before)
        {
            $this->config->setValueString(Application::APP_ID, self::CONFIG_KEY, (string)json_encode($pool, JSON_UNESCAPED_UNICODE));
        }
        return $pool;
    }

    /**
     * Vorschläge für Tagfelder: Pool zuerst, verwendete Werte (Einträge + Fälle)
     * ohne Duplikat angehängt.
     *
     * @param list<mixed> $used
     * @return list<string>
     */
    public function vorschlaege(array $used): array
    {
        $out = $this->pool();
        foreach ($used as $wert)
        {
            if (is_string($wert) && $wert !== '' && !in_array($wert, $out, true))
            {
                $out[] = $wert;
            }
        }
        return $out;
    }

    /** @param list<mixed> $items @return list<string> */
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
