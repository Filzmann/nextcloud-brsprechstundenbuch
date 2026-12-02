# Aufbewahrungsscope – Entscheidung vom 02.12.2026

Diese Bestandsaufnahme grenzt die app-eigenen Gremiendaten ab. Offene Arbeit
steht ausschließlich in `ROADMAP.md`; der Processing-Katalog ist die Quelle
für Verarbeitungsmetadaten.

## Geltende Scopeentscheidung

Sprechstunden, Einträge, Anhänge und insbesondere laufende Einzelfälle gehören
dem Gremium. Ausscheiden oder Wiedereintritt der erfassenden Person lösen keine
automatische Löschung aus. Ihre UID ist eine Herkunftsreferenz und keine private
Datenhoheits- oder Löschgrenze.

Private Retention vorhandener persönlicher Nextcloud-Ordner, Kalender und
Notizen gehört nach ausdrücklicher Klarstellung von Simon nicht in diese App.
Die zuvor diskutierte Karenz und private Zuständigkeitsübertragung werden hier
nicht implementiert. Dafür entstehen keine app-eigenen Rollen, Fristen oder
Zugriffs-/Löschverfahren.

## Tatsächlich vorhandene Daten

| Bestand | Appverantwortung | Aufbewahrungsgrenze |
|---|---|---|
| Sprechstunden und Einträge | App-DB, Herkunft über `member_uid` | Gremiendaten; keine UID-weite Austrittslöschung |
| Einzelfälle und laufende Verfahren | App-DB mit Sprechstunden-/Eintragsreferenzen | Gremiendaten; Lebenszyklus fachlich gesondert festzulegen |
| Anhänge | AppData je Eintrag | Gremienanhänge; kein persönlicher Nutzerordner |
| Kalenderübertragung | Ausdrücklicher Termintransfer in gewählten beschreibbaren eigenen/geteilten Kalender | Keine allgemeine Retentions- oder Kalenderlöschautorität |
| Fallfeld `notiz` | Inhalt einer gemeinsam lesbaren Fallakte | Gremiendatum; keine private Notiz aufgrund des Namens |
| Historische Amtszeitmarker | AppConfig `amtszeit_ende_<uid>` | Keine aktuelle Löschautorität; zur Bestandsklärung unverändert |
| Persönliche Nextcloud-Dateien/Kalender/Notizen | Zuständige native Plattform oder andere Fachapp | Außerhalb des Retentionsumfangs dieser App |

## Sichere Ausführung

`RetentionService::run()` bleibt vollständig wirkungslos. Er ändert weder
Marker noch Sprechstunden, Einträge, Fälle oder Anhänge. Auch alte/gecachte
`ready`-Konfigurationen aktivieren keine Löschung. Der frühere Wiederaufnahme-
endpoint bleibt abgelehnt. Neue Installationen registrieren keinen täglichen
Retentionjob; bereits registrierte Altjobs können keine Daten verändern.

Fachzugriff und ausdrücklich erlaubte manuelle Löschung bleiben bestehende,
separat serverseitig geprüfte Fachverfahren. Diese Scopeentscheidung erweitert
keine Rechte. Der PersonalDataProvider verwendet die Aufbewahrungsbeschreibung
des app-eigenen Processing-Katalogs und behauptet keine Austrittslöschung.

## Noch offene Gremiendatenentscheidung

`PRIVACY-DECISION-REQUIRED` bleiben zweckbezogene Lebenszyklus-, Einschränkungs-
und Lösch-/Anonymisierungsregeln für Sprechstunden und Fälle sowie das zuständige
fachliche Freigabeverfahren. Das Erhalten beim Ausscheiden legitimiert keine
unbegrenzte Aufbewahrung. Bestehende manuelle Gesamtlöschrechte sind gegen die
Gremienownership und laufende verknüpfte Fälle zu bewerten.

Plattform-Backup bleibt außerhalb der App. Die App legt keine eigenen
Sicherungskopien und keine zentrale Schattenablage an.

## Prüfbeweise und Grenzen

Echte Service-Regressionen sichern Gremiendaten, laufende Fälle, Anhänge und
Marker bei Austritt, Wiedereintritt sowie wiederholten Altjob-Aufrufen ab.
Die UI-/Processing- und Jobregistrierungstests sichern die Scopebereinigung.
Keine persönliche Nextcloud-Datei oder Kalender wird dafür eingelesen oder
gelöscht. Keine DDEV-, Bestandsdaten- oder Releaseaktion wurde ausgeführt.
