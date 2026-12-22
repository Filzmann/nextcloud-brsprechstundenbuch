<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Listener;

use OCA\BrSprechstundenbuch\PublicApi\V1\Contract;
use OCA\BrSprechstundenbuch\Service\SuiteViewProvider;
use OCA\OrgSuite\PublicApi\V1\RegisterSuiteViewProvidersEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUser;
use OCP\Server;

/** @implements IEventListener<RegisterSuiteViewProvidersEvent> */
final class SuiteViewListener implements IEventListener
{
    public function handle(Event $event): void
    {
        if ($event instanceof RegisterSuiteViewProvidersEvent && Contract::supports($event->contractVersion()))
        {
            $event->register(Contract::APP_ID, $this);
        }
    }

    /** Die Berechtigungsdienste erst bei der gezielten Abfrage dieser App laden. */
    public function __invoke(IUser $target, bool $includeControls): array
    {
        return Server::get(SuiteViewProvider::class)->view($target, $includeControls);
    }
}
