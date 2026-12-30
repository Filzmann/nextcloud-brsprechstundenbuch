<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;
use OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\DemoContent\DemoContentPackInterface;
use OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\Service\DemoAccountProvisioningService;
use OCP\IAppConfig;

/**
 * Zweck: Installiert die synthetischen Demo-Sprechstunden (zwei Termine mit Einträgen
 * und einem Einzelfall) des Demokontos flz-demo-sprechstunde-br und räumt sie
 * vollständig wieder auf.
 * Vertrag: Bestehende fremde Konten und schreibgeschützte Gruppen werden vom
 * Provisioning-Preflight vor jeder Änderung abgewiesen.
 * Demo-Content-Vertrag V1 (DC-01): install()/cleanup() wirken ausschließlich auf
 * app-eigene Daten (Sprechstunden des Demokontos) und die über die gemeinsame
 * Suite-Demokonto-Registry registrierten Demokonten; setActive() setzt nur den
 * app-eigenen AppConfig-Status.
 */
final class BrSprechstundenbuchDemoPackService implements DemoContentPackInterface {
    public const PACK_ID = 'brsprechstundenbuch-demo';
    // Reale Rollengruppe: BR-Mitglieder (statt Demo-Gruppe), damit sie produktiv weiterverwendet wird.
    public const DEMO_GROUP = 'BR-Mitglieder';
    public const DEMO_MEMBER_UID = 'flz-demo-sprechstunde-br';
    private const ACTIVE_KEY = 'demo_content_active';

    public function __construct(
        private DemoAccountProvisioningService $accounts,
        private SprechstundenStore $store,
        private IAppConfig $config,
    ) {}

    public function packId(): string {
        return self::PACK_ID;
    }

    /**
     * @return array{accounts:array<string,mixed>,sprechstunden:list<int>,eintraege:int,faelle:int}
     */
    public function install(): array {
        $accounts = $this->accounts->provision(self::PACK_ID, [
            [
                'uid' => self::DEMO_MEMBER_UID,
                'displayName' => 'Demo BR-Mitglied Sprechstunde',
                'groups' => [self::DEMO_GROUP],
            ],
        ]);

        $sprechstundenIds = [];
        $eintraege = 0;
        $faelle = 0;
        foreach (self::demoSprechstunden() as $demo) {
            if ($this->store->existsForMemberDate(self::DEMO_MEMBER_UID, $demo['sprechstunde_date'])) {
                continue; // idempotent: vorhandene Demo-Sprechstunde nicht duplizieren
            }
            $row = $this->store->insert([
                'member_uid' => self::DEMO_MEMBER_UID,
                'sprechstunde_date' => $demo['sprechstunde_date'],
                'anlass' => $demo['anlass'],
                'start_time' => $demo['start_time'],
                'end_time' => $demo['end_time'],
                'vorbereitung' => $demo['vorbereitung'],
                'nachbereitung' => $demo['nachbereitung'],
                'created_at' => new DateTimeImmutable('now', new DateTimeZone('UTC')),
            ]);
            $sprechstundenIds[] = (int)$row['id'];
            foreach ($demo['eintraege'] as $entry) {
                // 'fall' ist ein UI-Marker der Demo-Fixture, keine Tabellenspalte.
                $entryHasFall = !empty($entry['fall']);
                unset($entry['fall']);
                foreach (['termin_start', 'termin_ende'] as $terminKey) {
                    if (is_string($entry[$terminKey] ?? null)) {
                        $entry[$terminKey] = new DateTimeImmutable($entry[$terminKey], new DateTimeZone('UTC'));
                    }
                }
                $stored = $this->store->insertEntry((int)$row['id'], $entry + ['created_at' => new DateTimeImmutable('now', new DateTimeZone('UTC'))]);
                $eintraege++;
                if (!empty($demo['fall']) && $entryHasFall) {
                    $this->store->insertFall((int)$row['id'], $demo['fall'] + [
                        'eintrag_id' => (int)$stored['id'],
                        'eintrag_ids' => [(int)$stored['id']],
                        'created_at' => new DateTimeImmutable('now', new DateTimeZone('UTC')),
                        'updated_at' => new DateTimeImmutable('now', new DateTimeZone('UTC')),
                    ]);
                    $faelle++;
                }
            }
        }

        $this->setActive(true);
        return ['accounts' => $accounts, 'sprechstunden' => $sprechstundenIds, 'eintraege' => $eintraege, 'faelle' => $faelle];
    }

    /**
     * Entfernt die app-eigenen Demo-Sprechstunden ( samt Einträgen und Fällen) des
     * Demokontos und ruft das Cleanup der registrierten Demokonten/Demo-Gruppen des
     * Packs auf. Idempotent; Fremddaten werden weder hier noch im Provisioning-Service
     * angefasst.
     *
     * @return array{deletedSprechstunden:int,deletedUsers:int,deletedGroups:int,keptGroups:list<string>}
     */
    public function cleanup(): array {
        $deletedSprechstunden = $this->store->deleteForMember(self::DEMO_MEMBER_UID);
        $accounts = $this->accounts->cleanup(self::PACK_ID);
        $this->setActive(false);
        return ['deletedSprechstunden' => $deletedSprechstunden] + $accounts;
    }

    public function isActive(): bool {
        return $this->config->getValueBool(Application::APP_ID, self::ACTIVE_KEY, false);
    }

    public function setActive(bool $active): void {
        $this->config->setValueBool(Application::APP_ID, self::ACTIVE_KEY, $active);
    }

    /**
     * Ausschließlich synthetische Demo-Daten des Demokontos.
     * @return list<array{sprechstunde_date:string,anlass:string,start_time:?string,end_time:?string,vorbereitung:bool,nachbereitung:bool,eintraege:list<array<string,mixed>>,fall:?array<string,mixed>}>
     */
    private static function demoSprechstunden(): array {
        return [
            [
                'sprechstunde_date' => '2026-01-05',
                'anlass' => 'regel',
                'start_time' => '10:00',
                'end_time' => '13:00',
                'vorbereitung' => true,
                'nachbereitung' => false,
                'eintraege' => [
                    [
                        'bereich' => 'post',
                        'absender' => 'Demo Absender',
                        'beteiligte' => ['Demo Absender'],
                        'tags' => ['demo'],
                        'kurzinhalt' => 'Demo: Anfrage zur Urlaubsvertretung während der Betriebsferien',
                        'aktion' => 'Beratung und Weiterleitung an die Personalabteilung',
                        'digital' => true,
                        'wichtig' => true,
                        'termin_start' => null,
                        'termin_ende' => null,
                        'termin_titel' => null,
                        'fall' => true,
                    ],
                    [
                        'bereich' => 'tel',
                        'absender' => 'Demo Anruferin',
                        'beteiligte' => ['Demo Anruferin'],
                        'tags' => ['demo', 'termin'],
                        'kurzinhalt' => 'Demo: Rückfrage zum Schichtplan in der Produktion',
                        'aktion' => 'Termin mit der Produktionsleitung vereinbart',
                        'digital' => true,
                        'wichtig' => false,
                        'termin_start' => '2026-01-06T09:00:00+00:00',
                        'termin_ende' => '2026-01-06T09:30:00+00:00',
                        'termin_titel' => 'Demo: Schichtplan Production',
                    ],
                    [
                        'bereich' => 'besuch',
                        'absender' => 'Demo Besucher',
                        'beteiligte' => ['Demo Besucher'],
                        'tags' => ['demo'],
                        'kurzinhalt' => 'Demo: Persönliches Gespräch zum Arbeitsvertrag',
                        'aktion' => 'Dokumentiert und an die Geschäftsführung verwiesen',
                        'digital' => false,
                        'wichtig' => false,
                        'termin_start' => null,
                        'termin_ende' => null,
                        'termin_titel' => null,
                    ],
                ],
                'fall' => [
                    'status' => 'offen',
                    'tags' => ['demo'],
                    'thema' => 'Demo-Einzelfall: Urlaubsvertretung',
                    'kontakt_name' => 'Demo Absender',
                    'kontakt_tel' => '',
                    'kontakt_email' => 'demo@example.invalid',
                    'betriebszugehoerigkeit' => 'Demo: 5 Jahre',
                    'einsaetze' => 'Demo: Produktion',
                    'buero' => 'Demo: Betriebsrat',
                    'einsatzbegleitung' => '',
                    'information' => 'Demo: Sachverhalt geschildert',
                    'bisherige_massnahmen' => 'Demo: Noch keine',
                    'massnahmen' => 'Demo: Weiterleitung an die Personalabteilung',
                    'weiterleiten_an' => 'Demo: Personalabteilung',
                    'uebergeben_an' => '',
                    'notiz' => 'Demo-Notiz: synthetischer Einzelfall',
                ],
            ],
            [
                'sprechstunde_date' => '2026-01-07',
                'anlass' => 'br_sitzung',
                'start_time' => null,
                'end_time' => null,
                'vorbereitung' => false,
                'nachbereitung' => true,
                'eintraege' => [
                    [
                        'bereich' => 'todo',
                        'absender' => 'Demo BR-Mitglied',
                        'beteiligte' => ['Demo BR-Mitglied'],
                        'tags' => ['demo'],
                        'kurzinhalt' => 'Demo: Protokoll der BR-Sitzung für die nächste Sitzung vorbereiten',
                        'aktion' => 'TODO angelegt und dokumentiert',
                        'digital' => true,
                        'wichtig' => false,
                        'termin_start' => null,
                        'termin_ende' => null,
                        'termin_titel' => null,
                    ],
                ],
                'fall' => null,
            ],
        ];
    }
}
