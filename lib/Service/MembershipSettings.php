<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use InvalidArgumentException;
use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;
use OCP\IAppConfig;
use OCP\IGroupManager;

/** Native Gruppenwahl und dauerhaft sichtbare Sicherheitspause der Retention. */
final class MembershipSettings
{
    public const CONFIG_KEY = 'membership_config';

    public function __construct(
        private IAppConfig $config,
        private IGroupManager $groups,
        private SprechstundenStore $store,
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
        if (!$this->groups->groupExists($stored['group_id']))
        {
            $stored['retention_paused'] = true;
            $stored['reason'] = 'group-deleted';
            $this->write($stored);
            return $stored + ['active_group_id' => null];
        }
        // AppConfig kann pro Request einen älteren Gruppenstand halten. Bis
        // Konfigurationswechsel und Löschung gemeinsam synchronisiert sind,
        // darf auch ein früher gespeicherter ready-Wert Retention nicht starten.
        if ($stored['reason'] === 'ready')
        {
            $stored['reason'] = 'synchronization-required';
        }
        $stored['retention_paused'] = true;
        return $stored + ['active_group_id' => $stored['group_id']];
    }

    public function configure(string $groupId): void
    {
        if ($groupId === '' || trim($groupId) !== $groupId || strlen($groupId) > 255
            || preg_match('/[\x00-\x1F\x7F]/u', $groupId) !== 0 || !$this->groups->groupExists($groupId))
        {
            throw new InvalidArgumentException('Bitte eine vorhandene Nextcloud-Gruppe auswählen.');
        }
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
    }

    public function groupDeleted(string $groupId): void
    {
        $current = $this->read();
        if ($current !== null && $current['group_id'] === $groupId)
        {
            $current['retention_paused'] = true;
            $current['reason'] = 'group-deleted';
            $this->write($current);
        }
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
