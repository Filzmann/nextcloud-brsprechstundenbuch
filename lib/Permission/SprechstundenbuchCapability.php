<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Permission;

/**
 * Kanonische Capability-Schlüssel des BR-Sprechstundenbuchs. Dieselben
 * Konstanten werden vom PermissionProvider (Projektion in die
 * Berechtigungsmatrix) und vom SprechstundenbuchCapabilityService
 * (serverseitige Durchsetzung je Aktion) verwendet.
 */
final class SprechstundenbuchCapability
{
    public const SPRECHSTUNDE_READ = 'brsprechstundenbuch.sprechstunde.read';
    public const SPRECHSTUNDE_WRITE_OWN = 'brsprechstundenbuch.sprechstunde.write-own';
    public const SPRECHSTUNDE_WRITE_INVITED = 'brsprechstundenbuch.sprechstunde.write-invited';
    public const SPRECHSTUNDE_INVITE = 'brsprechstundenbuch.sprechstunde.invite';
    public const BEREICHE_MANAGE = 'brsprechstundenbuch.bereiche.manage';
    public const MEMBERSHIP_CONFIGURE = 'brsprechstundenbuch.membership.configure';

    private function __construct()
    {
    }
}
