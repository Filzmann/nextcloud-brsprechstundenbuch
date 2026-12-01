# BR-Sprechstundenbuch

Nextcloud-App `brsprechstundenbuch`: Dokumentation von BR-Sprechstunden. In einer
Sprechstunde bearbeitet das BR-Mitglied Post, Telefonate, E-Mails, Faxe, Kopano,
Besuche und TODOs je konfigurierbarem Bereich mit Absender/Beteiligten,
Kurzinhalt und ausgeführter Aktion oder Ablage (digital oder analog). Wichtige
Einträge lassen sich markieren, aus Einträgen kann ein Einzelfall entstehen, und
Sprechstundenberichte stehen für das Protokoll der folgenden Sitzung bereit.

## Aktueller Stand

- **Seite**: `GET /` rendert drei Tabs — „Sprechstunden“ (Startseite: nur die rückwärts sortierte Tabelle aller Sprechstunden plus Plus-Button „Ich habe jetzt Sprechstunde“, Datumsvorgabe aktueller Tag, ausführendes BR-Mitglied = eingeloggter Nutzer; keine Detaildaten und keine Formulare im initialen DOM), „Einzelfälle“ und „Einstellungen“ (nur Admin: zeilenweise Bereichs-Tabelle mit Rename-/Lösch-Icon-Buttons und „Neuer Bereich“-Formular: Bereiche anlegen/umbenennen/löschen). Bearbeiten/Öffnen einer Sprechstunde geschieht im selben Tab (In-Tab-Detailansicht; nach dem Anlegen Redirect `?oeffnen=<id>`): Die Detailansicht wird dynamisch per `GET /api/sprechstunden` + `GET /api/sprechstunden/{id}/eintraege` in `#brsprech-detail-host` gerendert, die Dialoge (Ereignis/Bearbeiter/Fall/Kalender) werden erst bei Bedarf per JS gebaut. Tab-Schalten exklusiv über `[hidden]` plus CSS-Guard `#brsprechstundenbuch-app [hidden] { display: none !important; }` (Core-CSS überschreibt sonst die UA-Regel an `<section>`). `PageController::index` liefert `is_admin`, `alle_bereiche`, `vorschlaege` (bekannte Beteiligte/Tags) und `oeffnen_id` (`templates/index.php`, `js/app.js`).
- **Sichtbarkeit**: Alle BR-Mitglieder sehen alle Sprechstunden, Einträge, Anhänge und Bearbeiter; geschrieben werden darf nur in der eigenen Sprechstunde oder als vom Ersteller eingeladener Bearbeiter (Entscheidung 28.11.2026, erweitert um Bearbeiter-Einladung).
- **Sprechstunden**: BR-Mitglieder legen pro Datum genau eine Sprechstunde an (`POST /api/sprechstunden`, CSRF-geschützt, 201/403/409/422; ohne Datum = heute) und listen alle (`GET /api/sprechstunden`, mit Bearbeiterliste und `can_edit`). Anlass (`regel`/`br_sitzung`/`sonstiges`), Zeiten sowie Vor-/Nachbereitung werden mitgeführt; regulärer Slot: Mo/Fr 10-13 Uhr, Mi 12-15 Uhr, BR-Sitzungs-Nachbereitung an beliebigen Tagen. Autorisierung serverseitig über die app-lokal gewählte native Nextcloud-Gremiengruppe; ohne gültige Gruppenwahl keine Fachrechte. Die Berechtigungsmatrix ist optional und keine Rollenquelle. Tabelle `brsprech_sp` (Migrationen `Version000001Date202611280001`, `Version000004Date202611280004`).
- **Bearbeiter**: Nur der Ersteller lädt weitere BR-Mitglieder als Bearbeiter ein (`POST /api/sprechstunden/{id}/bearbeiter`, `DELETE .../bearbeiter/{uid}`, CSRF, 201/403/409/422) und entfernt sie wieder; Tabelle `brsprech_sp_editoren`.
- **Einträge**: Im Bearbeitungsmodus (Ersteller/Bearbeiter) hängt der „+ Ereignis“-Button direkt eine neue leere Zeile im Edit-Modus an die Ereignistabelle an (Bereich-Default, Beteiligte/Tags als Badge-Felder, Inhalt mit „→ Fallaufnahme“, Aktion mit Vorschlägen, Datei-Upload, Speichern/Abbrechen-Icons); das Stift-Icon schaltet eine bestehende Zeile in denselben Inline-Edit-Modus (alle Felder inkl. Anhangliste mit Entfernen-Button). Beim Speichern wird der Eintrag zuerst per POST (neu) bzw. `PUT` (bestehend) gesichert, danach werden gewählte Dateien einzeln per `POST /api/eintraege/{id}/anhaenge` hochgeladen; Ereignisse werden 2-zeilig dargestellt (Hauptzeile: Bereich/Beteiligte/Inhalt/Tags/Aktion; Nebenzeile: Termin/Anhänge/Aktionen) und nach Typ sortiert; der Termin-Button in der Nebenzeile öffnet das Editor-Overlay (persistiert den Termin am Eintrag und legt das Kalender-Event an). Anlage `POST /api/sprechstunden/{id}/eintraege`, Änderung `PUT /api/eintraege/{id}` (beide CSRF-geschützt; `GET` listet sie inkl. Anhänge), Vorschläge `GET /api/vorschlaege`. Felder: Bereich (post/tel/email/fax/kopano/besuch/todo), Beteiligte und Tags als Listen (Badge-Felder, max. 20 Einträge, begrenzt, getrimmt/dedupliziert; `absender` bleibt abgeleitete Anzeige), Kurzinhalt, Aktion als Combobox mit Freitext (Vorschläge inkl. „Ablage digital“/„Ablage analog“), wichtig, optionaler Termin (Start/Ende, UTC). Ablage-Spalte entfällt; `digital` bleibt serverseitig erhalten (Default true, bei PUT Merge mit Bestand). Nicht Berechtigte erhalten serverseitig 403. Tabelle `brsprech_eintraege` (Migrationen `Version000002Date202611280002`, `Version000004Date202611280004`, `Version000005Date202611280005`).
- **Anhänge**: Dokumente je Eintrag (`POST /api/eintraege/{id}/anhaenge` Multipart, `GET /api/anhaenge/{id}` Download, `DELETE /api/anhaenge/{id}`, CSRF; max. 25 MB und 10 pro Eintrag, Dateiname sanitizt). Metadaten in `brsprech_anhaenge`, Binärdaten in der AppData-Ablage (`AppDataAnhangStorage`).
- **Kalender**: Enthält ein Eintrag einen Termin, kann er per Calendar-Icon mit Tooltip (kleines `icon-calendar` in der Zeile) im Editor-Layout des NC-Calendar (Kopf mit Farbpunkt + Kalender-Dropdown + X, großes Titel-Feld, Von/Bis-Zeilen mit je Datum+Zeit, Beschreibung, „✓ Speichern“) in einen ausgewählten Kalender des ausführenden Nutzers übertragen werden — inkl. geteilter Kalender (`GET /api/kalender` listet eigene beschreibbare; `POST /api/eintraege/{id}/kalendertermin` mit `calendar_uri`, serverseitig gegen die eigenen beschreibbaren Kalender validiert, 422 bei fremd/nicht beschreibbar; VEVENT via OCP Calendar `IManager` + `ICreateFromString`, Event-UID am Eintrag, 502 bei Kalenderfehler).
- **Menü**: Der `StandaloneNavigationListener` (Order 89) registriert den Eintrag „BR-Sprechstundenbuch“, wenn OrgSuite nicht aktiv ist oder der öffentliche `SuiteMenuCapability`-Vertrag (orgsuite, Simon 2026-12-01) `menu_enabled === false` oder eine `menu_apps`-BR-Liste ohne die eigene App-ID meldet (Fallback gegen stilles Verschwinden); keine statische `<navigations>`-Deklaration in `info.xml`. Gelesen wird ausschließlich die öffentliche Vertragsklasse über `SuiteMenuGateway` (fehlender Provider ist gültiger Standalone-Zustand); private Nextcloud-APIs werden nicht verwendet. Navigation erteilt keine Rechte.
- **Datenschutz**: Der app-lokale Processing-Katalog `resources/privacy-processing.json` beschreibt die Verarbeitungen (`sprechstundenbuch_eintraege` inkl. Anlass/Zeiten/Termine/Anhang-Metadaten/Bearbeiter, `einzelfaelle`); Rechtsgrundlage Art. 6 Abs. 1 lit. c DSGVO (BetrVG), Retention (1 Jahr nach Amtszeitende) sowie Betroffenenrechte und Backup (Art. 15 partial, Löschung über manuellen Pfad/Retention, Plattform-Backup — Simon 01.12.2026) sind entschieden. `PersonalDataProvider` (partial: eigene Sprechstunden mit Anzahlen inkl. Anhänge, Freitext und Dateiinhalte ausgeschlossen) und `PermissionProvider` (read-all / write-own / invite / technische Bereichs- und Gruppenkonfiguration; partial wegen nicht darstellbarer objektbezogener Bearbeitereinladungen) sind umgesetzt (siehe `docs/architecture.md`).
- **Lokalisierung**: Sichtbare Texte laufen über Nextcloud-l10n (deutsche Quelltexte markiert mit `t()`/`IL10N::t()`, Kataloge `l10n/en.*` und `l10n/en_GB.*` für Englisch, Identitäts-Kataloge `l10n/de.*` und `l10n/de_DE.*` damit bei deutscher Locale nicht auf englische Fallback-Kataloge zurückgegriffen wird, JS-Adapter `js/l10n.js`); ohne Katalogeintrag greift der deutsche Quelltext. Siehe [Lokalisierungsinventar](docs/l10n-inventory.md).

## Installation und Betrieb

- App im konfigurierten `custom_apps`-Verzeichnis ablegen und in Nextcloud aktivieren (`occ app:enable brsprechstundenbuch`); die App-Migrationen legen die Tabellen für Sprechstunden, Einträge, Einzelfälle, Bearbeiter und Anhang-Metadaten an.
- In der nativen Nextcloud-Administration unter „Sprechstunden“ wählt ein technischer Administrator ausdrücklich die Kennung einer vorhandenen Gremiengruppe. Ohne gültige Auswahl bleiben Fachzugriff und automatische Aufbewahrung gesperrt. Es wird keine Gruppe automatisch angelegt; Administration allein gewährt keinen Fachzugriff. Die Berechtigungsmatrix ist keine Installationsvoraussetzung. Die konfigurierbaren Bereiche werden im Einstellungen-Tab der App verwaltet (zeilenweise Tabelle: anlegen/umbenennen/löschen per Icon-Buttons mit Tooltip; beim Löschen mit Alteinträgen wird nach dem Verfahren gefragt).
- Wechsel oder Löschung der Gruppe hält automatische Löschung und Markeränderungen dauerhaft an; die native Adminmaske zeigt den Hinweis „Aufbewahrung angehalten“. Erstkonfiguration bei vorhandenen Fachdaten pausiert ebenfalls. Erneutes Speichern beziehungsweise Neuanlegen derselben Kennung hebt die Pause nicht auf. Bestehende Fachdaten und UIDs werden nicht aus einer Fremdapp importiert.
- Konfigurationsänderungen und Retentionläufe teilen eine gemeinsame Sperrgrenze (`MembershipLock`, exklusiver `ILockingProvider`-Lock mit Cache-Leerung innerhalb des Locks). Die Wiederaufnahme der automatischen Aufbewahrung ist eine explizite Admin-Aktion (`POST /admin/aufbewahrung/wiederaufnahme`, nur bei vorhandener Gruppe) — die einzige Transition nach `ready`. Fachzugriff und erlaubte manuelle Löschung bleiben von der Pause getrennt; die entschiedene Aufbewahrungsfrist (1 Jahr nach Amtszeitende) wird dadurch nicht neu festgelegt.
- Deklarierter Support: Nextcloud 33–35. Lizenz: AGPL (siehe `LICENSE`).
- Lokale App-URL in der gemeinsamen DDEV-Umgebung: `https://nextcloud-dev.ddev.site/apps/brsprechstundenbuch/`

## Tests

- PHP: `php tests/run.php` (Struktur-, L10N-Katalog- und Vertragstests).
- JavaScript: `node tests/run-js.mjs` (Syntax-/Smoke-, Lokalisierungs- und Runtime-Verhaltenstests gegen gemockte DOM-Umgebung).

Opt-in authentifizierter Browser-Smoke gegen die laufende DDEV-Umgebung (braucht
laufendes DDEV und google-chrome auf dem Host):

```bash
FLZ_BROWSER_USER=admin FLZ_BROWSER_PASSWORD=admin FLZ_BROWSER_APP=brsprechstundenbuch \
FLZ_BROWSER_FLOW="$PWD/tests/js/browser-ddev-smoke.mjs" \
../scripts/browser-ddev-smoke.sh
```

## Dokumentation

- [Architektur](docs/architecture.md)
- [Lokalisierungsinventar](docs/l10n-inventory.md)
- [Manuelle Abnahme](docs/manual-acceptance.md)
- [Handbuch](docs/manual/HANDBUCH.md)
- [Offene Arbeit](ROADMAP.md)
- [Änderungen](CHANGELOG.md)
