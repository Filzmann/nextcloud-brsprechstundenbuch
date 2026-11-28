# BR-Sprechstundenbuch

Nextcloud-App `brsprechstundenbuch`: Dokumentation von BR-Sprechstunden. In einer
Sprechstunde bearbeitet das BR-Mitglied Post, Telefonate, E-Mails, Faxe, Kopano,
Besuche und TODOs je konfigurierbarem Bereich mit Absender/Beteiligten,
Kurzinhalt und ausgeführter Aktion oder Ablage (digital oder analog). Wichtige
Einträge lassen sich markieren, aus Einträgen kann ein Einzelfall entstehen, und
Sprechstundenberichte stehen für das Protokoll der folgenden Sitzung bereit.

## Aktueller Stand

- **Seite**: `GET /` rendert die Einstiegsseite mit eigenen Sprechstunden (`PageController::index`, `templates/index.php`).
- **Sichtbarkeit**: Alle BR-Mitglieder sehen alle Sprechstunden und Einträge; das Schreiben von Einträgen bleibt auf die eigene Sprechstunde beschränkt (Entscheidung 28.11.2026).
- **Sprechstunden**: BR-Mitglieder legen pro Datum genau eine Sprechstunde an (`POST /api/sprechstunden`, CSRF-geschützt, 201/403/409/422) und listen ihre eigenen (`GET /api/sprechstunden`). Autorisierung serverseitig fail-closed über `flz_permission_matrix` V1 (`BrRoleSnapshotService` + BR-Mitgliedergruppe); ohne Provider keine Rechte. Tabelle `brsprech_sp` (Migration `Version000001Date202611280001`).
- **Einträge**: Pro eigener Sprechstunde werden Einträge je Bereich erfasst
  (`POST /api/sprechstunden/{id}/eintraege`, CSRF-geschützt; `GET` listet sie).
  Felder: Bereich (post/tel/email/fax/kopano/besuch/todo), Absender/Beteiligte,
  Kurzinhalt, Aktion/Ablage, digital/analog, wichtig. Fremde Sprechstunden-IDs
  werden serverseitig mit 403 abgelehnt. Tabelle `brsprech_eintraege`
  (Migration `Version000002Date202611280002`).
- **Menü**: Standalone (OrgSuite inaktiv) registriert ein OCP-only `StandaloneNavigationListener` den Eintrag „BR-Sprechstundenbuch“ (Order 89); keine statische `<navigations>`-Deklaration in `info.xml`. Navigation erteilt keine Rechte.
- **Datenschutz**: Der app-lokale Processing-Katalog `resources/privacy-processing.json` beschreibt die geplanten Verarbeitungen (`sprechstundenbuch_eintraege`, `einzelfaelle`) mit `PRIVACY-DECISION-REQUIRED` bei Rechtsgrundlage, Rechten und Retention; bis zur fachlichen Klärung werden keine personenbezogenen Daten persistiert. `PersonalDataProvider`/`PermissionProvider` sind mit der ersten persistierenden Fachfunktion umzusetzen (siehe `docs/architecture.md`).
- **Lokalisierung**: Sichtbare Texte laufen über Nextcloud-l10n (deutsche Quelltexte markiert mit `t()`/`IL10N::t()`, Kataloge `l10n/en.*` und `l10n/en_GB.*` für Englisch, JS-Adapter `js/l10n.js`); ohne Katalogeintrag greift der deutsche Quelltext. Siehe [Lokalisierungsinventar](docs/l10n-inventory.md).

## Installation und Betrieb

- App im `custom_apps`-Verzeichnis ablegen und in Nextcloud aktivieren (`occ app:enable brsprechstundenbuch`); das Scaffold legt keine Datenbankstruktur an.
- Deklarierter Support: Nextcloud 33–35. Lizenz: AGPL (siehe `LICENSE`).
- Lokale App-URL in der gemeinsamen DDEV-Umgebung: `https://nextcloud-dev.ddev.site/apps/brsprechstundenbuch/`

## Tests

- PHP: `php tests/run.php` (Struktur-, L10N-Katalog- und Vertragstests).
- JavaScript: `node tests/run-js.mjs` (Syntax-/Smoke-, Lokalisierungs- und Runtime-Verhaltenstests gegen gemockte DOM-Umgebung).

Opt-in authentifizierter Browser-Smoke gegen die laufende DDEV-Umgebung (braucht
laufendes DDEV und google-chrome auf dem Host):

```bash
FLZ_BROWSER_USER=admin FLZ_BROWSER_PASSWORD=admin FLZ_BROWSER_APP=brsprechstundenbuch \
FLZ_BROWSER_FLOW="$PWD/tests/js/browser-ddev-smoke.mjs" \
../scripts/browser-ddev-smoke.sh
```

## Dokumentation

- [Architektur](docs/architecture.md)
- [Lokalisierungsinventar](docs/l10n-inventory.md)
- [Manuelle Abnahme](docs/manual-acceptance.md)
- [Offene Arbeit](ROADMAP.md)
- [Änderungen](CHANGELOG.md)
