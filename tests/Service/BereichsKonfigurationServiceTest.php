<?php

declare(strict_types=1);

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\AppInfo\Application;
    use OCA\BrSprechstundenbuch\Service\BereichLoeschungErforderlichException;
    use OCA\BrSprechstundenbuch\Service\BereichsKonfigurationService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;

    $defaults = BereichsKonfigurationService::DEFAULTS;
    $defaultKeys = array_map(static fn(array $b): string => $b['key'], $defaults);
    if ($defaultKeys !== SprechstundenService::BEREICHE) {
        throw new RuntimeException('DEFAULTS-Keys müssen den Kanon-Bereichen entsprechen.');
    }

    // Default: ohne gespeicherten Wert sind alle 7 Bereiche mit Labels aktiv
    $config = new FakeAppConfig();
    $store = new InMemorySprechstundenStore();
    $service = new BereichsKonfigurationService($config, $store);
    if ($service->konfiguration() !== $defaults) {
        throw new RuntimeException('Default-Konfiguration muss alle 7 Bereiche mit Labels liefern: ' . json_encode($service->konfiguration()));
    }
    if ($service->activeBereiche() !== SprechstundenService::BEREICHE) {
        throw new RuntimeException('Default muss alle Bereichs-Keys liefern.');
    }
    if ($service->allBereiche() !== SprechstundenService::BEREICHE) {
        throw new RuntimeException('allBereiche muss die Kanon-Keys liefern.');
    }
    $labels = $service->labels();
    if (($labels['post'] ?? null) !== 'Post' || ($labels['todo'] ?? null) !== 'TODOs') {
        throw new RuntimeException('labels() muss die Default-Labels liefern: ' . json_encode($labels));
    }

    // Legacy-Migration: nur active_bereiche (alt) gesetzt -> v2-Konfig aus Defaults gefiltert
    $config2 = new FakeAppConfig();
    $config2->values[Application::APP_ID . '/' . BereichsKonfigurationService::CONFIG_KEY] = '["tel","todo"]';
    $service2 = new BereichsKonfigurationService($config2, new InMemorySprechstundenStore());
    $keys2 = array_map(static fn(array $b): string => $b['key'], $service2->konfiguration());
    if ($keys2 !== ['tel', 'todo']) {
        throw new RuntimeException('Legacy active_bereiche muss migriert werden: ' . json_encode($keys2));
    }
    if (($service2->labels()['tel'] ?? null) !== 'Telefon') {
        throw new RuntimeException('Legacy-Migration muss Default-Labels übernehmen.');
    }

    // Anlegen: custom Bereich hinzuspeichern (Objekt-Form), Key bleibt, Label neu
    $liste = $defaults;
    $liste[] = ['key' => 'rundgang', 'label' => 'Rundgang'];
    $result = $service->speichern($liste);
    if (array_map(static fn(array $b): string => $b['key'], $result['bereiche']) !== array_merge($defaultKeys, ['rundgang'])) {
        throw new RuntimeException('Anlegen muss den neuen Bereich anhängen: ' . json_encode($result));
    }
    if ($service->activeBereiche() !== array_merge($defaultKeys, ['rundgang'])) {
        throw new RuntimeException('activeBereiche muss den neuen Key enthalten.');
    }
    if (($service->labels()['rundgang'] ?? null) !== 'Rundgang') {
        throw new RuntimeException('labels() muss das Custom-Label liefern.');
    }
    // Legacy-Key wird weiter gepflegt (abwärtskompatibel)
    if (($config->values[Application::APP_ID . '/' . BereichsKonfigurationService::CONFIG_KEY] ?? '') !== (string)json_encode(array_merge($defaultKeys, ['rundgang']))) {
        throw new RuntimeException('Legacy active_bereiche muss synchron geschrieben werden.');
    }

    // Legacy-Stringliste (altes POST-Format) wird akzeptiert und mit Labels versehen
    $service3 = new BereichsKonfigurationService(new FakeAppConfig(), new InMemorySprechstundenStore());
    $res3 = $service3->speichern(['todo', 'tel']);
    if (array_map(static fn(array $b): string => $b['key'], $res3['bereiche']) !== ['tel', 'todo']) {
        throw new RuntimeException('Stringliste muss in Key-Reihenfolge mit Labels gemappt werden: ' . json_encode($res3));
    }

    // Umbenennen: gleicher Key, neues Label — keine Löschung, keine Umbuchung
    $renameListe = array_map(static fn(array $b): array => $b['key'] === 'post' ? ['key' => 'post', 'label' => 'Post & Posteingang'] : $b, $service->konfiguration());
    $resRename = $service->speichern($renameListe);
    if (($service->labels()['post'] ?? null) !== 'Post & Posteingang') {
        throw new RuntimeException('Umbenennen muss das Label aktualisieren.');
    }
    if (array_map(static fn(array $b): string => $b['key'], $resRename['bereiche']) !== array_merge($defaultKeys, ['rundgang'])) {
        throw new RuntimeException('Umbenennen darf die Key-Reihenfolge nicht ändern.');
    }
    if ($resRename['umgebucht'] !== []) {
        throw new RuntimeException('Umbenennen darf keine Einträge umbuchen.');
    }

    // Negativ: leere Liste, Duplikat, ungültiger Key, leeres Label, > MAX
    foreach ([[], [['key' => 'post', 'label' => 'Post'], ['key' => 'post', 'label' => 'Nochmal']], [['key' => 'Böser Key!', 'label' => 'X']], [['key' => 'x', 'label' => '  ']]] as $bad) {
        try {
            $service->speichern($bad);
            throw new RuntimeException('Ungültige Liste darf nicht gespeichert werden: ' . json_encode($bad));
        } catch (InvalidArgumentException) {
        }
    }
    $tooMany = [];
    for ($i = 0; $i <= BereichsKonfigurationService::MAX_BEREICHE; $i++) {
        $tooMany[] = ['key' => 'b' . $i, 'label' => 'B' . $i];
    }
    try {
        $service->speichern($tooMany);
        throw new RuntimeException('Mehr als MAX_BEREICHE darf nicht gespeichert werden.');
    } catch (InvalidArgumentException) {
    }

    // Löschen ohne Einträge: direkt erlaubt, Label wird archiviert
    $res4 = $service->speichern(array_values(array_filter($defaults, static fn(array $b): bool => $b['key'] !== 'fax')));
    if (in_array('fax', array_map(static fn(array $b): string => $b['key'], $res4['bereiche']), true)) {
        throw new RuntimeException('fax darf nach dem Löschen nicht mehr aktiv sein.');
    }
    if (array_key_exists('fax', $service->labels())) {
        throw new RuntimeException('Löschen ohne Einträge darf kein Label archivieren: ' . json_encode($service->labels()));
    }

    // Löschen mit Einträgen OHNE Verfahren -> Exception mit Anzahl (UI muss fragen)
    $store->insertEntry(1, ['bereich' => 'tel', 'kurzinhalt' => 'x']);
    $store->insertEntry(1, ['bereich' => 'tel', 'kurzinhalt' => 'y']);
    $store->insertEntry(1, ['bereich' => 'post', 'kurzinhalt' => 'z']);
    $counts = $service->anzahlEintraegeProBereich();
    if (($counts['tel'] ?? 0) !== 2 || ($counts['post'] ?? 0) !== 1) {
        throw new RuntimeException('anzahlEintraegeProBereich muss stimmen: ' . json_encode($counts));
    }
    $listeOhneTel = array_values(array_filter($service->konfiguration(), static fn(array $b): bool => $b['key'] !== 'tel'));
    try {
        $service->speichern($listeOhneTel);
        throw new RuntimeException('Löschen mit Einträgen ohne Verfahren muss fehlschlagen.');
    } catch (BereichLoeschungErforderlichException $e) {
        if ($e->key !== 'tel' || $e->anzahlEintraege !== 2) {
            throw new RuntimeException('Exception muss Key und Anzahl liefern: ' . json_encode([$e->key, $e->anzahlEintraege]));
        }
    }
    // Zustand unverändert nach dem Fehlschlag
    if (!in_array('tel', $service->activeBereiche(), true)) {
        throw new RuntimeException('Nach fehlgeschlagenem Löschen muss der Bereich aktiv bleiben.');
    }

    // Verfahren "behalten": Einträge bleiben auf dem alten Key, Label archiviert
    $res5 = $service->speichern($listeOhneTel, ['tel' => ['verfahren' => 'behalten']]);
    if (in_array('tel', array_map(static fn(array $b): string => $b['key'], $res5['bereiche']), true)) {
        throw new RuntimeException('tel darf nach behalten-Löschen nicht mehr in der Config sein.');
    }
    if (($service->labels()['tel'] ?? null) !== 'Telefon') {
        throw new RuntimeException('behalten: Label muss archiviert bleiben.');
    }
    $telEntries = array_filter($store->entries[1] ?? [], static fn(array $e): bool => $e['bereich'] === 'tel');
    if (count($telEntries) !== 2) {
        throw new RuntimeException('behalten: Einträge dürfen nicht verschoben werden.');
    }

    // Verfahren "zuordnen": Einträge werden migriert, Umbuchungs-Anzahl geliefert (frische Config, gleicher Store)
    $serviceZ = new BereichsKonfigurationService(new FakeAppConfig(), $store);
    $res6 = $serviceZ->speichern($listeOhneTel, ['tel' => ['verfahren' => 'zuordnen', 'ziel' => 'post']]);
    if (($res6['umgebucht']['tel'] ?? 0) !== 2) {
        throw new RuntimeException('umgebucht muss 2 liefern: ' . json_encode($res6));
    }
    $telLeft = array_filter($store->entries[1] ?? [], static fn(array $e): bool => $e['bereich'] === 'tel');
    $postCount = count(array_filter($store->entries[1] ?? [], static fn(array $e): bool => $e['bereich'] === 'post'));
    if (count($telLeft) !== 0 || $postCount !== 3) {
        throw new RuntimeException('zuordnen: Einträge müssen nach post migriert sein.');
    }

    // Negativ: zuordnen mit ungültigem Ziel
    $store2 = new InMemorySprechstundenStore();
    $store2->insertEntry(1, ['bereich' => 'fax', 'kurzinhalt' => 'x']);
    $service4 = new BereichsKonfigurationService(new FakeAppConfig(), $store2);
    $listeOhneFax = array_values(array_filter($defaults, static fn(array $b): bool => $b['key'] !== 'fax'));
    foreach ([['verfahren' => 'zuordnen', 'ziel' => 'fax'], ['verfahren' => 'zuordnen', 'ziel' => 'gibtsnicht'], ['verfahren' => 'kaputt']] as $badLoeschung) {
        try {
            $service4->speichern($listeOhneFax, ['fax' => $badLoeschung]);
            throw new RuntimeException('Ungültiges Lösch-Verfahren darf nicht durchgehen: ' . json_encode($badLoeschung));
        } catch (InvalidArgumentException) {
        }
    }
    // Einträge unverändert nach den Fehlschlägen
    if (count(array_filter($store2->entries[1], static fn(array $e): bool => $e['bereich'] === 'fax')) !== 1) {
        throw new RuntimeException('Fehlgeschlagene Löschung darf keine Einträge verändern.');
    }

    // Ungültige gespeicherte v2-Config fällt auf Default zurück
    $config5 = new FakeAppConfig();
    $config5->values[Application::APP_ID . '/' . BereichsKonfigurationService::CONFIG_KEY_V2] = '{kaputt';
    $service5 = new BereichsKonfigurationService($config5, new InMemorySprechstundenStore());
    if ($service5->konfiguration() !== $defaults) {
        throw new RuntimeException('Kaputte v2-Config muss auf Default zurückfallen.');
    }

    echo "BereichsKonfigurationServiceTest: OK\n";
}
