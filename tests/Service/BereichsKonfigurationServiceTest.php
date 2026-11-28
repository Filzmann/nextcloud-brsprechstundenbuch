<?php

declare(strict_types=1);

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\AppInfo\Application;
    use OCA\BrSprechstundenbuch\Service\BereichsKonfigurationService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;

    // Default: ohne gespeicherten Wert sind alle 7 Bereiche aktiv
    $config = new FakeAppConfig();
    $service = new BereichsKonfigurationService($config);
    if ($service->activeBereiche() !== SprechstundenService::BEREICHE) {
        throw new RuntimeException('Default muss alle Bereiche liefern.');
    }

    // Roundtrip: Speichern einer Teilmenge, Lesen in Kanon-Reihenfolge
    $saved = $service->setActiveBereiche(['todo', 'tel', 'unbekannt']);
    if ($saved !== ['tel', 'todo']) {
        throw new RuntimeException('Speichern muss unbekannte Werte filtern und Kanon-Reihenfolge liefern: ' . json_encode($saved));
    }
    if ($service->activeBereiche() !== ['tel', 'todo']) {
        throw new RuntimeException('Lesen muss den gespeicherten Wert liefern.');
    }
    if (($config->values[Application::APP_ID . '/' . BereichsKonfigurationService::CONFIG_KEY] ?? null) !== '["tel","todo"]') {
        throw new RuntimeException('AppConfig-Wert muss als JSON persistiert sein.');
    }

    // Negativ: leere Menge ist fachlich unzulässig
    try {
        $service->setActiveBereiche([]);
        throw new RuntimeException('Leere Bereichsmenge darf nicht gespeichert werden.');
    } catch (InvalidArgumentException) {
    }
    try {
        $service->setActiveBereiche(['unbekannt']);
        throw new RuntimeException('Nur-unbekannte Werte dürfen nicht gespeichert werden.');
    } catch (InvalidArgumentException) {
    }

    // Ungültige gespeicherte Werte fallen auf den Default zurück (kein Deny von Einträgen durch kaputte Config)
    $config->values[Application::APP_ID . '/' . BereichsKonfigurationService::CONFIG_KEY] = '{kaputt';
    if ($service->activeBereiche() !== SprechstundenService::BEREICHE) {
        throw new RuntimeException('Ungültiges JSON muss auf den Default zurückfallen.');
    }
    $config->values[Application::APP_ID . '/' . BereichsKonfigurationService::CONFIG_KEY] = '["unbekannt"]';
    if ($service->activeBereiche() !== SprechstundenService::BEREICHE) {
        throw new RuntimeException('Nur-unbekannte gespeicherte Werte müssen auf den Default zurückfallen.');
    }
    $config->values[Application::APP_ID . '/' . BereichsKonfigurationService::CONFIG_KEY] = '"post"';
    if ($service->activeBereiche() !== SprechstundenService::BEREICHE) {
        throw new RuntimeException('Skalarer gespeicherter Wert muss auf den Default zurückfallen.');
    }

    echo "BereichsKonfigurationServiceTest: OK\n";
}
