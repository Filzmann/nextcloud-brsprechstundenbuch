<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Settings;

use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Settings\IIconSection;

final class MembershipSection implements IIconSection
{
    public function __construct(private IL10N $l10n, private IURLGenerator $url)
    {
    }

    public function getID(): string
    {
        return Application::APP_ID;
    }

    public function getName(): string
    {
        return $this->l10n->t('Sprechstunden');
    }

    public function getPriority(): int
    {
        return 60;
    }

    public function getIcon(): string
    {
        return $this->url->imagePath(Application::APP_ID, 'app.svg');
    }
}
