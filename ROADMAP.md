# Roadmap

Fachbeschreibung vom 28.11.2026 (Simon): BR-Sprechstundenbuch mit konfigurierbaren
Bereichen (Post, Telefon, E-Mail, Fax, Kopano, Besuch, TODOs), Absender/Beteiligten,
Kurzinhalt, Aktion/Ablage (digital/analog), Wichtig-Markierung, Einzelfällen
(extra Tab) und Sprechstundenberichten für die folgende Sitzung.

Fachliche Entscheidungen vom 28.11.2026 (Simon):

- **Rechtsgrundlage**: Art. 6 Abs. 1 lit. c DSGVO (rechtliche Verpflichtung aus
  BetrVG/Mitbestimmung) für Einträge und Einzelfälle — im Katalog eingetragen.
- **Retention**: umgesetzt (v0.1.0-dev.6) — täglicher `RetentionJob` löscht 1 Jahr
  nach Amtszeitende (Ende der BR-Mitgliedschaft) alle Daten des Mitglieds; bei
  unklarem Provider-Stand wird nie gelöscht (fail-safe).
- **Löschrecht**: zusätzlich manuelles Löschen — das BR-Mitglied kann eine eigene
  Sprechstunde samt Einträgen und Fällen jederzeit vor Ablauf der Retention-Frist
  löschen (umgesetzt v0.1.0-dev.9, `DELETE /api/sprechstunden/{id}`, CSRF,
  Eigentümerprüfung serverseitig).
- **Sichtbarkeit**: Alle BR-Mitglieder sehen alle Sprechstunden und Einträge;
  Schreiben bleibt auf die eigene Sprechstunde beschränkt.
- **Bereiche**: Alle 7 (Post, Telefon, E-Mail, Fax, Kopano, Besuch, TODOs) aktiv;
  Admin-Konfiguration der Bereiche folgt.
- **Sprechstundenbericht**: vorausgefüllte (Sub-)TOPs unter „Bericht aus den
  Sprechstunden“ in brtop — Sitzung nach der Sprechstunde (Cross-App-Vertrag folgt).
- **Store**: vorerst kein App-Store-Release; erst wenn sich die App bewährt hat.

Noch offen vor weiterer fachlicher Umsetzung:

- **Datenmodell und Migration**: Sprechstunde (`brsprech_sp`), Einträge
  (`brsprech_eintraege`) und Einzelfall-Akte (`brsprech_faelle`, extra Tab, Status-
  maschine mit Übergangsprüfung) sind umgesetzt. Noch offen: konfigurierbare
  Bereichs-Vorgaben (Admin-Setting), Sprechstundenberichte.
- **Konfigurierbare Bereiche**: umgesetzt (v0.1.0-dev.5) — Admin-Setting in eigener
  Admin-Section, Default alle 7; Deaktivierungsfolge: neue Einträge des Bereichs
  werden mit 422 abgelehnt, bestehende Einträge bleiben sichtbar.
- **Berechtigungsvertrag**: umgesetzt — BR-Mitgliedschaft fail-closed über
  `flz_permission_matrix` V1, Trennung eigene vs. fremde Sprechstunden, eigener
  `PermissionProvider` mit Negativtests.
- **Datenschutz**: Rechtsgrundlage und Retention entschieden und umgesetzt (siehe
  oben); `PersonalDataProvider` (partial, Freitext ausgeschlossen) und
  `PermissionProvider` (fail-closed) sind umgesetzt. Betroffenenrechte
  (Einschränkung/Löschung) und Backup bleiben `PRIVACY-DECISION-REQUIRED`.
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
- **Store-/Releaseweg**: vorerst kein Store-Release (Entscheidung 28.11.2026),
  nur wenn sich die App bewährt.
- **L10N (ZM-06)**: manuelle Browserabnahme in beiden Locales (de, en); jeder neue
  sichtbare Text landet vorab markiert in `l10n/en.*`/`l10n/en_GB.*` (Rohtext-Gate).
