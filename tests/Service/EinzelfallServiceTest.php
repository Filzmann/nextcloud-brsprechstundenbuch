<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager { public function isInGroup($uid, $gid): bool; }
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Service\BereichsKonfigurationService;
    use OCA\BrSprechstundenbuch\Service\BrRoleGateway;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessDeniedException;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCA\BrSprechstundenbuch\Service\BrMembershipSnapshot;
    use OCP\IGroupManager;

    $validSnapshot = new BrMembershipSnapshot('br-mitglieder');
    $gateway = new class($validSnapshot) extends BrRoleGateway {
        public function __construct(private ?BrMembershipSnapshot $snapshot) {}
        public function snapshot(): ?BrMembershipSnapshot { return $this->snapshot; }
    };
    $groups = new class implements IGroupManager {
        public function isInGroup($uid, $gid): bool { return in_array($uid, ['alice', 'bob'], true) && $gid === 'br-mitglieder'; }
    };
    $service = new SprechstundenService(new SprechstundenAccessService($gateway, $groups), $store = new InMemorySprechstundenStore(), new BereichsKonfigurationService(new FakeAppConfig(), new InMemorySprechstundenStore()), new \OCA\BrSprechstundenbuch\Service\AnhangLifecycleService($store, new \OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage()));
    $sp = $service->create('alice', '2026-11-30');
    $spBob = $service->create('bob', '2026-12-05');

    $fallData = [
        'eintrag_id' => null,
        'notiz' => 'Erstkontakt telefonisch',
        'kontakt_name' => 'Erika Muster',
        'kontakt_tel' => '0123/456789',
        'kontakt_email' => 'erika@example.invalid',
        'status' => 'offen',
        'betriebszugehoerigkeit' => '5 Jahre',
        'einsaetze' => 'Pflege A',
        'buero' => 'Büro 3',
        'einsatzbegleitung' => 'nicht erforderlich',
        'thema' => 'Konflikt mit Vorgesetztem',
        'information' => 'Sachverhalt geschildert',
        'bisherige_massnahmen' => 'Gespräch geführt',
        'bookmarks' => '',
        'massnahmen' => '',
        'weiterleiten_an' => '',
        'uebergeben_an' => '',
    ];

    // Positiv: BR-Mitglied legt Einzelfall in eigener Sprechstunde an
    $fall = $service->createFall('alice', (int)$sp['id'], $fallData);
    if (($fall['kontakt_name'] ?? null) !== 'Erika Muster' || ($fall['status'] ?? null) !== 'offen' || !isset($fall['id'])) {
        throw new RuntimeException('Einzelfall wurde nicht korrekt angelegt.');
    }

    // Positiv: jedes BR-Mitglied darf Fälle lesen (Entscheidung 28.11.2026)
    if (count($service->listFaelle('bob', (int)$sp['id'])) !== 1) {
        throw new RuntimeException('BR-Mitglied muss Fälle lesen dürfen.');
    }
    if (count($service->listAllFaelle('bob')) !== 1) {
        throw new RuntimeException('Alle Fälle müssen listbar sein.');
    }

    // Negativ: Nicht-Mitglied darf weder lesen noch schreiben
    $groupsMallory = new class implements IGroupManager {
        public function isInGroup($uid, $gid): bool { return false; }
    };
    $serviceMallory = new SprechstundenService(new SprechstundenAccessService($gateway, $groupsMallory), $store, new BereichsKonfigurationService(new FakeAppConfig(), new InMemorySprechstundenStore()), new \OCA\BrSprechstundenbuch\Service\AnhangLifecycleService($store, new \OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage()));
    foreach (['listFaelle', 'listAllFaelle'] as $method) {
        try {
            $method === 'listFaelle' ? $serviceMallory->listFaelle('mallory', (int)$sp['id']) : $serviceMallory->listAllFaelle('mallory');
            throw new RuntimeException('Nicht-Mitglied darf nicht lesen: ' . $method);
        } catch (SprechstundenAccessDeniedException) {
        }
    }
    try {
        $serviceMallory->createFall('mallory', (int)$sp['id'], $fallData);
        throw new RuntimeException('Nicht-Mitglied darf keinen Fall anlegen.');
    } catch (SprechstundenAccessDeniedException) {
    }

    // Negativ: BR-Mitglied darf fremde Sprechstunde nicht beschreiben (Fall anlegen in bob's Sprechstunde)
    try {
        $service->createFall('alice', (int)$spBob['id'], $fallData);
        throw new RuntimeException('Fall in fremder Sprechstunde muss abgelehnt werden.');
    } catch (SprechstundenAccessDeniedException) {
    }
    // ...aber lesen darf sie
    if ($service->listFaelle('alice', (int)$spBob['id']) !== []) {
        throw new RuntimeException('Leere Fremde-Sprechstunde muss leer listbar sein.');
    }

    // Negativ: ungültige E-Mail und zu lange Felder
    try {
        $service->createFall('alice', (int)$sp['id'], array_merge($fallData, ['kontakt_email' => 'keine-mail']));
        throw new RuntimeException('Ungültige E-Mail muss abgelehnt werden.');
    } catch (InvalidArgumentException) {
    }
    try {
        $service->createFall('alice', (int)$sp['id'], array_merge($fallData, ['thema' => str_repeat('x', 501)]));
        throw new RuntimeException('Zu langes Thema muss abgelehnt werden.');
    } catch (InvalidArgumentException) {
    }
    if (count($store->faelle) !== 1) {
        throw new RuntimeException('Ungültige Fälle haben Daten verändert.');
    }

    // Statusübergänge: gekapselt und eingeschränkt
    $service->setFallStatus('alice', (int)$fall['id'], 'in_bearbeitung');
    $service->setFallStatus('alice', (int)$fall['id'], 'erledigt');
    $service->setFallStatus('alice', (int)$fall['id'], 'in_bearbeitung'); // reopen erlaubt
    try {
        $service->setFallStatus('alice', (int)$fall['id'], 'offen'); // reopen auf offen nicht erlaubt
        throw new RuntimeException('Ungültiger Statusübergang wurde akzeptiert.');
    } catch (InvalidArgumentException) {
    }
    try {
        $service->setFallStatus('alice', (int)$fall['id'], 'geheim');
        throw new RuntimeException('Unbekannter Status muss abgelehnt werden.');
    } catch (InvalidArgumentException) {
    }
    // Fremder Fall: Statusänderung durch anderes BR-Mitglied verboten (nur eigene Sprechstunde)
    $fallBob = $service->createFall('bob', (int)$spBob['id'], $fallData);
    try {
        $service->setFallStatus('alice', (int)$fallBob['id'], 'erledigt');
        throw new RuntimeException('Status fremder Fälle darf nicht geändert werden.');
    } catch (SprechstundenAccessDeniedException) {
    }
    // Update: Felder ändern, nur eigene Sprechstunde
    $updated = $service->updateFall('alice', (int)$fall['id'], ['massnahmen' => 'Termin vereinbart', 'weiterleiten_an' => 'BR-Vorsitz']);
    if (($updated['massnahmen'] ?? null) !== 'Termin vereinbart') {
        throw new RuntimeException('Update wurde nicht gespeichert.');
    }
    foreach ($fallData as $field => $value)
    {
        if (in_array($field, ['status', 'massnahmen', 'weiterleiten_an'], true))
        {
            continue;
        }
        if (($updated[$field] ?? null) !== $value)
        {
            throw new RuntimeException('Teilupdate darf nicht übergebenes Fallfeld nicht verändern: ' . $field);
        }
    }
    if (($updated['status'] ?? null) !== 'in_bearbeitung')
    {
        throw new RuntimeException('Teilupdate darf den Fallstatus nicht verändern.');
    }

    $cleared = $service->updateFall('alice', (int)$fall['id'], ['massnahmen' => '']);
    if (($cleared['massnahmen'] ?? null) !== '' || ($cleared['weiterleiten_an'] ?? null) !== 'BR-Vorsitz')
    {
        throw new RuntimeException('Explizites Leeren darf nur das angegebene Fallfeld verändern.');
    }

    $beforeInvalidUpdate = $store->getFallById((int)$fall['id']);
    $invalidUpdates = [
        ['kontakt_email' => 'keine-mail'],
        ['thema' => str_repeat('x', 501)],
        ['notiz' => []],
    ];
    foreach ($invalidUpdates as $invalidChanges)
    {
        try
        {
            $service->updateFall('alice', (int)$fall['id'], $invalidChanges);
            throw new RuntimeException('Ungültiges Fallupdate muss abgelehnt werden.');
        }
        catch (InvalidArgumentException)
        {
        }
        if ($store->getFallById((int)$fall['id']) !== $beforeInvalidUpdate)
        {
            throw new RuntimeException('Ungültiges Fallupdate darf keine Daten verändern.');
        }
    }
    try {
        $service->updateFall('bob', (int)$fall['id'], ['massnahmen' => 'x']);
        throw new RuntimeException('Update fremder Fälle muss abgelehnt werden.');
    } catch (SprechstundenAccessDeniedException) {
    }
    if ($store->getFallById((int)$fall['id']) !== $beforeInvalidUpdate)
    {
        throw new RuntimeException('Verweigertes Fallupdate darf keine Daten verändern.');
    }

    echo "EinzelfallServiceTest: OK\n";
}
