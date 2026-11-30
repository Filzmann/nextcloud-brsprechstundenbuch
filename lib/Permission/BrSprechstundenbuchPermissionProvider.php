<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Permission;

use OCA\BrSprechstundenbuch\Service\BrRoleGateway;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionCondition;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionProvider;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionProviderDescriptor;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionProviderResult;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionRule;
use OCP\IL10N;

/**
 * Projiziert die fachlichen Rechte des BR-Sprechstundenbuchs in die
 * Berechtigungsmatrix. fail-closed: ohne gültigen BR-Rollenvertrag
 * (flz_permission_matrix V1) werden keine Rechte ausgewiesen.
 */
final class BrSprechstundenbuchPermissionProvider implements PermissionProvider
{
    public function __construct(
        private BrRoleGateway $roles,
        private ?IL10N $l10n = null,
    )
    {
    }

    private function t(string $text): string
    {
        return $this->l10n?->t($text) ?? $text;
    }

    public function descriptor(): PermissionProviderDescriptor
    {
        return new PermissionProviderDescriptor('brsprechstundenbuch', 'BR-Sprechstundenbuch', '1.0', ['permissions']);
    }

    public function collect(): PermissionProviderResult
    {
        $snapshot = $this->roles->snapshot();
        $memberId = $snapshot?->memberGroupId();
        if ($snapshot === null || !is_string($memberId) || $memberId === '')
        {
            return new PermissionProviderResult([], false, [
                $this->t('Der kanonische BR-Rollenvertrag (flz_permission_matrix V1) ist nicht gültig verfügbar; das BR-Sprechstundenbuch verweigert fachliche Rechte.'),
            ]);
        }
        $member = PermissionCondition::group($memberId);
        $rules = [
            $this->rule(
                $this->t('Sprechstundenbuch'),
                $this->t('Alle Sprechstunden'),
                $this->t('Sprechstunden, Einträge und Einzelfälle aller BR-Mitglieder lesen'),
                'brsprechstundenbuch.sprechstunde.read',
                $this->t('Sprechstundenbuch lesen'),
                'all-sprechstunden',
                $member,
            ),
            $this->rule(
                $this->t('Sprechstundenbuch'),
                $this->t('Eigene Sprechstunde'),
                $this->t('Einträge und Einzelfälle in der eigenen Sprechstunde oder als eingeladener Bearbeiter anlegen und bearbeiten'),
                'brsprechstundenbuch.sprechstunde.write-own',
                $this->t('Eigene Sprechstunde bearbeiten'),
                'own-sprechstunden',
                PermissionCondition::all([$member, PermissionCondition::self()]),
            ),
            $this->rule(
                $this->t('Sprechstundenbuch'),
                $this->t('Bearbeiter einladen'),
                $this->t('Weitere BR-Mitglieder als Bearbeiter einer eigenen Sprechstunde einladen (Sprechstunde zu zweit, Einarbeitung neuer Mitglieder)'),
                'brsprechstundenbuch.sprechstunde.invite',
                $this->t('Bearbeiter einladen'),
                'own-sprechstunden',
                PermissionCondition::all([$member, PermissionCondition::self()]),
            ),
            $this->rule(
                $this->t('Administration'),
                $this->t('Bereichskonfiguration'),
                $this->t('Aktive Bereiche der Sprechstunde verwalten'),
                'brsprechstundenbuch.bereiche.manage',
                $this->t('Bereiche konfigurieren'),
                'app-settings',
                PermissionCondition::nextcloudAdmin(),
            ),
        ];
        return new PermissionProviderResult($rules, true, []);
    }

    private function rule(string $type, string $name, string $detail, string $key, string $label, string $scope, PermissionCondition $condition): PermissionRule
    {
        return new PermissionRule($type, $name, $detail, $key, $label, 'allow', $scope, $condition, 'brsprechstundenbuch:SprechstundenAccessService', 'high');
    }
}
