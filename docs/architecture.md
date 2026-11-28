# Architektur – BR-Sprechstundenbuch (brsprechstundenbuch)

## Stand

Erste fachliche Vertical umgesetzt: Sprechstunde anlegen/auflisten. Die App
besitzt die Tabelle `brsprech_sp` (id, member_uid, sprechstunde_date JJJJ-MM-TT,
created_at; unique member_uid+sprechstunde_date) und die JSON-API
`GET/POST /api/sprechstunden` und `GET/POST /api/sprechstunden/{id}/eintraege` zusätzlich zur lesenden Einstiegsseite `GET /`. Tabelle `brsprech_eintraege` (id, sprechstunden_id, bereich, absender, kurzinhalt, aktion, digital, wichtig, created_at; Index auf sprechstunden_id).
Der weitere fachliche Zielzustand ist in `README.md` und `ROADMAP.md` beschrieben.

## Fachvertrag

- Eine **Sprechstunde** ist ein Termin eines BR-Mitglieds (BR-Mitglied-UID, Datum).
- Pro Sprechstunde werden **Einträge** je konfigurierbarem Bereich geführt:
  Post, Telefon, E-Mail, Fax, Kopano, Besuch, TODOs. Jeder Eintrag enthält
  Absender/Beteiligte, Kurzinhalt und die ausgeführte Aktion/Ablage (digital
  oder analog). Kopano-Einträge erfassen zusätzlich analog/digital.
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
  mit der eigenen Sprechstundenliste; `ApiController` mappt Fachfehler auf
  HTTP-Status (403 verweigert, 409 Duplikat, 422 ungültig). Schreibende Endpunkte
  bleiben CSRF-geschützt; Autorisierung serverseitig vor jedem Lesen/Schreiben
  (`SprechstundenAccessService`, fail-closed).
- Assets: `css/app.css`, `js/l10n.js`, `js/app.js`, `img/app.svg`; Standard-Layout
  mit `orgsuite-host`-Quermenü (`data-suite="br"`) im Template.
- Lokalisierung (ZM-06): Quellsprache Deutsch (Fallback); sichtbare Texte sind
  mit `t()`/`IL10N::t()` markiert und liegen in den Katalogen `l10n/en.*` und
  `l10n/en_GB.*`; clientseitig liefert `js/l10n.js` den Adapter
  `window.BrSprechstundenbuch.l10n` (Locale aus `document.documentElement.dataset.locale`,
  fachlicher Fallback `de-DE`). Inventar und Rohtext-Gate: `docs/l10n-inventory.md`
  und `tests/Ui/`.

## Daten und Datenschutz

- Der app-lokale Processing-Katalog `resources/privacy-processing.json` ist die
  kanonische Metadatenquelle für die geplanten Verarbeitungen
  (`sprechstundenbuch_eintraege`, `einzelfaelle`). Er enthält keine
  personenbezogenen Laufzeitdaten; Rechtsgrundlage, Betroffenenrechte und
  Retention sind als `PRIVACY-DECISION-REQUIRED` markiert. Bis zur Klärung wird
  nichts Personenbezogenes persistiert.
- `PersonalDataProvider` und `PermissionProvider` gegen den öffentlichen
  flz_data_protection-V1-/flz_permission_matrix-V1-Vertrag werden mit der ersten
  persistierenden Fachfunktion vollständig umgesetzt (Provider-, Consumer- und
  Negativtests inklusive). Bis dahin ist die Nichtanwendbarkeit begründet: keine
  Persistenz, keine eigenen Fachberechtigungen.
- Es gibt keine SQL-, Reflection-, Datei-, AppConfig- oder Migrator-Fallbacks für
  fehlende Provider; ein fehlender Provider ist ein gültiger Standalone-Zustand
  und erteilt keine Rechte.

## Cross-App-Grenzen

- Keine direkten Zugriffe auf Tabellen, Controller, interne Klassen, Assets oder
  Dateipfade anderer Apps. BR-Rollen ausschließlich über `flz_permission_matrix`
  PublicApi V1. Aufnahme in den OrgSuite-BR-Bereich ist eine gesondert beauftragte
  Cross-App-Änderung in orgsuite.
