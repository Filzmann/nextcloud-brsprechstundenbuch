# BR-Sprechstundenbuch

Dokumentation von BR-Sprechstunden: Anliegen, Aktionen, Ablage und Einzelfälle.

Dieses Handbuch beschreibt den aktuellen Entwicklungsstand. Die Oberfläche
verwendet derzeit noch die Bezeichnung „BR-Sprechstundenbuch“ und
BR-spezifische Vorgaben. Die Öffnung für weitere Gremien ist noch nicht
abgeschlossen.

**Bildstand:** Die drei eingebundenen Bilder sind tatsächliche Aufnahmen der
App (lokale DDEV-Instanz, 01.12.2026). Alle Bilder verwenden ausschließlich
synthetische Demo-Daten (Demo-Gruppe „br-demo“, Nutzer „br-demo-1“/„br-demo-2“,
synthetische Einträge und ein synthetisches Demo-Dokument).

## Für Anwenderinnen und Anwender

### Zugang und Sichtbarkeit

Melden Sie sich mit Ihrem eigenen Nextcloud-Konto an und öffnen Sie den
bereitgestellten Einstieg „Sprechstunden“. Für den Fachzugriff muss Ihr Konto
der von der Administration ausgewählten Gremiengruppe angehören. Bei „Kein
Zugriff“ wenden Sie sich an die zuständige Administration. Die Installation
der Berechtigungsmatrix ist für den Fachzugriff nicht erforderlich.

Alle Mitglieder dieser Gruppe können die Sprechstunden, Einträge, Anhänge
und Einzelfälle des Gremiums lesen. Die App ist deshalb keine persönliche,
nur für Sie sichtbare Notizablage. Erfassen Sie nur Angaben, die das Gremium
für die Bearbeitung des Anliegens benötigt.

Eine Sprechstunde dürfen Sie bearbeiten, wenn Sie sie selbst erstellt haben
oder als Bearbeiterin oder Bearbeiter eingeladen wurden und weiterhin zur
Gremiengruppe gehören. Nur die erstellende Person kann weitere Bearbeiter
einladen, deren Einladung entfernen und die ganze Sprechstunde löschen.

### Eine Sprechstunde beginnen

Die Startansicht zeigt die erfassten Sprechstunden mit Datum, Uhrzeit,
ausführendem Mitglied, Bearbeitern und Anzahl der Einträge. Mit „Öffnen“
wechseln Sie zur Detailansicht eines Termins.

1. Wählen Sie „Ich habe jetzt Sprechstunde“.
2. Die App legt die Sprechstunde für das aktuelle Datum und Ihr angemeldetes
   Konto an und öffnet sie.
3. Beachten Sie eine angezeigte Fehlermeldung. Der aktuelle Stand enthält
   feste Vorgaben für reguläre Sprechstunden: montags und freitags 10–13 Uhr,
   mittwochs 12–15 Uhr. Diese Zeiten sind noch nicht allgemein konfigurierbar.

![Sprechstundenübersicht mit synthetischen Demo-Terminen](screenshots/hauptansicht.png)

### Anliegen als Eintrag dokumentieren

In der Detailansicht werden die Anliegen als Zeilen angezeigt. Wählen Sie
beim Erfassen oder Bearbeiten den passenden Bereich, beispielsweise Telefon,
E-Mail oder Besuch. Die verfügbaren Bereiche legt das Gremium fest.

- **Beteiligte:** Tragen Sie die für das Anliegen erforderlichen Personen oder
  Stellen ein.
- **Inhalt:** Beschreiben Sie das Anliegen kurz und sachlich.
- **Tags:** Verwenden Sie kurze Schlagwörter, wenn diese die spätere Suche
  unterstützen.
- **Aktion:** Halten Sie fest, was getan wurde oder wo Unterlagen abgelegt
  sind.
- **Wichtig** – Bei angebundenem BR-TOP kann dieser Kurzinhalt im
  [Sprechstundenbericht](#sprechstundenbericht-an-br-top) der folgenden
  BR-Sitzung erscheinen. Prüfen Sie vor dem Markieren, welche Angaben das
  Gremium im Protokoll benötigt.

Mit dem Stiftsymbol bearbeiten Sie einen vorhandenen Eintrag. Der Haken
„Änderung speichern“ speichert die Bearbeitung; „Abbrechen“ verwirft die
aktuelle Eingabe. Achten Sie auf die Rückmeldung „Eintrag gespeichert.“ oder
auf eine Fehlermeldung.

![Detailansicht einer Sprechstunde mit synthetischen Demo-Einträgen](screenshots/bedienung.png)

### Anhänge und Kalendertermine

Über „Dateien auswählen“ fügen Sie einem Eintrag Dokumente hinzu. Je Eintrag
sind höchstens zehn Anhänge mit jeweils maximal 25 MB möglich. Leere Dateien
werden abgewiesen. Über den Dateinamen laden berechtigte Mitglieder einen
Anhang herunter. „Anhang entfernen“ steht nur den für diese Sprechstunde
schreibberechtigten Personen zur Verfügung.

Das Kalendersymbol öffnet „Termin bearbeiten“. Wählen Sie einen verfügbaren,
beschreibbaren Kalender aus und geben Sie Titel, Beginn und Ende an.
„Speichern“ übernimmt den Termin in den gewählten Kalender. Prüfen Sie vor
dem Speichern, wer diesen Kalender sehen kann; seine Freigaben werden durch
die Sprechstunden-App nicht geändert. Ein nicht mehr vorhandener oder
schreibgeschützter Zielkalender wird nicht durch einen anderen Kalender
ersetzt.

### Gemeinsam bearbeiten und Einzelfälle führen

Die erstellende Person kann über das Plus neben der Überschrift weitere
Mitglieder als Bearbeiter einladen. Geben Sie deren Nextcloud-Nutzernamen ein.
Eine Einladung erweitert die Schreibrechte für diese Sprechstunde; sie
ersetzt keine Mitgliedschaft in der Gremiengruppe.

Ein Einzelfall entsteht nur durch eine ausdrückliche Aktion. Verwenden Sie
„Fallaufnahme“ beim Eintrag oder „Einzelfall anlegen“ im Tab „Einzelfälle“.
Wählen Sie die passende Sprechstunde und gegebenenfalls den zugehörigen
Eintrag. Erfassen Sie nur die für diesen Fall nötigen Kontakt-, Themen- und
Maßnahmenangaben und wählen Sie „Fall speichern“.

Neue Fälle beginnen mit „offen“. Danach sind „in_bearbeitung“ und „erledigt“
möglich. Ein erledigter Fall kann wieder auf „in_bearbeitung“ gesetzt werden.
Der Status beschreibt den Arbeitsstand und löst selbst keine Löschung aus.

### Eine Sprechstunde löschen

Die erstellende Person kann in der Detailansicht „Sprechstunde löschen“
wählen und die Nachfrage bestätigen. Die Löschung umfasst die zur
Sprechstunde gehörenden Einträge, Einzelfälle und die von dieser App
verwalteten Anhänge. Sie kann in der App nicht rückgängig gemacht werden.

Bei einer Fehlermeldung ist die Löschung möglicherweise noch nicht
abgeschlossen. Wenden Sie sich an die Administration und beachten Sie die
Fehlermeldung. Ein erneuter Versuch ist vorgesehen; bereits entfernte
Anhangdateien können dabei schon fehlen.

## Für Administratorinnen und Administratoren

### Gremiengruppe einrichten

Aktivieren Sie die App in der Nextcloud-App-Verwaltung. Legen Sie in der
nativen Nextcloud-Benutzerverwaltung eine passende Gruppe an oder verwenden
Sie eine vorhandene Gruppe. Ordnen Sie die berechtigten Gremienmitglieder
dieser Gruppe zu.

1. Öffnen Sie den eigenen Administrationsbereich der Sprechstunden-App in
   den Nextcloud-Verwaltungseinstellungen.
2. Tragen Sie unter „Gremiengruppe“ die genaue Kennung der vorhandenen
   Nextcloud-Gruppe ein.
3. Wählen Sie „Gremiengruppe speichern“ und prüfen Sie die Rückmeldung.
4. Prüfen Sie mit einem Mitgliedskonto den Fachzugriff und mit einem
   Nichtmitglied die Zugriffsverweigerung.

Ohne gültige Gruppe ist der Fachzugriff
gesperrt. Es wird keine Gruppe automatisch angelegt oder als Standard
ausgewählt. Nur native Nextcloud-Administratoren können die Gruppenzuordnung
ändern. Diese technische Berechtigung gewährt allein keinen Zugriff auf die
Sprechstunden; dafür ist ebenfalls die Gruppenmitgliedschaft erforderlich.

Die Berechtigungsmatrix ist eine optionale Übersicht über Berechtigungen.
Sie ist keine Voraussetzung für die Nutzung und ersetzt die
app-eigene Gruppenkonfiguration nicht.

![Adminseite „Gremiengruppe“ mit Gruppenwahl und Pausenhinweis](screenshots/admin.png)

### Gremiendaten und Gruppenänderungen

Sprechstunden, Einträge, Anhänge und laufende Einzelfälle gehören dem Gremium.
Sie bleiben erhalten, wenn die Person, die sie erfasst hat, ausscheidet oder
später wieder eintritt. Ein Wechsel der eingerichteten Gremiengruppe ändert
Zugriffsrechte, löst aber keine automatische Löschung aus.

Private Retention vorhandener persönlicher Nextcloud-Ordner, Kalender und
Notizen gehört nicht zum Umfang dieser App. Die App durchsucht oder löscht
solche Daten nicht zur Aufbewahrungsverwaltung. Die ausdrückliche Übertragung
eines Termins in einen ausgewählten Kalender erteilt ihr keine allgemeine
Löschberechtigung über diesen Kalender.

Die frühere automatische Austrittslöschung lässt sich nicht wieder aufnehmen.

### Gremiendaten-Aufbewahrung einstellen

Unter „Gremiendaten-Aufbewahrung“ im selben Administrationsbereich legen Sie
fest, wie lange Gremiendaten nach dem Ende der Gremien-Amtszeit aufbewahrt
werden:

1. **Aufbewahrungsmodus**: „Frist ab Gremiumsende (Standard: ein Jahr)“ oder
   „Unbegrenzte Speicherung“.
2. **Gremiumsende**: Datum, an dem die Amtszeit des Gremiums endet. Daraus
   berechnet die App das Fristende (Gremiumsende plus ein Jahr). Ohne Datum
   im Modus „Frist“ wird nichts verändert.
3. **Pseudonymisieren**: Ist der Schalter aktiv (Standard), werden nach
   Fristablauf automatisch alle persönlichen Referenzen (Mitglieds-UIDs,
   Absender, Beteiligte, hochladende Personen, Kontaktdaten der Einzelfälle)
   durch Pseudonyme ersetzt. Fachliche Inhalte der Einträge und Fälle sowie
   Anhang-Dateinamen bleiben als Gremiumdatensatz erhalten. Ist der Schalter
   aus, werden die Daten nach Fristablauf gehalten und nichts ersetzt.

Ein täglicher Hintergrundjob prüft die Frist und führt die Pseudonymisierung
aus. Jeder Lauf wird protokolliert. Die Pseudonymisierung ist idempotent:
Bereits pseudonymisierte Werte werden nicht erneut verändert.

Die Gremiengruppe steuert weiterhin die fachlichen Zugriffsrechte. Ohne gültige
Gruppe ist der Fachzugriff gesperrt; technische Administration erhält dadurch
keinen Fachvollzugriff. Das ausdrücklich erlaubte manuelle Löschen einer eigenen
Sprechstunde bleibt ein davon getrennter fachlicher Vorgang.

### Bereiche und Betrieb

Die Bereiche für neue Einträge können im Tab „Einstellungen“ der App
angelegt, umbenannt oder entfernt werden, wenn der Tab für das Konto
verfügbar ist. Beim Entfernen eines bereits verwendeten Bereichs verlangt
die App eine Entscheidung: Alteinträge behalten und den Bereich archivieren
oder einem anderen Bereich zuordnen. Mindestens ein Bereich muss aktiv
bleiben.

Stellen Sie sicher, dass die Nextcloud-Hintergrundaufgaben regelmäßig
ausgeführt werden. Bei Speicher- oder Löschfehlern darf ein fehlgeschlagener
Lauf nicht als abgeschlossene Löschung behandelt werden. Die App unterstützt
wiederholte Löschversuche und erhält dafür die benötigten Metadaten, soweit
der Speicherfehler dies zulässt.

Individuelle Einschränkungs-, Lösch- und Anonymisierungsverfahren sowie
Backup und Wiederherstellung sind noch nicht vollständig fachlich
freigegeben. Der hier beschriebene automatische Lauf ersetzt diese
Entscheidungen nicht. Vor einer produktiven Veröffentlichung müssen diese
offenen Punkte und der reale Installations- und Betriebsablauf geklärt sein.

### Sprechstundenbericht an BR-TOP

Wenn Sie die Protokollvorlage der nächsten regulären BR-Sitzung in BR-TOP
vorbereiten, erscheinen unter „4. Bericht aus den Sprechstunden“ die
Sprechstunden nach der vorigen Sitzung bis einschließlich des aktuellen
Sitzungstags. Jede erhält eine Überschrift mit Datum und BR-Mitglied.
Darunter stehen die Kurztexte der als wichtig markierten Ereignisse oder
„Keine wichtigen Ereignisse“. Voraussetzung sind die Sitzungsberechtigung
in BR-TOP und die Mitgliedschaft in der Gremiengruppe des Sprechstundenbuchs
mit demselben angemeldeten Konto.

Prüfen und bearbeiten Sie die Texte im Protokoll. Die Übernahme umfasst
keine separaten Felder für Beteiligte, Aktionen, Anhänge oder Einzelfälle.
Ein Kurztext kann selbst Namen enthalten. Einladung und E-Mail enthalten
die übernommenen Texte nicht. Ändern Sie ein Ereignis später im
Sprechstundenbuch, bleibt das bereits erstellte Protokoll erhalten.

Ohne BR-TOP ist das Sprechstundenbuch eigenständig nutzbar.

### App-Aufnahmen

Die drei Handbuch-Abbildungen (`screenshots/hauptansicht.png`,
`screenshots/bedienung.png`, `screenshots/admin.png`) sind echte Aufnahmen der
App mit ausschließlich synthetischen Demo-Daten und im Screenshot-Manifest
(`screenshots.tsv`) beschrieben.
