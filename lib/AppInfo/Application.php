<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\AppInfo;

use OCA\BrSprechstundenbuch\Listener\SuiteViewListener;
use OCA\OrgSuite\PublicApi\V1\RegisterSuiteViewProvidersEvent;
use OCA\BrSprechstundenbuch\Capability\TagPoolCapability;
use OCA\BrSprechstundenbuch\Listener\DemoContentStateChangedListener;
use OCA\BrSprechstundenbuch\Listener\StandaloneNavigationListener;
use OCA\BrSprechstundenbuch\Permission\BrSprechstundenbuchPermissionChangeHandlerListener;
use OCA\BrSprechstundenbuch\Permission\BrSprechstundenbuchPermissionProviderListener;
use OCA\BrSprechstundenbuch\Privacy\BrSprechstundenbuchPersonalDataProviderListener;
use OCA\BrSprechstundenbuch\Privacy\BrSprechstundenbuchProcessingMetadataProviderListener;
use OCA\BrSprechstundenbuch\Repository\AnhangStorage;
use OCA\BrSprechstundenbuch\Repository\AppDataAnhangStorage;
use OCA\BrSprechstundenbuch\Repository\DbSprechstundenStore;
use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;
use OCA\FlzDataProtection\PublicApi\V1\RegisterPersonalDataProvidersEvent;
use OCA\FlzDataProtection\PublicApi\V1\RegisterProcessingMetadataProvidersEvent;
use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionChangeHandlersEvent;
use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionProvidersEvent;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\Event\DemoContentStateChangedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;

final class Application extends App implements IBootstrap
{
    public const APP_ID = 'brsprechstundenbuch';

    public function __construct(array $urlParams = [])
    {
        require_once dirname(__DIR__, 2) . '/vendor/flz-shared/php/vendor/autoload.php';
        parent::__construct(self::APP_ID, $urlParams);
    }

    public function register(IRegistrationContext $context): void
    {
        $context->registerEventListener(RegisterSuiteViewProvidersEvent::class, SuiteViewListener::class);
        $context->registerCapability(\OCA\BrSprechstundenbuch\Capability\ProductFamilyCapability::class);
        $context->registerCapability(TagPoolCapability::class);
        $context->registerServiceAlias(SprechstundenStore::class, DbSprechstundenStore::class);
        $context->registerServiceAlias(AnhangStorage::class, AppDataAnhangStorage::class);
        $context->registerEventListener(LoadAdditionalEntriesEvent::class, StandaloneNavigationListener::class);
        $context->registerEventListener(RegisterProcessingMetadataProvidersEvent::class, BrSprechstundenbuchProcessingMetadataProviderListener::class);
        $context->registerEventListener(RegisterPersonalDataProvidersEvent::class, BrSprechstundenbuchPersonalDataProviderListener::class);
        $context->registerEventListener(RegisterPermissionProvidersEvent::class, BrSprechstundenbuchPermissionProviderListener::class);
        $context->registerEventListener(RegisterPermissionChangeHandlersEvent::class, BrSprechstundenbuchPermissionChangeHandlerListener::class);
        // Gemeinsamer Demo-Content-Vertrag V1 (DC-01): zentraler Aktiv-/Deaktivierungs-Status wird app-eigen abgebildet.
        $context->registerEventListener(DemoContentStateChangedEvent::class, DemoContentStateChangedListener::class);
    }

    public function boot(IBootContext $context): void
    {
    }
}
