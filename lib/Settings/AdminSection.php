<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Settings;

use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Settings\IIconSection;

/** Zweck: Eigenen, nur für Nextcloud-Admins sichtbaren Einstellungsabschnitt registrieren. */
final class AdminSection implements IIconSection
{
    public function __construct(
        private IURLGenerator $url,
        private IL10N $l10n,
    )
    {
    }

    public function getIcon(): string
    {
        return $this->url->imagePath(Application::APP_ID, 'app.svg');
    }

    public function getID(): string
    {
        return Application::APP_ID;
    }

    public function getName(): string
    {
        return $this->l10n->t('BR-Sprechstundenbuch');
    }

    public function getPriority(): int
    {
        return 89;
    }
}
