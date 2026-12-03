<?php

declare(strict_types=1);

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Service\TagKonfigurationService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;

    // Default: ohne gespeicherten Wert liefern beide Listen die Start-Vorschläge
    $config = new FakeAppConfig();
    $service = new TagKonfigurationService($config);
    $listen = $service->listen();
    if ($listen !== ['eintrag' => ['DPA', 'Einzelfall', 'ToDo'], 'fall' => ['DPA', 'Einzelfall', 'ToDo']])
    {
        throw new RuntimeException('Default-Taglisten müssen DPA/Einzelfall/ToDo sein: ' . json_encode($listen));
    }

    // Speichern: Roundtrip mit Trim + Dedupe; fehlende Liste behält den bisherigen Stand
    $neu = $service->speichern(['eintrag' => [' X ', 'X', 'Y'], 'fall' => ['Z']]);
    if ($neu !== ['eintrag' => ['X', 'Y'], 'fall' => ['Z']])
    {
        throw new RuntimeException('Speichern muss trimmen und deduplizieren: ' . json_encode($neu));
    }
    if ($service->listen() !== $neu)
    {
        throw new RuntimeException('Gespeicherte Taglisten müssen wieder auslesbar sein.');
    }
    $partiell = $service->speichern(['eintrag' => ['A']]);
    if ($partiell !== ['eintrag' => ['A'], 'fall' => ['Z']])
    {
        throw new RuntimeException('Partielles Speichern muss die andere Liste behalten: ' . json_encode($partiell));
    }

    // Negativ: ungültige Listen dürfen nicht gespeichert werden
    $ungueltig = [
        ['eintrag' => 'kein-array'],
        ['eintrag' => [str_repeat('x', 33)]],
        ['fall' => array_fill(0, 101, 't')],
        ['eintrag' => ['ok', 42]],
    ];
    foreach ($ungueltig as $bad)
    {
        try
        {
            $service->speichern($bad);
            throw new RuntimeException('Ungültige Tagliste muss InvalidArgumentException werfen: ' . json_encode($bad));
        }
        catch (InvalidArgumentException $e)
        {
        }
    }
    if ($service->listen() !== $partiell)
    {
        throw new RuntimeException('Abgelehnte Taglisten dürfen den gespeicherten Stand nicht verändern.');
    }

    // Vorschläge: konfigurierte Liste zuerst, verwendete Werte ohne Duplikat angehängt
    $service2 = new TagKonfigurationService(new FakeAppConfig());
    $v = $service2->vorschlaege('eintrag', ['DPA', 'Used', '']);
    if ($v !== ['DPA', 'Einzelfall', 'ToDo', 'Used'])
    {
        throw new RuntimeException('Vorschläge müssen konfigurierte zuerst + verwendete ohne Duplikat liefern: ' . json_encode($v));
    }

    echo "TagKonfigurationServiceTest: OK\n";
}
