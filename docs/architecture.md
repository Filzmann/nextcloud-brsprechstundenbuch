# Architektur – BR-Sprechstundenbuch (brsprechstundenbuch)

## Stand

Fachliche Verticals umgesetzt: Sprechstunde anlegen/auflisten/bearbeiten. Die App
besitzt die Tabelle `brsprech_sp` (id, member_uid, sprechstunde_date JJJJ-MM-TT,
anlass, start_time, end_time, vorbereitung, nachbereitung, created_at; unique
member_uid+sprechstunde_date), `brsprech_eintraege` (id, sprechstunden_id,
bereich, absender, kurzinhalt, aktion, digital, wichtig, mog, termin_start,
termin_ende, kalender_event_uid, created_at; Index auf sprechstunden_id),
`brsprech_faelle`, `brsprech_sp_editoren` (sprechstunden_id, member_uid,
invited_by, invited_at; unique sprechstunden_id+member_uid) und
`brsprech_anhaenge` (id, eintrag_id, file_name, mime_type, size, uploaded_by,
created_at; Index auf eintrag_id; Binärdaten in der AppData-Ablage). JSON-API:
`GET/POST /api/sprechstunden`, `DELETE /api/sprechstunden/{id}`,
`GET/POST /api/sprechstunden/{id}/eintraege`, `POST/DELETE /api/sprechstunden/{id}/bearbeiter[/{uid}]`,
`GET/POST /api/sprechstunden/{id}/faelle`, `GET /api/faelle`, `PUT /api/faelle/{id}`,
`POST /api/faelle/{id}/status`, `GET /api/mog`, `POST /api/eintraege/{id}/mog`,
`POST /api/faelle/{id}/mog`, `POST /api/eintraege/{id}/anhaenge`,
`GET/DELETE /api/anhaenge/{id}`, `POST /api/eintraege/{id}/kalendertermin`
plus die lesende Einstiegsseite `GET /` (Tabs: Sprechstunden-Tabelle rückwärts
sortiert + Plus-Button, Einzelfälle, Einstellungen nur für Admins; Detailansicht
einer Sprechstunde im selben Tab inkl. Ereignis-Overlay und Stift-Bearbeitung).
Der weitere fachliche Zielzustand ist in `README.md` und `ROADMAP.md` beschrieben.

## Fachvertrag

- Eine **Sprechstunde** ist ein Termin eines BR-Mitglieds (BR-Mitglied-UID, Datum)
  mit Anlass (`regel`/`br_sitzung`/`sonstiges`), Uhrzeiten und Vor-/Nachbereitung.
  Regulärer Slot: montags und freitags 10-13 Uhr, mittwochs 12-15 Uhr; die
  Nachbereitung der BR-Sitzung ist als eigener Anlass an beliebigen Tagen möglich.
  Datumsvorgabe beim Anlegen ist der aktuelle Tag, ausführendes Mitglied der
  eingeloggte Nutzer; pro Mitglied und Datum genau eine Sprechstunde (unique).
- **Schreibrecht**: Nur der Ersteller oder vom Ersteller eingeladene Bearbeiter
  (Tabelle `brsprech_sp_editoren`, nur BR-Mitglieder) dürfen die Sprechstunde
  weiterschreiben; alle BR-Mitglieder dürfen lesen. Das manuelle Löschen bleibt
  auf den Ersteller beschränkt.
- Pro Sprechstunde werden **Einträge** je konfigurierbarem Bereich geführt:
  Post, Telefon, E-Mail, Fax, Kopano, Besuch, TODOs. Jeder Eintrag enthält
  Absender/Beteiligte, Kurzinhalt und die ausgeführte Aktion/Ablage (digital
  oder analog) sowie optional einen **Termin** (Start/Ende, UTC).
- **Anhänge**: Jedem Eintrag können Dokumente angehängt werden (max. 25 MB,
  10 pro Eintrag); Metadaten in `brsprech_anhaenge`, Binärdaten sanitizt in der
  AppData-Ablage. Download für alle BR-Mitglieder, Upload/Löschen nur für
  Schreibberechtigte.
- **Kalender**: Enthält ein Eintrag einen Termin, wird er per Overflow-Formular
  als VEVENT (RFC 5545, UTC, Escaping/Faltung) über die öffentliche OCP-Calendar-API
  (`IManager::getCalendarsForPrincipal` + `ICreateFromString::createFromString`)
  in den ausdrücklich gewählten beschreibbaren Kalender des ausführenden Nutzers
  eingetragen (ohne Auswahl: persönlicher Kalender, sonst erster beschreibbarer
  Kalender). Ein fehlendes oder schreibgeschütztes Ziel wird abgewiesen, ohne auf
  einen anderen Kalender auszuweichen; die
  Event-UID wird am Eintrag vermerkt (`kalender_event_uid`).
- **Wichtige** Einträge sind markierbar.
- Einträge und Einzelfälle sind zusätzlich als **MoG** (Monatsgespräch BR/GF)
  markierbar (`mog`, boolesch). Die MoG-Liste (Tab „Monatsgespräch",
  `GET /api/mog`) sammelt alle markierten Einträge und Fälle als Vorbereitung
  auf das Monatsgespräch; öffentlich über
  `SprechstundenberichtService::monatsgespraechListe()` (V1, additiv, read-only)
  sowie — als einzige explizit beauftragte Ausnahme des read-only-Vertrags —
  `SprechstundenberichtService::setMogMarkierung()` (V1, additiv) zum Entmarkieren
  in der Sitzung (brtop, TOP „Bericht aus den Sprechstunden“). Beide Methoden nur
  für BR-Mitglieder; das Schreiben erfordert zusätzlich das Bearbeitungsrecht am
  Objekt (Ersteller/Bearbeiter) über `SprechstundenService::setEntryMog()` /
  `setFallMog()`.
- Aus einem Eintrag kann **explizit** ein **Einzelfall** entstehen (niemals
  automatisch); die Einzelfall-Vorlage umfasst Notiz/Datum, Name/Kontakt/Tel./
  E-Mail, Status, Betriebszugehörigkeit, Einsätze (aktuell/evtl. alt),
  Büro, Einsatzbegleitung, Thema/Fragestellung, Information, bisherige
  Maßnahmen, Maßnahmen, weiterleiten an, übergeben an, Tags. Bookmarks sind
  Tags und werden in `tags` zusammengeführt (Legacy-Spalte `bookmarks` wird
  nur lesend gemergt). Die Verknüpfung zur Sprechstunde kommt über die
  Sprechstunde, aus der geöffnet wird (`sprechstunden_ids`, additive Migration
  `Version000009Date202612090009`); beim Hinzufügen einer neuen Sprechstunde
  wandern Maßnahmen aus älteren Sprechstunden nach „Bisherige Maßnahmen“.
  Sektionen des Fallformulars sind per Stift einzeln entsperrbar; „Maßnahmen“
  ist immer offen.

### Sprechstundenbericht für BR-TOP

Das Sprechstundenbuch bleibt die Quelle der Ereignisse. Die optionalen
PHP-Dienste unter `PublicApi\V1` arbeiten lesend und prüfen serverseitig
(fail-closed) die lokale Gremienmitgliedschaft in der app-eigen gewählten
nativen Gruppe (`SprechstundenAccessService::isBrMember()`). Der Schlüssel
`brsprechstundenbuch.sprechstunde.read` ist dabei kein eigenes Prüfrecht,
sondern lediglich die Projektion dieses mitgliedschaftsbasierten Rechts in
die Berechtigungsmatrix durch den `PermissionProvider`; Rechtequelle bleibt
ausschließlich die app-eigene Gruppenwahl.

- `SprechstundenberichtService::snapshotSince()` liefert unverändert Datum,
  Mitglieds-UID und Anzahlen ohne Freitext für alle Termine nach dem Stichtag.
- `SprechstundenprotokollService::templatesBetween()` prüft zusätzlich die
  Übereinstimmung der angefragten UID mit der angemeldeten Nextcloud-Sitzung.
  BR-TOP prüft die Sitzungsberechtigung und bestimmt die beiden Stichtage.
  Der erste Tag ist ausgeschlossen, der zweite eingeschlossen. Beide sind
  ISO-Kalendertage in aufsteigender Reihenfolge. Pro Sprechstunde enthält
  `sprechstunden` genau `date`, `member_uid` und `eintraege`. Die Liste
  enthält je wichtigem Ereignis nur `kurzinhalt` und bleibt andernfalls leer.
  Termine am selben Tag bleiben getrennt.

Die Projektion gehört zu `sprechstundenbuch_eintraege`. Die
Empfängerkategorien der Auskunft stammen aus diesem Katalogeintrag.
BR-TOP verantwortet die übernommenen Protokollblöcke. Nachträgliche
Korrekturen und Löschungen im Sprechstundenbuch ändern diese nicht.

## Runtime- und Navigationsvertrag

- Kategorie B (eigenständige Nextcloud-Laufzeit-App, ADR 0001), ohne verpflichtende
  Matrix- oder Suite-App. Die app-eigene AppConfig `membership_config` enthält
  die ausdrücklich gewählte native Nextcloud-Gruppe und den Retention-Pausenstatus.
  `MembershipSettings`, `BrRoleGateway` und `SprechstundenAccessService` verwenden
  dieselbe Quelle. Keine automatische Gruppenerstellung, kein Default, keine
  Übernahme aus fremder AppConfig. Die native Administration unter „Sprechstunden“
  ist vor der ersten Gruppenwahl erreichbar; `POST /admin/mitgliedschaft` prüft
  native Administration und bleibt CSRF-geschützt. Technische Administration
  erteilt keinen Fachzugriff.
- Fehlende oder beschädigte Gruppenwahl sperrt den Fachzugriff. Statusabfragen
  schreiben keine gecachten Werte zurück. Auch ein früher gespeichertes `ready`
  aktiviert keine automatische Austrittslöschung. `resume()` lehnt jeden Versuch
  ohne Schreiben ab. Der verbliebene `RetentionService` ist für bereits
  registrierte Altjobs wirkungslos: Er ändert weder Amtszeitmarker noch
  Sprechstunden, Einträge, Anhänge oder Einzelfälle. Neue Installationen
  registrieren keinen täglichen Retentionjob.
- Entscheidung Simon, 02.12.2026: Private Retention persönlicher Nextcloud-Ordner,
  Kalender und Notizen gehört nicht in die App. Dafür sind weder Karenzzeit noch
  Frist, Rollenmodell oder Löschintegration vorgesehen. Die Kalenderübertragung
  bleibt eine ausdrücklich ausgelöste Fachfunktion und begründet keine
  Löschautorität über Kalender oder persönliche Dateien.
- Offen bleiben zweckbezogene Lebenszyklus-, Einschränkungs- und Löschregeln
  der Gremiendaten. Sie werden nicht aus Mitgliedschaftsverlust abgeleitet.
  Bestandsaufnahme: [Retentionsscope](retention-scope-2026-12-02.md).
- Explizite Gruppenwahl verwendet weiterhin `MembershipLock`, den exklusiven
  öffentlichen `ILockingProvider`-Lock und danach eine AppConfig-Cache-Leerung.
  Ein wirkungsloser Provider verweigert diese Konfigurationsaktion. Die Sperre
  allein stellt keine verteilte Transaktion mit dem nativen Gruppenbackend her.
  Lesende `state()`-Aufrufe verändern keine persistierte Gruppenwahl, damit ein
  alter Request keine neuere Adminänderung überschreibt. Das Entwicklungsprodukt
  benötigt bewusste app-lokale Erstkonfiguration; vorhandene Daten-UIDs und Marker
  werden weder migriert noch automatisch umgedeutet.
- Privacy- und PermissionProvider registrieren sich über die optionalen öffentlichen
  Events von `flz_data_protection` und `flz_permission_matrix`. Deren Fehlen ändert
  keine Fachrechte; es wird kein Fremdprovider für Rollen benötigt.
- `StandaloneNavigationListener` (LoadAdditionalEntriesEvent, Order 89) ist
  eine dünne Subklasse des Kategorie-A-Moduls `SuiteNavigation` aus dem
  app-lokalen Vendor-Bundle `flz_shared` 0.5.0
  (`OCA\BrSprechstundenbuch\Vendor\Filzmann\Shared\SuiteNavigation`)
  und registriert den Menüeintrag „BR-Sprechstundenbuch“, wenn OrgSuite nicht
  aktiv ist oder der öffentliche `SuiteMenuCapability`-Vertrag (orgsuite,
  verbindliche Fallback-Regel Simon 2026-12-01) `menu_enabled === false` oder
  `menu_apps.br` ohne die eigene App-ID meldet; keine statische
  `<navigations>`-Deklaration in `info.xml`. Gelesen wird die Capability
  ausschließlich über den Vendor-`SuiteMenuReader` von der öffentlichen
  OCP-Capabilities-API (`OCP\Capabilities\ICapabilitiesManager`); private
  Nextcloud-APIs (z. B. der private CapabilitiesManager) werden nicht
  verwendet. Fehlende oder fehlerhafte Capability (alte OrgSuite) ist ein
  gültiger Standalone-Zustand und lässt den eigenen Eintrag weg.
  Navigation erteilt keine Rechte.
- Controller bleiben dünn: `PageController::index` liefert ein `TemplateResponse`
  mit allen Sprechstunden (absteigend), Bearbeiterlisten, `can_edit` je Eintrag
  des Nutzers und Slot-Vorgaben für heute; `ApiController` mappt Fachfehler auf
  HTTP-Status (403 verweigert, 409 Duplikat, 422 ungültig, 502 Kalenderfehler).
  Schreibende Endpunkte bleiben CSRF-geschützt (inkl. Multipart-Uploads);
  Autorisierung serverseitig vor jedem Lesen/Schreiben (`SprechstundenAccessService`
  + `SprechstundenService::assertCanEdit`, fail-closed). Anhänge liegen in der
  AppData-Ablage (`AnhangStorage`/`AppDataAnhangStorage`, Pfade nur aus numerischen
  IDs + sanitiztem Namen); Kalender-Events über `CalendarGateway` (OCP Calendar
  Public API, persönlicher Kalender des Nutzers).
- `AnhangLifecycleService` koordiniert ausdrücklich erlaubte manuelle Gesamtlöschung:
  Die eigene Ablage jedes Eintrags wird einschließlich unindizierter
  Uploadfragmente entfernt, bevor die DB-Kaskade die letzten Metadaten löscht.
  Dateiablage und Datenbank bilden keine gemeinsame atomare Transaktion.
  Bei Fehlern bleiben Metadaten für einen
  wiederholbaren Löschversuch erhalten; bereits entfernte Dateien dürfen beim
  Retry fehlen. Ablagefehler werden ausschließlich bei `NotFoundException`
  als bereits fehlend behandelt; andere Fehler werden weitergegeben.
  Uploads, Einzelanhang- und Gesamtlöschung sowie schreibende Eintrags-,
  Einzelfall-, Einladungs- und Kalenderpfade teilen dieselbe DB-Zeilensperre
  auf der Sprechstunde. Existenz und Schreibrecht werden nach dem Sperrerwerb
  erneut geprüft. Bei Uploadfehlern läuft die Dateikompensation vor dem
  Rollback und der Sperrfreigabe, damit eine danach erneut vergebene
  Anhang-ID nicht von einer verspäteten Bereinigung betroffen ist. Eine
  fehlgeschlagene Bereinigung wird als eigener Fehler sichtbar. Unklarer
  Commit-Ausgang, physische Dateibereinigung und verschachtelte Transaktionen
  benötigen einen echten DB-/AppData-Integrationsnachweis; eine verteilte
  Atomaritätsgarantie wird nicht behauptet. Adapter-/Service-Tests belegen
  Reihenfolge, kontrollierte Interleavings, Fehler und Retry.
- Bereichskonfiguration (Admin, Einstellungen-Tab): AppConfig `bereichs_config`
  (JSON: `bereiche[{key,label}]` + `archivierte_labels`), Legacy-Key
  `active_bereiche` wird synchron gepflegt; CRUD inkl. Lösch-Verfahren
  (behalten/zuordnen) über `GET/POST /api/admin/bereiche`, admin-only + CSRF.
- Assets: `css/app.css`, `js/shared/l10n.js` (flz_shared-Browser-Bundle, siehe Lock
  `js/shared/flz-shared.lock.json`), `js/app.js`, `img/app.svg`; Standard-Layout
  mit `orgsuite-host`-Quermenü (`data-suite="br"`) im Template. Das Template bleibt
  minimal (Kopf, Tabs, Übersichtstabelle, leere Hosts `#brsprech-detail-host`/`#brsprech-dialogs`):
  Detailansicht und Dialoge werden clientseitig lazy gerendert (Detail per
  `GET /api/sprechstunden` + `GET /api/sprechstunden/{id}/eintraege`, Dialoge via
  `buildDialogs()`), damit die Startseite nur die Tabelle zeigt. Exklusives
  Tab-/Panel-Schalten über das `hidden`-Attribut plus CSS-Guard
  `#brsprechstundenbuch-app [hidden] { display: none !important; }` in `css/app.css`
  (Nextcloud-Core-CSS überschreibt sonst die UA-Regel `[hidden]` an `<section>`).
- Lokalisierung (ZM-06): Quellsprache Deutsch (Fallback); sichtbare Texte sind
  mit `t()`/`IL10N::t()` markiert und liegen in den Katalogen `l10n/en.*`,
  `l10n/en_GB.*` sowie den Identitäts-Katalogen `l10n/de.*` und `l10n/de_DE.*`
  (de → de; verhindert englische Fallback-Kataloge bei Locale `de`); clientseitig liefert das Kategorie-A-Modul
  `l10n` aus dem flz_shared-Browser-Bundle (`js/shared/l10n.js`, Build via
  `php scripts/build-app-bundle.php --app-id=brsprechstundenbuch --app-namespace=BrSprechstundenbuch --component=browser --target=.../js/shared`
  in `flz_shared`) den Adapter `window.OCA.BrSprechstundenbuch.Shared.l10n` sowie das bewahrte App-Global
  `window.BrSprechstundenbuch.l10n` (Locale aus `document.documentElement.dataset.locale`,
  fachlicher Fallback `de-DE`). Inventar und Rohtext-Gate: `docs/l10n-inventory.md`
  und `tests/Ui/`.

## Daten und Datenschutz

- Der app-lokale Processing-Katalog `resources/privacy-processing.json` ist die
  kanonische Metadatenquelle für die Verarbeitungen
  (`sprechstundenbuch_eintraege`, `einzelfaelle`). Er enthält keine
  personenbezogenen Laufzeitdaten. Rechtsgrundlage (Art. 6 Abs. 1 lit. c DSGVO,
  BetrVG) wurde am 28.11.2026 entschieden. Der bisherige Retentionsscope ist
  seit 02.12.2026 fachlich ersetzt: Gremiendaten bleiben beim Gremium. Private Retention persönlicher
  Nextcloud-Daten gehört nicht zum Appumfang. Neue Installationen registrieren
  keinen Retentionjob; bereits vorhandene Altjobs bleiben wirkungslos. Individuelle
  Einschränkungs-/Löschanträge und Backup/Restore richten sich nach den im
  Processing-Katalog festgehaltenen Entscheidungen; der Katalog ist ihre Quelle.
- `PersonalDataProvider` und `PermissionProvider` registrieren sich über die
  öffentlichen flz_data_protection-V1-/flz_permission_matrix-V1-Verträge.
  Die Auskunft umfasst eigene Sprechstunden-Metadaten mit Anzahlen; Freitext und
  Dokumentinhalte fehlen wegen möglichen Drittpersonenbezugs, der Status ist
  deshalb `partial`. Die Rechteprojektion beschreibt Lesen für alle BR-Mitglieder,
  Schreiben für Ersteller, Ersteller-only-Einladungen und die technische Bereichs-
  und Gruppenkonfiguration. Objektbezogene Bearbeitereinladungen sind im aktuellen
  V1-Bedingungsmodell nicht darstellbar; die Rechteprojektion bleibt deshalb
  ausdrücklich partial. Die fachliche App prüft Einladungen unverändert serverseitig. Lokale Provider- und Negativtests prüfen
  diese Grenzen; die Auskunft behauptet keine vollständige Inhaltsabdeckung.
- Es gibt keine SQL-, Reflection-, Datei-, AppConfig- oder Migrator-Fallbacks für
  fehlende Provider; ein fehlender optionaler Consumer ist ein gültiger
  Standalone-Zustand. Rechte stammen ausschließlich aus der app-eigenen Gruppenwahl.

## Cross-App-Grenzen

- Keine direkten Zugriffe auf Tabellen, Controller, interne Klassen, Assets oder
  Dateipfade anderer Apps. Native Mitgliedschaft wird app-lokal aufgelöst;
  die Berechtigungsmatrix kann ausschließlich die öffentliche Rechteprojektion konsumieren. Aufnahme in den OrgSuite-BR-Bereich ist eine gesondert beauftragte
  Cross-App-Änderung in orgsuite.
