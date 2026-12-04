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

## Addendum 03.12.2026: Gremiendatenentscheidung getroffen und umgesetzt (Simon)

Die offene `PRIVACY-DECISION-REQUIRED` ist entschieden: Die Aufbewahrung der
Gremiendaten ist **admin-konfigurierbar** (`gremiendaten_retention_v1`):

- Modus „Frist ab Gremiumsende“ (Standard, Frist = 1 Jahr ab Gremiumsende) oder
  „unbegrenzte Speicherung“ (ausdrücklich zulässig).
- Automatische **Pseudonymisierung** persönlicher Referenzen nach Fristablauf
  (Standard aktiv, deaktivierbar; dann Halten mit Audit).
- Umsetzung: `GremiendatenRetentionSettings` (Validierung, Fristende,
  deterministisches Pseudonym `pseudonym-<12 hex>` aus SHA-256 über
  `brsprechstundenbuch|<wert>`), `RetentionService::run()` mit täglichem
  `RetentionJob` (in `Application::register` registriert), Pseudonymisierung
  über `SprechstundenStore::pseudonymizePersonalReferences()` (Mitglieds-UIDs,
  Einladende, Absender, Beteiligte, hochladende Personen, Kontaktdaten der
  Einzelfälle; fachliche Freitextinhalte und Anhang-Dateinamen bleiben als
  Gremiumdatensatz erhalten, weil der AppData-Ablagepfad vom Dateinamen abhängt).
  Jeder Lauf schreibt ein Audit nach `retention_last_run` (AppConfig).
- Processing-Katalog: Retention-Policy `gremiendaten_retention_konfigurierbar`,
  Aktion `anonymize`; `erasure_or_anonymization` ist als entschieden dokumentiert.
- Admin-UI: eigene Sektion in den App-Einstellungen, Route
  `POST /admin/gremiendaten-retention` (nur Nextcloud-Admins, CSRF aktiv).

Der frühere UID-weite Löschpfad bleibt wirkungslos; bestehende Amtszeitmarker
bleiben für die Bestandsklärung unverändert. Bestehende manuelle
Gesamtlöschrechte bleiben ein eigener Fachpfad des Gremiums und werden durch die
Pseudonymisierung weder ausgeführt noch erweitert.

## Eingetroffen am 02.12.2026 (historisch)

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
