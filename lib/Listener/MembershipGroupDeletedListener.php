<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Listener;

use OCA\BrSprechstundenbuch\Service\MembershipSettings;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Group\Events\GroupDeletedEvent;

/** Preserve the retention pause even when a group identifier is recreated. */
final class MembershipGroupDeletedListener implements IEventListener
{
    public function __construct(private MembershipSettings $settings)
    {
    }

    public function handle(Event $event): void
    {
        if ($event instanceof GroupDeletedEvent)
        {
            $this->settings->groupDeleted($event->getGroup()->getGID());
        }
    }
}
