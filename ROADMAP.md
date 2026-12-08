# Roadmap

## Lebenszyklus der Gremiendaten (Entscheidung Simon, 02.12.2026)

- Gremiendaten einschließlich laufender Einzelfälle bei Austritt/Wiedereintritt
  erhalten. Der überholte UID-weite Retentionpfad und sein Wiederaufnahmeendpoint
  bleiben wirkungslos.
- Zweckbezogene Gremiendaten-Regel: entschieden und umgesetzt am 03.12.2026
  (Simon) — admin-konfigurierbar (Frist ab Gremiumsende, Default 1 Jahr;
  unbegrenzte Speicherung zulässig; automatische Pseudonymisierung nach
  Fristablauf durch täglichen RetentionJob). Erhalten beim Ausscheiden
  bedeutet keine unbegrenzte Aufbewahrung.
- Die bestehende manuelle Gesamtlöschung gegen Gremienownership und verknüpfte
  laufende Fälle prüfen. Daraus entstehen keine erweiterten Löschrechte.

Private Retention persönlicher Nextcloud-Ordner, Kalender und Notizen ist
kein Appumfang und kein Storeblocker dieser App. Die zuvor diskutierte Karenz
wird hier nicht implementiert. Bestandsaufnahme:
[Retentionsscope](docs/retention-scope-2026-12-02.md).
Historische Zwei-Läufe-/DDEV-Nachweise betreffen einen fachlich aufgehobenen
UID-weiten Löschpfad und geben keine aktuelle Austrittslöschung frei.

Fachbeschreibung vom 28.11.2026 (Simon): BR-Sprechstundenbuch mit konfigurierbaren
Bereichen (Post, Telefon, E-Mail, Fax, Kopano, Besuch, TODOs), Absender/Beteiligten,
Kurzinhalt, Aktion/Ablage (digital/analog), Wichtig-Markierung, Einzelfällen
(extra Tab) und Sprechstundenberichten für die folgende Sitzung.

Fachliche Entscheidungen vom 28.11.2026 (Simon):

- **Rechtsgrundlage**: Art. 6 Abs. 1 lit. c DSGVO (rechtliche Verpflichtung aus
  BetrVG/Mitbestimmung) für Einträge und Einzelfälle — im Katalog eingetragen.
- **Retention (ersetzt 02.12.2026)**: Die damalige UID-weite Frist von einem Jahr
  nach Amtszeitende gilt nicht für Gremiendaten. Eine zweckbezogene Gremiendaten-Policy ist oben als offene Storeaufgabe geführt.
- **Löschrecht**: zusätzlich manuelles Löschen — das BR-Mitglied kann eine eigene
  Sprechstunde samt Einträgen und Fällen ausdrücklich manuell
  löschen (umgesetzt v0.1.0-dev.9, `DELETE /api/sprechstunden/{id}`, CSRF,
  Eigentümerprüfung serverseitig).
- **Sichtbarkeit**: Alle BR-Mitglieder sehen alle Sprechstunden, Einträge, Anhänge
  und Bearbeiter; Schreiben bleibt auf die eigene Sprechstunde beschränkt.
- **Bearbeiter (neu, 28.11.2026)**: Nur der Ersteller schreibt eine Sprechstunde
  weiter und lädt weitere BR-Mitglieder als Bearbeiter ein (Sprechstunde zu zweit,
  Einarbeitung neuer Mitglieder); alle anderen BR-Mitglieder haben nur Lesezugriff.
  Umgesetzt (v0.1.0-dev.10) — Tabelle `brsprech_sp_editoren`, API
  `POST/DELETE /api/sprechstunden/{id}/bearbeiter[/{uid}]`, serverseitige Prüfung
  (nur Ersteller, nur BR-Mitglieder, kein Selbst/Duplikat), `can_edit` in Liste und UI.
- **Startansicht (neu, 28.11.2026)**: Erster Blick ist eine rückwärts sortierte
  Tabelle aller Sprechstunden plus Plus-Button „Ich habe jetzt Sprechstunde“
  (Datumsvorgabe aktueller Tag, ausführendes Mitglied = eingeloggter Nutzer).
  Umgesetzt (v0.1.0-dev.10).
- **Sprechstunden-Zeiten (neu, 28.11.2026)**: Reguläre Sprechstunden montags und
  freitags 10-13 Uhr sowie mittwochs 12-15 Uhr (plus Vor-/Nachbereitung);
  die Nachbereitung der BR-Sitzung kann ebenfalls eine Sprechstunde sein
  (Anlass `br_sitzung`, beliebiger Tag). Umgesetzt (v0.1.0-dev.10) — Spalten
  `anlass`/`start_time`/`end_time`/`vorbereitung`/`nachbereitung` in `brsprech_sp`,
  Slot-Defaults und -Validierung serverseitig.
- **Anhänge und Kalendertermine (neu, 28.11.2026)**: Dokumente je Eintrag
  (AppData-Ablage, Upload/Download/Delete mit Rechteprüfung); Termine in Einträgen
  per Overflow-Formular in den Nextcloud-Kalender des Nutzers übertragbar
  (OCP Calendar VEVENT, Event-UID am Eintrag). Umgesetzt (v0.1.0-dev.10) —
  Tabellen `brsprech_anhaenge`, Terminfelder und `kalender_event_uid` in
  `brsprech_eintraege`, `AnhangService`/`KalenderTerminService`/`CalendarGateway`.
- **Bereiche**: Alle 7 (Post, Telefon, E-Mail, Fax, Kopano, Besuch, TODOs) aktiv;
  Admin-Konfiguration der Bereiche folgt.
- **Sprechstundenbericht**: vorausgefüllte (Sub-)TOPs unter „Bericht aus den
  Sprechstunden“ in brtop — Sitzung nach der Sprechstunde (Cross-App-Vertrag folgt).
- **Store (Entscheidung 01.12.2026)**: als erste BR-App für den Store vorbereiten. Jede App bleibt eigenständig; die Berechtigungsmatrix ist ausschließlich optional. Gemeinsamer Einstieg perspektivisch über die Gremien-Suite.

Noch offen vor weiterer fachlicher Umsetzung:

- **Datenmodell und Migration**: Sprechstunde (`brsprech_sp`), Einträge
  (`brsprech_eintraege`) und Einzelfall-Akte (`brsprech_faelle`, extra Tab, Status-
  maschine mit Übergangsprüfung) sind umgesetzt. Noch offen: konfigurierbare
  Bereichs-Vorgaben (Admin-Setting), Sprechstundenberichte.
- **Konfigurierbare Bereiche**: umgesetzt (v0.1.0-dev.5) — Admin-Setting in eigener
  Admin-Section, Default alle 7; Deaktivierungsfolge: neue Einträge des Bereichs
  werden mit 422 abgelehnt, bestehende Einträge bleiben sichtbar.
- **Berechtigungsvertrag**: app-lokal gewählte native Nextcloud-Gremiengruppe, ohne Matrixpflicht. Fehlende Gruppe sperrt Zugriff; die frühere automatische Austrittslöschung ist aufgehoben. Eigener optionaler `PermissionProvider` meldet die nicht darstellbare Bearbeitereinladung als partial.
- **Datenschutz**: Öffentliche Provider bleiben partial; die zweckbezogene Aufbewahrung der
  Gremiendaten ist am 03.12.2026 entschieden und umgesetzt (Simon): admin-konfigurierbar,
  Default Frist ein Jahr ab Gremiumsende, unbegrenzte Speicherung zulässig, automatische
  Pseudonymisierung nach Fristablauf — `PRIVACY-DECISION-REQUIRED` ist geschlossen
  (Policy `gremiendaten_retention_konfigurierbar`, Aktion `anonymize`; Details in
  `docs/retention-scope-2026-12-02.md` Addendum und CHANGELOG 0.1.0). Plattform-Backup bleibt zuständig; historische
  Löschfreigaben sind nach Restore vor Nutzung neu zu prüfen.
- **Einzelfall-Vorlage**: umgesetzt in `brsprech_faelle` — Felder aus der Vorlage
  (Notiz, Name/Kontakt/Tel./E-Mail, Status, Betriebszugehörigkeit, Einsätze, Büro,
  Einsatzbegleitung, Thema/Fragestellung, Information, bisherige Maßnahmen,
  Bookmarks, Maßnahmen, weiterleiten an, übergeben an) als Datenmodell und UI;
  Verknüpfung zu einem Eintrag optional, nie automatisch.
- **Sprechstundenbericht an brtop**: PublicApi V1 `SprechstundenberichtService`
  (Metadaten-Snapshot nach Stichtag, BR-only, fail-closed) ist umgesetzt
  (v0.1.0-dev.8); brtop-Consumer umgesetzt (brtop PR #11): `planNextRegular`
  hängt den TOP „Bericht aus den Sprechstunden“ mit Sub-TOP je Sprechstunde an.
- **OrgSuite-BR-Menü**: umgesetzt (orgsuite PR #14) — brsprechstundenbuch ist im
  BR-Menü als „Sprechstunden“ (Route `brsprechstundenbuch.page.index`) eingetragen.
- **Store-/Releaseweg**: Rebrand und technische Identität, reale Installations-/Kompatibilitäts- und Anhang-Parallelitätsnachweise vor Release abschließen. Erledigt: Gremien-Suite-Navigation über öffentlichen `SuiteMenuCapability`-Vertrag (inkl. `menu_apps`-Fallback, ohne private API); die damalige UID-weite Retentions-Synchronisierung ist fachlich aufgehoben; echte Handbuch-Screenshots mit synthetischen Demo-Daten (DDEV 01.12.2026); API-Abnahme SB-06..SB-30 in DDEV (Ergebnisse in `docs/manual-acceptance.md`). Erledigt zusätzlich (DDEV 01.12.2026): L10N-Abnahme de/en gegen laufende Instanz, SB-29 echter DB-/AppData-Parallelitätslauf (DELETE || Upload/Eintrag → 403 nach Sperrerwerb, keine Orphans), Fresh-Reinstall (Tabellen gedroppt, app:enable → 5 Tabellen + 5 Migrationen neu, API 201, CSS/JS über HTTPS mit korrektem Content-Type). Store-Release-Gates geprüft 03.12.2026 (alle grün, Details in `docs/store-readiness.md`): Metadaten/Lizenz/L10N vollständig, Handbuch V1 mit echten Screenshots, Store-Kandidaten-Gate exit 0 (`dist/brsprechstundenbuch-store-0.1.0.tar.gz`), PHP/JS-Tests grün, DDEV-Runtime NC 35.0.3 (Seite 200, Assets mit Content-Type). Rebrand/technische Identität ist store-konform (App-ID `brsprechstundenbuch`, Repo public). Erledigt 03.12.2026: Versionsentscheidung erstes Release `0.1.0` (direkt, ohne RC) und PRIVACY-DECISION-REQUIRED Gremiendaten (konfigurierbare Retention mit Pseudonymisierung). Erledigt 04.12.2026: Zertifikats-PR #1541 gemerged, App im Store registriert, signiertes Release v0.1.0 hochgeladen (HTTP 201, Store-Seite listet 0.1.0). Damit ist die App Production (ADR 0005).
- **L10N (ZM-06)**: manuelle Browserabnahme in beiden Locales (de, en); jeder neue
  sichtbare Text landet vorab markiert in `l10n/en.*`/`l10n/en_GB.*` (Rohtext-Gate).

## Marktanalyse 2026-12-06 (Quelle: Parent docs/market-analysis/, siehe roadmap-empfehlungen.md, produkte/brsprechstundenbuch.md, review-2026-12-06.md)

### MKT-BSB-01 – Uncommitted Rebrand 0.2.1 klären und nach Freigabe committen

- Aufgabe: Uncommitted Rebrand 0.2.1 (11 Dateien im Worktree) klären und nach Freigabe committen.
- Begründung: `docs/market-analysis/review-2026-12-06.md` und `docs/market-analysis/produkte/brsprechstundenbuch.md` — 11 dirty files (Rebrand 0.2.1 uncommitted) sind als Release-Hygiene-Risiko belegt; nächster Schritt ist 0.2.1 committen + Store-Upload.
- Status: Rebrand 0.2.1 ist committed (`e03ecaa`, HEAD `9635ab6`), Worktree clean (geprüft 2026-12-07). **Signiertes 0.2.1-Paket gebaut 07.12.2026** (Kandidat Gate exit 0, sha256 `11802347…7246d`; `occ integrity:sign-app` in DDEV, 118 sha512-Hashes 0 mismatches, Negativtest erkannt; signiertes Paket `dist/brsprechstundenbuch-store-v0.2.1-signed.tar.gz`, sha256 `266a2a8b…5c93`, Evidence `…-signed.evidence.json`). **Erledigt 2026-12-08:** GitHub-Release v0.2.1 + Store-Upload HTTP 201, Store-Seite listet 0.2.1; PR #18 gemerged (CI-Fix: Standalone-Stub statt Sibling-Mapping, JS-Coverage ohne vendored flz_shared-Bundle). Details: `docs/store-readiness.md`.

### MKT-BSB-02 – Vermarktung der Nischenlücke BR-Sprechstunden-Dokumentation; Sprechstundenbericht-V1-Vertrag ins Handbuch (RR-01)

- Aufgabe: Vermarktung der Nischenlücke BR-Sprechstunden-Dokumentation (Production im Store seit 04.12.2026); Sprechstundenbericht-V1-Vertrag an brtop in Handbuch/Vertriebsunterlagen (RR-01) dokumentieren.
- Begründung: `docs/market-analysis/roadmap-empfehlungen.md` §4 — Nischen mit echter Lücke (Sprechstunden-Doku) + On-Prem gegen BR-SaaS (BRbase/humbee) und Gratis-Tools; `docs/market-analysis/produkte/brsprechstundenbuch.md` — PublicApi V1 Sprechstundenbericht an brtop ist der einzige fachliche BR-Cross-App-Vertrag und das Alleinstellungsmerkmal.
- Status: V1-Vertrag (Sprechstundenbericht an brtop) in `docs/manual/HANDBUCH.md` dokumentiert (2026-12-06). Verbleibend: aktive Vermarktung der Nische. Gate: Freigabe Simon.

## Ideen (Backlog, noch nicht entschieden)

### IDEA-BSB-01 – Erwartete Dokumente als global abhakbare Liste

- Idee (Simon, 09.12.2026): Erwartete, noch fehlende Dokumente global
  führen — nicht je Eintrag/Sprechstunde/Einzelfall. Eintreffende
  Dokumente werden abgehakt. Ein Listeneintrag kann optional einem
  Einzelfall zugeordnet sein. Gegenstand sind neben Einzelstücken auch
  regulär wiederkehrende Übersichten und Protokolle, deren Eintreffen
  je Turnus abgehakt wird.
- Evtl. Erinnerungsmail zum Kopieren (Annahme: vorbereiteter
  Erinnerungstext zum Kopieren ins eigene Mailprogramm, kein Mailversand
  durch die App; Ausprägung noch offen).
- Status: OFFEN (Idee, kein Umsetzungsauftrag). Noch zu entscheiden:
  Datenmodell (globale Dokumentliste mit optionaler Fallverknüpfung),
  Turnus-/Wiederholungsmodell für reguläre Übersichten und Protokolle,
  Sichtbarkeit/Berechtigungen der Liste, Verhältnis zur bestehenden
  Anhang-Ablage (`brsprech_anhaenge`, `AnhangService`),
  Erinnerungsverhalten.
- Gate: Freigabe Simon vor Umsetzung.
