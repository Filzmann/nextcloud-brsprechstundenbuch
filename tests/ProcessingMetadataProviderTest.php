<?php

declare(strict_types=1);

namespace OCP\EventDispatcher {
    if (!class_exists(Event::class)) {
        class Event { public function __construct() {} }
        interface IEventListener { public function handle(Event $event): void; }
    }
}

namespace {
    require_once __DIR__ . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Privacy\BrSprechstundenbuchProcessingMetadataProvider;
    use OCA\BrSprechstundenbuch\Privacy\BrSprechstundenbuchProcessingMetadataProviderListener;
    use OCA\FlzDataProtection\PublicApi\V1\RegisterProcessingMetadataProvidersEvent;
    use OCP\EventDispatcher\Event;

    $provider = new BrSprechstundenbuchProcessingMetadataProvider();
    $catalog = $provider->catalog();
    $descriptor = $provider->descriptor();
    if ($descriptor->appId() !== 'brsprechstundenbuch' || $descriptor->displayName() !== 'BR-Sprechstundenbuch' || $descriptor->contractVersion() !== '1.0') {
        throw new RuntimeException('Der Processing-Metadata-Provider beschreibt BR-Sprechstundenbuch nicht korrekt.');
    }
    if ($catalog->appId() !== 'brsprechstundenbuch') {
        throw new RuntimeException('Processing-Metadata-Provider und Katalog verwenden nicht die kanonische App-ID.');
    }
    if ($catalog->processingIds() !== ['sprechstundenbuch_eintraege', 'einzelfaelle']) {
        throw new RuntimeException('Der app-lokale Processing-Katalog ist unvollständig.');
    }
    if (array_key_exists('personal_runtime_data', $catalog->toArray())) {
        throw new RuntimeException('Der Processing-Katalog enthält personenbezogene Laufzeitdaten.');
    }

    foreach ($catalog->toArray()['processings'] as $processing) {
        $erasure = $processing['data_subject_rights']['erasure_or_anonymization'] ?? null;
        if ($processing['retention']['action'] !== 'anonymize'
            || $processing['retention']['policy_id'] !== 'gremiendaten_retention_konfigurierbar'
            || !str_contains($processing['retention']['duration_or_deadline'], 'Gremiumsende')
            || !is_string($erasure) || !str_contains($erasure, 'Entschieden')) {
            throw new RuntimeException('Gremiendaten brauchen die entschiedene konfigurierbare Retention-Policy mit Pseudonymisierung; PRIVACY-DECISION-REQUIRED darf nicht offen bleiben.');
        }
    }

    $catalogText = json_encode($catalog->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    if (str_contains($catalogText, '14 Tagen Karenz') || str_contains($catalogText, 'Geplante private Retention')
        || str_contains($catalogText, 'künftig freigegebene private Retention')) {
        throw new RuntimeException('Private Retention und Karenz dürfen nicht als Appverarbeitung geplant werden.');
    }

    $missing = new BrSprechstundenbuchProcessingMetadataProvider('/nicht/vorhanden.json');
    try {
        $missing->catalog();
        throw new RuntimeException('Ein fehlender Katalog muss eine DomainException werfen.');
    } catch (DomainException $e) {
        if (!str_contains($e->getMessage(), 'nicht verfügbar')) throw $e;
    }

    $tmpInvalid = tempnam(sys_get_temp_dir(), 'catalog');
    file_put_contents($tmpInvalid, '{ungültig');
    try {
        (new BrSprechstundenbuchProcessingMetadataProvider($tmpInvalid))->catalog();
        throw new RuntimeException('Ungültiges JSON muss eine DomainException werfen.');
    } catch (DomainException $e) {
        if (!str_contains($e->getMessage(), 'ungültig')) throw $e;
    } finally {
        unlink($tmpInvalid);
    }

    $tmpScalar = tempnam(sys_get_temp_dir(), 'catalog');
    file_put_contents($tmpScalar, '"nur text"');
    try {
        (new BrSprechstundenbuchProcessingMetadataProvider($tmpScalar))->catalog();
        throw new RuntimeException('Eine nicht-objektartige Wurzel muss eine DomainException werfen.');
    } catch (DomainException $e) {
        if (!str_contains($e->getMessage(), 'ungültig')) throw $e;
    } finally {
        unlink($tmpScalar);
    }

    $registration = new RegisterProcessingMetadataProvidersEvent();
    $listener = new BrSprechstundenbuchProcessingMetadataProviderListener($provider);
    $listener->handle(new Event());
    if ($registration->providers() !== []) {
        throw new RuntimeException('Ein fremdes Event registriert den Processing-Metadata-Provider.');
    }
    $listener->handle($registration);
    if (($registration->providers()['brsprechstundenbuch'] ?? null) !== $provider) {
        throw new RuntimeException('Der Processing-Metadata-Provider wird nicht lazy registriert.');
    }

    $application = (string)file_get_contents(dirname(__DIR__) . '/lib/AppInfo/Application.php');
    if (!str_contains($application, 'RegisterProcessingMetadataProvidersEvent::class')) {
        throw new RuntimeException('Der Processing-Metadata-Provider ist nicht im App-Bootstrap registriert.');
    }

    echo "BrSprechstundenbuchProcessingMetadataProviderTest: OK\n";
}
