<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Controller;

use DateTimeImmutable;
use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCA\BrSprechstundenbuch\Service\BereichsKonfigurationService;
use OCA\BrSprechstundenbuch\Service\SprechstundenAccessDeniedException;
use OCA\BrSprechstundenbuch\Service\SprechstundenService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

final class PageController extends Controller
{
    /** sichtbare Labels der Anlässe */
    public const ANLASS_LABELS = [
        'regel' => 'Reguläre Sprechstunde',
        'br_sitzung' => 'Nachbereitung der BR-Sitzung',
        'sonstiges' => 'Sonstiger Anlass',
    ];

    public function __construct(
        IRequest $request,
        private IUserSession $userSession,
        private SprechstundenService $sprechstunden,
        private BereichsKonfigurationService $bereiche,
        private \OCA\BrSprechstundenbuch\Service\TagKonfigurationService $tagKonfig,
        private IGroupManager $groups,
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
        $vorschlaege = ['beteiligte' => [], 'tags' => []];
        $isAdmin = false;
        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        $defaultSlot = SprechstundenService::defaultSlotForDate($today);
        $oeffnen = $this->request->getParam('oeffnen');
        $oeffnenId = is_string($oeffnen) && ctype_digit($oeffnen) ? (int)$oeffnen : null;
        if ($uid !== null)
        {
            $isAdmin = $this->groups->isAdmin($uid);
            try
            {
                foreach ($this->sprechstunden->listVisible($uid) as $sprechstunde)
                {
                    $sprechstunde['eintraege'] = $this->sprechstunden->listEntries($uid, (int)$sprechstunde['id']);
                    $sprechstunde['can_edit'] = $this->sprechstunden->canEdit($uid, (int)$sprechstunde['id']);
                    $sprechstunde['is_ersteller'] = ($sprechstunde['member_uid'] ?? null) === $uid;
                    $sprechstunden[] = $sprechstunde;
                }
                $faelle = $this->sprechstunden->listAllFaelle($uid);
                $vorschlaege = $this->sprechstunden->vorschlaege($uid);
                $vorschlaege['tags'] = $this->tagKonfig->vorschlaege('eintrag', $vorschlaege['tags']);
                $vorschlaege['fall_tags'] = $this->tagKonfig->vorschlaege('fall', $this->sprechstunden->listAllFallTags());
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
            'alle_bereiche' => $this->bereiche->allBereiche(),
            'bereich_labels' => $this->bereiche->labels(),
            'bereichs_liste' => $this->bereichsListeMitAnzahlen(),
            'is_admin' => $isAdmin,
            'vorschlaege' => $vorschlaege,
            'tag_vorschlaege' => $this->tagKonfig->listen(),
            'today' => $today,
            'default_slot' => $defaultSlot,
            'anlass_labels' => self::ANLASS_LABELS,
            'oeffnen_id' => $oeffnenId,
        ]);
    }

    /** @return list<array{key: string, label: string, anzahl_eintraege: int}> */
    private function bereichsListeMitAnzahlen(): array
    {
        $counts = $this->bereiche->anzahlEintraegeProBereich();
        $liste = [];
        foreach ($this->bereiche->konfiguration() as $b)
        {
            $liste[] = ['key' => $b['key'], 'label' => $b['label'], 'anzahl_eintraege' => $counts[$b['key']] ?? 0];
        }
        return $liste;
    }
}
