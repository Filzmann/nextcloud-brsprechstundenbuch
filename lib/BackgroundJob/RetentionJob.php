<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\BackgroundJob;

use OCA\BrSprechstundenbuch\Service\RetentionService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

/** Täglicher Retention-Lauf: Löschung 1 Jahr nach BR-Amtszeitende (siehe RetentionService). */
final class RetentionJob extends TimedJob
{
    public function __construct(
        ITimeFactory $time,
        private RetentionService $retention,
    )
    {
        parent::__construct($time);
        $this->setInterval(86400);
    }

    protected function run($argument): void
    {
        $this->retention->run();
    }
}
