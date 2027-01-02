<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use InvalidArgumentException;
use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;
use OCP\IAppConfig;
use OCP\IGroupManager;

/** Native Gruppenwahl ohne austrittsbezogene Löschautorität für Gremiendaten. */
final class MembershipSettings
{
    public const CONFIG_KEY = 'membership_config';

    public function __construct(
        private IAppConfig $config,
        private IGroupManager $groups,
        private SprechstundenStore $store,
        private MembershipLock $lock,
    )
    {
    }

    /** @return array{group_id: string, active_group_id: ?string, retention_paused: bool, reason: string} */
    public function state(): array
    {
        $stored = $this->read();
        if ($stored === null)
        {
            return ['group_id' => '', 'active_group_id' => null, 'retention_paused' => true, 'reason' => 'not-configured'];
        }
        // Gelöschte Gruppe pausiert fail-closed. Lesende Aufrufe schreiben
        // nichts zurück, damit ein alter Request keine neuere Adminänderung
        // überschreibt. Explizite Konfigurationsänderungen leeren den Cache
        // innerhalb des Locks; die Wiederaufnahme bleibt gesperrt.
        if (!$this->groups->groupExists($stored['group_id']))
        {
            $stored['retention_paused'] = true;
            $stored['reason'] = 'group-deleted';
            return $stored + ['active_group_id' => null];
        }
        return [
            'group_id' => $stored['group_id'],
            'active_group_id' => $stored['group_id'],
            'retention_paused' => true,
            'reason' => 'gremiendaten-policy-pending',
        ];
    }

    public function configure(string $groupId): void
    {
        // Neuanlage-Vorschlag "new:<name>": erst beim expliziten Speichern anlegen.
        if (str_starts_with($groupId, 'new:')) {
            $groupId = substr($groupId, 4);
            if (!$this->groups->groupExists($groupId)) {
                $this->groups->createGroup($groupId);
            }
        }
        if ($groupId === '' || trim($groupId) !== $groupId || strlen($groupId) > 255
            || preg_match('/[\x00-\x1F\x7F]/u', $groupId) !== 0 || !$this->groups->groupExists($groupId))
        {
            throw new InvalidArgumentException('Bitte eine vorhandene Nextcloud-Gruppe auswählen.');
        }
        $this->lock->withLock(function () use ($groupId): void
        {
            $current = $this->read();
            $changed = $current !== null && $current['group_id'] !== $groupId;
            $existingData = $current === null && $this->store->listMemberUids() !== [];
            $reason = ($current['retention_paused'] ?? false)
                ? $current['reason']
                : 'synchronization-required';
            if ($changed)
            {
                $reason = 'group-changed';
            }
            elseif ($existingData)
            {
                $reason = 'existing-data';
            }
            $this->write(['group_id' => $groupId, 'retention_paused' => true, 'reason' => $reason]);
        });
    }

    /** Hebt die Gruppenwahl auf; Fachzugriff und Retention bleiben fail-closed gesperrt. */
    public function unconfigure(): void
    {
        $this->lock->withLock(function (): void
        {
            $this->config->setValueString(Application::APP_ID, self::CONFIG_KEY, '');
        });
    }

    /** Der frühere UID-weite Löschpfad darf auch administrativ nicht freigegeben werden. */
    public function resume(): bool
    {
        return false;
    }

    /** @return array{group_id: string, retention_paused: bool, reason: string}|null */
    private function read(): ?array
    {
        $raw = $this->config->getValueString(Application::APP_ID, self::CONFIG_KEY, '');
        if ($raw === '')
        {
            return null;
        }
        $value = json_decode($raw, true);
        if (!is_array($value) || !is_string($value['group_id'] ?? null) || $value['group_id'] === ''
            || !is_bool($value['retention_paused'] ?? null)
            || !in_array($value['reason'] ?? null, ['ready', 'synchronization-required', 'group-changed', 'group-deleted', 'existing-data'], true)
            || ($value['reason'] !== 'ready' && !$value['retention_paused']))
        {
            return null;
        }
        return [
            'group_id' => $value['group_id'],
            'retention_paused' => $value['retention_paused'],
            'reason' => $value['reason'],
        ];
    }

    /** @param array{group_id: string, retention_paused: bool, reason: string} $value */
    private function write(array $value): void
    {
        $this->config->setValueString(Application::APP_ID, self::CONFIG_KEY, json_encode($value, JSON_THROW_ON_ERROR));
    }
}
