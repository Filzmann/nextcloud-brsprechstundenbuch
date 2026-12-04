<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager { public function isInGroup($uid, $gid): bool; }
    }
}

namespace OCP\AppFramework\Utility {
    if (!interface_exists(ITimeFactory::class)) {
        interface ITimeFactory { public function getTime(): int; }
    }
}

namespace Psr\Log {
    if (!interface_exists(LoggerInterface::class)) {
        interface LoggerInterface { public function info($message, array $context = []): void; }
    }
}

namespace OCP\BackgroundJob {
    if (!class_exists(Job::class)) {
        abstract class Job {
            public function __construct(protected \OCP\AppFramework\Utility\ITimeFactory $time) {}
            abstract protected function run($argument): void;
            public function executePublic(): void { $this->run(null); }
        }
    }
    if (!class_exists(TimedJob::class)) {
        abstract class TimedJob extends Job {
            protected int $interval = 0;
            public function setInterval(int $interval): void { $this->interval = $interval; }
            public function getInterval(): int { return $this->interval; }
        }
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\BackgroundJob\RetentionJob;
    use OCA\BrSprechstundenbuch\Service\GremiendatenRetentionSettings;
    use OCA\BrSprechstundenbuch\Service\RetentionService;
    use OCP\AppFramework\Utility\ITimeFactory;

    $time = new class implements ITimeFactory {
        public function getTime(): int { return 1800000000; }
    };
    // echter Service über leerem Store: Lauf muss fehlerfrei durchlaufen
    $config = new \OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig();
    $store = new \OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore();
    $retention = new RetentionService(
        new \OCA\BrSprechstundenbuch\Service\SprechstundenAccessService(
            new class extends \OCA\BrSprechstundenbuch\Service\BrRoleGateway {
                public function __construct() {}
                public function snapshot(): ?\OCA\BrSprechstundenbuch\Service\BrMembershipSnapshot { return null; }
            },
            new class implements \OCP\IGroupManager {
                public function isInGroup($uid, $gid): bool { return false; }
            },
        ),
        $store,
        $config,
        new \OCA\BrSprechstundenbuch\Service\MembershipLock(new \OCA\BrSprechstundenbuch\Tests\Support\FakeLockingProvider(), $config),
        $time,
        new class implements \Psr\Log\LoggerInterface {
            public function info($message, array $context = []): void {}
        },
        new \OCA\BrSprechstundenbuch\Service\AnhangLifecycleService($store, new \OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage()),
        new GremiendatenRetentionSettings($config),
    );
    $job = new RetentionJob($time, $retention);
    if ($job->getInterval() !== 86400) {
        throw new RuntimeException('RetentionJob muss täglich laufen.');
    }
    $job->executePublic();

    $info = (string)file_get_contents(dirname(__DIR__, 2) . '/appinfo/info.xml');
    // NC 33-35: IRegistrationContext hat kein registerBackgroundJob; der Job
    // wird ausschließlich über info.xml <background-jobs> registriert.
    if (!str_contains($info, '<job>OCA\\BrSprechstundenbuch\\BackgroundJob\\RetentionJob</job>')) {
        throw new RuntimeException('Der RetentionJob muss über info.xml <background-jobs> registriert sein (NC 33-35).');
    }
    $application = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/AppInfo/Application.php');
    if (str_contains($application, 'registerBackgroundJob')) {
        throw new RuntimeException('Application.php darf registerBackgroundJob nicht aufrufen; NC 33-35 kennen die Methode nicht (500er bei der App-Registrierung).');
    }

    echo "RetentionJobTest: OK\n";
}
