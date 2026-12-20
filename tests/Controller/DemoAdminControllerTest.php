<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IRequest::class)) {
        interface IRequest { public function getParam(string $key, $default = null); }
    }
    if (!interface_exists(IUserSession::class)) {
        interface IUserSession { public function getUser(): ?IUser; }
    }
}

namespace OCP\AppFramework {
    if (!class_exists(Controller::class)) {
        abstract class Controller {
            protected \OCP\IRequest $request;
            public function __construct(string $appId, \OCP\IRequest $request) { $this->request = $request; }
        }
    }
    if (!class_exists(Http::class)) {
        final class Http {
            public const STATUS_BAD_REQUEST = 400;
            public const STATUS_FORBIDDEN = 403;
            public const STATUS_INTERNAL_SERVER_ERROR = 500;
        }
    }
}

namespace OCP\AppFramework\Http {
    if (!class_exists(JSONResponse::class)) {
        class JSONResponse {
            public function __construct(private $data = [], private int $status = 200) {}
            public function getData() { return $this->data; }
            public function getStatus(): int { return $this->status; }
        }
    }
}

namespace Psr\Log {
    if (!interface_exists(LoggerInterface::class)) {
        interface LoggerInterface { public function error(string|\Stringable $message, array $context = []): void; }
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Controller\DemoAdminController;
    use OCA\BrSprechstundenbuch\Service\BrSprechstundenbuchDemoPackService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeGroupManager;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeUser;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeUserManager;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\Service\DemoAccountProvisioningService;
    use OCP\AppFramework\Http;
    use OCP\IRequest;
    use OCP\IUser;
    use OCP\IUserSession;
    use Psr\Log\LoggerInterface;

    $request = new class implements IRequest {
        public function getParam(string $key, $default = null) { return $default; }
    };
    $adminUser = new FakeUser('admin-test');
    $session = new class($adminUser) implements IUserSession {
        public function __construct(private ?IUser $user) {}
        public function setUser(?IUser $user): void { $this->user = $user; }
        public function getUser(): ?IUser { return $this->user; }
    };
    $groups = new FakeGroupManager();
    $groups->admins['admin-test'] = true;
    $logger = new class implements LoggerInterface {
        public array $errors = [];
        public function error(string|\Stringable $message, array $context = []): void { $this->errors[] = (string)$message; }
    };
    $store = new InMemorySprechstundenStore();
    $users = new FakeUserManager();
    $config = new FakeAppConfig();
    $pack = new BrSprechstundenbuchDemoPackService(new DemoAccountProvisioningService($users, $groups, $config), $store, $config);
    $controller = new DemoAdminController($request, $session, $groups, $pack, $logger);

    // 400: unbestätigt / manipulierte Bestätigung — ohne Mutation.
    foreach ([false, null, 'true', '1', 1, []] as $bad) {
        $response = $controller->install($bad);
        if ($response->getStatus() !== Http::STATUS_BAD_REQUEST || count($store->rows) !== 0 || $pack->isActive()) {
            throw new RuntimeException('Unbestätigte install()-Anfrage muss mit HTTP 400 ohne Mutation abgewiesen werden.');
        }
        $response = $controller->cleanup($bad);
        if ($response->getStatus() !== Http::STATUS_BAD_REQUEST || $users->get('flz-demo-sprechstunde-br') !== null) {
            throw new RuntimeException('Unbestätigte cleanup()-Anfrage muss mit HTTP 400 ohne Mutation abgewiesen werden.');
        }
    }

    // 200: bestätigte Admin-Installation.
    $ok = $controller->install(true);
    if ($ok->getStatus() !== 200 || count($store->listForMember('flz-demo-sprechstunde-br')) !== 2 || !$pack->isActive() || $users->get('flz-demo-sprechstunde-br') === null) {
        throw new RuntimeException('Bestätigte Admin-Installation muss HTTP 200 liefern und den Demo-Pack installieren.');
    }
    $okCleanup = $controller->cleanup(true);
    if ($okCleanup->getStatus() !== 200 || count($store->rows) !== 0 || $pack->isActive() || $users->get('flz-demo-sprechstunde-br') !== null) {
        throw new RuntimeException('Bestätigtes Admin-Cleanup muss HTTP 200 liefern und den Demo-Pack aufräumen.');
    }

    // 403: Nicht-Admin — auch mit bestätigter Anfrage keine Mutation.
    $groups->admins = [];
    foreach ([true, false] as $confirmed) {
        $forbiddenInstall = $controller->install($confirmed);
        if ($forbiddenInstall->getStatus() !== Http::STATUS_FORBIDDEN || count($store->rows) !== 0) {
            throw new RuntimeException('Nicht-Admin muss bei install() mit HTTP 403 ohne Mutation abgewiesen werden.');
        }
        $forbiddenCleanup = $controller->cleanup($confirmed);
        if ($forbiddenCleanup->getStatus() !== Http::STATUS_FORBIDDEN || $users->get('flz-demo-sprechstunde-br') !== null) {
            throw new RuntimeException('Nicht-Admin muss bei cleanup() mit HTTP 403 ohne Mutation abgewiesen werden.');
        }
    }
    // 403: nicht angemeldet.
    $session->setUser(null);
    if ($controller->install(true)->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('Nicht angemeldeter Nutzer muss mit HTTP 403 abgewiesen werden.');
    }
    $session->setUser($adminUser);
    $groups->admins['admin-test'] = true;

    // 500: interne Fehler ohne technische Details in der Antwort, nur im Log.
    // Fremdkonto, das nicht als Demokonto registriert ist, provoziert den Abbruch im Provisioning-Preflight.
    $users->createUser('flz-demo-sprechstunde-br', 'fremd');
    $failed = $controller->install(true);
    if ($failed->getStatus() !== Http::STATUS_INTERNAL_SERVER_ERROR) {
        throw new RuntimeException('Interner Fehler muss HTTP 500 liefern.');
    }
    if (str_contains(json_encode($failed->getData()), 'registriert') || count($logger->errors) !== 1) {
        throw new RuntimeException('Fehlerdetails dürfen nur im Serverlog, nicht in der API-Antwort landen.');
    }

    echo "DemoAdminControllerTest: OK\n";
}
