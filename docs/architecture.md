# Architektur – BR-Sprechstundenbuch (brsprechstundenbuch)

## Stand

Fachliche Verticals umgesetzt: Sprechstunde anlegen/auflisten/bearbeiten. Die App
besitzt die Tabelle `brsprech_sp` (id, member_uid, sprechstunde_date JJJJ-MM-TT,
anlass, start_time, end_time, vorbereitung, nachbereitung, created_at; unique
member_uid+sprechstunde_date), `brsprech_eintraege` (id, sprechstunden_id,
bereich, absender, kurzinhalt, aktion, digital, wichtig, termin_start,
termin_ende, kalender_event_uid, created_at; Index auf sprechstunden_id),
`brsprech_faelle`, `brsprech_sp_editoren` (sprechstunden_id, member_uid,
invited_by, invited_at; unique sprechstunden_id+member_uid) und
`brsprech_anhaenge` (id, eintrag_id, file_name, mime_type, size, uploaded_by,
created_at; Index auf eintrag_id; Binärdaten in der AppData-Ablage). JSON-API:
`GET/POST /api/sprechstunden`, `DELETE /api/sprechstunden/{id}`,
`GET/POST /api/sprechstunden/{id}/eintraege`, `POST/DELETE /api/sprechstunden/{id}/bearbeiter[/{uid}]`,
`GET/POST /api/sprechstunden/{id}/faelle`, `GET /api/faelle`, `PUT /api/faelle/{id}`,
`POST /api/faelle/{id}/status`, `POST /api/eintraege/{id}/anhaenge`,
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
  in den persönlichen Kalender des ausführenden Nutzers eingetragen; die
  Event-UID wird am Eintrag vermerkt (`kalender_event_uid`).
- **Wichtige** Einträge sind markierbar.
- Aus einem Eintrag kann **explizit** ein **Einzelfall** entstehen (niemals
  automatisch); die Einzelfall-Vorlage umfasst Notiz/Datum, Name/Kontakt/Tel./
  E-Mail, Status, Betriebszugehörigkeit, Einsätze (aktuell/evtl. alt),
  Büro, Einsatzbegleitung, Thema/Fragestellung, Information, bisherige
  Maßnahmen, Bookmarks, Maßnahmen, weiterleiten an, übergeben an.
- **Sprechstundenberichte** werden als vorausgefüllte (Sub-)TOPs unter „Bericht
  aus den Sprechstunden“ in brtop für die Sitzung nach der Sprechstunde übergeben
  (Entscheidung 28.11.2026; Cross-App-Vertrag folgt).

## Runtime- und Navigationsvertrag

- Kategorie B (eigenständige Nextcloud-Laufzeit-App) mit begründeter Abhängigkeit
  zu einer anderen Nextcloud-App (ADR 0001): BR-Rollen werden read-only über den
  öffentlichen V1-Vertrag von `flz_permission_matrix` (`BrRoleSnapshotService`)
  aufgelöst, fail-closed ohne Provider; Privacy-Provider registrieren sich über
  die Event-Verträge von `flz_data_protection`. Keine LocalBase-Abhängigkeit,
  keine gebundelte Bibliothek.
- Bewusst lokaler, OCP-only `StandaloneNavigationListener`
  (LoadAdditionalEntriesEvent, Order 89) registriert den Menüeintrag
  „BR-Sprechstundenbuch“, solange OrgSuite nicht aktiv ist; keine statische
  `<navigations>`-Deklaration in `info.xml`. Navigation erteilt keine Rechte.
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
- Bereichskonfiguration (Admin, Einstellungen-Tab): AppConfig `bereichs_config`
  (JSON: `bereiche[{key,label}]` + `archivierte_labels`), Legacy-Key
  `active_bereiche` wird synchron gepflegt; CRUD inkl. Lösch-Verfahren
  (behalten/zuordnen) über `GET/POST /api/admin/bereiche`, admin-only + CSRF.
- Assets: `css/app.css`, `js/l10n.js`, `js/app.js`, `img/app.svg`; Standard-Layout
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
  (de → de; verhindert englische Fallback-Kataloge bei Locale `de`); clientseitig liefert `js/l10n.js` den Adapter
  `window.BrSprechstundenbuch.l10n` (Locale aus `document.documentElement.dataset.locale`,
  fachlicher Fallback `de-DE`). Inventar und Rohtext-Gate: `docs/l10n-inventory.md`
  und `tests/Ui/`.

## Daten und Datenschutz

- Der app-lokale Processing-Katalog `resources/privacy-processing.json` ist die
  kanonische Metadatenquelle für die Verarbeitungen
  (`sprechstundenbuch_eintraege`, `einzelfaelle`). Er enthält keine
  personenbezogenen Laufzeitdaten. Rechtsgrundlage (Art. 6 Abs. 1 lit. c DSGVO,
  BetrVG) und Retention (Amtszeitende + 1 Jahr) sind am 28.11.2026 entschieden.
  Der tägliche `RetentionJob` verwendet den Verlust der BR-Mitgliedschaft als
  Trigger; bei unklarem Rollenprovider löscht er nichts. Individuelle
  Einschränkungs-/Löschanträge und Backup/Restore bleiben ausdrücklich
  `PRIVACY-DECISION-REQUIRED`.
- `PersonalDataProvider` und `PermissionProvider` registrieren sich über die
  öffentlichen flz_data_protection-V1-/flz_permission_matrix-V1-Verträge.
  Die Auskunft umfasst eigene Sprechstunden-Metadaten mit Anzahlen; Freitext und
  Dokumentinhalte fehlen wegen möglichen Drittpersonenbezugs, der Status ist
  deshalb `partial`. Die Rechteprojektion beschreibt Lesen für alle BR-Mitglieder,
  Schreiben für Ersteller/eingeladene Bearbeiter, Ersteller-only-Einladungen und
  die technische Bereichskonfiguration. Lokale Provider- und Negativtests prüfen
  diese Grenzen; die Auskunft behauptet keine vollständige Inhaltsabdeckung.
- Es gibt keine SQL-, Reflection-, Datei-, AppConfig- oder Migrator-Fallbacks für
  fehlende Provider; ein fehlender Provider ist ein gültiger Standalone-Zustand
  und erteilt keine Rechte.

## Cross-App-Grenzen

- Keine direkten Zugriffe auf Tabellen, Controller, interne Klassen, Assets oder
  Dateipfade anderer Apps. BR-Rollen ausschließlich über `flz_permission_matrix`
  PublicApi V1. Aufnahme in den OrgSuite-BR-Bereich ist eine gesondert beauftragte
  Cross-App-Änderung in orgsuite.
