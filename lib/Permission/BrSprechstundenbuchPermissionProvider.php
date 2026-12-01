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
 * Berechtigungsmatrix. Die app-eigene native Gruppenwahl bleibt Rechtequelle;
 * objektbezogene Bearbeitereinladungen sind im V1-Vertrag nicht darstellbar.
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
            return new PermissionProviderResult($this->administrationRules(), false, [
                $this->t('Keine gültige app-lokale Gremiengruppe konfiguriert; fachliche Rechte bleiben gesperrt.'),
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
                $this->t('Einträge und Einzelfälle in der eigenen Sprechstunde anlegen und bearbeiten'),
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
        ];
        return new PermissionProviderResult(array_merge($rules, $this->administrationRules()), false, [
            $this->t('Objektbezogene Bearbeitereinladungen sind in dieser Rechteprojektion nicht darstellbar; die App prüft sie serverseitig.'),
        ]);
    }

    /** @return list<PermissionRule> */
    private function administrationRules(): array
    {
        return [
            $this->rule(
                $this->t('Administration'),
                $this->t('Bereichskonfiguration'),
                $this->t('Aktive Bereiche der Sprechstunde verwalten'),
                'brsprechstundenbuch.bereiche.manage',
                $this->t('Bereiche konfigurieren'),
                'app-settings',
                PermissionCondition::nextcloudAdmin(),
            ),
            $this->rule(
                $this->t('Administration'),
                $this->t('Gremiengruppe'),
                $this->t('Die app-lokale Nextcloud-Gruppe konfigurieren; dies gewährt keinen fachlichen Vollzugriff'),
                'brsprechstundenbuch.membership.configure',
                $this->t('Gremiengruppe konfigurieren'),
                'app-settings',
                PermissionCondition::nextcloudAdmin(),
            ),
        ];
    }

    private function rule(string $type, string $name, string $detail, string $key, string $label, string $scope, PermissionCondition $condition): PermissionRule
    {
        return new PermissionRule($type, $name, $detail, $key, $label, 'allow', $scope, $condition, 'brsprechstundenbuch:SprechstundenAccessService', 'high');
    }
}
