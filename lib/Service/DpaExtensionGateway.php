<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use OCA\FlzDpa\PublicApi\V1\Contract;
use OCA\FlzDpa\PublicApi\V1\DpaExtensionProvider;
use OCP\App\IAppManager;
use OCP\Server;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Fail-closed Consumer des öffentlichen V1-Vertrags „dpa-extension" von
 * flz_dpa: erfasst eine DPA-Verlängerung („bitte um weitere Absicherung
 * ergänzen") direkt im offenen Fall der betroffenen Assistenzkraft.
 * Fehlende/deaktivierte Provider-App, inkompatible Vertragsversion oder jeder
 * fachliche Fehler liefern null — ein gültiger Standalone-Zustand ohne
 * DPA-Verlängerung.
 */
class DpaExtensionGateway
{
    private const PROVIDER_APP_ID = 'flz_dpa';

    public function __construct(
        private IAppManager $apps,
        private LoggerInterface $logger,
    )
    {
    }

    /**
     * @return array{case_id:int,revision:int,applies_month:string,note:string}|null
     */
    public function requestExtension(string $employeeUid, string $note): ?array
    {
        try
        {
            if (!$this->apps->isEnabledForUser(self::PROVIDER_APP_ID))
            {
                return null;
            }
            if (!class_exists(Contract::class) || !Contract::supports(Contract::VERSION))
            {
                return null;
            }
            if (!class_exists(DpaExtensionProvider::class))
            {
                return null;
            }
            $provider = Server::get(DpaExtensionProvider::class);
            if (!$provider instanceof DpaExtensionProvider)
            {
                return null;
            }
            $result = $provider->requestExtension($employeeUid, $note);
            return is_array($result) ? $result : null;
        }
        catch (Throwable $error)
        {
            $this->logger->warning('DPA-Verlängerung nicht verfügbar', [
                'app' => 'brsprechstundenbuch',
                'provider' => self::PROVIDER_APP_ID,
                'contract' => DpaExtensionProvider::CONTRACT,
                'exceptionClass' => $error::class,
            ]);
            return null;
        }
    }
}
