<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Listener;

use OCA\BrSprechstundenbuch\Service\SuiteMenuGateway;
use OCP\App\IAppManager;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IL10N;
use OCP\INavigationManager;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;

/**
 * Standalone-Menüeintrag ohne LocalBase (neue Apps dürfen LocalBase nicht nutzen):
 * bewusst lokaler, OCP-only Listener. Registriert den lokalisierten Namen nur,
 * wenn OrgSuite für das Konto nicht aktiv ist oder der öffentliche
 * SuiteMenuCapability-Vertrag (orgsuite, Simon 2026-12-01) ein deaktiviertes
 * Suite-Menü (menu_enabled === false) oder eine menu_apps-Liste der BR-Suite
 * ohne die eigene App-ID meldet. Navigation erteilt keine Rechte.
 *
 * @template-implements IEventListener<LoadAdditionalEntriesEvent>
 */
final class StandaloneNavigationListener implements IEventListener {
    public const ORDER = 89;
    private const SUITE_APP_ID = 'orgsuite';
    private const APP_ID = 'brsprechstundenbuch';

    public function __construct(
        private IUserSession $userSession,
        private IAppManager $appManager,
        private INavigationManager $navigation,
        private IURLGenerator $url,
        private IL10N $l10n,
        private SuiteMenuGateway $suiteMenu,
    ) {}

    public function handle(Event $event): void {
        if (!$event instanceof LoadAdditionalEntriesEvent) {
            return;
        }

        $user = $this->userSession->getUser();
        if ($user === null) {
            return;
        }

        // If orgsuite is NOT enabled for this user, show our own navigation entry
        if (!$this->appManager->isEnabledForUser(self::SUITE_APP_ID, $user)) {
            $this->registerStandaloneEntry();
            return;
        }

        // OrgSuite IS enabled for this user: read the PUBLIC SuiteMenuCapability
        // contract via SuiteMenuGateway. A missing or broken capability
        // (old orgsuite version) keeps the default below (no own entry).
        $menu = $this->suiteMenu->suiteMenu();
        if ($menu !== null) {
            if ($menu['menu_enabled'] === false) {
                $this->registerStandaloneEntry();
                return;
            }
            // menu_apps fallback: suite menu enabled but our own app id missing
            // from the published BR targets (e.g. catalog not yet updated) —
            // register our own entry so the app does not silently disappear.
            if ($menu['menu_apps_br'] !== null && !in_array(self::APP_ID, $menu['menu_apps_br'], true)) {
                $this->registerStandaloneEntry();
                return;
            }
        }

        // Default: orgsuite is enabled and handles navigation itself
    }

    private function registerStandaloneEntry(): void {
        $this->navigation->add(fn(): array => [
            'id' => 'brsprechstundenbuch',
            'type' => INavigationManager::TYPE_APPS,
            'app' => 'brsprechstundenbuch',
            'href' => $this->url->linkToRoute('brsprechstundenbuch.page.index'),
            'icon' => $this->url->imagePath('brsprechstundenbuch', 'app.svg'),
            'name' => $this->l10n->t('BR-Sprechstundenbuch'),
            'order' => self::ORDER,
        ]);
    }
}
