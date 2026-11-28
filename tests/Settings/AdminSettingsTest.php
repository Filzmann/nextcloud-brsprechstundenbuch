<?php

declare(strict_types=1);

namespace OCP\Settings {
    if (!interface_exists(ISettings::class)) {
        interface ISettings {
            public function getForm();
            public function getSection(): string;
            public function getPriority(): int;
        }
    }
    if (!interface_exists(IIconSection::class)) {
        interface IIconSection {
            public function getIcon(): string;
            public function getID(): string;
            public function getName(): string;
            public function getPriority(): int;
        }
    }
}

namespace OCP {
    if (!interface_exists(IURLGenerator::class)) {
        interface IURLGenerator { public function imagePath(string $app, string $file): string; }
    }
}

namespace OCP\AppFramework\Http {
    if (!class_exists(TemplateResponse::class)) {
        class TemplateResponse {
            public function __construct(private string $appId, private string $template, private array $params = []) {}
            public function getParams(): array { return $this->params; }
            public function getTemplateName(): string { return $this->template; }
        }
    }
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

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\AppInfo\Application;
    use OCA\BrSprechstundenbuch\Service\BereichsKonfigurationService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenService;
    use OCA\BrSprechstundenbuch\Settings\Admin;
    use OCA\BrSprechstundenbuch\Settings\AdminSection;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeL10N;
    use OCP\IURLGenerator;

    // Admin-Settings rendert das Admin-Template mit allen + aktiven Bereichen und lädt l10n/admin.js
    $config = new FakeAppConfig();
    $config->setValueString(Application::APP_ID, BereichsKonfigurationService::CONFIG_KEY, '["tel"]');
    $settings = new Admin(new BereichsKonfigurationService($config));
    $form = $settings->getForm();
    if ($form->getTemplateName() !== 'admin') {
        throw new RuntimeException('Admin-Settings müssen das Template "admin" rendern.');
    }
    $params = $form->getParams();
    if ($params['alle_bereiche'] !== SprechstundenService::BEREICHE || $params['aktive_bereiche'] !== ['tel']) {
        throw new RuntimeException('Template-Parameter müssen alle/aktive Bereiche enthalten.');
    }
    if ($settings->getSection() !== Application::APP_ID || !is_int($settings->getPriority())) {
        throw new RuntimeException('Section/Priority fehlen.');
    }

    // AdminSection registriert ID, Name (l10n) und Icon
    $url = new class implements IURLGenerator {
        public function imagePath(string $app, string $file): string { return $app . '/img/' . $file; }
    };
    $section = new AdminSection($url, new FakeL10N());
    if ($section->getID() !== Application::APP_ID || $section->getIcon() !== Application::APP_ID . '/img/app.svg' || $section->getName() === '') {
        throw new RuntimeException('AdminSection muss ID, Icon und Namen liefern.');
    }

    // info.xml registriert beide Settings-Klassen
    $info = (string)file_get_contents(dirname(__DIR__, 2) . '/appinfo/info.xml');
    if (!str_contains($info, '<admin>OCA\\BrSprechstundenbuch\\Settings\\Admin</admin>')
        || !str_contains($info, '<admin-section>OCA\\BrSprechstundenbuch\\Settings\\AdminSection</admin-section>')) {
        throw new RuntimeException('info.xml muss Admin-Settings und Admin-Section registrieren.');
    }

    echo "AdminSettingsTest: OK\n";
}
