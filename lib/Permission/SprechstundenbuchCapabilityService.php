<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Permission;

use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
use OCA\BrSprechstundenbuch\Service\SprechstundenService;

/**
 * Serverseitige Durchsetzung der Sprechstundenbuch-Capabilities: lesen
 * (alle Sprechstunden der BR-Mitglieder), eigene Sprechstunde bearbeiten,
 * eingeladene Sprechstunde bearbeiten (objektbezogene Einladung) und
 * Bearbeiter einladen. Deny by default über isBrMember.
 */
final class SprechstundenbuchCapabilityService
{
    public function __construct(
        private SprechstundenAccessService $access,
        private SprechstundenService $sprechstunden,
    ) {}

    /** Alle Sprechstunden lesen (brsprechstundenbuch.sprechstunde.read). */
    public function canRead(string $memberUid): bool
    {
        return $this->access->isBrMember($memberUid);
    }

    /** Eigene Sprechstunde bearbeiten (brsprechstundenbuch.sprechstunde.write-own). */
    public function canWriteOwn(string $memberUid, int $sprechstundenId): bool
    {
        return $this->sprechstunden->canEditOwn($memberUid, $sprechstundenId);
    }

    /** Eingeladene Sprechstunde bearbeiten (brsprechstundenbuch.sprechstunde.write-invited). */
    public function canWriteInvited(string $memberUid, int $sprechstundenId): bool
    {
        return $this->sprechstunden->canEditInvited($memberUid, $sprechstundenId);
    }

    /** Bearbeiter in eigene Sprechstunde einladen (brsprechstundenbuch.sprechstunde.invite). */
    public function canInvite(string $memberUid, int $sprechstundenId): bool
    {
        return $this->sprechstunden->canInviteEditor($memberUid, $sprechstundenId);
    }
}
