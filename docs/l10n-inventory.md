# L10N-Inventar – BR-Sprechstundenbuch (brsprechstundenbuch)

Stand: Scaffold. Quellsprache ist Deutsch (Suite-Konvention ZM-06); sichtbare
Texte sind mit `t()`/`IL10N::t()` unter der App-ID `brsprechstundenbuch` markiert;
die Kataloge `l10n/en.json`/`en.js` und `l10n/en_GB.json`/`en_GB.js` liefern
Englisch. Ohne Katalogeintrag greift der deutsche Quelltext als Fallback; die
Locale kommt aus Nextcloud (`document.documentElement.dataset.locale`, serverseitig
`config.php locale`), fachlicher Fallback `de-DE`.

## Unveränderte Maschinenverträge

- App-ID, Routen, DOM-IDs (`brsprechstundenbuch-*`), CSS-Klassen und
  `data-*`-Attribute bleiben sprachunabhängig.
- `ROADMAP.md` und technische Referenzen werden nicht übersetzt.

## Serverseitig sichtbare Texte

| Bereich | Datei | Quelltexte |
| --- | --- | --- |
| Einstiegsseite | `templates/index.php` | `BR-Sprechstundenbuch`, `Sprechstundenbuch wird geladen …`, `Sprechstunden dokumentieren`, Beschreibungsabsatz |
| Navigation | `lib/Listener/StandaloneNavigationListener.php` | `BR-Sprechstundenbuch` |
| App-Metadaten | `appinfo/info.xml` | `name`, `summary`, `description` |
| Fehlertexte | `lib/Privacy/BrSprechstundenbuchProcessingMetadataProvider.php` | Katalog nicht verfügbar/ungültig |

## Clientseitig sichtbare Texte

| Bereich | Datei | Quelltexte |
| --- | --- | --- |
| Statusmeldung | `js/app.js` via `js/l10n.js` (`window.BrSprechstundenbuch.l10n.t`) | `BR-Sprechstundenbuch: Seite betriebsbereit, fachliche Funktionen folgen.` |

`tests/Ui/L10nCatalogContractTest.php` erzwingt, dass jeder Quelltext in
jedem Katalog vorhanden ist; `tests/Ui/TemplateLocalizationContractTest.php`
erzwingt die `t()`-Markierung im Template. Neue sichtbare Texte landen nur
markiert in den Katalogen (Rohtext-Gate).
