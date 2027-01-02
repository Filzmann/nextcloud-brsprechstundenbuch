<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Permission;

use OCA\BrSprechstundenbuch\Service\MembershipSettings;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionChangeHandler;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionChangeHandlerDescriptor;

/**
 * Schreib-Durchreichung für die Berechtigungsmatrix (BPM-RIGHT-CHANGE).
 *
 * Die gruppenbedingten Sprechstundeneintrag-Zeilen des Providers leiten sich
 * alle von derselben nativen Gremiengruppe ab; genau dieser native Schalter
 * wird hier beschrieben: grant setzt die Gremiengruppe, revoke derselben
 * Gruppe hebt die Wahl auf (Fachzugriff bleibt fail-closed gesperrt).
 * Admin- und objektbezogene Einladungszeilen bleiben read-only.
 */
final class BrSprechstundenbuchPermissionChangeHandler implements PermissionChangeHandler
{
    public function __construct(private MembershipSettings $settings)
    {
    }

    public function descriptor(): PermissionChangeHandlerDescriptor
    {
        return new PermissionChangeHandlerDescriptor('brsprechstundenbuch', 'BR-Sprechstundenbuch', '1.0', ['right-change']);
    }

    public function supports(string $objectType, string $object, string $appId): bool
    {
        return $appId === 'brsprechstundenbuch' && $objectType === 'Sprechstundeneintrag';
    }

    public function grant(string $object, string $appId, string $group): array
    {
        $before = $this->current();
        $this->settings->configure($group);

        return ['before' => $before, 'after' => $this->current()];
    }

    public function revoke(string $object, string $appId, string $group): array
    {
        $before = $this->current();
        if ($before === $group)
        {
            $this->settings->unconfigure();
        }

        return ['before' => $before, 'after' => $this->current()];
    }

    private function current(): string
    {
        $group = $this->settings->state()['group_id'];

        return is_string($group) && $group !== '' ? $group : '-';
    }
}
