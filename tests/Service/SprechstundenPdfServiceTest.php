<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager { public function isInGroup($uid, $gid): bool; }
    }
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Service\AnhangLifecycleService;
    use OCA\BrSprechstundenbuch\Service\BereichsKonfigurationService;
    use OCA\BrSprechstundenbuch\Service\BrMembershipSnapshot;
    use OCA\BrSprechstundenbuch\Service\BrRoleGateway;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessDeniedException;
    use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenPdfService;
    use OCA\BrSprechstundenbuch\Service\SprechstundenService;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeL10N;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemoryAnhangStorage;
    use OCA\BrSprechstundenbuch\Tests\Support\InMemorySprechstundenStore;
    use OCP\IGroupManager;

    $gatewayWith = static function (?BrMembershipSnapshot $snapshot): BrRoleGateway {
        return new class($snapshot) extends BrRoleGateway {
            public function __construct(private ?BrMembershipSnapshot $snapshot) {}
            public function snapshot(): ?BrMembershipSnapshot { return $this->snapshot; }
        };
    };
    $groupsWith = static function (array $memberships): IGroupManager {
        return new class($memberships) implements IGroupManager {
            public function __construct(private array $memberships) {}
            public function isInGroup($uid, $gid): bool {
                return in_array([$uid, $gid], $this->memberships, true);
            }
        };
    };
    $stack = static function () use ($gatewayWith, $groupsWith): array {
        $store = new InMemorySprechstundenStore();
        $access = new SprechstundenAccessService($gatewayWith(new BrMembershipSnapshot('br-mitglieder')), $groupsWith([['alice', 'br-mitglieder']]));
        $bereiche = new BereichsKonfigurationService(new FakeAppConfig(), $store);
        $service = new SprechstundenService($access, $store, $bereiche, new AnhangLifecycleService($store, new InMemoryAnhangStorage()));
        $pdf = new SprechstundenPdfService($access, $store, $bereiche, new FakeL10N());
        return [$service, $pdf, $store, $access, $bereiche];
    };

    [$service, $pdf, $store, $access, $bereiche] = $stack();
    $sp = $service->create('alice', '2026-12-01', ['anlass' => 'sonstiges', 'start_time' => '10:00', 'end_time' => '12:00']);
    $sp2 = $service->create('alice', '2026-12-02', ['anlass' => 'sonstiges']);
    $service->addEntry('alice', (int)$sp['id'], ['bereich' => 'post', 'beteiligte' => ['Erika', 'Büro-Meier'], 'kurzinhalt' => 'WICHTIGTEXT Urlaubsantrag', 'aktion' => 'Ablage digital', 'tags' => ['urlaub'], 'wichtig' => true, 'termin_start' => '2026-12-05T10:00:00+00:00', 'termin_ende' => '2026-12-05T11:00:00+00:00']);
    $service->addEntry('alice', (int)$sp['id'], ['bereich' => 'tel', 'kurzinhalt' => 'NORMALTEXT Anfrage', 'aktion' => 'Beratung']);
    $service->addEntry('alice', (int)$sp2['id'], ['bereich' => 'email', 'kurzinhalt' => 'ANDERE SPRECHSTUNDE', 'aktion' => '']);

    // Positiv: Export „alle“ einer Sprechstunde liefert ein valides PDF mit deren beiden Einträgen
    $alle = $pdf->exportForSprechstunde('alice', (int)$sp['id'], 'alle');
    if (!is_array($alle) || !isset($alle['filename'], $alle['content'], $alle['contentType'])) {
        throw new RuntimeException('Export muss filename/content/contentType liefern.');
    }
    if ($alle['contentType'] !== 'application/pdf' || !str_starts_with($alle['content'], '%PDF-')) {
        throw new RuntimeException('Export muss ein PDF (application/pdf, %PDF-Kopf) liefern.');
    }
    $c = $alle['content'];
    if (!str_contains($c, 'xref') || !str_contains($c, 'trailer') || !str_contains($c, '%%EOF') || !str_contains($c, '/Type /Pages')) {
        throw new RuntimeException('PDF muss xref/trailer/Seitenbaum enthalten.');
    }
    if (!str_contains($c, 'WICHTIGTEXT') || !str_contains($c, 'NORMALTEXT')) {
        throw new RuntimeException('Modus „alle“ muss beide Einträge der Sprechstunde enthalten.');
    }
    if (str_contains($c, 'ANDERE SPRECHSTUNDE')) {
        throw new RuntimeException('Export darf nur die Ereignisse dieser einen Sprechstunde enthalten.');
    }
    // Umlaute landen WinAnsi-kodiert im PDF
    $buero = @iconv('UTF-8', 'Windows-1252//TRANSLIT', 'Büro-Meier');
    if ($buero === false || !str_contains($c, $buero)) {
        throw new RuntimeException('Umlaute müssen WinAnsi-kodiert im PDF stehen.');
    }
    if (!preg_match('/^br-sprechstundenbuch-2026-12-01-alle\.pdf$/', $alle['filename'])) {
        throw new RuntimeException('Dateiname muss br-sprechstundenbuch-<sprechstunden-datum>-alle.pdf sein: ' . $alle['filename']);
    }

    // Modus „wichtig“: nur der wichtige Eintrag dieser Sprechstunde, Dateiname mit Modus
    $wichtig = $pdf->exportForSprechstunde('alice', (int)$sp['id'], 'wichtig');
    if (!str_contains($wichtig['content'], 'WICHTIGTEXT') || str_contains($wichtig['content'], 'NORMALTEXT')) {
        throw new RuntimeException('Modus „wichtig“ darf nur wichtige Einträge enthalten.');
    }
    if (!preg_match('/^br-sprechstundenbuch-2026-12-01-wichtig\.pdf$/', $wichtig['filename'])) {
        throw new RuntimeException('Dateiname im Modus wichtig: ' . $wichtig['filename']);
    }

    // Mehrere Seiten bei vielen Einträgen einer Sprechstunde
    [$service2, $pdf2] = $stack();
    $sp = $service2->create('alice', '2026-12-01', ['anlass' => 'sonstiges']);
    for ($i = 1; $i <= 80; $i++) {
        $service2->addEntry('alice', (int)$sp['id'], ['bereich' => 'post', 'kurzinhalt' => 'Eintrag Nummer ' . $i . ' mit einem etwas längeren Text, der umbrechen muss, damit die Zeile höher wird und das Dokument auf mehrere Seiten wächst', 'aktion' => 'Ablage digital', 'tags' => ['test']]);
    }
    $viel = $pdf2->exportForSprechstunde('alice', (int)$sp['id'], 'alle');
    $seiten = substr_count($viel['content'], '/Type /Page ');
    if ($seiten < 2) {
        throw new RuntimeException('Bei 80 Einträgen muss das PDF mehrere Seiten haben (Page-Objekte: ' . $seiten . ').');
    }
    if ($seiten > 8) {
        throw new RuntimeException('Seitenumbruch zu früh — 80 Einträge brauchen höchstens 8 Seiten (Page-Objekte: ' . $seiten . ').');
    }

    // Sprechstunde ohne Einträge: trotzdem ein valides einseitiges PDF mit Hinweis
    [$serviceL, $pdfL] = $stack();
    $spL = $serviceL->create('alice', '2026-12-03', ['anlass' => 'sonstiges']);
    $leer = $pdfL->exportForSprechstunde('alice', (int)$spL['id'], 'alle');
    if (!str_starts_with($leer['content'], '%PDF-') || substr_count($leer['content'], '/Type /Page ') !== 1 || !str_contains($leer['content'], 'Keine Eintr')) {
        throw new RuntimeException('Export ohne Einträge muss ein valides einseitiges PDF mit Hinweis sein.');
    }

    // Negativ: Nicht-BR-Mitglied wird abgelehnt
    try {
        $pdf->exportForSprechstunde('mallory', (int)$sp['id'], 'alle');
        throw new RuntimeException('Nicht-Mitglied darf keinen PDF-Export abrufen.');
    } catch (SprechstundenAccessDeniedException) {
    }

    // Negativ: unbekannte Sprechstunde wird wie verweigerter Zugriff behandelt (keine Existenz-Leck)
    try {
        $pdf->exportForSprechstunde('alice', 99999, 'alle');
        throw new RuntimeException('Unbekannte Sprechstunde muss abgelehnt werden.');
    } catch (SprechstundenAccessDeniedException) {
    }

    // Negativ: ungültiger Modus
    try {
        $pdf->exportForSprechstunde('alice', (int)$sp['id'], 'alles-wichtige');
        throw new RuntimeException('Ungültiger Modus muss abgelehnt werden.');
    } catch (InvalidArgumentException) {
    }

    // NC-L10N-Verhalten nachgestellt: PHP-t() macht nur vsprintf und ersetzt {name} NICHT —
    // der Service muss die Platzhalter selbst befüllen, sonst stehen sie literal im PDF.
    $ncLikeL10n = new class implements \OCP\IL10N {
        public function t(string $text, $parameters = []): string {
            if (!is_array($parameters)) { $parameters = [$parameters]; }
            $r = @vsprintf($text, $parameters);
            return is_string($r) && $r !== '' ? $r : $text;
        }
        public function n(string $text_singular, string $text_plural, int $count, array $parameters = []): string {
            return $this->t($count === 1 ? $text_singular : $text_plural, $parameters);
        }
        public function l(string $type, $data, array $options = []) { return $data; }
        public function getLanguageCode(): string { return 'de'; }
        public function getLocaleCode(): string { return 'de_DE'; }
    };
    $pdfNc = new SprechstundenPdfService($access, $store, $bereiche, $ncLikeL10n);
    $nc = $pdfNc->exportForSprechstunde('alice', (int)$sp['id'], 'alle');
    $cn = $nc['content'];
    foreach (['{datum}', '{anlass}', '{mitglied}', '{bearbeiter}', '{zeit}', '{text}'] as $ph) {
        if (str_contains($cn, $ph)) {
            throw new RuntimeException('Platzhalter ' . $ph . ' steht literal im PDF — NC-PHP-t() ersetzt {name} nicht.');
        }
    }
    if (!preg_match('/Erstellt am \d{2}\.\d{2}\.\d{4}/', $cn)) {
        throw new RuntimeException('„Erstellt am“ muss mit echtem Datum gefüllt sein.');
    }
    if (!str_contains($cn, 'Sprechstunde vom 01.12.2026') || !str_contains($cn, 'Anlass: Sonstiger Anlass') || !str_contains($cn, 'BR-Mitglied: alice') || !str_contains($cn, 'Bearbeiter:')) {
        throw new RuntimeException('Abschnittskopf muss gefüllte Platzhalter enthalten.');
    }

    // Kopfzeile: statt des Usernamens muss der vollständige Anzeigename stehen, wenn vorhanden
    $users = new \OCA\BrSprechstundenbuch\Tests\Support\FakeUserManager();
    $aliceUser = $users->createUser('alice', 'x');
    $aliceUser->setDisplayName('Alice Beispiel');
    $pdfDn = new SprechstundenPdfService($access, $store, $bereiche, new FakeL10N(), $users);
    $dn = $pdfDn->exportForSprechstunde('alice', (int)$sp['id'], 'alle');
    $dnName = @iconv('UTF-8', 'Windows-1252//TRANSLIT', 'Alice Beispiel');
    if ($dnName === false || !str_contains($dn['content'], $dnName)) {
        throw new RuntimeException('PDF-Kopf muss den Anzeigenamen „Alice Beispiel“ enthalten.');
    }
    if (str_contains($dn['content'], 'BR-Mitglied: alice')) {
        throw new RuntimeException('PDF-Kopf darf nicht den reinen Username zeigen, wenn ein Anzeigename existiert.');
    }

    // Fallback: unbekannter User (kein IUserManager-Eintrag) -> Username bleibt stehen
    $usersEmpty = new \OCA\BrSprechstundenbuch\Tests\Support\FakeUserManager();
    $pdfFb = new SprechstundenPdfService($access, $store, $bereiche, new FakeL10N(), $usersEmpty);
    $fb = $pdfFb->exportForSprechstunde('alice', (int)$sp['id'], 'alle');
    if (!str_contains($fb['content'], 'BR-Mitglied: alice')) {
        throw new RuntimeException('Ohne Anzeigename muss der Username als Fallback im PDF-Kopf stehen.');
    }

    echo "SprechstundenPdfServiceTest: OK\n";
}
