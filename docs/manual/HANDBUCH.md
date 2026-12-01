# BR-Sprechstundenbuch

Dokumentation von BR-Sprechstunden: Anliegen, Aktionen, Ablage und Einzelfälle.

Dieses Handbuch beschreibt den aktuellen Entwicklungsstand. Die Oberfläche
verwendet derzeit noch die Bezeichnung „BR-Sprechstundenbuch“ und
BR-spezifische Vorgaben. Die Öffnung für weitere Gremien ist noch nicht
abgeschlossen.

**Bildstand vor der Veröffentlichung:** Die drei eingebundenen Bilder sind
schematische Platzhalter. Sie zeigen keine aufgenommenen Ansichten der App
und dürfen nicht als Beleg für ihre Bedienung oder Abnahme verwendet werden.
Vor einem Release müssen sie durch tatsächliche App-Screenshots mit
synthetischen Demo-Daten ersetzt werden. Alle Bilder verwenden ausschließlich
synthetische Demo-Daten.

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

![Platzhalter: Die spätere Aufnahme muss die tatsächliche Sprechstundenübersicht zeigen](screenshots/hauptansicht.png)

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
- **Wichtig:** Markieren Sie Einträge, auf die besonders geachtet werden soll.

Mit dem Stiftsymbol bearbeiten Sie einen vorhandenen Eintrag. Der Haken
„Änderung speichern“ speichert die Bearbeitung; „Abbrechen“ verwirft die
aktuelle Eingabe. Achten Sie auf die Rückmeldung „Eintrag gespeichert.“ oder
auf eine Fehlermeldung.

![Platzhalter: Die spätere Aufnahme muss eine tatsächliche Eintragsbearbeitung zeigen](screenshots/bedienung.png)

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

Ohne gültige Gruppe sind Fachzugriff und automatische Aufbewahrungsaktionen
gesperrt. Es wird keine Gruppe automatisch angelegt oder als Standard
ausgewählt. Nur native Nextcloud-Administratoren können die Gruppenzuordnung
ändern. Diese technische Berechtigung gewährt allein keinen Zugriff auf die
Sprechstunden; dafür ist ebenfalls die Gruppenmitgliedschaft erforderlich.

Die Berechtigungsmatrix ist eine optionale Übersicht über Berechtigungen.
Sie ist keine Voraussetzung für die Nutzung und ersetzt die
app-eigene Gruppenkonfiguration nicht.

![Platzhalter: Die spätere Aufnahme muss die tatsächliche Gruppenwahl und den Pausenhinweis zeigen](screenshots/admin.png)

### Aufbewahrung und Gruppenänderungen

Der aktuelle fachliche Aufbewahrungsvertrag sieht die Löschung ein Jahr
nach Ende der Gremienmitgliedschaft vor. Die automatische Ausführung ist im
jetzigen Entwicklungsstand jedoch grundsätzlich ausgesetzt, auch nach der
ersten Gruppenwahl. Gruppenänderungen und Löschvorgänge müssen vor der
Freigabe gemeinsam sicher berücksichtigt werden. Diese technische
Sicherheitspause legt keine neue Aufbewahrungsfrist fest.

Der tägliche Hintergrundlauf verändert daher weder Endmarker noch Fachdaten.
Die Adminansicht zeigt „Aufbewahrung angehalten“ und erklärt die ausstehende
Freigabe. Die ausdrücklich erlaubte manuelle Löschung eigener Sprechstunden
bleibt davon getrennt verfügbar.

Wird die ausgewählte Gruppe geändert oder gelöscht, wird die automatische
Aufbewahrung angehalten. Die Adminansicht zeigt „Aufbewahrung angehalten“.
Die Pause verhindert sowohl neue Endmarker als auch automatische Löschungen;
vorhandene Marker werden dabei nicht stillschweigend neu bewertet. Eine
Erstkonfiguration bei bereits vorhandenen Fachdaten kann diese Pause ebenfalls
auslösen.

Erneutes Speichern derselben oder einer anderen Gruppe hebt die Pause nicht
auf. Für die Wiederaufnahme ist im aktuellen Entwicklungsstand ein gesondert
geprüftes Verfahren nötig; dafür gibt es hier keinen Freigabeschalter.
Löschen Sie keine Konfigurationswerte auf Verdacht. Die technische
Administration muss vor der Wiederaufnahme die Zuordnung bestehender Daten
und den fachlichen Umgang mit den Endmarkern klären.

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

### Noch benötigte App-Aufnahmen

Vor dem Release sind drei echte Ansichten mit ausschließlich synthetischen
Demo-Daten aufzunehmen:

1. Sprechstundenübersicht mit einem Demo-Termin, Bearbeiteranzeige und
   Schaltfläche „Öffnen“.
2. Detailansicht mit einem sachlich neutralen Demo-Eintrag, Bearbeitung,
   Anhang und Kalenderauswahl.
3. Native Adminseite mit gültiger Gremiengruppe und verständlich sichtbarem
   Hinweis auf eine angehaltene Aufbewahrung.

Die Bilddateien und ihre Beschreibungen im Screenshot-Manifest müssen zur
abgenommenen Appversion passen. Ein formal erfolgreiches Handbuchprüfskript
bestätigt die Dateistruktur, ersetzt aber diese Inhalts- und Bildprüfung
nicht.
