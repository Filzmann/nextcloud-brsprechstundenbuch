# Roadmap

Fachbeschreibung vom 28.11.2026 (Simon): BR-Sprechstundenbuch mit konfigurierbaren
Bereichen (Post, Telefon, E-Mail, Fax, Kopano, Besuch, TODOs), Absender/Beteiligten,
Kurzinhalt, Aktion/Ablage (digital/analog), Wichtig-Markierung, Einzelfällen
(extra Tab) und Sprechstundenberichten für die folgende Sitzung.

Noch offen vor fachlicher Umsetzung:

- **Datenmodell und Migration**: Sprechstunde (BR-Mitglied-UID, Datum) ist umgesetzt
  (`brsprech_sp`) und Einträge je Bereich inkl. Wichtig-Flag (`brsprech_eintraege`)
  sind umgesetzt. Noch offen: Einzelfall-Verknüpfung und -Akte, konfigurierbare
  Bereichs-Vorgaben (Admin-Setting), Sprechstundenberichte.
- **Konfigurierbare Bereiche**: Admin-Setting, welche Bereiche aktiv sind; Default
  und Deaktivierungsfolgen fachlich festlegen.
- **Berechtigungsvertrag**: BR-Mitgliedschaft fail-closed über
  `flz_permission_matrix` PublicApi V1 (`BrRoleSnapshotService`); Trennung eigene vs.
  fremde Sprechstunden und Einzelfälle; eigener `PermissionProvider` samt Negativtests.
- **Datenschutz**: Rechtsgrundlage, Retention, Betroffenenrechte und Backup für
  `sprechstundenbuch_eintraege` und `einzelfaelle` entscheiden
  (`PRIVACY-DECISION-REQUIRED` im Katalog); `PersonalDataProvider` mit erster
  persistierender Fachfunktion umsetzen.
- **Einzelfall-Vorlage**: Felder aus der Vorlage (Notiz/Datum, Name/Kontakt/Tel./
  E-Mail, Status, Betriebszugehörigkeit, Einsätze, Büro, Einsatzbegleitung,
  Thema/Fragestellung, Information, bisherige Maßnahmen, Bookmarks, Maßnahmen,
  weiterleiten an, übergeben an) als Datenmodell und UI.
- **Sprechstundenbericht**: Bericht aus den Sprechstunden für das Protokoll der
  folgenden Sitzung; Umfang und Export-/Dokumenterzeugung sind ein eigener
  Freigabeschritt (Dateiablage/Dokumenterzeugung).
- **OrgSuite-BR-Menü**: Aufnahme in den BR-Suite-Bereich von orgsuite ist eine
  gesondert zu beauftragende Cross-App-Änderung.
- **Store-/Releaseweg**: eigener App-Store-Kandidat nach ADR 0001 erst nach
  fachlicher Fertigstellung und Zertifikatsprozess entscheiden.
- **L10N (ZM-06)**: manuelle Browserabnahme in beiden Locales (de, en); jeder neue
  sichtbare Text landet vorab markiert in `l10n/en.*`/`l10n/en_GB.*` (Rohtext-Gate).
