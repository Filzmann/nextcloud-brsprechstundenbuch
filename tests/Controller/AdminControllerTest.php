<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IRequest::class)) {
        interface IRequest { public function getParam(string $key, $default = null); }
    }
    if (!interface_exists(IUser::class)) {
        interface IUser { public function getUID(): string; }
    }
    if (!interface_exists(IUserSession::class)) {
        interface IUserSession { public function getUser(): ?IUser; }
    }
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager { public function isAdmin(string $uid): bool; }
    }
}

namespace OCP\AppFramework {
    if (!class_exists(App::class)) {
        class App {
            public function __construct(protected string $appId, array $urlParams = []) {}
        }
    }
    if (!class_exists(Controller::class)) {
        abstract class Controller {
            protected \OCP\IRequest $request;
            public function __construct(string $appId, \OCP\IRequest $request) { $this->request = $request; }
        }
    }
}

namespace OCP\AppFramework\Bootstrap {
    if (!interface_exists(IBootstrap::class)) { interface IBootstrap {} }
    if (!interface_exists(IBootContext::class)) { interface IBootContext {} }
    if (!interface_exists(IRegistrationContext::class)) { interface IRegistrationContext {} }
}

namespace OCP\AppFramework {
    if (!class_exists(Http::class)) {
        final class Http {
            public const STATUS_UNAUTHORIZED = 401;
            public const STATUS_FORBIDDEN = 403;
            public const STATUS_UNPROCESSABLE_ENTITY = 422;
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

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Controller\AdminController;
    use OCA\BrSprechstundenbuch\Service\BereichsKonfigurationService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCP\AppFramework\Http;
    use OCP\IGroupManager;
    use OCP\IRequest;
    use OCP\IUser;
    use OCP\IUserSession;

    $requestWith = static function (array $params): IRequest {
        return new class($params) implements IRequest {
            public function __construct(private array $params) {}
            public function getParam(string $key, $default = null) { return $this->params[$key] ?? $default; }
        };
    };
    $userWith = static function (?string $uid): IUserSession {
        return new class($uid) implements IUserSession {
            public function __construct(private ?string $uid) {}
            public function getUser(): ?IUser {
                if ($this->uid === null) return null;
                return new class($this->uid) implements IUser {
                    public function __construct(private string $uid) {}
                    public function getUID(): string { return $this->uid; }
                };
            }
        };
    };
    $groupsWith = static function (array $admins): IGroupManager {
        return new class($admins) implements IGroupManager {
            public function __construct(private array $admins) {}
            public function isAdmin(string $uid): bool { return in_array($uid, $this->admins, true); }
        };
    };
    $controllerWith = static function (?string $uid, array $admins, array $params, FakeAppConfig $config) use ($requestWith, $userWith, $groupsWith): AdminController {
        return new AdminController($requestWith($params), $userWith($uid), $groupsWith($admins), new BereichsKonfigurationService($config));
    };

    // Positiv: Admin liest und setzt Bereiche
    $config = new FakeAppConfig();
    $admin = $controllerWith('admin', ['admin'], [], $config);
    $list = $admin->listBereiche();
    if ($list->getStatus() !== 200 || $list->getData()['aktive_bereiche'] !== SprechstundenService::BEREICHE) {
        throw new RuntimeException('Admin-List muss Default-Bereiche liefern.');
    }
    $set = $controllerWith('admin', ['admin'], ['bereiche' => ['tel', 'post']], $config)->setBereiche();
    if ($set->getStatus() !== 200 || $set->getData()['aktive_bereiche'] !== ['post', 'tel']) {
        throw new RuntimeException('Admin-Set muss Kanon-Reihenfolge liefern: ' . json_encode($set->getData()));
    }

    // Negativ: Nicht-Admin erhält 403 und es ändert sich nichts
    $config2 = new FakeAppConfig();
    $nonAdmin = $controllerWith('bob', ['admin'], ['bereiche' => ['tel']], $config2);
    if ($nonAdmin->setBereiche()->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('Nicht-Admin muss 403 erhalten.');
    }
    if ($nonAdmin->listBereiche()->getStatus() !== Http::STATUS_FORBIDDEN) {
        throw new RuntimeException('Nicht-Admin darf Bereiche nicht lesen.');
    }
    if ($config2->values !== []) {
        throw new RuntimeException('Verweigertes Setzen hat AppConfig verändert.');
    }

    // Negativ: nicht angemeldet erhält 401
    $anon = $controllerWith(null, ['admin'], ['bereiche' => ['tel']], new FakeAppConfig());
    if ($anon->setBereiche()->getStatus() !== Http::STATUS_UNAUTHORIZED) {
        throw new RuntimeException('Anonymer Aufruf muss 401 liefern.');
    }

    // Negativ: fehlende/ungültige Bereichsliste und leere Menge → 422
    $admin2 = $controllerWith('admin', ['admin'], [], $config);
    if ($admin2->setBereiche()->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY) {
        throw new RuntimeException('Fehlende Bereichsliste muss 422 liefern.');
    }
    $admin3 = $controllerWith('admin', ['admin'], ['bereiche' => 'tel'], $config);
    if ($admin3->setBereiche()->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY) {
        throw new RuntimeException('Skalare Bereichsliste muss 422 liefern.');
    }
    $admin4 = $controllerWith('admin', ['admin'], ['bereiche' => []], $config);
    if ($admin4->setBereiche()->getStatus() !== Http::STATUS_UNPROCESSABLE_ENTITY) {
        throw new RuntimeException('Leere Bereichsmenge muss 422 liefern.');
    }

    echo "AdminControllerTest: OK\n";
}
