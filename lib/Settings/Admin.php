<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Settings;

use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCA\BrSprechstundenbuch\Service\BereichsKonfigurationService;
use OCA\BrSprechstundenbuch\Service\SprechstundenService;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\Settings\ISettings;
use OCP\Util;

/** Zweck: Bereichskonfiguration (aktive Bereiche der Sprechstunde) im Nextcloud-Adminbereich. */
final class Admin implements ISettings
{
    public function __construct(
        private BereichsKonfigurationService $bereiche,
    )
    {
    }

    public function getForm(): TemplateResponse
    {
        Util::addScript(Application::APP_ID, 'l10n');
        Util::addScript(Application::APP_ID, 'admin');
        Util::addStyle(Application::APP_ID, 'app');
        return new TemplateResponse(Application::APP_ID, 'admin', [
            'alle_bereiche' => SprechstundenService::BEREICHE,
            'aktive_bereiche' => $this->bereiche->activeBereiche(),
        ]);
    }

    public function getSection(): string
    {
        return Application::APP_ID;
    }

    public function getPriority(): int
    {
        return 50;
    }
}
