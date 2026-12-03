<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Controller;

use InvalidArgumentException;
use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCA\BrSprechstundenbuch\Service\BereichLoeschungErforderlichException;
use OCA\BrSprechstundenbuch\Service\BereichsKonfigurationService;
use OCA\BrSprechstundenbuch\Service\SprechstundenService;
use OCA\BrSprechstundenbuch\Service\TagKonfigurationService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Admin-Endpunkt für die Bereichskonfiguration. Ohne #[NoAdminRequired] ist
 * der Controller frameworkseitig admin-beschränkt; die isAdmin-Prüfung ist
 * zusätzlich explizit und damit testbar (deny by default).
 */
final class AdminController extends Controller
{
    public function __construct(
        IRequest $request,
        private IUserSession $userSession,
        private IGroupManager $groupManager,
        private BereichsKonfigurationService $bereiche,
        private TagKonfigurationService $tagKonfig,
    )
    {
        parent::__construct(Application::APP_ID, $request);
    }

    #[NoCSRFRequired]
    public function listBereiche(): JSONResponse
    {
        $denied = $this->denyNonAdmin();
        if ($denied !== null)
        {
            return $denied;
        }
        return new JSONResponse($this->bereichePayload([]));
    }

    public function setBereiche(): JSONResponse
    {
        $denied = $this->denyNonAdmin();
        if ($denied !== null)
        {
            return $denied;
        }
        $bereiche = $this->request->getParam('bereiche');
        if (!is_array($bereiche))
        {
            return new JSONResponse(['error' => 'Die Bereichsliste fehlt oder ist ungültig.'], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        $loeschungen = $this->request->getParam('loeschungen');
        if (!is_array($loeschungen))
        {
            $loeschungen = [];
        }
        try
        {
            $result = $this->bereiche->speichern($bereiche, $loeschungen);
        }
        catch (BereichLoeschungErforderlichException $e)
        {
            return new JSONResponse([
                'error' => $e->getMessage(),
                'key' => $e->key,
                'label' => $e->label,
                'anzahl_eintraege' => $e->anzahlEintraege,
            ], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        catch (InvalidArgumentException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        return new JSONResponse($this->bereichePayload($result['umgebucht']));
    }

    #[NoCSRFRequired]
    public function listTags(): JSONResponse
    {
        $denied = $this->denyNonAdmin();
        if ($denied !== null)
        {
            return $denied;
        }
        return new JSONResponse(['tag_vorschlaege' => $this->tagKonfig->listen()]);
    }

    public function setTags(): JSONResponse
    {
        $denied = $this->denyNonAdmin();
        if ($denied !== null)
        {
            return $denied;
        }
        $listen = $this->request->getParam('listen');
        if (!is_array($listen))
        {
            return new JSONResponse(['error' => 'Die Taglisten fehlen oder sind ungültig.'], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        try
        {
            $result = $this->tagKonfig->speichern($listen);
        }
        catch (InvalidArgumentException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        return new JSONResponse(['tag_vorschlaege' => $result]);
    }

    /**
     * @param array<string, int> $umgebucht
     * @return array<string, mixed>
     */
    private function bereichePayload(array $umgebucht): array
    {
        $counts = $this->bereiche->anzahlEintraegeProBereich();
        $liste = [];
        foreach ($this->bereiche->konfiguration() as $b)
        {
            $liste[] = [
                'key' => $b['key'],
                'label' => $b['label'],
                'anzahl_eintraege' => $counts[$b['key']] ?? 0,
            ];
        }
        return [
            'alle_bereiche' => SprechstundenService::BEREICHE,
            'aktive_bereiche' => $this->bereiche->activeBereiche(),
            'bereiche' => $liste,
            'archivierte_labels' => $this->bereiche->archivierteLabels(),
            'umgebucht' => $umgebucht,
        ];
    }

    private function denyNonAdmin(): ?JSONResponse
    {
        $user = $this->userSession->getUser();
        $uid = $user?->getUID();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        if (!$this->groupManager->isAdmin($uid))
        {
            return new JSONResponse(['error' => 'Nur Nextcloud-Admins dürfen die Bereichskonfiguration ändern.'], Http::STATUS_FORBIDDEN);
        }
        return null;
    }
}
