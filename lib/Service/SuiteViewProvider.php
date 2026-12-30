<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use OCP\IL10N;
use OCP\IUser;

/** Nur kontobezogene Sichtbarkeit, ohne das Laden einzelner Fachdaten. */
final class SuiteViewProvider
{
    public function __construct(
        private SprechstundenAccessService $access,
        private \OCP\IGroupManager $groups,
        private IL10N $l10n,
    )
    {
    }

    /** @return array{visible:bool,sections:list<array{label:string,controls:list<string>}>,complete:bool} */
    public function view(IUser $target, bool $includeControls): array
    {
        $uid = $target->getUID();
        $sections = [];
        $membership = $this->access->membershipState($uid);
        if ($membership === 'unknown')
        {
            throw new \DomainException('Gremiengruppe nicht verfügbar.');
        }
        $visible = $membership === 'member';
        if ($visible && $includeControls)
        {
            $sections[] = [
                'label' => $this->l10n->t('Sprechstunden'),
                'controls' => [$this->l10n->t('Ich habe jetzt Sprechstunde')],
            ];
            $sections[] = [
                'label' => $this->l10n->t('Einzelfälle'),
                'controls' => [$this->l10n->t('Einzelfall anlegen')],
            ];
            $sections[] = ['label' => $this->l10n->t('Monatsgespräch'), 'controls' => []];
            if ($this->groups->isAdmin($uid))
            {
                $sections[] = ['label' => $this->l10n->t('Einstellungen'), 'controls' => []];
            }
        }

        return [
            'visible' => $visible,
            'sections' => $sections,
            'complete' => !$visible || !$includeControls,
        ];
    }
}
