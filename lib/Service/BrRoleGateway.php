<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

/** App-lokale native Gruppenquelle; die Berechtigungsmatrix ist optional. */
class BrRoleGateway
{
    public function __construct(private MembershipSettings $settings)
    {
    }

    public function snapshot(): ?BrMembershipSnapshot
    {
        $state = $this->settings->state();
        if ($state['active_group_id'] === null)
        {
            return null;
        }
        return new BrMembershipSnapshot($state['active_group_id'], $state['retention_paused']);
    }
}
