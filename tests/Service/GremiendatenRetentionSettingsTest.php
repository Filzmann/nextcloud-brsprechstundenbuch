<?php

declare(strict_types=1);

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\AppInfo\Application;
    use OCA\BrSprechstundenbuch\Service\GremiendatenRetentionSettings;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;

    // Defaults: Frist-Modus, kein Gremiumsende, Pseudonymisierung aktiv.
    $config = new FakeAppConfig();
    $settings = new GremiendatenRetentionSettings($config);
    $defaults = $settings->read();
    if ($defaults !== ['mode' => 'frist', 'gremiumsende' => '', 'pseudonymisieren' => true]
        || $settings->deadline() !== null
        || $config->values !== [])
    {
        throw new RuntimeException('Defaults müssen Frist-Modus mit Pseudonymisierung ohne Schreibzugriff liefern.');
    }

    // Save/Read-Roundtrip.
    $saved = $settings->save(['mode' => 'frist', 'gremiumsende' => '2026-12-03', 'pseudonymisieren' => false]);
    if ($saved !== ['mode' => 'frist', 'gremiumsende' => '2026-12-03', 'pseudonymisieren' => false]
        || $settings->read() !== $saved
        || $settings->deadline() !== '2027-06-01')
    {
        throw new RuntimeException('Speichern und Lesen müssen die normalisierte Konfiguration liefern; Fristende = Gremiumsende + 180 Tage (vereinheitlicht 2026-12-19).');
    }
    $stored = json_decode($config->getValueString(Application::APP_ID, GremiendatenRetentionSettings::CONFIG_KEY, ''), true, 512, JSON_THROW_ON_ERROR);
    if ($stored !== $saved)
    {
        throw new RuntimeException('Die Konfiguration muss als JSON in der AppConfig liegen.');
    }

    // Unbegrenzt ohne Datum ist zulässig und hat kein Fristende.
    $settings->save(['mode' => 'unbegrenzt', 'gremiumsende' => '', 'pseudonymisieren' => true]);
    if ($settings->read()['mode'] !== 'unbegrenzt' || $settings->deadline() !== null)
    {
        throw new RuntimeException('Unbegrenzte Speicherung ist ohne Gremiumsende zulässig.');
    }

    // Ungültige Eingaben werden abgelehnt.
    $invalid = [
        [['mode' => 'jeden-mittwoch', 'gremiumsende' => '2026-01-01', 'pseudonymisieren' => true], 'Der Aufbewahrungsmodus ist ungültig.'],
        [['mode' => 'frist', 'gremiumsende' => '03.12.2026', 'pseudonymisieren' => true], 'Das Gremiumsende muss ein gültiges Datum im Format JJJJ-MM-TT sein.'],
        [['mode' => 'frist', 'gremiumsende' => '2026-02-30', 'pseudonymisieren' => true], 'Das Gremiumsende muss ein gültiges Datum im Format JJJJ-MM-TT sein.'],
        [['mode' => 'frist', 'gremiumsende' => '', 'pseudonymisieren' => true], 'Bitte ein Gremiumsende angeben, damit die Frist berechnet werden kann.'],
    ];
    foreach ($invalid as [$input, $message])
    {
        $thrown = null;
        try
        {
            $settings->save($input);
        }
        catch (InvalidArgumentException $e)
        {
            $thrown = $e;
        }
        if ($thrown === null || $thrown->getMessage() !== $message)
        {
            throw new RuntimeException('Ungültige Retention-Eingaben müssen mit fachlicher Meldung abgelehnt werden: ' . json_encode($input, JSON_UNESCAPED_UNICODE));
        }
    }
    if ($settings->read()['mode'] !== 'unbegrenzt')
    {
        throw new RuntimeException('Abgelehnte Eingaben dürfen die gespeicherte Konfiguration nicht verändern.');
    }

    // Beschädigte gespeicherte Konfiguration fällt lesend auf Defaults zurück.
    $config->setValueString(Application::APP_ID, GremiendatenRetentionSettings::CONFIG_KEY, '{kaputt');
    if ($settings->read() !== $settings->defaults())
    {
        throw new RuntimeException('Eine kaputte gespeicherte Konfiguration muss lesend auf Defaults zurückfallen.');
    }

    // Pseudonyme: deterministisch, idempotent, leer bleibt leer, App-ID fließt ein.
    $p1 = $settings->pseudonymFor('simon.beyer');
    $p2 = $settings->pseudonymFor('simon.beyer');
    if ($p1 !== $p2 || !str_starts_with($p1, GremiendatenRetentionSettings::PSEUDONYM_PREFIX) || strlen($p1) !== strlen(GremiendatenRetentionSettings::PSEUDONYM_PREFIX) + 12)
    {
        throw new RuntimeException('Pseudonyme müssen deterministisch mit Präfix und 12 Hex-Zeichen sein.');
    }
    if ($settings->pseudonymFor($p1) !== $p1 || $settings->pseudonymFor('') !== '')
    {
        throw new RuntimeException('Pseudonymisierung muss idempotent sein und leere Werte leer lassen.');
    }
    if ($settings->pseudonymFor('simon.beyer') === $settings->pseudonymFor('leonie.frank')
        || str_contains($p1, 'simon'))
    {
        throw new RuntimeException('Pseudonyme dürfen den Klartext nicht enthalten oder zwischen Werten kollidieren.');
    }

    echo "GremiendatenRetentionSettingsTest: OK\n";
}
