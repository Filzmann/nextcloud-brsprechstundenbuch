<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use OCP\IGroupManager;

/** Serverseitige Mitgliedschaft der app-lokal gewählten nativen Nextcloud-Gruppe. */
final class SprechstundenAccessService
{
    public function __construct(
        private BrRoleGateway $roles,
        private IGroupManager $groups,
    )
    {
    }

    public function isBrMember(string $uid): bool
    {
        return $this->membershipState($uid) === 'member';
    }

    public function retentionAllowed(): bool
    {
        return $this->roles->snapshot()?->allowsRetention() ?? false;
    }

    /**
     * Tri-State für sicherheitskritische Entscheidungen: 'unknown' bei fehlendem
     * oder gelöschter Konfigurationsgruppe (Zugriff gesperrt, Löschung angehalten).
     */
    public function membershipState(string $uid): string
    {
        if ($uid === '')
        {
            return 'non-member';
        }
        $snapshot = $this->roles->snapshot();
        if ($snapshot === null)
        {
            return 'unknown';
        }
        $groupId = $snapshot->memberGroupId();
        if (!is_string($groupId) || $groupId === '')
        {
            return 'unknown';
        }
        return $this->groups->isInGroup($uid, $groupId) ? 'member' : 'non-member';
    }

    /**
     * Destruktive Retention darf den requestlokalen Negativcache des
     * Gruppenmanagers nicht wiederverwenden. Die öffentlichen nativen Backends
     * prüfen die konfigurierte Gruppe erneut; deren eigene Cache-/Atomaritäts-
     * grenzen werden dadurch nicht aufgehoben.
     */
    public function retentionMembershipState(string $uid): string
    {
        $snapshot = $this->roles->snapshot();
        $groupId = $snapshot?->memberGroupId();
        if ($uid === '' || !is_string($groupId) || $groupId === '')
        {
            return 'unknown';
        }
        $resolved = false;
        foreach ($this->groups->getBackends() as $backend)
        {
            if ($backend->groupExists($groupId) !== true)
            {
                continue;
            }
            $member = $backend->inGroup($uid, $groupId);
            if ($member === true)
            {
                return 'member';
            }
            if ($member !== false)
            {
                return 'unknown';
            }
            $resolved = true;
        }
        return $resolved ? 'non-member' : 'unknown';
    }
}
