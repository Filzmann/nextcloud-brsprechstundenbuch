# Roadmap

## Wiederaufnahmevertrag (freigegeben 02.12.2026, Simon): Zwei-Läufe-Prinzip

Die Wiederaufnahme ist als explizite Admin-Aktion umgesetzt: `resume()` läuft unter
`MembershipLock` mit AppConfig-Cache-Leerung und setzt nur bei vorhandener
Konfiguration und vorhandener Gruppe auf `ready`, sonst `false`. Die Retention
arbeitet nie im selben Lauf, in dem der Mitgliedschaftsverlust erstmals beobachtet
wird: Dieser Lauf setzt nur den Amtszeitmarker; gelöscht wird erst in einem späteren
Lauf mit bereits abgelaufenem Marker — unmittelbar vor der Löschung wird die
Mitgliedschaft frisch aus dem Backend gegengeprüft (wieder Mitglied: Marker
entfernen, nicht löschen; unklar: Marker behalten, nächster Lauf).

**Nachweisstand (02.12.2026):** `RetentionConfigurationSafetyTest` deckt Gruppenwechsel,
geloeschte Gruppe, Neuanlage derselben Kennung, simulierten Backendfehler,
Wiederaufnahme ueber getrennte Requestcaches (nur bei vorhandener Gruppe `ready`,
sonst wirkungslos) sowie fruehere ready-Werte ab. `RetentionServiceTest` belegt den
Backend-Recheck vor der Löschung (wieder Mitglied: keine Löschung, Marker entfernt;
unklar: keine Löschung, Marker bleibt).

**Offen vor Storefreigabe:** erneute DDEV-Abnahme des Vertrags (SB-15/SB-30) sowie
die Restlücke, dass eine native Gruppenlöschung/-neuanlage ohne App-Ereignis nicht
atomar mit der Konfiguration koordiniert ist — durch das Zwei-Läufe-Prinzip und den
Recheck eingegrenzt, aber gesondert zu bewerten.

Fachbeschreibung vom 28.11.2026 (Simon): BR-Sprechstundenbuch mit konfigurierbaren
Bereichen (Post, Telefon, E-Mail, Fax, Kopano, Besuch, TODOs), Absender/Beteiligten,
Kurzinhalt, Aktion/Ablage (digital/analog), Wichtig-Markierung, Einzelfällen
(extra Tab) und Sprechstundenberichten für die folgende Sitzung.

Fachliche Entscheidungen vom 28.11.2026 (Simon):

- **Rechtsgrundlage**: Art. 6 Abs. 1 lit. c DSGVO (rechtliche Verpflichtung aus
  BetrVG/Mitbestimmung) für Einträge und Einzelfälle — im Katalog eingetragen.
- **Retention**: fachliche Frist unverändert (1 Jahr nach Amtszeitende).
  Die automatische Ausführung arbeitet nach der Admin-Wiederaufnahme gemäß
  Zwei-Läufe-Prinzip (siehe oben); bis dahin bleibt sie pausiert.
- **Löschrecht**: zusätzlich manuelles Löschen — das BR-Mitglied kann eine eigene
  Sprechstunde samt Einträgen und Fällen jederzeit vor Ablauf der Retention-Frist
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
- **Berechtigungsvertrag**: app-lokal gewählte native Nextcloud-Gremiengruppe, ohne Matrixpflicht. Fehlende Gruppe sperrt Zugriff; automatische Aufbewahrung ist bis zur Admin-Wiederaufnahme pausiert (Zwei-Läufe-Prinzip). Eigener optionaler `PermissionProvider` meldet die nicht darstellbare Bearbeitereinladung als partial.
- **Retentionssynchronisierung**: Wiederaufnahmevertrag umgesetzt (Zwei-Läufe-Prinzip, oben). Offen bleibt die Restlücke, dass das native Gruppenbackend Löschung/Neuanlage nicht atomar mit der App-Konfiguration koordiniert; sie ist durch Marker-Vortag und Backend-Recheck eingegrenzt und vor Storefreigabe gesondert zu bewerten.
- **Datenschutz**: Rechtsgrundlage und Retentionsfrist entschieden; automatische
  Ausführung bleibt technisch gesperrt (siehe oben). `PersonalDataProvider` (partial, Freitext ausgeschlossen) und
  `PermissionProvider` (fail-closed) sind umgesetzt. Betroffenenrechte
  (Einschränkung/Löschung) und Backup sind entschieden (Simon, 01.12.2026):
  Art. 15 partial über PersonalDataProvider, Löschung über manuellen Löschpfad
  und Retention, Backup über die Nextcloud-Plattform — im Katalog eingetragen.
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
- **Store-/Releaseweg**: Rebrand und technische Identität, reale Installations-/Kompatibilitäts- und Anhang-Parallelitätsnachweise vor Release abschließen. Erledigt: Gremien-Suite-Navigation über öffentlichen `SuiteMenuCapability`-Vertrag (inkl. `menu_apps`-Fallback, ohne private API); Retentions-Synchronisierung war im damaligen Kandidaten erprobt, ist nach Review vom 02.12.2026 wieder offen; echte Handbuch-Screenshots mit synthetischen Demo-Daten (DDEV 01.12.2026); API-Abnahme SB-06..SB-30 in DDEV (Ergebnisse in `docs/manual-acceptance.md`). Erledigt zusätzlich (DDEV 01.12.2026): L10N-Abnahme de/en gegen laufende Instanz, SB-29 echter DB-/AppData-Parallelitätslauf (DELETE || Upload/Eintrag → 403 nach Sperrerwerb, keine Orphans), Fresh-Reinstall (Tabellen gedroppt, app:enable → 5 Tabellen + 5 Migrationen neu, API 201, CSS/JS über HTTPS mit korrektem Content-Type). Offen: Rebrand/technische Identität, Store-Release-Gates. Bisherige Staging-/Bundlewege erteilen keine Storefreigabe.
- **L10N (ZM-06)**: manuelle Browserabnahme in beiden Locales (de, en); jeder neue
  sichtbare Text landet vorab markiert in `l10n/en.*`/`l10n/en_GB.*` (Rohtext-Gate).
