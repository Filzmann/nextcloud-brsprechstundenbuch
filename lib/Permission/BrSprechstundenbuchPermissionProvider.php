<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Permission;

use OCA\BrSprechstundenbuch\Service\BrRoleGateway;
use OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\Permission\V1\GroupPermissionLine;
use OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\Permission\V1\GroupPermissionModel;
use OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\Permission\V1\PermissionOperation;
use OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\Permission\V1\PermissionScope;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionCondition;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionProvider;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionProviderDescriptor;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionProviderResult;
use OCA\FlzPermissionMatrix\PublicApi\V1\PermissionRule;
use OCP\IL10N;

/**
 * Projiziert die fachlichen Rechte des BR-Sprechstundenbuchs in die
 * Berechtigungsmatrix. Die app-eigene native Gruppenwahl bleibt Rechtequelle;
 * objektbezogene Bearbeitereinladungen werden ueber den V1-Operator
 * `object-invite` als eigenes, nicht gruppenbezogenes Recht projiziert
 * (Gruppenfelder bleiben '-', die Bedingung bleibt in access_rules sichtbar).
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
        $model = $this->groupPermissionModel($memberId);
        $rules = [
            $this->rule(
                $this->t('Sprechstundenbuch'),
                $this->t('Alle Sprechstunden'),
                $this->t('Sprechstunden, Einträge und Einzelfälle aller BR-Mitglieder lesen'),
                SprechstundenbuchCapability::SPRECHSTUNDE_READ,
                $this->t('Sprechstundenbuch lesen'),
                'all-sprechstunden',
                $member,
            ),
            $this->rule(
                $this->t('Sprechstundenbuch'),
                $this->t('Eigene Sprechstunde'),
                $this->t('Einträge und Einzelfälle in der eigenen Sprechstunde anlegen und bearbeiten'),
                SprechstundenbuchCapability::SPRECHSTUNDE_WRITE_OWN,
                $this->t('Eigene Sprechstunde bearbeiten'),
                'own-sprechstunden',
                PermissionCondition::all([$member, PermissionCondition::self()]),
            ),
            $this->rule(
                $this->t('Sprechstundenbuch'),
                $this->t('Bearbeiter einladen'),
                $this->t('Weitere BR-Mitglieder als Bearbeiter einer eigenen Sprechstunde einladen (Sprechstunde zu zweit, Einarbeitung neuer Mitglieder)'),
                SprechstundenbuchCapability::SPRECHSTUNDE_INVITE,
                $this->t('Bearbeiter einladen'),
                'own-sprechstunden',
                PermissionCondition::all([$member, PermissionCondition::self()]),
            ),
            $this->rule(
                $this->t('Sprechstundenbuch'),
                $this->t('Eingeladene Bearbeiter'),
                $this->t('Als Bearbeiter eingetragene BR-Mitglieder dürfen die konkrete Sprechstunde bearbeiten (objektbezogene Einladung, kein Gruppenrecht; die App prüft sie serverseitig pro Objekt)'),
                SprechstundenbuchCapability::SPRECHSTUNDE_WRITE_INVITED,
                $this->t('Eingeladene Sprechstunde bearbeiten'),
                'invited-sprechstunden',
                PermissionCondition::all([$member, PermissionCondition::objectInvite()]),
            ),
        ];
        return new PermissionProviderResult(array_merge($rules, $this->administrationRules()), true, [], $model);
    }

    /**
     * Gruppen-Berechtigungsmodell V1 (flz_shared/group-permission-model): Die
     * standardisierten own/group/foreign-Zeilen des Sprechstundenbuchs — eigene
     * Sprechstunde anlegen/bearbeiten/einladen, alle Sprechstunden der
     * BR-Mitglieder lesen. Fremde (Nicht-BR) haben keinen Zugriff (keine Zeile).
     *
     * @return array<string, mixed>|null serialisiertes Modell (toArray), null ohne gültige Gremiengruppe
     */
    private function groupPermissionModel(string $memberId): ?array
    {
        $member = PermissionCondition::group($memberId);
        $ownCondition = PermissionCondition::all([$member, PermissionCondition::self()])->toArray();
        $model = new GroupPermissionModel('brsprechstundenbuch', $this->t('BR-Sprechstundenbuch'), [
            new GroupPermissionLine(
                $this->t('Sprechstundeneintrag'),
                $this->t('Eigene Sprechstunde'),
                $this->t('Einträge der eigenen Sprechstunde lesen'),
                PermissionScope::Own,
                [PermissionOperation::Read],
                $ownCondition,
                'brsprechstundenbuch:SprechstundenAccessService',
                'high',
            ),
            new GroupPermissionLine(
                $this->t('Sprechstundeneintrag'),
                $this->t('Eigene Sprechstunde'),
                $this->t('Einträge der eigenen Sprechstunde anlegen und bearbeiten'),
                PermissionScope::Own,
                [PermissionOperation::Write],
                $ownCondition,
                'brsprechstundenbuch:SprechstundenAccessService',
                'high',
            ),
            new GroupPermissionLine(
                $this->t('Sprechstundeneintrag'),
                $this->t('Eigene Sprechstunde'),
                $this->t('Bearbeiter in der eigenen Sprechstunde einladen und ausführende Aktionen erfassen'),
                PermissionScope::Own,
                [PermissionOperation::Execute],
                $ownCondition,
                'brsprechstundenbuch:SprechstundenAccessService',
                'high',
            ),
            new GroupPermissionLine(
                $this->t('Sprechstundeneintrag'),
                $this->t('Alle Sprechstunden'),
                $this->t('Sprechstunden, Einträge und Einzelfälle aller BR-Mitglieder lesen'),
                PermissionScope::Group,
                [PermissionOperation::Read],
                $member->toArray(),
                'brsprechstundenbuch:SprechstundenAccessService',
                'high',
            ),
        ]);
        return $model->toArray();
    }

    /** @return list<PermissionRule> */
    private function administrationRules(): array
    {
        return [
            $this->rule(
                $this->t('Administration'),
                $this->t('Bereichskonfiguration'),
                $this->t('Aktive Bereiche der Sprechstunde verwalten'),
                SprechstundenbuchCapability::BEREICHE_MANAGE,
                $this->t('Bereiche konfigurieren'),
                'app-settings',
                PermissionCondition::nextcloudAdmin(),
            ),
            $this->rule(
                $this->t('Administration'),
                $this->t('Gremiengruppe'),
                $this->t('Die app-lokale Nextcloud-Gruppe konfigurieren; dies gewährt keinen fachlichen Vollzugriff'),
                SprechstundenbuchCapability::MEMBERSHIP_CONFIGURE,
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
