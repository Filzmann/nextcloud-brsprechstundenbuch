<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use InvalidArgumentException;
use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;
use OCP\IAppConfig;

/**
 * Admin-konfigurierbare Bereiche (Einstellungen-Tab): Default sind die 7
 * Kanon-Bereiche, Admins können eigene anlegen und bestehende löschen. Beim
 * Löschen eines Bereichs mit Alteinträgen ist ein Verfahren Pflicht
 * (behalten = Einträge behalten den Key, Label wird archiviert; zuordnen =
 * Einträge werden auf einen Zielbereich umgebucht). Deaktivierte/gelöschte
 * Bereiche betreffen nur neue Einträge, bestehende bleiben sichtbar.
 *
 * Persistiert als JSON in AppConfig `bereichs_config`
 * ({"bereiche":[{"key","label"}],"archivierte_labels":{key:label}});
 * der Legacy-Key `active_bereiche` (nur Keys) wird synchron weitergeschrieben.
 * Ungültige gespeicherte Werte fallen auf den Default zurück.
 */
final class BereichsKonfigurationService
{
    public const CONFIG_KEY = 'active_bereiche';
    public const CONFIG_KEY_V2 = 'bereichs_config';
    public const MAX_BEREICHE = 20;
    public const KEY_PATTERN = '/^[a-z0-9][a-z0-9_-]{0,31}$/';
    public const LABEL_MAX = 64;
    public const VERFAHREN_BEHALTEN = 'behalten';
    public const VERFAHREN_ZUORDNEN = 'zuordnen';

    /** @var list<array{key: string, label: string}> */
    public const DEFAULTS = [
        ['key' => 'post', 'label' => 'Post'],
        ['key' => 'tel', 'label' => 'Telefon'],
        ['key' => 'email', 'label' => 'E-Mail'],
        ['key' => 'fax', 'label' => 'Fax'],
        ['key' => 'kopano', 'label' => 'Kopano'],
        ['key' => 'besuch', 'label' => 'Besuch'],
        ['key' => 'todo', 'label' => 'TODOs'],
        ['key' => 'dpa_verlaengerung', 'label' => 'DPA-Verlängerung'],
    ];

    public function __construct(
        private IAppConfig $config,
        private SprechstundenStore $store,
    )
    {
    }

    /** @return list<array{key: string, label: string}> aktive Bereiche in Konfigurations-Reihenfolge */
    public function konfiguration(): array
    {
        $raw = $this->config->getValueString(Application::APP_ID, self::CONFIG_KEY_V2, '');
        if ($raw !== '')
        {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && is_array($decoded['bereiche'] ?? null))
            {
                $clean = $this->normalizeListe($decoded['bereiche'], false);
                if ($clean !== [])
                {
                    return $clean;
                }
            }
            // kaputter v2-Wert: auf Legacy/Default zurückfallen
        }
        $legacy = $this->config->getValueString(Application::APP_ID, self::CONFIG_KEY, '');
        if ($legacy !== '')
        {
            $decoded = json_decode($legacy, true);
            if (is_array($decoded))
            {
                $keys = array_values(array_filter($decoded, 'is_string'));
                $defaultsByKey = [];
                foreach (self::DEFAULTS as $d)
                {
                    $defaultsByKey[$d['key']] = $d['label'];
                }
                $clean = [];
                foreach ($keys as $key)
                {
                    if (isset($defaultsByKey[$key]))
                    {
                        $clean[] = ['key' => $key, 'label' => $defaultsByKey[$key]];
                    }
                }
                if ($clean !== [])
                {
                    return $clean;
                }
            }
        }
        return self::DEFAULTS;
    }

    /** @return list<string> Keys der aktiven Bereiche */
    public function activeBereiche(): array
    {
        return array_map(static fn(array $b): string => $b['key'], $this->konfiguration());
    }

    /** @return list<string> Keys der aktiven Bereiche (Kanon-Default als Fallback) */
    public function allBereiche(): array
    {
        return $this->activeBereiche();
    }

    /** @return array<string, string> Key => Default-Label */
    private function defaultLabels(): array
    {
        $labels = [];
        foreach (self::DEFAULTS as $d)
        {
            $labels[$d['key']] = $d['label'];
        }
        return $labels;
    }

    /** @return array<string, string> Key => Label inkl. archivierte Labels gelöschter Bereiche */
    public function labels(): array
    {
        $labels = [];
        foreach ($this->konfiguration() as $b)
        {
            $labels[$b['key']] = $b['label'];
        }
        foreach ($this->archivierteLabels() as $key => $label)
        {
            $labels[$key] ??= $label;
        }
        return $labels;
    }

    /** @return array<string, int> Anzahl Einträge je Bereichs-Key */
    public function anzahlEintraegeProBereich(): array
    {
        return $this->store->countEntriesByBereich();
    }

    /** @return array<string, string> archivierte Labels gelöschter Bereiche */
    public function archivierteLabels(): array
    {
        $raw = $this->config->getValueString(Application::APP_ID, self::CONFIG_KEY_V2, '');
        if ($raw === '')
        {
            return [];
        }
        $decoded = json_decode($raw, true);
        $labels = $decoded['archivierte_labels'] ?? null;
        if (!is_array($labels))
        {
            return [];
        }
        $clean = [];
        foreach ($labels as $key => $label)
        {
            if (is_string($key) && is_string($label) && $label !== '')
            {
                $clean[$key] = $label;
            }
        }
        return $clean;
    }

    /**
     * Speichert die Bereichsliste vollständig (Anlegen, Umbenennen, Löschen).
     *
     * @param list<mixed> $liste Einträge als ['key'=>, 'label'=>] oder als Legacy-String-Key
     * @param array<string, array{verfahren?: string, ziel?: string}> $loeschungen Verfahren je entferntem Key
     * @return array{bereiche: list<array{key: string, label: string}>, umgebucht: array<string, int>}
     */
    public function speichern(array $liste, array $loeschungen = []): array
    {
        $neu = $this->normalizeListe($liste, true);
        if ($neu === [])
        {
            throw new InvalidArgumentException('Mindestens ein Bereich muss aktiv bleiben.');
        }
        if (count($neu) > self::MAX_BEREICHE)
        {
            throw new InvalidArgumentException('Maximal 20 Bereiche sind erlaubt.');
        }
        // Default-Keys in Kanon-Reihenfolge, Custom-Keys in Submit-Reihenfolge
        $defaultOrder = array_map(static fn(array $d): string => $d['key'], self::DEFAULTS);
        $rank = array_flip($defaultOrder);
        usort($neu, static function (array $a, array $b) use ($rank): int {
            $ra = $rank[$a['key']] ?? PHP_INT_MAX;
            $rb = $rank[$b['key']] ?? PHP_INT_MAX;
            return $ra <=> $rb; // usort ist in PHP 8 stabil
        });
        $aktuell = $this->konfiguration();
        $aktuelleKeys = array_map(static fn(array $b): string => $b['key'], $aktuell);
        $neueKeys = array_map(static fn(array $b): string => $b['key'], $neu);
        $entfernt = array_values(array_diff($aktuelleKeys, $neueKeys));
        $counts = $this->store->countEntriesByBereich();
        $aktuelleLabels = [];
        foreach ($aktuell as $b)
        {
            $aktuelleLabels[$b['key']] = $b['label'];
        }
        // Erst alle Verfahren validieren (fehlschlagfrei), dann migrieren
        $plan = [];
        foreach ($entfernt as $key)
        {
            $anzahl = $counts[$key] ?? 0;
            if ($anzahl === 0)
            {
                continue;
            }
            $verfahren = $loeschungen[$key]['verfahren'] ?? null;
            if ($verfahren !== self::VERFAHREN_BEHALTEN && $verfahren !== self::VERFAHREN_ZUORDNEN)
            {
                throw new BereichLoeschungErforderlichException($key, $aktuelleLabels[$key] ?? $key, $anzahl);
            }
            if ($verfahren === self::VERFAHREN_ZUORDNEN)
            {
                $ziel = $loeschungen[$key]['ziel'] ?? null;
                if (!is_string($ziel) || $ziel === $key || !in_array($ziel, $neueKeys, true))
                {
                    throw new InvalidArgumentException('Beim Zuordnen muss ein vorhandener Zielbereich angegeben werden.');
                }
                $plan[$key] = $ziel;
            }
        }
        $umgebucht = [];
        foreach ($plan as $key => $ziel)
        {
            $umgebucht[$key] = $this->store->reassignBereich($key, $ziel);
        }
        $archiviert = $this->archivierteLabels();
        foreach ($entfernt as $key)
        {
            if (($loeschungen[$key]['verfahren'] ?? null) === self::VERFAHREN_BEHALTEN)
            {
                // behalten: Label archivieren, damit Alteinträge lesbar bleiben
                $archiviert[$key] = $aktuelleLabels[$key] ?? $key;
            }
            else
            {
                // zugeordnet oder keine Einträge: kein archivierter Eintrag nötig
                unset($archiviert[$key]);
            }
        }
        foreach ($neueKeys as $key)
        {
            unset($archiviert[$key]); // re-aktivierter Key ist wieder regulär
        }
        $payload = ['bereiche' => $neu, 'archivierte_labels' => $archiviert];
        $this->config->setValueString(Application::APP_ID, self::CONFIG_KEY_V2, (string)json_encode($payload, JSON_UNESCAPED_UNICODE));
        $this->config->setValueString(Application::APP_ID, self::CONFIG_KEY, (string)json_encode($neueKeys));
        return ['bereiche' => $neu, 'umgebucht' => $umgebucht];
    }

    /**
     * Normalisiert eine Bereichsliste. Bei $strict werden ungültige Einträge
     * abgelehnt, sonst still ignoriert (Lesen kaputter Config).
     *
     * @param array<mixed> $liste
     * @return list<array{key: string, label: string}>
     */
    private function normalizeListe(array $liste, bool $strict): array
    {
        // Label-Fallback ohne Rekursion: Defaults + archivierte Labels (lesen die Config direkt)
        $labels = array_merge($this->defaultLabels(), $this->archivierteLabels());
        $clean = [];
        $seen = [];
        foreach ($liste as $item)
        {
            if (is_string($item))
            {
                $item = ['key' => $item, 'label' => $labels[$item] ?? $item];
            }
            if (!is_array($item))
            {
                if ($strict) throw new InvalidArgumentException('Bereichseintrag ist ungültig.');
                continue;
            }
            $key = $item['key'] ?? null;
            $label = $item['label'] ?? null;
            if (!is_string($key) || preg_match(self::KEY_PATTERN, $key) !== 1)
            {
                if ($strict) throw new InvalidArgumentException('Ungültiger Bereichs-Key.');
                continue;
            }
            if (!is_string($label))
            {
                $label = $labels[$key] ?? $key;
            }
            $label = trim($label);
            if ($label === '' || strlen($label) > self::LABEL_MAX)
            {
                if ($strict) throw new InvalidArgumentException('Ungültiges Bereichs-Label.');
                continue;
            }
            if (isset($seen[$key]))
            {
                if ($strict) throw new InvalidArgumentException('Doppelter Bereichs-Key.');
                continue;
            }
            $seen[$key] = true;
            $clean[] = ['key' => $key, 'label' => $label];
        }
        return $clean;
    }
}
