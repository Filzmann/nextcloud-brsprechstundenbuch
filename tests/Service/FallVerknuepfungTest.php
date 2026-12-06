<?php

declare(strict_types=1);

namespace OCP
{
    if (!interface_exists(IGroupManager::class))
    {
        interface IGroupManager { public function isInGroup($uid, $gid): bool; }
    }
}

namespace
{
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Service\AnhangLifecycleService;
    use OCA\BrSprechstundenbuch\Service\BereichsKonfigurationService;
    use OCA\BrSprechstundenbuch\Service\BrMembershipSnapshot;
    use OCA\BrSprechstundenbuch\Service\BrRoleGateway;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessDeniedException;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;

    $gateway = new class extends BrRoleGateway
    {
        public function __construct() {}
        public function snapshot(): ?BrMembershipSnapshot { return new BrMembershipSnapshot('members'); }
    };
    $groups = new class implements \OCP\IGroupManager
    {
        public array $members = ['alice', 'bob'];
        public function isInGroup($uid, $gid): bool { return $gid === 'members' && in_array($uid, $this->members, true); }
    };
    $store = new InMemorySprechstundenStore();
    $service = new SprechstundenService(
        new SprechstundenAccessService($gateway, $groups),
        $store,
        new BereichsKonfigurationService(new FakeAppConfig(), $store),
        new AnhangLifecycleService($store, new InMemoryAnhangStorage()),
    );

    // Zwei Sprechstunden derselben Erstellerin; Fall in A mit Maßnahmen
    $spA = $service->create('alice', '2026-12-01');
    $spB = $service->create('alice', '2026-12-02');
    $entryA = $service->addEntry('alice', $spA['id'], ['bereich' => 'post', 'kurzinhalt' => 'Erstkontakt']);
    $entryB = $service->addEntry('alice', $spB['id'], ['bereich' => 'tel', 'kurzinhalt' => 'Follow-up']);
    $fall = $service->createFall('alice', $spA['id'], ['eintrag_id' => $entryA['id'], 'thema' => 'Fall A']);
    if (($fall['sprechstunden_ids'] ?? null) !== [$spA['id']])
    {
        throw new RuntimeException('createFall muss sprechstunden_ids mit der anlegenden Sprechstunde setzen: ' . json_encode($fall['sprechstunden_ids'] ?? null));
    }
    $service->updateFall('alice', $fall['id'], ['massnahmen' => 'Maßnahme aus Sprechstunde A']);

    // Alter Fall wird aus neuer Sprechstunde B geöffnet: Verknüpfung wird hinzugefügt,
    // Maßnahmen aus der älteren Sprechstunde wandern nach „Bisherige Maßnahmen“
    $linked = $service->assignEntryToFall('alice', $entryB['id'], $fall['id'], $spB['id']);
    if ($linked['sprechstunden_ids'] !== [$spA['id'], $spB['id']])
    {
        throw new RuntimeException('assignEntryToFall muss die neue Sprechstunde zur Verknüpfungsliste hinzufügen: ' . json_encode($linked['sprechstunden_ids']));
    }
    if (($linked['eintrag_ids'] ?? []) !== [$entryA['id'], $entryB['id']])
    {
        throw new RuntimeException('analog: verknüpfter Eintrag muss in eintrag_ids aufgenommen werden.');
    }
    if (($linked['bisherige_massnahmen'] ?? null) !== 'Maßnahme aus Sprechstunde A' || ($linked['massnahmen'] ?? null) !== '')
    {
        throw new RuntimeException('Maßnahmen aus älteren Sprechstunden müssen nach bisherige_massnahmen wandern und massnahmen leeren: ' . json_encode([$linked['bisherige_massnahmen'] ?? null, $linked['massnahmen'] ?? null]));
    }

    // Idempotent: erneutes Öffnen aus derselben Sprechstunde B verschiebt nichts doppelt
    $service->updateFall('alice', $fall['id'], ['massnahmen' => 'Neue Maßnahme B']);
    $again = $service->assignEntryToFall('alice', $entryB['id'], $fall['id'], $spB['id']);
    if ($again['sprechstunden_ids'] !== [$spA['id'], $spB['id']])
    {
        throw new RuntimeException('erneutes Verknüpfen derselben Sprechstunde darf die Liste nicht verändern.');
    }
    if (($again['bisherige_massnahmen'] ?? null) !== 'Maßnahme aus Sprechstunde A' || ($again['massnahmen'] ?? null) !== 'Neue Maßnahme B')
    {
        throw new RuntimeException('bei bereits verknüpfter Sprechstunde darf nichts umgeschoben werden: ' . json_encode([$again['bisherige_massnahmen'] ?? null, $again['massnahmen'] ?? null]));
    }
    // Eintrag derselben (bereits verknüpften) Sprechstunde A: kein Umzug
    $same = $service->assignEntryToFall('alice', $entryA['id'], $fall['id'], $spA['id']);
    if (($same['bisherige_massnahmen'] ?? null) !== 'Maßnahme aus Sprechstunde A' || ($same['massnahmen'] ?? null) !== 'Neue Maßnahme B')
    {
        throw new RuntimeException('Eintrag aus bereits verknüpfter Sprechstunde darf Maßnahmen nicht verschieben.');
    }
    // Nur Sprechstunde verknüpfen (ohne Eintrag): nur die Liste wächst
    $spC = $service->create('alice', '2026-12-03');
    $onlySp = $service->assignEntryToFall('alice', null, $fall['id'], $spC['id']);
    if ($onlySp['sprechstunden_ids'] !== [$spA['id'], $spB['id'], $spC['id']])
    {
        throw new RuntimeException('sprechstunden_id allein muss die Verknüpfung hinzufügen: ' . json_encode($onlySp['sprechstunden_ids']));
    }
    if (($onlySp['bisherige_massnahmen'] ?? null) !== "Maßnahme aus Sprechstunde A\nNeue Maßnahme B" || ($onlySp['massnahmen'] ?? null) !== '')
    {
        throw new RuntimeException('beim Hinzufügen einer weiteren Sprechstunde akkumulieren bisherige Maßnahmen: ' . json_encode([$onlySp['bisherige_massnahmen'] ?? null, $onlySp['massnahmen'] ?? null]));
    }

    // Negativ: weder Eintrag noch Sprechstunde -> InvalidArgumentException
    try
    {
        $service->assignEntryToFall('alice', null, $fall['id'], null);
        throw new RuntimeException('assignEntryToFall ohne Eintrag und Sprechstunde muss scheitern.');
    }
    catch (InvalidArgumentException)
    {
    }
    // Negativ: Sprechstunde passt nicht zum Eintrag -> InvalidArgumentException
    try
    {
        $service->assignEntryToFall('alice', $entryB['id'], $fall['id'], $spA['id']);
        throw new RuntimeException('Eintrag aus anderer Sprechstunde darf nicht mit sprechstunden_id verknüpft werden.');
    }
    catch (InvalidArgumentException)
    {
    }
    // Negativ: bob ist BR-Mitglied und Bearbeiter von A, aber nicht von C -> 403 ohne Änderung
    $store->addEditor($spA['id'], 'bob', 'alice', new DateTimeImmutable('2026-12-01T10:00:00+00:00'));
    $before = $store->getFallById($fall['id']);
    try
    {
        $service->assignEntryToFall('bob', null, $fall['id'], $spC['id']);
        throw new RuntimeException('Verknüpfen mit einer Sprechstunde ohne Bearbeitungsrecht muss 403 liefern.');
    }
    catch (SprechstundenAccessDeniedException)
    {
    }
    $after = $store->getFallById($fall['id']);
    if ($before['sprechstunden_ids'] !== $after['sprechstunden_ids'])
    {
        throw new RuntimeException('verweigerte Verknüpfung darf sprechstunden_ids nicht verändern.');
    }

    // Bookmarks sind Tags: updateFall führt Legacy-Bookmarks in tags zusammen
    $merged = $service->updateFall('alice', $fall['id'], ['bookmarks' => "Lesezeichen1, Lesezeichen2\nLesezeichen1", 'tags' => ['bestehend']]);
    if ($merged['tags'] !== ['bestehend', 'Lesezeichen1', 'Lesezeichen2'])
    {
        throw new RuntimeException('bookmarks müssen in tags zusammengeführt (splitten, deduplizieren): ' . json_encode($merged['tags']));
    }
    // Leseseitig: gespeicherte bookmarks erscheinen in tags (Store-Normalisierung)
    $store->updateFall($fall['id'], ['bookmarks' => 'Alt-Bookmarks; noch eins']);
    $read = $store->getFallById($fall['id']);
    foreach (['bestehend', 'Lesezeichen1', 'Lesezeichen2', 'Alt-Bookmarks', 'noch eins'] as $t)
    {
        if (!in_array($t, $read['tags'], true))
        {
            throw new RuntimeException("leseseitig muss bookmarks in tags gemergt sein, fehlt: {$t}: " . json_encode($read['tags']));
        }
    }
    // sprechstunden_ids-Fallback: Altbestand ohne Liste leitet sich aus sprechstunden_id ab
    $store->updateFall($fall['id'], ['sprechstunden_ids' => []]);
    $legacy = $store->getFallById($fall['id']);
    if ($legacy['sprechstunden_ids'] !== [$legacy['sprechstunden_id']])
    {
        throw new RuntimeException('ohne sprechstunden_ids muss sprechstunden_id als Fallback dienen: ' . json_encode($legacy['sprechstunden_ids']));
    }

    echo "FallVerknuepfungTest: OK\n";
}
