<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Settings;

use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCA\BrSprechstundenbuch\Service\GremiendatenRetentionSettings;
use OCA\BrSprechstundenbuch\Service\MembershipSettings;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\Settings\ISettings;

/** Eigene native Adminmaske auch vor dem ersten fachlichen Gruppenzugriff. */
final class MembershipAdmin implements ISettings
{
    public function __construct(
        private MembershipSettings $settings,
        private GremiendatenRetentionSettings $retentionSettings,
        private IURLGenerator $url,
        private IRequest $request,
    )
    {
    }

    public function getForm(): TemplateResponse
    {
        $status = $this->request->getParam('membership_status');
        $retentionStatus = $this->request->getParam('retention_status');
        $retentionConfigStatus = $this->request->getParam('retention_config_status');
        return new TemplateResponse(Application::APP_ID, 'settings-membership', [
            'membership' => $this->settings->state(),
            'save_url' => $this->url->linkToRoute(Application::APP_ID . '.membership_admin.save'),
            'resume_url' => $this->url->linkToRoute(Application::APP_ID . '.membership_admin.resume'),
            'retention' => $this->retentionSettings->read(),
            'retention_save_url' => $this->url->linkToRoute(Application::APP_ID . '.membership_admin.save_retention'),
            'membership_status' => in_array($status, ['saved', 'invalid'], true) ? $status : '',
            'retention_status' => in_array($retentionStatus, ['resumed', 'blocked', 'forbidden', 'unauthorized'], true) ? $retentionStatus : '',
            'retention_config_status' => in_array($retentionConfigStatus, ['saved', 'invalid'], true) ? $retentionConfigStatus : '',
        ]);
    }

    public function getSection(): string
    {
        return Application::APP_ID;
    }

    public function getPriority(): int
    {
        return 10;
    }
}
