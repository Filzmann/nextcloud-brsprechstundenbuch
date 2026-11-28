<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Controller;

use InvalidArgumentException;
use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCA\BrSprechstundenbuch\Service\SprechstundenAccessDeniedException;
use OCA\BrSprechstundenbuch\Service\SprechstundenDuplicateException;
use OCA\BrSprechstundenbuch\Service\SprechstundenService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

final class ApiController extends Controller
{
    public function __construct(
        IRequest $request,
        private IUserSession $userSession,
        private SprechstundenService $sprechstunden,
    )
    {
        parent::__construct(Application::APP_ID, $request);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function list(): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        try
        {
            return new JSONResponse(['sprechstunden' => $this->sprechstunden->listVisible($uid)]);
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
    }

    #[NoAdminRequired]
    public function create(): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        $date = $this->request->getParam('date');
        if (!is_string($date) || $date === '')
        {
            return new JSONResponse(['error' => 'Das Datum muss im Format JJJJ-MM-TT angegeben werden.'], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        try
        {
            $sprechstunde = $this->sprechstunden->create($uid, $date);
            return new JSONResponse(['sprechstunde' => $sprechstunde], Http::STATUS_CREATED);
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
        catch (SprechstundenDuplicateException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_CONFLICT);
        }
        catch (InvalidArgumentException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
    }

    #[NoAdminRequired]
    public function delete(int $id): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        try
        {
            $this->sprechstunden->delete($uid, $id);
            return new JSONResponse(['ok' => true]);
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function listEntries(int $id): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        try
        {
            return new JSONResponse(['eintraege' => $this->sprechstunden->listEntries($uid, $id)]);
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
    }

    #[NoAdminRequired]
    public function createEntry(int $id): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        try
        {
            $entry = $this->sprechstunden->addEntry($uid, $id, $this->request->getParams());
            return new JSONResponse(['eintrag' => $entry], Http::STATUS_CREATED);
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
        catch (InvalidArgumentException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function listFaelle(int $id): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        try
        {
            return new JSONResponse(['faelle' => $this->sprechstunden->listFaelle($uid, $id)]);
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
    }

    #[NoAdminRequired]
    public function createFall(int $id): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        try
        {
            $fall = $this->sprechstunden->createFall($uid, $id, $this->request->getParams());
            return new JSONResponse(['fall' => $fall], Http::STATUS_CREATED);
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
        catch (InvalidArgumentException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function listAllFaelle(): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        try
        {
            return new JSONResponse(['faelle' => $this->sprechstunden->listAllFaelle($uid)]);
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
    }

    #[NoAdminRequired]
    public function updateFall(int $id): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        try
        {
            $fall = $this->sprechstunden->updateFall($uid, $id, $this->request->getParams());
            return new JSONResponse(['fall' => $fall]);
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
        catch (InvalidArgumentException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
    }

    #[NoAdminRequired]
    public function setFallStatus(int $id): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        $status = $this->request->getParam('status');
        if (!is_string($status))
        {
            return new JSONResponse(['error' => 'Der Status ist nicht zulässig.'], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        try
        {
            $fall = $this->sprechstunden->setFallStatus($uid, $id, $status);
            return new JSONResponse(['fall' => $fall]);
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
        catch (InvalidArgumentException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
    }

    private function currentUid(): ?string
    {
        $user = $this->userSession->getUser();
        return $user?->getUID();
    }
}
