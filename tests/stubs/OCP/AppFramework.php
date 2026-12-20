<?php

declare(strict_types=1);

// Gemeinsame OCP-AppFramework-Stubs für Unit-Tests (guarded, damit pro Datei
// eigene Spezial-Stubs weiterhin möglich bleiben).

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
    if (!class_exists(Http::class)) {
        final class Http {
            public const STATUS_OK = 200;
            public const STATUS_CREATED = 201;
            public const STATUS_BAD_REQUEST = 400;
            public const STATUS_UNAUTHORIZED = 401;
            public const STATUS_FORBIDDEN = 403;
            public const STATUS_CONFLICT = 409;
            public const STATUS_UNPROCESSABLE_ENTITY = 422;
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
    if (!class_exists(TemplateResponse::class)) {
        class TemplateResponse {
            public function __construct(private string $appId, private string $template, private array $params = []) {}
            public function getParams(): array { return $this->params; }
            public function getTemplateName(): string { return $this->template; }
        }
    }
    if (!class_exists(DataDownloadResponse::class)) {
        class DataDownloadResponse {
            public function __construct(private string $data, private string $fileName, private string $contentType, private int $status = 200, private array $headers = []) {}
            public function render(): string { return $this->data; }
            public function getFileName(): string { return $this->fileName; }
            public function getContentType(): string { return $this->contentType; }
            public function getStatus(): int { return $this->status; }
        }
    }
}

namespace OCP\AppFramework\Bootstrap {
    if (!interface_exists(IBootstrap::class)) { interface IBootstrap {} }
    if (!interface_exists(IBootContext::class)) { interface IBootContext {} }
    if (!interface_exists(IRegistrationContext::class)) { interface IRegistrationContext { public function registerCapability(string $class): void; } }
}

namespace OCP {
    if (!class_exists(Util::class)) {
        final class Util {
            public static array $scripts = [];
            public static array $styles = [];
            public static function addScript(string $app, string $file): void { self::$scripts[] = $app . '/' . $file; }
            public static function addStyle(string $app, string $file): void { self::$styles[] = $app . '/' . $file; }
        }
    }
}
