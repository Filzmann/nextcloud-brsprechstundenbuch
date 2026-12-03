<?php

declare(strict_types=1);

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\AppInfo\Application;
    use OCA\BrSprechstundenbuch\Capability\TagPoolCapability;
    use OCA\BrSprechstundenbuch\Service\TagKonfigurationService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;

    // Capability veröffentlicht den gemeinsamen Tag-Pool öffentlich (z. B. für künftige Protokolle)
    $cap = new TagPoolCapability(new TagKonfigurationService(new FakeAppConfig()));
    $caps = $cap->getCapabilities();
    if (!isset($caps['brsprechstundenbuch']['tag_pool']) || $caps['brsprechstundenbuch']['tag_pool'] !== ['DPA', 'Einzelfall', 'ToDo'])
    {
        throw new RuntimeException('Capability muss den Default-Pool liefern: ' . json_encode($caps));
    }
    $config = new FakeAppConfig();
    $config->setValueString(Application::APP_ID, 'tag_pool_v1', (string)json_encode(['Protokoliert', 'X']));
    $caps2 = (new TagPoolCapability(new TagKonfigurationService($config)))->getCapabilities();
    if (($caps2['brsprechstundenbuch']['tag_pool'] ?? null) !== ['Protokoliert', 'X'])
    {
        throw new RuntimeException('Capability muss den konfigurierten Pool liefern: ' . json_encode($caps2));
    }

    echo "TagPoolCapabilityTest: OK\n";
}
