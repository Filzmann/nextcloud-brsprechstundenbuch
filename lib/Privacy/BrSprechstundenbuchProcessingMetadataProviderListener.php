<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Privacy;

use OCA\FlzDataProtection\PublicApi\V1\RegisterProcessingMetadataProvidersEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

final class BrSprechstundenbuchProcessingMetadataProviderListener implements IEventListener {
    public function __construct(private BrSprechstundenbuchProcessingMetadataProvider $provider) {}

    public function handle(Event $event): void {
        if ($event instanceof RegisterProcessingMetadataProvidersEvent) {
            $event->register($this->provider);
        }
    }
}
