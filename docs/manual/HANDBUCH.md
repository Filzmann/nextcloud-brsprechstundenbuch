# Filzmann BR-Sprechstundenbuch

Das BR-Sprechstundenbuch dokumentiert die Sprechstunden Ihrer Betriebsratsmitglieder.
In einer Sprechstunde werden Post, Telefonate, E-Mails, Faxe, Besuche und TODOs je
konfigurierbarem Bereich mit Absender, Kurzinhalt und ausgeführter Aktion erfasst.
Wichtige Einträge können markiert werden und aus ihnen kann ein Einzelfall entstehen.

## Für Anwenderinnen und Anwender

### Sprechstunden-Übersicht (Hauptansicht)

Die Startseite listet alle Sprechstunden rückwärts sortiert nach Datum. Über den
Plus-Button „Ich habe jetzt Sprechstunde" legen Sie eine neue Sprechstunde an — ohne
Angabe eines Datums wird der aktuelle Tag verwendet. Pro Datum ist genau eine
Sprechstunde pro BR-Mitglied möglich.

![Hauptansicht des Sprechstundenbuchs mit synthetischen Demo-Daten](screenshots/hauptansicht.png)

### Sprechstunde bearbeiten (Bedienung)

Ein Klick auf eine Sprechstunde öffnet die Detailansicht im selben Tab. Dort erfassen
Sie Ereignisse (Art, Absender/Beteiligte, Kurzinhalt, Aktion/Ablage digital oder
analog), laden weitere BR-Mitglieder als Bearbeiter ein und können wichtige Einträge
markieren. Aus einem markierten Eintrag legen Sie bei Bedarf einen Einzelfall an; bei
bestehenden Fällen aus anderen Sprechstunden wird eine Verknüpfung hinzugefügt und
ältere Maßnahmen wandern nach „Bisherige Maßnahmen“.

![Bedienung einer Sprechstunde mit synthetischen Demo-Daten](screenshots/bedienung.png)

### Einzelfälle

Im Tab „Einzelfälle“ sehen Sie alle angelegten Fälle mit Status und verknüpften
Sprechstunden. Das Fallformular ist in Sektionen gegliedert; die Sektionen lassen sich
per Stift einzeln entsperren, „Maßnahmen“ ist immer offen.

### Sprechstundenbericht an BR-TOP

Für jede Sprechstunde nach der letzten bis einschließlich der laufenden regulären
BR-Sitzung liefert die App auf berechtigte Anfrage Datum, BR-Mitglied und nur die
Kurztexte wichtiger Ereignisse — ideal für TOP 4 der Sitzung.

## Für Administratorinnen und Administratoren

### Einrichtung

Aktivieren Sie die App in der App-Verwaltung. Die Fachrechte werden serverseitig über
die app-lokal gewählte native Nextcloud-Gremiengruppe vergeben; ohne gültige
Gruppenwahl bestehen keine Fachrechte. Die Berechtigungsmatrix
(`flz_permission_matrix`) ist optional und keine Rollenquelle.

### Bereiche verwalten

Im Tab „Einstellungen“ (nur Admin) legen Sie die Sprechstundenbereiche an, benennen
sie um oder löschen sie. Alle BR-Mitglieder sehen alle Sprechstunden und Einträge;
geschrieben werden darf nur in der eigenen Sprechstunde oder als eingeladener
Bearbeiter.

![Admin-Bereich mit synthetischen Demo-Daten](screenshots/admin.png)

### Demo-Content

Mit `occ brsprechstundenbuch:demo:seed` legen Sie synthetische Demo-Sprechstunden und
ein Demokonto an, mit `occ brsprechstundenbuch:demo:cleanup` räumen Sie alles wieder
auf. Der Datenschutzbeauftragte kann den Demo-Content zentral über den Admin-Bereich
von `flz_organization` gesammelt (de-)aktivieren.

### Querverträge zu anderen Apps

- **brtop** liefert die Sitzungstermine, an denen Sprechstundenberichte relevant
  sind. Es ist ratsam, beide Apps zu betreiben, damit das Protokoll der Sitzung direkt
  auf die Sprechstundenberichte zugreifen kann.
- **flz_permission_matrix** kann die BR-Rollen und Berechtigungen zentral sichtbar
  machen; **flz_data_protection** bündelt Auskunft (Art. 15) und Aufbewahrung über
  alle Fach-Apps.

## Anhang für Entwicklerinnen und Entwickler: offene Verträge (V1)

Die App stellt öffentliche V1-Verträge bereit (kanonische Quelle:
`lib/PublicApi/V1/Contract.php`, Version 1.0, Handshake über `APP_ID`/`VERSION`/
`supports()`):

- `SprechstundenberichtService` / `SprechstundenberichtSnapshot` — Bericht für
  BR-TOP (Datum, BR-Mitglied, Kurztexte markierter Ereignisse).
- `SprechstundenprotokollService` / `SprechstundenprotokollSnapshot` — Protokoll-
  Ausschnitt für die Sitzung.
- `ProductFamilyCapability` — Produktfamilie `br` für OrgSuite/Navigation.

Verbraucherseitig gelten die Regeln des zentralen Registers
(`docs/contracts/public-v1-registry.md` im Parent): fail-closed (fehlender Provider
liefert kontrolliert leer, nie Rechte), additive Änderungen nur, deny by default.
Demo-Content-Vertrag DC-01: `install()`/`cleanup()` wirken nur auf app-eigene Daten
und registrierte Demokonten.

Alle Screenshots in diesem Handbuch zeigen ausschließlich synthetische Demo-Daten.
