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
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCA\FlzDataProtection\PublicApi\V1\DataSubjectRef;
    use OCA\FlzDataProtection\PublicApi\V1\PersonalDataRequest;
    use OCA\FlzDataProtection\PublicApi\V1\RegisterPersonalDataProvidersEvent;
    use OCP\EventDispatcher\Event;

    $store = new InMemorySprechstundenStore();
    $store->insert(['member_uid' => 'alice', 'sprechstunde_date' => '2026-11-28', 'created_at' => new DateTimeImmutable('2026-11-28 10:00:00')]);
    $spId = (int)$store->listForMember('alice')[0]['id'];
    $store->insertEntry($spId, ['sprechstunden_id' => $spId, 'bereich' => 'tel', 'absender' => 'Max', 'kurzinhalt' => 'Geheim', 'aktion' => 'Beratung', 'digital' => true, 'wichtig' => true]);
    $eintragId = (int)$store->listEntriesForSprechstunde($spId)[0]['id'];
    $store->insertAnhang($eintragId, ['eintrag_id' => $eintragId, 'file_name' => 'brief.pdf', 'mime_type' => 'application/pdf', 'size' => 12, 'uploaded_by' => 'alice', 'created_at' => new DateTimeImmutable('2026-11-28 10:05:00')]);
    $store->insertFall($spId, ['sprechstunden_id' => $spId, 'eintrag_id' => null, 'status' => 'offen', 'thema' => 'Drittperson']);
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
