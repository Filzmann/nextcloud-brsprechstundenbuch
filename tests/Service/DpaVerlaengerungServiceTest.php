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
use OCA\BrSprechstundenbuch\Service\DpaExtensionGateway;
use OCA\BrSprechstundenbuch\Service\SprechstundenAccessDeniedException;
use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
use OCA\BrSprechstundenbuch\Service\SprechstundenService;
use OCA\BrSprechstundenbuch\Service\TagKonfigurationService;
use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
use OCA\BrSprechstundenbuch\Tests\Support\FakeUserManager;
use OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage;
use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
use OCP\IGroupManager;

/*
 * Invariante: Eine DPA-Verlängerung (Eintragsart dpa_veraengerung) wird nur von
 * BR-Mitgliedern mit Schreibrecht erfasst, nur für aktive native Benutzerkonten,
 * und nur wenn der fail-closed V1-Vertrag ein Ergebnis liefert; der Eintrag
 * landet mit art=dpa_veraengerung, beteiligte=[AS] und kurzinhalt=Notiz in der
 * Sprechstunde. Ungültige Eingaben und ein null des Vertrags legen keinen
 * Eintrag an. Die allgemeine Eintragsart-Validierung akzeptiert nur ARTEN.
 */
function dpaVAssertSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual)
    {
        throw new RuntimeException($message . ' Erwartet: ' . var_export($expected, true) . '; erhalten: ' . var_export($actual, true));
    }
}

$makeService = static function (?array &$gatewayResult, InMemorySprechstundenStore $store, FakeUserManager $users): SprechstundenService {
    $gateway = new class($gatewayResult) extends DpaExtensionGateway {
        public function __construct(private ?array &$resultRef)
        {
        }

        public function requestExtension(string $employeeUid, string $note): ?array
        {
            return $this->resultRef;
        }
    };
    $roleGateway = new class extends BrRoleGateway {
        public function __construct() {}
        public function snapshot(): ?BrMembershipSnapshot { return new BrMembershipSnapshot('members'); }
    };
    $groups = new class implements IGroupManager {
        public array $members = ['synthetic-a', 'synthetic-b'];
        public function isInGroup($uid, $gid): bool { return $gid === 'members' && in_array($uid, $this->members, true); }
    };
    $access = new SprechstundenAccessService($roleGateway, $groups);
    return new SprechstundenService(
        $access,
        $store,
        new BereichsKonfigurationService(new FakeAppConfig(), $store),
        new AnhangLifecycleService($store, new InMemoryAnhangStorage()),
        new TagKonfigurationService(new FakeAppConfig()),
        $users,
        $gateway,
    );
};

$store = new InMemorySprechstundenStore();
$users = new FakeUserManager();
$users->createUser('as-demo', 'synthetic')->displayName = 'As Demo';
$gatewayResult = ['case_id' => 7, 'revision' => 3, 'applies_month' => '2026-12', 'note' => 'Synthetische Notiz'];
$service = $makeService($gatewayResult, $store, $users);

$sp = $service->create('synthetic-a', '2026-12-22');
$spId = (int)$sp['id'];

// Allow: BR-Mitglied erfasst Verlängerung -> Eintrag mit art und AS als Beteiligte.
$entry = $service->addDpaVerlaengerung('synthetic-a', $spId, 'as-demo', 'Synthetische Notiz');
dpaVAssertSame('dpa_veraengerung', $entry['art'] ?? null, 'Der Eintrag muss die Art dpa_veraengerung tragen.');
dpaVAssertSame(['as-demo'], $entry['beteiligte'] ?? null, 'Die AS muss als Beteiligte eingetragen sein.');
dpaVAssertSame('Synthetische Notiz', $entry['kurzinhalt'] ?? null, 'Die Notiz muss als Kurzinhalt landen.');
dpaVAssertSame(true, str_contains((string)($entry['aktion'] ?? ''), 'Fall #7'), 'Die Aktion muss den DPA-Fall referenzieren.');
dpaVAssertSame(true, str_contains((string)($entry['aktion'] ?? ''), '2026-12'), 'Die Aktion muss den Geltungsmonat nennen.');

// Deny: Nicht-BR-Mitglied -> 403-artige AccessDenied, kein Eintrag.
$before = count($store->entries[$spId] ?? []);
try
{
    $service->addDpaVerlaengerung('outsider', $spId, 'as-demo', 'Notiz');
    throw new RuntimeException('Nicht-Mitglied durfte eine DPA-Verlängerung erfassen.');
}
catch (SprechstundenAccessDeniedException)
{
}
dpaVAssertSame($before, count($store->entries[$spId] ?? []), 'Verweigerte Verlängerung darf keinen Eintrag anlegen.');

// Deny: unbekannte/deaktivierte AS, leere Notiz, null des Vertrags -> InvalidArgumentException, kein Eintrag.
foreach ([['gibts-nicht', 'Notiz'], ['as-demo', '   ']] as [$asUid, $notiz])
{
    try
    {
        $service->addDpaVerlaengerung('synthetic-a', $spId, $asUid, $notiz);
        throw new RuntimeException('Ungültige Eingabe wurde akzeptiert.');
    }
    catch (InvalidArgumentException)
    {
    }
}
$gatewayResult = null;
try
{
    $service->addDpaVerlaengerung('synthetic-a', $spId, 'as-demo', 'Notiz');
    throw new RuntimeException('Fail-closed null des Vertrags wurde akzeptiert.');
}
catch (InvalidArgumentException)
{
}
$gatewayResult = ['case_id' => 7, 'revision' => 3, 'applies_month' => '2026-12', 'note' => 'Notiz'];
dpaVAssertSame($before, count($store->entries[$spId] ?? []), 'Abgewiesene Aufrufe dürfen keine Einträge anlegen.');

// Deny: ohne angebundene Abhängigkeiten (users/gateway null) -> DomainException.
$bare = new SprechstundenService(
    new SprechstundenAccessService(
        new class extends BrRoleGateway {
            public function __construct() {}
            public function snapshot(): ?BrMembershipSnapshot { return new BrMembershipSnapshot('members'); }
        },
        new class implements IGroupManager {
            public function isInGroup($uid, $gid): bool { return $gid === 'members' && $uid === 'synthetic-a'; }
        },
    ),
    $store,
    new BereichsKonfigurationService(new FakeAppConfig(), $store),
    new AnhangLifecycleService($store, new InMemoryAnhangStorage()),
);
try
{
    $bare->addDpaVerlaengerung('synthetic-a', $spId, 'as-demo', 'Notiz');
    throw new RuntimeException('Ohne Gateway durfte keine Verlängerung erfasst werden.');
}
catch (DomainException)
{
}

// Eintragsart-Validierung: nur ARTEN erlaubt, leer/null ist regulärer Eintrag.
$ok = $service->addEntry('synthetic-a', $spId, ['bereich' => 'todo', 'kurzinhalt' => 'Regulär', 'art' => null]);
dpaVAssertSame(null, $ok['art'] ?? null, 'Null-Art muss als regulärer Eintrag gespeichert werden.');
try
{
    $service->addEntry('synthetic-a', $spId, ['bereich' => 'todo', 'kurzinhalt' => 'X', 'art' => 'ungeprueft']);
    throw new RuntimeException('Unbekannte Eintragsart wurde akzeptiert.');
}
catch (InvalidArgumentException)
{
}
$okArt = $service->addEntry('synthetic-a', $spId, ['bereich' => 'todo', 'kurzinhalt' => 'X', 'art' => 'dpa_veraengerung']);
dpaVAssertSame('dpa_veraengerung', $okArt['art'] ?? null, 'Bekannte Art muss übernommen werden.');

echo "DpaVerlaengerungServiceTest: OK\n";
}
