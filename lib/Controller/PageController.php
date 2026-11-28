<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Controller;

use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCA\BrSprechstundenbuch\Service\BereichsKonfigurationService;
use OCA\BrSprechstundenbuch\Service\SprechstundenAccessDeniedException;
use OCA\BrSprechstundenbuch\Service\SprechstundenService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IUserSession;

final class PageController extends Controller
{
    public function __construct(
        IRequest $request,
        private IUserSession $userSession,
        private SprechstundenService $sprechstunden,
        private BereichsKonfigurationService $bereiche,
    )
    {
        parent::__construct(Application::APP_ID, $request);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function index(): TemplateResponse
    {
        $user = $this->userSession->getUser();
        $uid = $user?->getUID();
        $zugriff = false;
        $sprechstunden = [];
        $faelle = [];
        if ($uid !== null)
        {
            try
            {
                foreach ($this->sprechstunden->listVisible($uid) as $sprechstunde)
                {
                    $sprechstunde['eintraege'] = $this->sprechstunden->listEntries($uid, (int)$sprechstunde['id']);
                    $sprechstunden[] = $sprechstunde;
                }
                $faelle = $this->sprechstunden->listAllFaelle($uid);
                $zugriff = true;
            }
            catch (SprechstundenAccessDeniedException)
            {
                $zugriff = false;
            }
        }
        return new TemplateResponse(Application::APP_ID, 'index', [
            'zugriff' => $zugriff,
            'current_uid' => $uid,
            'sprechstunden' => $sprechstunden,
            'faelle' => $faelle,
            'aktive_bereiche' => $this->bereiche->activeBereiche(),
        ]);
    }
}
