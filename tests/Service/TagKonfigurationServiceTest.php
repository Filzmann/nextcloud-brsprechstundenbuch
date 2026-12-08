<?php

declare(strict_types=1);

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\AppInfo\Application;
    use OCA\BrSprechstundenbuch\Service\TagKonfigurationService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;

    // Default: ohne gespeicherten Wert ist der gemeinsame Pool DPA/Einzelfall/ToDo
    $config = new FakeAppConfig();
    $service = new TagKonfigurationService($config);
    if ($service->pool() !== ['DPA', 'Einzelfall', 'ToDo'])
    {
        throw new RuntimeException('Default-Tag-Pool muss DPA/Einzelfall/ToDo sein: ' . json_encode($service->pool()));
    }

    // Legacy-Migration (nur lesend): getrennte Listen {eintrag, fall} werden zum gemeinsamen Pool gemergt
    $legacyConfig = new FakeAppConfig();
    $legacyConfig->setValueString(Application::APP_ID, 'tag_vorschlaege_v1', (string)json_encode(['eintrag' => ['A', 'B'], 'fall' => ['B', 'C']]));
    $legacyService = new TagKonfigurationService($legacyConfig);
    if ($legacyService->pool() !== ['A', 'B', 'C'])
    {
        throw new RuntimeException('Legacy-Listen muessen zum gemeinsamen Pool gemergt werden: ' . json_encode($legacyService->pool()));
    }
    // Neuer Key gewinnt gegen Legacy
    $legacyConfig->setValueString(Application::APP_ID, 'tag_pool_v1', (string)json_encode(['X']));
    if ($legacyService->pool() !== ['X'])
    {
        throw new RuntimeException('tag_pool_v1 muss Vorrang vor dem Legacy-Key haben.');
    }

    // Speichern: Roundtrip mit Trim + Dedupe im neuen Key
    $neu = $service->speichernPool([' X ', 'X', 'Y']);
    if ($neu !== ['X', 'Y'])
    {
        throw new RuntimeException('speichernPool muss trimmen und deduplizieren: ' . json_encode($neu));
    }
    if ($service->pool() !== $neu)
    {
        throw new RuntimeException('Gespeicherter Tag-Pool muss wieder auslesbar sein.');
    }
    if ($config->getValueString(Application::APP_ID, 'tag_pool_v1', '') === '')
    {
        throw new RuntimeException('Pool muss unter tag_pool_v1 persistiert werden.');
    }

    // Negativ: ungültige Werte duerfen nicht gespeichert werden
    $ungueltig = [
        'kein-array',
        [str_repeat('x', 33)],
        array_fill(0, 101, 't'),
        ['ok', 42],
    ];
    foreach ($ungueltig as $bad)
    {
        if (!is_array($bad))
        {
            try { $service->speichernPool($bad); throw new RuntimeException('Nicht-Array muss Typfehler werfen.'); }
            catch (TypeError $e) {}
            continue;
        }
        try
        {
            $service->speichernPool($bad);
            throw new RuntimeException('Ungültiger Tag-Pool muss InvalidArgumentException werfen: ' . json_encode($bad));
        }
        catch (InvalidArgumentException $e)
        {
        }
    }
    if ($service->pool() !== $neu)
    {
        throw new RuntimeException('Abgelehnte Pools duerfen den gespeicherten Stand nicht veraendern.');
    }

    // Vorschläge: Pool zuerst, verwendete Werte (Einträge + Fälle) ohne Duplikat angehängt
    $service2 = new TagKonfigurationService(new FakeAppConfig());
    $v = $service2->vorschlaege(['DPA', 'Used', '']);
    if ($v !== ['DPA', 'Einzelfall', 'ToDo', 'Used'])
    {
        throw new RuntimeException('Vorschläge müssen Pool + verwendete ohne Duplikat liefern: ' . json_encode($v));
    }

    // mergeIntoPool: manuell angelegte Tags landen in der Tag-Verwaltung (Pool)
    $cfg3 = new FakeAppConfig();
    $svc3 = new TagKonfigurationService($cfg3);
    $merged = $svc3->mergeIntoPool(['Stress', 'DPA', '  NeuTag  ', '', 42, str_repeat('x', 33)]);
    if ($merged !== ['DPA', 'Einzelfall', 'ToDo', 'Stress', 'NeuTag'])
    {
        throw new RuntimeException('mergeIntoPool muss neue Tags trimmen und anhängen, Duplikate/leere/ungültige überspringen: ' . json_encode($merged));
    }
    if ($svc3->pool() !== $merged)
    {
        throw new RuntimeException('mergeIntoPool muss den Pool persistieren.');
    }
    // erneuter Merge ohne Änderung: idempotent, schreibt nicht unnötig
    $cfg3->setValueString(Application::APP_ID, 'tag_pool_v1', (string)json_encode($merged));
    $again = $svc3->mergeIntoPool(['Stress', 'NeuTag']);
    if ($again !== $merged)
    {
        throw new RuntimeException('mergeIntoPool muss idempotent sein: ' . json_encode($again));
    }
    // Limit MAX_LIST (100) wird nicht überschritten
    $cfg4 = new FakeAppConfig();
    $cfg4->setValueString(Application::APP_ID, 'tag_pool_v1', (string)json_encode(array_map(static fn(int $i): string => 't' . $i, range(1, 100))));
    $svc4 = new TagKonfigurationService($cfg4);
    $capped = $svc4->mergeIntoPool([' Ueberschreitung ']);
    if (count($capped) !== 100 || in_array('Ueberschreitung', $capped, true))
    {
        throw new RuntimeException('mergeIntoPool darf MAX_LIST nicht überschreiten.');
    }

    echo "TagKonfigurationServiceTest: OK\n";
}
