# Store-Readiness – BR-Sprechstundenbuch (`brsprechstundenbuch`)

Stand: 03. Dezember 2026. Erste BR-App mit Store-Ziel (Entscheidung 01.12.2026,
ROADMAP). Alle maschinenprüfbaren Gates sind grün; die verbleibenden Schritte
(Zertifikat-PR, Store-Registrierung, erstes Release) sind menschlich
freizugebende Delivery-Ereignisse.

## Erledigt und geprüft (03.12.2026)

- **Metadaten (`appinfo/info.xml`)**: id `brsprechstundenbuch`, name
  „BR-Sprechstundenbuch“, summary/description vollständig, licence `agpl`,
  website `https://github.com/Filzmann/flz-full-suite` (Suite-Muster wie
  flzurlaub), bugs/repository `nextcloud-brsprechstundenbuch` (Repo existiert,
  public), php min 8.3, nextcloud 33–35, Version `0.1.0-dev.35`.
- **Lizenz**: `LICENSE` enthält AGPL-Text.
- **L10N (ZM-06)**: Kataloge `l10n/{de,de_DE,en,en_GB}.{json,js}` vorhanden;
  `tests/Ui/L10nCatalogContractTest.php` erzwingt Vollständigkeit;
  Inventar in `docs/l10n-inventory.md`.
- **Handbuch V1**: `docs/manual/HANDBUCH.md` + Manifest `screenshots.tsv` +
  echte Screenshots mit synthetischen Demo-Daten (DDEV 01.12.2026);
  `scripts/check-app-manuals --app brsprechstundenbuch` OK; PDF-Render ohne
  Missing-character-Warnungen (Parent-Skript rendert mit `-smart`).
- **Kein LocalBase-Bezug** im Produktivcode (lib/appinfo/templates/js).
- **Store-Kandidaten-Gate**: `scripts/build-app-store-candidate.sh --app
  brsprechstundenbuch --label 0.1.0-dev.35` exit 0 (alle Maschinenchecks OK,
  Handbuch-PDF eingebettet): `dist/brsprechstundenbuch-store-0.1.0-dev.35.tar.gz`
  + Evidence.
- **Tests**: `php tests/run.php` und `node tests/run-js.mjs` grün (03.12.2026).
- **DDEV-Runtime (NC 35.0.3)**: App aktiviert (0.1.0-dev.35); App-Seite
  `/index.php/apps/brsprechstundenbuch/` HTTP 200; Assets `css/app.css`
  (200 text/css), `js/app.js`, `js/l10n.js` (200 text/javascript). Akzeptanz
  SB-06..SB-30 in `docs/manual-acceptance.md`.
- **Zertifikat vorbereitet (lokal)**: 4096-bit RSA key + CSR
  `CN=brsprechstundenbuch` (sha256) in `~/.nextcloud/certificates/`, key chmod
  600; CSR gespiegelt nach `~/app-certificate-requests/brsprechstundenbuch/`.
  **Noch nicht gepusht**: Der Zertifikats-PR in nextcloud/app-certificate-requests
  braucht menschliches DCO-Sign-off (`Signed-off-by`) — KI-Tools dürfen nicht
  signieren.

## Offen vor erstem Store-Release (menschliche Freigaben)

1. Zertifikats-PR öffnen und mergen lassen (DCO), Zertifikat landet in
   `~/.nextcloud/certificates/brsprechstundenbuch.crt`.
2. App registrieren: https://apps.nextcloud.com/developer/apps/new (App-ID
   `brsprechstundenbuch`, Zertifikat + ID-Signatur
   `echo -n "brsprechstundenbuch" | openssl dgst -sha512 -sign <key> | base64 -A`).
3. Versionsentscheidung erstes Release: dev-Version `0.1.0-dev.35` landet im
   Nightly-Kanal; erstes Stable/RC z. B. `0.1.0-rc.1`/`0.1.0` mit Bump in
   info.xml + CHANGELOG. Ab erstem Store-Release gilt die App als Production
   (ADR 0005: keine breaking changes mehr).
4. Datenschutz vor Storefreigabe klären: `PRIVACY-DECISION-REQUIRED` zur
   zweckbezogenen Aufbewahrung der Gremiendaten (ROADMAP); Katalog in
   `resources/privacy-processing.json` ist gepflegt.
5. Release-Paket signieren (DDEV `occ integrity:sign-app` auf entpacktem
   Verzeichnis), GitHub-Release, Store-Upload `POST /api/v1/apps/releases`
   (JSON download+signature, Account-API-Token) — Prozess siehe
   `flzurlaub/docs/store-delivery-evidence.md`.

## Rebrand/technische Identität

App-ID, Name und Repo (`nextcloud-brsprechstundenbuch`) sind bereits
store-konform; BR-Apps behalten ihre Identität (kein flz-Rebrand nötig).
Suite-Einstieg über öffentlichen `SuiteMenuCapability`-Vertrag inkl.
`menu_apps`-Fallback (orgsuite PR #14), kein LocalBase.
