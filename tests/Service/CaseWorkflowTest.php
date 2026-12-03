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
        public array $members = ['synthetic-a', 'synthetic-b'];
        public function isInGroup($uid, $gid): bool { return $gid === 'members' && in_array($uid, $this->members, true); }
    };
    $store = new InMemorySprechstundenStore();
    $service = new SprechstundenService(
        new SprechstundenAccessService($gateway, $groups),
        $store,
        new BereichsKonfigurationService(new FakeAppConfig(), $store),
        new AnhangLifecycleService($store, new InMemoryAnhangStorage()),
    );
    $a = $service->create('synthetic-a', '2026-11-30');
    $b = $service->create('synthetic-b', '2026-12-01');
    $entryA = $service->addEntry('synthetic-a', $a['id'], ['bereich' => 'post', 'kurzinhalt' => 'Synthetic original']);
    $entryB = $service->addEntry('synthetic-b', $b['id'], ['bereich' => 'post', 'kurzinhalt' => 'Synthetic follow-up']);
    $case = $service->createFall('synthetic-a', $a['id'], ['eintrag_id' => $entryA['id'], 'thema' => 'Synthetic case']);
    if (count($case['eintrag_verlauf'] ?? []) !== 1
        || ($case['eintrag_verlauf'][0]['kurzinhalt'] ?? null) !== 'Synthetic original'
        || ($case['eintrag_verlauf'][0]['datum'] ?? null) !== '2026-11-30'
        || ($case['eintrag_verlauf'][0]['removed'] ?? null) !== false
        || ($case['eintrag_ids'] ?? null) !== [$entryA['id']])
    {
        throw new RuntimeException('CreateFall muss den verknüpften Eintrag mit Datum in den chronologischen Verlauf übernehmen: ' . json_encode($case['eintrag_verlauf'] ?? null));
    }

    // Eine Fallakte bleibt unabhängig von der Ursprungssprechstunde erhalten.
    $service->delete('synthetic-a', $a['id']);
    $remaining = $service->listAllFaelle('synthetic-b');
    if (count($remaining) !== 1 || $remaining[0]['id'] !== $case['id']
        || $remaining[0]['sprechstunden_id'] !== null || $remaining[0]['eintrag_id'] !== null)
    {
        throw new RuntimeException('Fallakte muss das Löschen ihrer Ursprungssprechstunde ohne verwaiste Referenzen überleben.');
    }    $verlaufAfterDelete = $remaining[0]['eintrag_verlauf'] ?? [];
    if (count($verlaufAfterDelete) !== 1
        || (int)($verlaufAfterDelete[0]['eintrag_id'] ?? 0) !== (int)$entryA['id']
        || ($verlaufAfterDelete[0]['removed'] ?? null) !== true
        || ($verlaufAfterDelete[0]['kurzinhalt'] ?? null) !== 'Synthetic original'
        || ($verlaufAfterDelete[0]['datum'] ?? null) !== '2026-11-30')
    {
        throw new RuntimeException('Ehemals verknüpfter Eintrag muss mit Text und Datum im Verlauf der Fallakte bleiben (removed=true): ' . json_encode($verlaufAfterDelete));
    }
    if (($remaining[0]['eintrag_ids'] ?? null) !== [])
    {
        throw new RuntimeException('Gelöschte Einträge dürfen nicht mehr aktiv verknüpft sein.');
    }
    $groups->members = ['synthetic-b'];
    $updated = $service->updateFall('synthetic-b', $case['id'], ['massnahmen' => 'Synthetic continuation', 'tags' => ['topic', 'topic']]);
    if ($updated['massnahmen'] !== 'Synthetic continuation' || $updated['tags'] !== ['topic'])
    {
        throw new RuntimeException('Aktuelles Gremienmitglied muss fremde Fallakte samt Tags fortführen dürfen.');
    }
    // createFall übernimmt Tags (getrimmt, dedupliziert); listAllFallTags sammelt sie über alle Fälle
    $caseTags = $service->createFall('synthetic-b', $b['id'], ['thema' => 'Mit Tags', 'tags' => ['DPA', ' DPA ', 'x']]);
    if (($caseTags['tags'] ?? null) !== ['DPA', 'x'])
    {
        throw new RuntimeException('createFall muss Tags trimmen und deduplizieren: ' . json_encode($caseTags['tags'] ?? null));
    }
    $fallTags = $service->listAllFallTags();
    if (!in_array('DPA', $fallTags, true) || !in_array('x', $fallTags, true) || !in_array('topic', $fallTags, true))
    {
        throw new RuntimeException('listAllFallTags muss alle Fall-Tags liefern: ' . json_encode($fallTags));
    }

    $service->assignEntryToFall('synthetic-b', $entryB['id'], $case['id']);
    $service->assignEntryToFall('synthetic-b', $entryB['id'], $case['id']);
    if (count($service->listFallEntries('synthetic-b', $case['id'])) !== 1)
    {
        throw new RuntimeException('Wiederholte Fallzuordnung darf keinen doppelten Eintrag erzeugen.');
    }    $verlauf = $service->listFallVerlauf('synthetic-b', $case['id']);
    if (count($verlauf) !== 2
        || (int)$verlauf[0]['eintrag_id'] !== (int)$entryA['id'] || $verlauf[0]['removed'] !== true
        || (int)$verlauf[1]['eintrag_id'] !== (int)$entryB['id'] || $verlauf[1]['removed'] !== false
        || $verlauf[1]['kurzinhalt'] !== 'Synthetic follow-up' || $verlauf[1]['datum'] !== '2026-12-01'
        || $verlauf[0]['datum'] !== '2026-11-30')
    {
        throw new RuntimeException('Verlauf muss verknüpft + ehemals verknüpft chronologisch mit Datum liefern: ' . json_encode($verlauf));
    }
    // Erneutes Verknüpfen desselben (noch existierenden) Eintrags bleibt idempotent ohne Duplikat im Verlauf
    $service->assignEntryToFall('synthetic-b', $entryB['id'], $case['id']);
    $verlauf2 = $service->listFallVerlauf('synthetic-b', $case['id']);
    if (count($verlauf2) !== 2 || $verlauf2[1]['removed'] !== false)
    {
        throw new RuntimeException('Wiederholtes Verknüpfen darf den Verlauf nicht duplizieren: ' . json_encode($verlauf2));
    }

    $closed = $service->closeSprechstunde('synthetic-b', $b['id'], '2026-12-02');
    if ($closed['status'] !== 'abgeschlossen' || $service->canEdit('synthetic-b', $b['id']))
    {
        throw new RuntimeException('Abgeschlossene Sprechstunde darf nicht weiter überschrieben werden.');
    }
    foreach ([
        static fn() => $service->addEntry('synthetic-b', $b['id'], ['bereich' => 'post']),
        static fn() => $service->updateEntry('synthetic-b', $entryB['id'], ['kurzinhalt' => 'forbidden']),
    ] as $forbidden)
    {
        try { $forbidden(); throw new RuntimeException('Inhaltsänderung nach Abschluss muss scheitern.'); }
        catch (SprechstundenAccessDeniedException) {}
    }
    $service->appendEntryCorrection('synthetic-b', $entryB['id'], 'Synthetic correction');
    $entries = $service->listEntries('synthetic-b', $b['id']);
    if ($entries[0]['kurzinhalt'] !== 'Synthetic follow-up'
        || ($entries[0]['ergaenzungen'][0]['text'] ?? null) !== 'Synthetic correction'
        || ($entries[0]['ergaenzungen'][0]['actor_uid'] ?? null) !== 'synthetic-b')
    {
        throw new RuntimeException('Korrektur muss gesondert nachvollziehbar sein und den Originaltext bewahren.');
    }
    $service->assignEntryToFall('synthetic-b', $entryB['id'], $case['id']);
    $done = $service->setFallStatus('synthetic-b', $case['id'], 'erledigt');
    $reopened = $service->setFallStatus('synthetic-b', $case['id'], 'in_bearbeitung');
    if ($done['status'] !== 'erledigt' || count($reopened['statusverlauf']) !== 2)
    {
        throw new RuntimeException('Fallabschluss und Wiederöffnung müssen unabhängig nachvollziehbar bleiben.');
    }
    $before = serialize([$store->rows, $store->entries, $store->faelle]);
    foreach ([
        static fn() => $service->updateFall('outsider', $case['id'], ['notiz' => 'forbidden']),
        static fn() => $service->assignEntryToFall('outsider', $entryB['id'], $case['id']),
        static fn() => $service->setFallStatus('outsider', $case['id'], 'erledigt'),
        static fn() => $service->appendEntryCorrection('outsider', $entryB['id'], 'forbidden'),
        static fn() => $service->assignEntryToFall('synthetic-b', $entryB['id'], 99999),
    ] as $forbidden)
    {
        try { $forbidden(); throw new RuntimeException('Unberechtigte oder manipulierte Falländerung muss scheitern.'); }
        catch (SprechstundenAccessDeniedException) {}
    }
    if (serialize([$store->rows, $store->entries, $store->faelle]) !== $before)
    {
        throw new RuntimeException('Abgewiesene Falländerungen dürfen keine Fachwerte verändern.');
    }
    echo "CaseWorkflowTest: OK\n";
}
