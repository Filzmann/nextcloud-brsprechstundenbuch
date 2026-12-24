<?php

declare(strict_types=1);

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\AppInfo\Application;
    use OCA\BrSprechstundenbuch\Service\BrSprechstundenbuchDemoPackService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeGroupManager;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeUserManager;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface;
    use OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\Service\DemoAccountProvisioningService;

    $store = new InMemorySprechstundenStore();
    $users = new FakeUserManager();
    $groups = new FakeGroupManager();
    $config = new FakeAppConfig();
    $accounts = new DemoAccountProvisioningService($users, $groups, $config);
    $pack = new BrSprechstundenbuchDemoPackService($accounts, $store, $config);

    if (!$pack instanceof DemoContentPackInterface) {
        throw new RuntimeException('Das Demo-Pack muss DemoContentPackInterface (flz_shared V1) implementieren.');
    }
    if ($pack->packId() !== 'brsprechstundenbuch-demo') {
        throw new RuntimeException('Unerwartete packId: ' . $pack->packId());
    }
    if ($pack->isActive()) {
        throw new RuntimeException('Demo-Pack darf initial nicht aktiv sein.');
    }

    // Fremddaten: eine reale Sprechstunde und ein nicht registriertes Fremdkonto.
    $store->insert(['member_uid' => 'real-br', 'sprechstunde_date' => '2026-01-05', 'anlass' => 'regel', 'start_time' => '10:00', 'end_time' => '13:00', 'created_at' => new DateTimeImmutable('now', new DateTimeZone('UTC'))]);
    $foreign = $users->createUser('real-user', 'secret');
    $foreignGroup = $groups->createGroup('real-group');
    $foreignGroup->addUser($foreign);

    $result = $pack->install();
    if (!$pack->isActive()) {
        throw new RuntimeException('install() muss den app-eigenen Status demo_content_active setzen.');
    }
    if (!in_array($config->getValueString(Application::APP_ID, 'demo_content_active', 'false'), ['1', 'true'], true)) {
        throw new RuntimeException('setActive(true) muss den AppConfig-Status der eigenen App setzen.');
    }

    // Demokonto über die gemeinsame Suite-Registry provisioniert.
    $demoUser = $users->get('flz-demo-sprechstunde-br');
    if ($demoUser === null) {
        throw new RuntimeException('install() muss das Demokonto flz-demo-sprechstunde-br anlegen.');
    }
    if ($groups->get('flz-demo-sprechstunde') !== null) {
        throw new RuntimeException('install() darf die Demo-Gruppe flz-demo-sprechstunde nicht automatisch anlegen.');
    }
    if (!in_array('flz-demo-sprechstunde', $result['accounts']['proposedGroups'] ?? [], true)) {
        throw new RuntimeException('Die Demo-Gruppe muss als Neuanlage-Vorschlag gemeldet werden.');
    }
    $registry = json_decode($config->getValueString('flz-suite-demo', 'demo_account_registry', ''), true);
    if (!is_array($registry) || ($registry['flz-demo-sprechstunde-br']['ownerAppId'] ?? null) !== 'brsprechstundenbuch-demo') {
        throw new RuntimeException('Das Demokonto muss in der gemeinsamen Suite-Registry dem Pack zugeordnet sein.');
    }
    if (($result['accounts']['createdUsers'] ?? 0) !== 1) {
        throw new RuntimeException('install() muss das Provisioning-Ergebnis melden.');
    }

    // Synthetische Demo-Sprechstunden mit Einträgen und Einzelfall.
    $demoRows = $store->listForMember('flz-demo-sprechstunde-br');
    if (count($demoRows) !== 2) {
        throw new RuntimeException('install() muss genau zwei synthetische Sprechstunden anlegen.');
    }
    $sprechstundeId = (int)$demoRows[0]['id'];
    if (count($store->listEntriesForSprechstunde($sprechstundeId)) !== 3) {
        throw new RuntimeException('install() muss drei synthetische Einträge in der ersten Sprechstunde anlegen.');
    }
    if (count($store->listFaelleForSprechstunde($sprechstundeId)) !== 1) {
        throw new RuntimeException('install() muss einen synthetischen Einzelfall anlegen.');
    }
    foreach ($store->listAll() as $row) {
        if (!in_array($row['member_uid'], ['flz-demo-sprechstunde-br', 'real-br'], true)) {
            throw new RuntimeException('install() darf nur synthetische Demo-Daten anlegen.');
        }
    }

    // Idempotenz: erneutes install() darf keine doppelten Sprechstunden/Konten erzeugen.
    $pack->install();
    if (count($store->listForMember('flz-demo-sprechstunde-br')) !== 2 || ($result['accounts']['createdUsers'] ?? 0) !== 1) {
        throw new RuntimeException('install() muss idempotent sein (keine doppelten Demo-Sprechstunden).');
    }
    if ($users->get('flz-demo-sprechstunde-br') === null) {
        throw new RuntimeException('Erneutes install() muss das registrierte Demokonto wiederverwenden, nicht löschen.');
    }

    $cleanup = $pack->cleanup();
    if ($pack->isActive()) {
        throw new RuntimeException('cleanup() muss den app-eigenen Status demo_content_active zurücksetzen.');
    }
    if (count($store->listForMember('flz-demo-sprechstunde-br')) !== 0) {
        throw new RuntimeException('cleanup() muss alle app-eigenen Demo-Sprechstunden entfernen.');
    }
    if (count($store->listAllFaelle()) !== 0) {
        throw new RuntimeException('cleanup() muss alle app-eigenen Demo-Fälle entfernen.');
    }
    if (($cleanup['deletedSprechstunden'] ?? null) !== 2) {
        throw new RuntimeException('cleanup() muss die Anzahl entfernter Demo-Sprechstunden melden.');
    }
    if (($cleanup['deletedUsers'] ?? null) !== 1 || ($cleanup['deletedGroups'] ?? null) !== 0) {
        throw new RuntimeException('cleanup() muss das Demokonto entfernen; nicht angelegte Demo-Gruppen werden nicht gelöscht.');
    }
    if ($users->get('flz-demo-sprechstunde-br') !== null || $groups->get('flz-demo-sprechstunde') !== null) {
        throw new RuntimeException('cleanup() muss das Demokonto tatsächlich löschen; die nie angelegte Demo-Gruppe bleibt abwesend.');
    }
    // Fremddaten unberührt.
    if (count($store->listForMember('real-br')) !== 1) {
        throw new RuntimeException('cleanup() darf Fremddaten nicht entfernen.');
    }
    if ($users->get('real-user') === null || $groups->get('real-group') === null) {
        throw new RuntimeException('cleanup() darf nicht registrierte Fremdkonten/-gruppen nicht löschen.');
    }

    // Idempotenz: erneutes cleanup() ändert nichts mehr.
    $again = $pack->cleanup();
    if (($again['deletedSprechstunden'] ?? 1) !== 0 || ($again['deletedUsers'] ?? 1) !== 0) {
        throw new RuntimeException('cleanup() muss idempotent sein.');
    }
    if (count($store->listForMember('real-br')) !== 1 || $users->get('real-user') === null) {
        throw new RuntimeException('Erneutes cleanup() darf Fremddaten nicht entfernen.');
    }

    // setActive bildet 1:1 auf den app-eigenen AppConfig-Status ab.
    $pack->setActive(true);
    if (!$pack->isActive()) throw new RuntimeException('setActive(true) muss isActive() true liefern.');
    $pack->setActive(false);
    if ($pack->isActive()) throw new RuntimeException('setActive(false) muss isActive() false liefern.');

    echo "DemoPackContractTest: OK\n";
}
