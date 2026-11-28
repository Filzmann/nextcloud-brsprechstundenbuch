<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use OCP\IGroupManager;

/** Serverseitige BR-Mitgliedschaft, fail-closed über flz_permission_matrix V1. */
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

    /**
     * Tri-State für sicherheitskritische Entscheidungen: 'unknown' bei fehlendem
     * oder inkompatiblem Provider (fail-closed für Zugriff, fail-safe für Löschung).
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
}
