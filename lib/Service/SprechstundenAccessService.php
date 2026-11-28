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
        if ($uid === '')
        {
            return false;
        }
        $snapshot = $this->roles->snapshot();
        if ($snapshot === null)
        {
            return false;
        }
        $groupId = $snapshot->memberGroupId();
        if (!is_string($groupId) || $groupId === '')
        {
            return false;
        }
        return $this->groups->isInGroup($uid, $groupId);
    }
}
