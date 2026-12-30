<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Controller;

use InvalidArgumentException;
use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCA\BrSprechstundenbuch\Service\AnhangService;
use OCA\BrSprechstundenbuch\Service\KalenderEventException;
use OCA\BrSprechstundenbuch\Service\KalenderTerminService;
use OCA\BrSprechstundenbuch\Service\SprechstundenAccessDeniedException;
use OCA\BrSprechstundenbuch\Service\SprechstundenDuplicateException;
use OCA\BrSprechstundenbuch\Service\SprechstundenPdfService;
use OCA\BrSprechstundenbuch\Permission\SprechstundenbuchCapabilityService;
use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
use OCA\BrSprechstundenbuch\Service\SprechstundenService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserManager;
use OCP\IUserSession;

final class ApiController extends Controller
{
    private SprechstundenbuchCapabilityService $capabilities;

    public function __construct(
        IRequest $request,
        private IUserSession $userSession,
        private SprechstundenService $sprechstunden,
        private AnhangService $anhaenge,
        private KalenderTerminService $kalenderTermine,
        private SprechstundenPdfService $pdfExport,
        private IUserManager $userManager,
        private SprechstundenAccessService $access,
        ?SprechstundenbuchCapabilityService $capabilities = null,
    )
    {
        parent::__construct(Application::APP_ID, $request);
        $this->capabilities = $capabilities ?? new SprechstundenbuchCapabilityService($access, $sprechstunden);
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
            if (!$this->capabilities->canRead($uid))
            {
                return new JSONResponse(['error' => 'Nur BR-Mitglieder dürfen das Sprechstundenbuch lesen.'], Http::STATUS_FORBIDDEN);
            }
            $rows = $this->sprechstunden->listVisible($uid);
            foreach ($rows as $i => $row)
            {
                $rows[$i]['can_edit'] = $this->sprechstunden->canEdit($uid, (int)$row['id']);
                $rows[$i]['can_edit_own'] = $this->capabilities->canWriteOwn($uid, (int)$row['id']);
                $rows[$i]['can_edit_invited'] = $this->capabilities->canWriteInvited($uid, (int)$row['id']);
                $rows[$i]['can_invite'] = $this->capabilities->canInvite($uid, (int)$row['id']);
            }
            return new JSONResponse(['sprechstunden' => $rows]);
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
        // Datumsvorgabe ist der aktuelle Tag; ausführendes BR-Mitglied ist der eingeloggte Nutzer.
        $date = $this->request->getParam('date');
        if ($date !== null && !is_string($date))
        {
            return new JSONResponse(['error' => 'Das Datum muss im Format JJJJ-MM-TT angegeben werden.'], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        $options = $this->request->getParams();
        unset($options['date'], $options['_route']);
        try
        {
            $sprechstunde = $this->sprechstunden->create($uid, is_string($date) && $date !== '' ? $date : null, $options);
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

    /**
     * MoG-Liste (Monatsgespräch): alle markierten Einträge und Einzelfälle
     * als Vorbereitung auf das Monatsgespräch zwischen BR und GF.
     */
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function listMog(): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        try
        {
            return new JSONResponse($this->sprechstunden->listMog($uid));
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
    }

    #[NoAdminRequired]
    public function setEntryMog(int $id): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        $mog = $this->request->getParam('mog');
        if (!is_bool($mog))
        {
            return new JSONResponse(['error' => 'Der MoG-Wert muss true oder false sein.'], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        try
        {
            $entry = $this->sprechstunden->setEntryMog($uid, $id, $mog);
            return new JSONResponse(['eintrag' => $entry]);
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
    }

    #[NoAdminRequired]
    public function setFallMog(int $id): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        $mog = $this->request->getParam('mog');
        if (!is_bool($mog))
        {
            return new JSONResponse(['error' => 'Der MoG-Wert muss true oder false sein.'], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        try
        {
            $fall = $this->sprechstunden->setFallMog($uid, $id, $mog);
            return new JSONResponse(['fall' => $fall]);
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

    /**
     * Abschluss einer Sprechstunde: danach sind Inhaltsänderungen gesperrt,
     * additive Korrekturen bleiben zulässig. Nur Ersteller/Bearbeiter.
     */
    #[NoAdminRequired]
    public function closeSprechstunde(int $id): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        $date = $this->request->getParam('abgeschlossen_am');
        if (!is_string($date) || $date === '')
        {
            return new JSONResponse(['error' => 'Das Abschlussdatum ist nicht zulässig.'], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        try
        {
            $sprechstunde = $this->sprechstunden->closeSprechstunde($uid, $id, $date);
            return new JSONResponse(['sprechstunde' => $sprechstunde]);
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

    /**
     * Additive Korrektur an einem Eintrag: bewahrt den Originaltext und hängt
     * die Korrektur mit Akteur und Zeitpunkt nachvollziehbar an.
     */
    #[NoAdminRequired]
    public function appendCorrection(int $id): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        $text = $this->request->getParam('text');
        if (!is_string($text))
        {
            return new JSONResponse(['error' => 'Die Korrektur ist ungültig oder zu lang.'], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        try
        {
            $eintrag = $this->sprechstunden->appendEntryCorrection($uid, $id, $text);
            return new JSONResponse(['eintrag' => $eintrag]);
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

    /** Ordnet einen Eintrag idempotent einer Fallakte zu. */
    #[NoAdminRequired]
    public function assignEntryToFall(int $id): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        $eintragId = $this->request->getParam('eintrag_id');
        if ($eintragId !== null && !is_numeric($eintragId))
        {
            return new JSONResponse(['error' => 'Die Eintrags-ID ist nicht zulässig.'], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        $sprechstundenId = $this->request->getParam('sprechstunden_id');
        if ($sprechstundenId !== null && !is_numeric($sprechstundenId))
        {
            return new JSONResponse(['error' => 'Die Sprechstunden-ID ist nicht zulässig.'], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        if ($eintragId === null && $sprechstundenId === null)
        {
            return new JSONResponse(['error' => 'Es muss ein Eintrag oder eine Sprechstunde verknüpft werden.'], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        try
        {
            $fall = $this->sprechstunden->assignEntryToFall($uid, $eintragId !== null ? (int)$eintragId : null, $id, $sprechstundenId !== null ? (int)$sprechstundenId : null);
            return new JSONResponse(['fall' => $fall]);
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
    }

    /** Mit der Fallakte verknüpfte Einträge (lesend). */
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function listFallEntries(int $id): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        try
        {
            return new JSONResponse([
                'eintraege' => $this->sprechstunden->listFallEntries($uid, $id),
                'verlauf' => $this->sprechstunden->listFallVerlauf($uid, $id),
            ]);
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
    }

    #[NoAdminRequired]
    public function addBearbeiter(int $id): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        $editorUid = $this->request->getParam('uid');
        if (!is_string($editorUid) || trim($editorUid) === '')
        {
            return new JSONResponse(['error' => 'Der Bearbeiter fehlt.'], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        if (!$this->capabilities->canInvite($uid, $id))
        {
            return new JSONResponse(['error' => 'Nur der Ersteller darf Bearbeiter einladen.'], Http::STATUS_FORBIDDEN);
        }
        try
        {
            $editor = $this->sprechstunden->inviteEditor($uid, $id, $editorUid);
            return new JSONResponse(['bearbeiter' => $editor], Http::STATUS_CREATED);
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
    public function removeBearbeiter(int $id, string $uid): JSONResponse
    {
        $current = $this->currentUid();
        if ($current === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        try
        {
            $this->sprechstunden->removeEditor($current, $id, $uid);
            return new JSONResponse(['ok' => true]);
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
    public function addAnhang(int $id): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        $file = $this->request->getUploadedFile('file');
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_file($file['tmp_name']))
        {
            return new JSONResponse(['error' => 'Es wurde keine Datei übertragen.'], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        // Größenlimit vor dem Einlesen in den Speicher prüfen (DoS-Schutz).
        $declaredSize = $file['size'] ?? 0;
        $actualSize = filesize($file['tmp_name']);
        if ((is_int($declaredSize) && $declaredSize > AnhangService::MAX_SIZE) || ($actualSize !== false && $actualSize > AnhangService::MAX_SIZE))
        {
            return new JSONResponse(['error' => 'Die Datei ist zu groß (maximal 25 MB).'], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        $content = file_get_contents($file['tmp_name']);
        if ($content === false)
        {
            return new JSONResponse(['error' => 'Die Datei konnte nicht gelesen werden.'], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        try
        {
            $anhang = $this->anhaenge->addAnhang(
                $uid,
                $id,
                is_string($file['name'] ?? null) ? $file['name'] : 'datei',
                is_string($file['type'] ?? null) ? $file['type'] : 'application/octet-stream',
                $content,
            );
            return new JSONResponse(['anhang' => $anhang], Http::STATUS_CREATED);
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
    public function getAnhang(int $id): DataDownloadResponse|JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        try
        {
            $anhang = $this->anhaenge->getAnhang($uid, $id);
            return new DataDownloadResponse(
                $anhang['content'],
                (string)$anhang['meta']['file_name'],
                (string)$anhang['meta']['mime_type'],
            );
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
    }

    #[NoAdminRequired]
    public function removeAnhang(int $id): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        try
        {
            $this->anhaenge->removeAnhang($uid, $id);
            return new JSONResponse(['ok' => true]);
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
    public function updateEntry(int $id): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        try
        {
            $entry = $this->sprechstunden->updateEntry($uid, $id, $this->request->getParams());
            return new JSONResponse(['eintrag' => $entry]);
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
    public function deleteEntry(int $id): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        try
        {
            $this->sprechstunden->deleteEntry($uid, $id);
            return new JSONResponse(['ok' => true]);
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function vorschlaege(): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        try
        {
            $vorschlaege = $this->sprechstunden->vorschlaege($uid);
            // eine kanonische Quelle: Pool + verwendete Tags aller Sprechstunden
            $vorschlaege['tags'] = $this->sprechstunden->alleTags();
            return new JSONResponse($vorschlaege);
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
    }

    /**
     * Volltextsuche über alle Sprechstunden („wann war das nochmal mit …“):
     * GET /api/suche?q=… liefert Treffer gruppiert pro Sprechstunde.
     */
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function suche(): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        $q = $this->request->getParam('q');
        if (!is_string($q))
        {
            return new JSONResponse(['error' => 'Der Suchbegriff ist nicht zulässig.'], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        try
        {
            return new JSONResponse(['treffer' => $this->sprechstunden->suche($uid, $q)]);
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

    /**
     * PDF-Export der Ereignisse einer Sprechstunde (alle oder nur wichtige):
     * GET /api/sprechstunden/{id}/export/pdf?modus=alle|wichtig liefert den Download.
     */
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function exportPdf(int $id): DataDownloadResponse|JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        $modus = $this->request->getParam('modus', SprechstundenPdfService::MODUS_ALLE);
        if (!is_string($modus))
        {
            return new JSONResponse(['error' => 'Der Export-Modus ist nicht zulässig.'], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
        try
        {
            $pdf = $this->pdfExport->exportForSprechstunde($uid, $id, $modus);
            return new DataDownloadResponse($pdf['content'], $pdf['filename'], $pdf['contentType']);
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
    public function listKalender(): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        try
        {
            return new JSONResponse(['kalender' => $this->kalenderTermine->listCalendars($uid)]);
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
    }

    #[NoAdminRequired]
    public function createKalendertermin(int $id): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        try
        {
            $result = $this->kalenderTermine->createFromEntry($uid, $id, $this->request->getParams());
            return new JSONResponse($result, Http::STATUS_CREATED);
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
        catch (KalenderEventException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_GATEWAY);
        }
        catch (InvalidArgumentException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
    }

    /**
     * DPA-Verlängerung als Sprechstundeneintrag (Eintragsart dpa_veraengerung):
     * POST /api/sprechstunden/{id}/eintraege/dpa-verlaengerung mit as_uid, notiz
     * (optional bereich). Erfasst die Verlängerung über den öffentlichen
     * flz_dpa-V1-Vertrag im offenen Fall der Assistenzkraft; fail-closed 422,
     * wenn kein offener Fall existiert oder flz_dpa nicht verfügbar ist.
     */
    #[NoAdminRequired]
    public function createDpaVerlaengerung(int $id): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        $params = $this->request->getParams();
        try
        {
            $entry = $this->sprechstunden->addDpaVerlaengerung(
                $uid,
                $id,
                (string)($params['as_uid'] ?? ''),
                (string)($params['notiz'] ?? ''),
                isset($params['bereich']) && is_string($params['bereich']) && $params['bereich'] !== '' ? $params['bereich'] : null,
            );
            return new JSONResponse(['eintrag' => $entry], Http::STATUS_CREATED);
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
        catch (InvalidArgumentException | \DomainException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
        }
    }

    /**
     * BR-only Nutzersuche für die Assistenzkraft-Suche der DPA-Verlängerung:
     * GET /api/users?q=… liefert uid + Anzeigename (max. 20 Treffer).
     */
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function userSearch(): JSONResponse
    {
        $uid = $this->currentUid();
        if ($uid === null)
        {
            return new JSONResponse(['error' => 'Nicht angemeldet.'], Http::STATUS_UNAUTHORIZED);
        }
        try
        {
            $this->sprechstunden->assertBrMembership($uid);
        }
        catch (SprechstundenAccessDeniedException $e)
        {
            return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
        }
        $q = trim((string)$this->request->getParam('q', ''));
        if ($q === '')
        {
            return new JSONResponse(['users' => []]);
        }
        $users = [];
        foreach ($this->userManager->search($q, 20) as $user)
        {
            $users[] = ['uid' => $user->getUID(), 'displayName' => $user->getDisplayName()];
        }
        return new JSONResponse(['users' => $users]);
    }

    private function currentUid(): ?string
    {
        $user = $this->userSession->getUser();
        return $user?->getUID();
    }
}
