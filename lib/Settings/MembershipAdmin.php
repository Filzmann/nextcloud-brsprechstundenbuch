<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Settings;

use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCA\BrSprechstundenbuch\Service\BrSprechstundenbuchDemoPackService;
use OCA\BrSprechstundenbuch\Service\GremiendatenRetentionSettings;
use OCA\BrSprechstundenbuch\Service\MembershipSettings;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IGroupManager;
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
        private IGroupManager $groupManager,
        private ?BrSprechstundenbuchDemoPackService $demoPack = null,
    )
    {
    }

    public function getForm(): TemplateResponse
    {
        $status = $this->request->getParam('membership_status');
        $retentionStatus = $this->request->getParam('retention_status');
        $retentionConfigStatus = $this->request->getParam('retention_config_status');
        $membership = $this->settings->state();
        return new TemplateResponse(Application::APP_ID, 'partials/frontend/settings-membership', [
            'membership' => $membership,
            'groupOptions' => $this->groupOptions((string)($membership['group_id'] ?? '')),
            'save_url' => $this->url->linkToRoute(Application::APP_ID . '.membership_admin.save'),
            'resume_url' => $this->url->linkToRoute(Application::APP_ID . '.membership_admin.resume'),
            'retention' => $this->retentionSettings->read(),
            'retention_save_url' => $this->url->linkToRoute(Application::APP_ID . '.membership_admin.save_retention'),
            'membership_status' => in_array($status, ['saved', 'invalid'], true) ? $status : '',
            'retention_status' => in_array($retentionStatus, ['resumed', 'blocked', 'forbidden', 'unauthorized'], true) ? $retentionStatus : '',
            'retention_config_status' => in_array($retentionConfigStatus, ['saved', 'invalid'], true) ? $retentionConfigStatus : '',
            'demoActive' => $this->demoPack?->isActive() ?? false,
            'demo_install_url' => $this->url->linkToRoute(Application::APP_ID . '.demo_admin.install'),
            'demo_cleanup_url' => $this->url->linkToRoute(Application::APP_ID . '.demo_admin.cleanup'),
        ]);
    }

    /**
     * Alle Nextcloud-Gruppen als Combobox-Optionen; eine gespeicherte, aber nicht mehr
     * existierende Gruppe bleibt als deaktivierte Option sichtbar.
     * @return list<array{groupId:string,label:string,exists:bool}>
     */
    private function groupOptions(string $configured): array
    {
        $options = [];
        foreach ($this->groupManager->search('', 500, 0) as $group) {
            $gid = (string)$group->getGID();
            $options[$gid] = ['groupId' => $gid, 'label' => $gid, 'exists' => true];
        }
        ksort($options);
        if ($configured !== '' && !isset($options[$configured])) {
            $options[$configured] = ['groupId' => $configured, 'label' => $configured, 'exists' => false];
        }
        return array_values($options);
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
