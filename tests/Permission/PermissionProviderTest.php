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

    use OCA\BrSprechstundenbuch\Permission\BrSprechstundenbuchPermissionProvider;
    use OCA\BrSprechstundenbuch\Permission\BrSprechstundenbuchPermissionProviderListener;
    use OCA\BrSprechstundenbuch\Service\BrRoleGateway;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeL10N;
    use OCA\BrSprechstundenbuch\Service\BrMembershipSnapshot;
    use OCA\FlzPermissionMatrix\PublicApi\V1\RegisterPermissionProvidersEvent;
    use OCP\EventDispatcher\Event;

    $gatewayWith = static function (?BrMembershipSnapshot $snapshot): BrRoleGateway {
        return new class($snapshot) extends BrRoleGateway {
            public function __construct(private ?BrMembershipSnapshot $snapshot) {}
            public function snapshot(): ?BrMembershipSnapshot { return $this->snapshot; }
        };
    };
    $snapshot = new BrMembershipSnapshot('BR-Mitglieder');

    // Positiv: mit gültigem Rollenvertrag liefern rules() nur die nicht gruppenbezogenen
    // Regeln (objektbezogene Bearbeitereinladung + Admin); own/group-Zeilen kommen
    // ausschließlich aus dem GroupPermissionModel des Providers.
    $provider = new BrSprechstundenbuchPermissionProvider($gatewayWith($snapshot), new FakeL10N());
    $d = $provider->descriptor();
    if ($d->appId() !== 'brsprechstundenbuch' || $d->contractVersion() !== '1.0') {
        throw new RuntimeException('Descriptor falsch.');
    }
    $result = $provider->collect();
    if (!$result->complete() || count($result->warnings()) !== 0) throw new RuntimeException('Mit vollständiger Projektion (inkl. objektbezogener Bearbeitereinladungen) muss der Provider complete=true ohne Warnungen liefern.');
    $keys = array_map(static fn ($rule) => $rule->permission(), $result->rules());
    if ($keys !== ['brsprechstundenbuch.sprechstunde.write-invited', 'brsprechstundenbuch.bereiche.manage', 'brsprechstundenbuch.membership.configure']) {
        throw new RuntimeException('rules() darf nur nicht-gruppenbezogene Regeln liefern (Einladung + Admin); own/group-Zeilen gehören ausschließlich ins GroupPermissionModel: ' . json_encode($keys));
    }
    foreach ($result->rules() as $rule) {
        if ($rule->effect() !== 'allow' || $rule->confidence() !== 'high') throw new RuntimeException('Regel muss allow/high sein.');
    }
    $invited = $result->rules()[0];
    $invitedOps = array_map(static fn ($child) => $child->operator(), $invited->condition()->children());
    if ($invited->permission() !== 'brsprechstundenbuch.sprechstunde.write-invited'
        || $invited->condition()->operator() !== 'all'
        || $invitedOps !== ['group', 'object-invite']
        || $invited->scope() !== 'invited-sprechstunden') {
        throw new RuntimeException('Objektbezogene Bearbeitereinladungen müssen als group+object-invite projiziert werden (kein Gruppenrecht).');
    }
    $admin = $result->rules()[1];
    if ($admin->condition()->operator() !== 'nextcloud-admin') throw new RuntimeException('Bereichskonfig muss Nextcloud-Admin verlangen.');

    // Gruppen-Berechtigungsmodell V1 wird mitgeliefert und ist fail-closed parsebar
    $modelData = $result->groupPermissionModel();
    if (!is_array($modelData)) throw new RuntimeException('Provider muss das gruppenbezogene Berechtigungsmodell (Array) liefern.');
    $model = \OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\Permission\V1\GroupPermissionModel::fromArray($modelData);
    $lines = $model->lines();
    if ($model->appId() !== 'brsprechstundenbuch' || count($lines) !== 4) throw new RuntimeException('Modell muss 4 Zeilen liefern (own lesen/schreiben/ausführen + group lesen).');
    [$ownRead, $ownWrite, $ownExecute, $group] = $lines;
    $ownScope = \OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\Permission\V1\PermissionScope::Own;
    $ownCondition = ['operator' => 'all', 'children' => [['operator' => 'group', 'group_id' => 'BR-Mitglieder'], ['operator' => 'self']]];
    $expectedOps = [
        \OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\Permission\V1\PermissionOperation::Read,
        \OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\Permission\V1\PermissionOperation::Write,
        \OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\Permission\V1\PermissionOperation::Execute,
    ];
    foreach ([$ownRead, $ownWrite, $ownExecute] as $i => $own) {
        if ($own->scope() !== $ownScope || $own->operations() !== [$expectedOps[$i]] || $own->condition() !== $ownCondition) {
            throw new RuntimeException('own-Zeilen müssen einzeln getrennt sein (lesen/schreiben/ausführen, je group+self).');
        }
    }
    if ($group->scope() !== \OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\Permission\V1\PermissionScope::Group
        || $group->operations() !== [\OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\Permission\V1\PermissionOperation::Read]
        || $group->condition() !== ['operator' => 'group', 'group_id' => 'BR-Mitglieder']) {
        throw new RuntimeException('group-Zeile: read auf die BR-Mitgliedergruppe erwartet.');
    }

    // Negativ (fail-closed): ohne Provider-Snapshot keine Regeln, incomplete mit Warnung
    $result = (new BrSprechstundenbuchPermissionProvider($gatewayWith(null)))->collect();
    if (count($result->rules()) !== 2 || $result->complete() || count($result->warnings()) !== 1) {
        throw new RuntimeException('Ohne Gruppenwahl dürfen nur technische Adminrechte und ein Konfigurationshinweis projiziert werden.');
    }

    foreach ($result->rules() as $rule) {
        if ($rule->condition()->operator() !== 'nextcloud-admin') throw new RuntimeException('Ohne Gruppenwahl darf keine Fachberechtigung projiziert werden.');
    }

    // Listener registriert den Provider am Event
    $event = new RegisterPermissionProvidersEvent();
    (new BrSprechstundenbuchPermissionProviderListener($provider))->handle($event);
    (new BrSprechstundenbuchPermissionProviderListener($provider))->handle(new Event());

    echo "PermissionProviderTest: OK\n";
}
