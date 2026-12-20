<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCP\IAppConfig;

/**
 * Admin-konfigurierbare Aufbewahrung der Gremiendaten (Entscheidung Simon, 03.12.2026):
 * Standard ist eine Frist von einem Jahr ab Gremiumsende, danach werden persönliche
 * Referenzen automatisch pseudonymisiert. Unbegrenzte Speicherung ist zulässig,
 * Pseudonymisierung nach Fristablauf kann deaktiviert werden (Halten statt Pseudonymisieren).
 */
final class GremiendatenRetentionSettings
{
    public const CONFIG_KEY = 'gremiendaten_retention_v1';
    public const MODE_FRIST = 'frist';
    public const MODE_UNBEGRENZT = 'unbegrenzt';
    public const MODES = [self::MODE_FRIST, self::MODE_UNBEGRENZT];
    public const FRIST_TAGE = 180; // vereinheitlichter Default 2026-12-19
    public const PSEUDONYM_PREFIX = 'pseudonym-';

    public function __construct(
        private IAppConfig $config,
    )
    {
    }

    /** @return array{mode: string, gremiumsende: string, pseudonymisieren: bool} */
    public function defaults(): array
    {
        return ['mode' => self::MODE_FRIST, 'gremiumsende' => '', 'pseudonymisieren' => true];
    }

    /** @return array{mode: string, gremiumsende: string, pseudonymisieren: bool} */
    public function read(): array
    {
        $raw = $this->config->getValueString(Application::APP_ID, self::CONFIG_KEY, '');
        if ($raw === '')
        {
            return $this->defaults();
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded))
        {
            return $this->defaults();
        }
        // Lesend darf eine beschädigte Konfiguration nicht werfen; sie fällt auf die Defaults zurück.
        try
        {
            return $this->normalize([
                'mode' => is_string($decoded['mode'] ?? null) ? $decoded['mode'] : self::MODE_FRIST,
                'gremiumsende' => is_string($decoded['gremiumsende'] ?? null) ? $decoded['gremiumsende'] : '',
                'pseudonymisieren' => (bool)($decoded['pseudonymisieren'] ?? true),
            ]);
        }
        catch (InvalidArgumentException)
        {
            return $this->defaults();
        }
    }

    /** @param array<string, mixed> $input @return array{mode: string, gremiumsende: string, pseudonymisieren: bool} */
    public function save(array $input): array
    {
        $normalized = $this->normalize([
            'mode' => is_string($input['mode'] ?? null) ? $input['mode'] : '',
            'gremiumsende' => is_string($input['gremiumsende'] ?? null) ? trim($input['gremiumsende']) : '',
            'pseudonymisieren' => (bool)($input['pseudonymisieren'] ?? false),
        ]);
        $this->config->setValueString(Application::APP_ID, self::CONFIG_KEY, json_encode($normalized, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        return $normalized;
    }

    /** Fristende als UTC-Datum (Y-m-d) oder null, wenn keine Frist läuft. */
    public function deadline(): ?string
    {
        $state = $this->read();
        if ($state['mode'] !== self::MODE_FRIST || $state['gremiumsende'] === '')
        {
            return null;
        }
        $ende = new DateTimeImmutable($state['gremiumsende'] . 'T00:00:00+00:00');
        return $ende->modify('+' . self::FRIST_TAGE . ' days')->format('Y-m-d');
    }

    /** Deterministisches, idempotentes Pseudonym; bereits pseudonymisierte Werte bleiben erhalten. */
    public function pseudonymFor(string $value): string
    {
        if ($value === '' || str_starts_with($value, self::PSEUDONYM_PREFIX))
        {
            return $value;
        }
        return self::PSEUDONYM_PREFIX . substr(hash('sha256', Application::APP_ID . '|' . $value), 0, 12);
    }

    /** @param array{mode: string, gremiumsende: string, pseudonymisieren: bool} $input @return array{mode: string, gremiumsende: string, pseudonymisieren: bool} */
    private function normalize(array $input): array
    {
        $mode = $input['mode'];
        if (!in_array($mode, self::MODES, true))
        {
            throw new InvalidArgumentException('Der Aufbewahrungsmodus ist ungültig.');
        }
        $gremiumsende = $input['gremiumsende'];
        if ($gremiumsende !== '')
        {
            $parsed = DateTimeImmutable::createFromFormat('Y-m-d', $gremiumsende);
            $valid = $parsed !== false
                && $parsed->format('Y-m-d') === $gremiumsende
                && checkdate((int)$parsed->format('m'), (int)$parsed->format('d'), (int)$parsed->format('Y'));
            if (!$valid)
            {
                throw new InvalidArgumentException('Das Gremiumsende muss ein gültiges Datum im Format JJJJ-MM-TT sein.');
            }
        }
        elseif ($mode === self::MODE_FRIST)
        {
            throw new InvalidArgumentException('Bitte ein Gremiumsende angeben, damit die Frist berechnet werden kann.');
        }
        return [
            'mode' => $mode,
            'gremiumsende' => $gremiumsende,
            'pseudonymisieren' => (bool)$input['pseudonymisieren'],
        ];
    }
}
