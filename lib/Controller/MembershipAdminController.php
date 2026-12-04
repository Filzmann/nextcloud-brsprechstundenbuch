<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Controller;

use InvalidArgumentException;
use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCA\BrSprechstundenbuch\Service\GremiendatenRetentionSettings;
use OCA\BrSprechstundenbuch\Service\MembershipSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;

/** Technische Gruppenkonfiguration ohne fachlichen Vollzugriff für Admins. */
final class MembershipAdminController extends Controller
{
    public function __construct(
        IRequest $request,
        private IUserSession $session,
        private IGroupManager $groups,
        private MembershipSettings $settings,
        private GremiendatenRetentionSettings $retentionSettings,
        private IURLGenerator $url,
    )
    {
        parent::__construct(Application::APP_ID, $request);
    }

    public function save(): JSONResponse|RedirectResponse
    {
        $uid = $this->session->getUser()?->getUID();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        if (!$this->groups->isAdmin($uid))
        {
            return new JSONResponse(['error' => 'Nur Nextcloud-Admins dürfen die Gremiengruppe ändern.'], Http::STATUS_FORBIDDEN);
        }
        $group = $this->request->getParam('member_group_id');
        $status = 'saved';
        try
        {
            if (!is_string($group))
            {
                throw new InvalidArgumentException('Bitte eine vorhandene Nextcloud-Gruppe auswählen.');
            }
            $this->settings->configure($group);
        }
        catch (InvalidArgumentException)
        {
            $status = 'invalid';
        }
        return new RedirectResponse($this->url->linkToRoute('settings.AdminSettings.index', [
            'section' => Application::APP_ID,
            'membership_status' => $status,
        ]));
    }

    public function saveRetention(): JSONResponse|RedirectResponse
    {
        $uid = $this->session->getUser()?->getUID();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        if (!$this->groups->isAdmin($uid))
        {
            return new JSONResponse(['error' => 'Nur Nextcloud-Admins dürfen die Gremiendaten-Aufbewahrung ändern.'], Http::STATUS_FORBIDDEN);
        }
        $status = 'saved';
        try
        {
            $this->retentionSettings->save([
                'mode' => $this->request->getParam('retention_mode'),
                'gremiumsende' => $this->request->getParam('gremiumsende'),
                'pseudonymisieren' => $this->request->getParam('pseudonymisieren') === '1',
            ]);
        }
        catch (InvalidArgumentException)
        {
            $status = 'invalid';
        }
        return new RedirectResponse($this->url->linkToRoute('settings.AdminSettings.index', [
            'section' => Application::APP_ID,
            'retention_config_status' => $status,
        ]));
    }

    /** Der aufgehobene UID-weite Löschpfad kann über diesen Altendpoint nicht freigegeben werden. */
    public function resume(): JSONResponse|RedirectResponse
    {
        $uid = $this->session->getUser()?->getUID();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        if (!$this->groups->isAdmin($uid))
        {
            return new JSONResponse(['error' => 'Nur Nextcloud-Admins dürfen die Aufbewahrung wieder aufnehmen.'], Http::STATUS_FORBIDDEN);
        }
        $status = $this->settings->resume() ? 'resumed' : 'blocked';
        return new RedirectResponse($this->url->linkToRoute('settings.AdminSettings.index', [
            'section' => Application::APP_ID,
            'retention_status' => $status,
        ]));
    }
}
