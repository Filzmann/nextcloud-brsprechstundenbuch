<?php

declare(strict_types=1);

namespace OCP\EventDispatcher {
    if (!class_exists(Event::class)) {
        class Event {}
    }
    if (!interface_exists(IEventListener::class)) {
        interface IEventListener { public function handle(Event $event): void; }
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Privacy\BrSprechstundenbuchPersonalDataProvider;
    use OCA\BrSprechstundenbuch\Privacy\BrSprechstundenbuchPersonalDataProviderListener;
    use OCA\BrSprechstundenbuch\Privacy\BrSprechstundenbuchProcessingMetadataProvider;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCA\FlzDataProtection\PublicApi\V1\DataSubjectRef;
    use OCA\FlzDataProtection\PublicApi\V1\PersonalDataRequest;
    use OCA\FlzDataProtection\PublicApi\V1\RegisterPersonalDataProvidersEvent;
    use OCP\EventDispatcher\Event;

    $store = new InMemorySprechstundenStore();
    // Synthetischer Marker, der ausschließlich in Freitext-Feldern der Testdaten landet.
    $marker = 'SYNTH-FREITEXT-MARKER-9f27c1e4';
    $store->insert(['member_uid' => 'alice', 'sprechstunde_date' => '2026-11-28', 'created_at' => new DateTimeImmutable('2026-11-28 10:00:00')]);
    $spId = (int)$store->listForMember('alice')[0]['id'];
    $store->insertEntry($spId, ['sprechstunden_id' => $spId, 'bereich' => 'tel', 'absender' => 'Max ' . $marker, 'kurzinhalt' => 'Geheim ' . $marker, 'aktion' => 'Beratung ' . $marker, 'digital' => true, 'wichtig' => true]);
    $eintragId = (int)$store->listEntriesForSprechstunde($spId)[0]['id'];
    $store->insertAnhang($eintragId, ['eintrag_id' => $eintragId, 'file_name' => 'brief.pdf', 'mime_type' => 'application/pdf', 'size' => 12, 'uploaded_by' => 'alice', 'created_at' => new DateTimeImmutable('2026-11-28 10:05:00')]);
    $store->insertFall($spId, ['sprechstunden_id' => $spId, 'eintrag_id' => null, 'status' => 'offen', 'thema' => 'Drittperson ' . $marker, 'notiz' => $marker]);
    $store->insert(['member_uid' => 'bob', 'sprechstunde_date' => '2026-11-27', 'created_at' => new DateTimeImmutable('2026-11-27 09:00:00')]);

    $provider = new BrSprechstundenbuchPersonalDataProvider($store);

    // Descriptor
    $d = $provider->descriptor();
    if ($d->appId() !== 'brsprechstundenbuch' || !$d->supportsSubjectType('nextcloud-user')) {
        throw new RuntimeException('Descriptor muss appId und nextcloud-user liefern.');
    }

    // Positiv: eigene Sprechstunde wird geliefert, Fremddaten (bob) nicht, Freitext nicht in den Attributen
    $page = $provider->collect(new PersonalDataRequest(new DataSubjectRef('nextcloud-user', 'alice'), 'de', 'Auskunft', 100));
    if ($page->status() !== 'partial') throw new RuntimeException('Status muss partial sein (Freitext-Ausschluss).');
    if (count($page->entries()) !== 1) throw new RuntimeException('Genau eine eigene Sprechstunde erwartet: ' . count($page->entries()));
    $entry = $page->entries()[0];
    if ($entry->reference() !== 'sprechstunde:' . $spId) throw new RuntimeException('Referenz falsch: ' . $entry->reference());
    if (!str_contains($entry->retention(), 'Gremiendaten') || str_contains($entry->retention(), '1 Jahr')) {
        throw new RuntimeException('Die Auskunft darf keine personenbezogene Austrittslöschung von Gremiendaten versprechen.');
    }
    $processings = (new BrSprechstundenbuchProcessingMetadataProvider())->catalog()->toArray()['processings'];
    $policy = array_column($processings, null, 'processing_id')['sprechstundenbuch_eintraege'];
    $categories = $entry->recipientCategories();
    if ($categories !== array_column($policy['recipients'], 'category')
        || !str_contains(implode(' ', $categories), 'BR-TOP'))
    {
        throw new RuntimeException('Die Auskunft muss die mögliche Weitergabe an BR-TOP gemäß dem Verarbeitungskatalog nennen.');
    }
    if (str_contains(implode(' ', $categories), 'Geheim'))
    {
        throw new RuntimeException('Die Empfängerauskunft darf keine wichtigen Kurztexte offenlegen.');
    }
    $attrs = $entry->attributes();
    if (($attrs['Anzahl Einträge'] ?? null) !== 1 || ($attrs['Anzahl Einzelfälle'] ?? null) !== 1 || ($attrs['Anzahl Anhänge'] ?? null) !== 1) {
        throw new RuntimeException('Attribute müssen Anzahlen enthalten: ' . json_encode($attrs));
    }
    if (in_array('brief.pdf', $attrs, true)) {
        throw new RuntimeException('Anhang-Dateinamen dürfen nicht in den Attributen ausgegeben werden.');
    }
    if (in_array('Geheim', $attrs, true) || in_array('Drittperson', $attrs, true)) {
        throw new RuntimeException('Freitext darf nicht ausgegeben werden.');
    }
    if (count($page->restrictions()) < 2) throw new RuntimeException('Restrictions müssen Freitext-Ausschluss erklären.');

    // Positivkontrolle: Der synthetische Marker liegt tatsächlich in den Freitext-Rohdaten
    // (Eintrag + Fall) der auskunftsgegenständlichen Sprechstunde.
    $raw = json_encode(
        [$store->listEntriesForSprechstunde($spId), $store->listFaelleForSprechstunde($spId)],
        JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
    );
    if (!str_contains($raw, $marker)) {
        throw new RuntimeException('Positivkontrolle fehlgeschlagen: Marker fehlt in den Test-Rohdaten.');
    }
    // Das Auskunftsergebnis ist nachweislich relevant: genau die Sprechstunde mit dem
    // markierten Eintrag/Fall wurde ausgegeben (Referenz und Anzahlen siehe oben).
    if (count($page->entries()) !== 1 || $page->entries()[0]->reference() !== 'sprechstunde:' . $spId) {
        throw new RuntimeException('Die markierte Sprechstunde muss in der Auskunft enthalten sein.');
    }
    // Vollständiger Export: Der Freitext-Marker darf nirgends in der gesamten Auskunft
    // erscheinen — weder in den Empfängerkategorien noch in irgendeinem anderen Feld
    // (Zusammenfassung, Zweck, Quelle, Retention, Attribute, Restrictions, Cursor).
    $export = [
        'status' => $page->status(),
        'restrictions' => $page->restrictions(),
        'nextCursor' => $page->nextCursor(),
        'entries' => array_map(static fn($e) => [
            'categoryId' => $e->categoryId(),
            'categoryLabel' => $e->categoryLabel(),
            'reference' => $e->reference(),
            'summary' => $e->summary(),
            'purpose' => $e->purpose(),
            'source' => $e->source(),
            'recipientCategories' => $e->recipientCategories(),
            'retention' => $e->retention(),
            'thirdCountryTransfer' => $e->thirdCountryTransfer(),
            'automatedDecision' => $e->automatedDecision(),
            'thirdPartyContentNotice' => $e->thirdPartyContentNotice(),
            'attributes' => $e->attributes(),
        ], $page->entries()),
    ];
    $serialized = json_encode($export, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    if (str_contains($serialized, $marker)) {
        throw new RuntimeException('Freitext-Marker darf nirgends in der gesamten Auskunft erscheinen.');
    }

    // Negativ: anderer Subjekttyp -> not_applicable
    $page = $provider->collect(new PersonalDataRequest(new DataSubjectRef('nextcloud-group', 'BR-Mitglieder'), 'de', 'Auskunft', 100));
    if ($page->status() !== 'not_applicable' || $page->entries() !== []) throw new RuntimeException('Gruppenanfrage muss not_applicable liefern.');

    // Negativ: Cursor-Paging wird abgelehnt
    try {
        $provider->collect(new PersonalDataRequest(new DataSubjectRef('nextcloud-user', 'alice'), 'de', 'Auskunft', 100, ['brsprechstundenbuch' => 'x']));
        throw new RuntimeException('Cursor-Paging muss abgelehnt werden.');
    } catch (InvalidArgumentException) {
    }

    // Limit: pageLimit wird eingehalten, Restrictions enthalten Limit-Hinweis
    $page = $provider->collect(new PersonalDataRequest(new DataSubjectRef('nextcloud-user', 'alice'), 'de', 'Auskunft', 1));
    if (count($page->entries()) > 1) throw new RuntimeException('pageLimit muss eingehalten werden.');

    // Nutzer ohne Sprechstunden: leere partial-Seite
    $page = $provider->collect(new PersonalDataRequest(new DataSubjectRef('nextcloud-user', 'carol'), 'de', 'Auskunft', 100));
    if ($page->status() !== 'partial' || $page->entries() !== []) throw new RuntimeException('Carol muss leere partial-Seite erhalten.');

    // Listener registriert den Provider am Event
    $event = new RegisterPersonalDataProvidersEvent();
    (new BrSprechstundenbuchPersonalDataProviderListener($provider))->handle($event);
    if (!isset($event->providers()['brsprechstundenbuch'])) throw new RuntimeException('Listener muss Provider registrieren.');
    (new BrSprechstundenbuchPersonalDataProviderListener($provider))->handle(new Event());

    echo "PersonalDataProviderTest: OK\n";
}
