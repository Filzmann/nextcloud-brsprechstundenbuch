# L10N-Inventar – BR-Sprechstundenbuch (brsprechstundenbuch)

Stand: Scaffold. Quellsprache ist Deutsch (Suite-Konvention ZM-06); sichtbare
Texte sind mit `t()`/`IL10N::t()` unter der App-ID `brsprechstundenbuch` markiert;
die Kataloge `l10n/en.json`/`en.js` und `l10n/en_GB.json`/`en_GB.js` liefern
Englisch; die Identitäts-Kataloge `l10n/de.json`/`de.js` und
`l10n/de_DE.json`/`de_DE.js` (de → de, aus `en` generiert) verhindern, dass
Nextcloud bei Admin-Locale `de` ohne de-Katalog auf die englischen Fallback-Kataloge
zurückgreift. Ohne Katalogeintrag greift der deutsche Quelltext als Fallback; die
Locale kommt aus Nextcloud (`document.documentElement.dataset.locale`, serverseitig
`config.php locale`), fachlicher Fallback `de-DE`. `tests/Ui/L10nCatalogContractTest.php`
prüft die Katalogvollständigkeit für die Locales `en`, `en_GB`, `de`, `de_DE`.

## Unveränderte Maschinenverträge

- App-ID, Routen, DOM-IDs (`brsprechstundenbuch-*`), CSS-Klassen und
  `data-*`-Attribute bleiben sprachunabhängig.
- `ROADMAP.md` und technische Referenzen werden nicht übersetzt.

## Serverseitig sichtbare Texte

| Bereich | Datei | Quelltexte |
| --- | --- | --- |
| Einstiegsseite | `templates/index.php` | `BR-Sprechstundenbuch`, `Sprechstundenbuch wird geladen …`, Tab-Titel (Sprechstunden/Einzelfälle/Einstellungen), Tabellenköpfe (Datum/Uhrzeit/Anlass/BR-Mitglied/Bearbeiter/Einträge/Öffnen), Plus-Button „Ich habe jetzt Sprechstunde“, Fall-Tabelle, Einstellungen (Bereiche). Detailansicht und Dialoge sind nicht mehr serverseitig im Template, sondern werden clientseitig lazy gerendert (siehe `js/app.js`) |
| Navigation | `lib/Listener/StandaloneNavigationListener.php` | `BR-Sprechstundenbuch` |
| App-Metadaten | `appinfo/info.xml` | `name`, `summary`, `description` |
| Fehlertexte | `lib/Service/*`, `lib/Repository/*`, `lib/Privacy/BrSprechstundenbuchProcessingMetadataProvider.php` | Fach- und Ablagefehler (z. B. Slot-/Anlass-/Termin-/Anhang-/Kalenderfehler) |

## Clientseitig sichtbare Texte

| Bereich | Datei | Quelltexte |
| --- | --- | --- |
| Statusmeldung und Aktionsfeedback | `js/app.js` via `js/shared/l10n.js` (flz_shared-Browser-Bundle; `window.BrSprechstundenbuch.l10n.t`) | `BR-Sprechstundenbuch: Seite betriebsbereit.`, Fehlertexte für Anlage/Laden/Speichern/Einladung/Upload/Entfernen/Kalender, `Wirklich entfernen?`, `Schließen`, `Bitte eine Datei auswählen.` |
| Dynamisch gerenderte Detailansicht und Dialoge | `js/app.js` (lazy `renderDetail`/`buildDialogs`) | Detail-Überschrift `Sprechstunde {datum} - {mitglied}` (clientseitiges `t()` ersetzt `{platzhalter}`), Meta (Anlass/Uhrzeit/Vorbereitung/Nachbereitung/Bearbeiter), `Zurück zur Übersicht`, `+ Ereignis`, Ereignistabelle (Bereich/Beteiligte/Inhalt/Tags/Aktion/Ablage/Termin/Anhänge/Aktionen), Stift-Icon `Eintrag bearbeiten`, `In Kalender eintragen`, `Sprechstunde löschen`, Ereignis-Overlay (Typ/Beteiligte/Inhalt/→ Fallaufnahme/Tags/Aktion/Wichtig/Ablage digital/Termin/Anhänge mit `Dateien auswählen`, `Keine Anhänge vorhanden.`, `Anhang entfernen`), Bearbeiter-, Fall- und Kalender-Dialoge |

`tests/Ui/L10nCatalogContractTest.php` erzwingt, dass jeder Quelltext in
jedem Katalog vorhanden ist; `tests/Ui/TemplateLocalizationContractTest.php`
erzwingt die `t()`-Markierung im Template. Neue sichtbare Texte landen nur
markiert in den Katalogen (Rohtext-Gate).
