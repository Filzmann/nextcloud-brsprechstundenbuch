# Manuelle Abnahme – BR-Sprechstundenbuch (brsprechstundenbuch)

Version 1.0 – unausgefüllte Prüfvorschrift. Lokale Einträge besitzen keinen Freigabestatus.

## Kopfdaten

| Feld | Eintrag |
| --- | --- |
| App | brsprechstundenbuch |
| Version | 1.0 |
| Umgebung | lokales DDEV (nextcloud-dev) |

## Prüfungen

| ID | Prüfung | Ergebnis | Warum/Beleg/Abweichung |
| --- | --- | --- | --- |
| SB-01 | App-Seite `GET /apps/brsprechstundenbuch/` rendert nach Aktivierung bei aktiver Sprache Deutsch mit sichtbarem Titel „BR-Sprechstundenbuch“ und Status-Hinweis | [ ] | |
| SB-02 | Menü: OrgSuite inaktiv → Eintrag „BR-Sprechstundenbuch“ (Order 89) im App-Menü, kein Duplikat; OrgSuite aktiv → Seite weiterhin direkt erreichbar | [ ] | |
| SB-03 | App-Icon (`img/app.svg`) wird im Menü geladen | [ ] | |
| SB-04 | Nextcloud-Sprache nacheinander auf Deutsch und English (United Kingdom) stellen; App-Seite und Menü jeweils neu laden | Titel, Statusmeldung, Menüname und Beschreibungsabsatz folgen der aktiven Sprache (de: „BR-Sprechstundenbuch“, en: „BR consultation-hours log“); keine gemischten Rohtexte oder Katalogschlüssel sichtbar | [ ] | |
| SB-05 | Locale `de` (z. B. `de_DE`): Seite, Menüname und Status zeigen die deutschen Quelltexte (Fallback); Locale `en`/`en_GB`: englische Katalogtexte aus `l10n/en.*` bzw. `l10n/en_GB.*`; ohne Katalogeintrag deutscher Fallback | [ ] | |
| SB-06 | Als BR-Mitglied (in der BR-Mitgliedergruppe der flz_organization-Definition): Formular „+ Sprechstunde anlegen“ sichtbar; Datum wählen, „Anlegen“ → 201, Eintrag erscheint in der Liste; erneutes Anlegen desselben Datums → 409 mit Fehlermeldung | [ ] | |
| SB-07 | Als Nicht-BR-Mitglied: kein Formular, Seite zeigt „Kein Zugriff“; `GET /api/sprechstunden` liefert 403; `POST /api/sprechstunden` liefert 403 und legt nichts an | [ ] | |
| SB-08 | Ohne aktivierte flz_permission_matrix (fail-closed): BR-Mitglied sieht „Kein Zugriff“, API liefert 403 | [ ] | |
| SB-09 | Als BR-Mitglied: Eintrag in einer eigenen Sprechstunde erfassen (Bereich, Absender, Kurzinhalt, Aktion, digital, wichtig) → 201 und in der Tabelle sichtbar; `GET /api/sprechstunden/{id}/eintraege` listet ihn | [ ] | |
| SB-10 | Fremde Sprechstunden-ID (anderes BR-Mitglied): `GET` und `POST` auf `/eintraege` liefern 403 und verändern nichts; ungültiger Bereich → 422 | [ ] | |
| SB-11 | Als BR-Mitglied: Tab „Einzelfälle“ per Klick und Pfeiltasten (ArrowRight/Left, Home, End) erreichbar; Panel-Wechsel sichtbar, Fokus sichtbar | [ ] | |
| SB-12 | „Zum Einzelfall“ an einem Eintrag: Fälle-Tab öffnet sich, Sprechstunde und Eintrag sind im Anlageformular vorbelegt; Fall speichern → 201, erscheint in der Fall-Tabelle mit Status „offen" | [ ] | |
| SB-13 | Status-Select eines Falls: „in_bearbeitung" → 200; erneuter Wechsel zurück auf „offen" von „in_bearbeitung" → 409; `GET /api/faelle` listet den Fall mit aktuellem Status; fremder Fall (andere Sprechstunde) → 403 | [ ] | |
| SB-14 | Als Nextcloud-Admin: Einstellungen → BR-Sprechstundenbuch öffnen; Checkboxen der 7 Bereiche sichtbar, alle aktiv; „Fax“ deaktivieren, „Bereiche speichern“ → Erfolgsmeldung; als BR-Mitglied Eintrag mit Bereich „Fax“ → 422; bestehender Fax-Eintrag bleibt in der Tabelle sichtbar; danach wieder alle 7 aktivieren. Als Nicht-Admin: `POST /api/admin/bereiche` → 403 | [ ] | |
| SB-15 | Retention: `occ background-job:execute <id des RetentionJob>` ausführen; aktives BR-Mitglied bleibt unberührt; ein BR-Mitglied aus der BR-Mitgliedergruppe entfernen, Job 2× mit Zeitversatz ausführen (Marker wird gesetzt, Daten bleiben); Marker in `oc_appconfig` auf `now - 366 Tage` setzen, Job erneut → Sprechstunden/Einträge/Fälle des Mitglieds sind gelöscht, Marker entfernt | [ ] | |
