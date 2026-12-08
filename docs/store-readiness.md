# Store-Readiness – BR-Sprechstundenbuch (`brsprechstundenbuch`)

Stand: 06. Dezember 2026. Erste BR-App mit Store-Ziel (Entscheidung 01.12.2026,
ROADMAP). Alle maschinenprüfbaren Gates sind grün; die verbleibenden Schritte
(Zertifikat-PR, Store-Registrierung, erstes Release) sind menschlich
freizugebende Delivery-Ereignisse.

## Erledigt und geprüft (03.12.2026)

- **Metadaten (`appinfo/info.xml`)**: id `brsprechstundenbuch`, name
  „BR-Sprechstundenbuch“, summary/description vollständig, licence `agpl`,
  website `https://github.com/Filzmann/flz-full-suite` (Suite-Muster wie
  flzurlaub), bugs/repository `nextcloud-brsprechstundenbuch` (Repo existiert,
  public), php min 8.3, nextcloud 33–35, Version `0.1.0`.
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
  brsprechstundenbuch --label 0.1.0` exit 0 (alle Maschinenchecks OK,
  Handbuch-PDF eingebettet): `dist/brsprechstundenbuch-store-0.1.0.tar.gz`
  + Evidence.
- **Tests**: `php tests/run.php` und `node tests/run-js.mjs` grün (03.12.2026).
- **DDEV-Runtime (NC 35.0.3)**: App aktiviert; App-Seite
  `/index.php/apps/brsprechstundenbuch/` HTTP 200; Assets `css/app.css`
  (200 text/css), `js/app.js`, `js/shared/l10n.js` (200 text/javascript). Akzeptanz
  SB-06..SB-30 in `docs/manual-acceptance.md`.
- **Zertifikat vorbereitet und Zertifikats-PR gestellt (03.12.2026)**: 4096-bit
  RSA key + CSR `CN=brsprechstundenbuch` (sha256) in `~/.nextcloud/certificates/`,
  key chmod 600; CSR gespiegelt nach `~/app-certificate-requests/brsprechstundenbuch/`.
  Branch `brsprechstundenbuch-certificate` (Commit 1494ada) mit menschlichem
  DCO-Sign-off (`git commit --amend -s`) nach Filzmann/app-certificate-requests
  gepusht; PR nextcloud/app-certificate-requests#1541 am 04.12.2026 gemerged
  (DCO pass). Signiertes Zertifikat `CN=brsprechstundenbuch` (gueltig bis
  11.03.2037, Nextcloud Code Signing Intermediate Authority) liegt in
  `~/.nextcloud/certificates/brsprechstundenbuch.crt` (chmod 600).
- **Gremiendaten-Retention entschieden und umgesetzt (03.12.2026, Simon)**:
  konfigurierbar in den Admin-Einstellungen — Modus „Frist ab Gremiumsende“
  (Standard ein Jahr) oder „unbegrenzte Speicherung“, automatische
  Pseudonymisierung nach Fristablauf möglich. Täglicher `RetentionJob`
  (in `Application::register` registriert) pseudonymisiert persönliche Referenzen
  deterministisch/idempotent und auditiert jeden Lauf (`retention_last_run`).
  `PRIVACY-DECISION-REQUIRED` im Processing-Katalog ist damit entschieden
  (Policy `gremiendaten_retention_konfigurierbar`, Aktion `anonymize`);
  siehe `docs/retention-scope-2026-12-02.md` (Addendum) und CHANGELOG 0.1.0.
- **Version 0.1.0** (direktes erstes Store-Release ohne RC, Entscheidung Simon
  03.12.2026): `<version>0.1.0</version>` in info.xml, CHANGELOG-Abschnitt 0.1.0.
  Ab diesem Store-Release gilt die App als Production (ADR 0005).

## Offen vor erstem Store-Release (menschliche Freigaben)

1. ~~Zertifikats-PR mergen lassen (Bot)~~ — erledigt 04.12.2026 (#1541 merged,
   crt lokal vorhanden).
2. ~~App registrieren~~ — erledigt 04.12.2026 durch Simon: https://apps.nextcloud.com/developer/apps/new (App-ID
   `brsprechstundenbuch`, Zertifikat + ID-Signatur
   `echo -n "brsprechstundenbuch" | openssl dgst -sha512 -sign <key> | base64 -A`).
3. ~~Release-Paket signieren + GitHub-Release~~ — erledigt 04.12.2026:
   Kandidat `dist/brsprechstundenbuch-store-0.1.0.tar.gz` (Commit bd4c399,
   Gate exit 0), in DDEV signiert (`occ integrity:sign-app`, Zertifikat
   CN=brsprechstundenbuch), verifiziert (`occ integrity:check-app` exit 0 nach
   `occ upgrade` + manuelle sha512-Prüfung aller 80 Hashes in
   `appinfo/signature.json`), repackt als
   `dist/brsprechstundenbuch-store-v0.1.0-signed.tar.gz`
   (sha256 ea59e1a0…9424d, Evidence `dist/brsprechstundenbuch-store-v0.1.0-signed.evidence.json`).
   GitHub-Release v0.1.0 auf Filzmann/nextcloud-brsprechstundenbuch mit signiertem
   Asset (HTTP erreichbar).
4. ~~Store-Registrierung + Upload~~ — erledigt 04.12.2026: Simon hat die App auf
   apps.nextcloud.com/developer/apps/new registriert (App-ID `brsprechstundenbuch`,
   Zertifikat CN=brsprechstundenbuch + ID-Signatur). Store-Upload
   `POST /api/v1/apps/releases` (JSON download+signature, Account-API-Token)
   ergab **HTTP 201**. Verifiziert: https://apps.nextcloud.com/apps/brsprechstundenbuch
   (HTTP 200) listet Release **0.1.0** mit Download
   `.../releases/download/v0.1.0/brsprechstundenbuch-store-v0.1.0-signed.tar.gz`.
   Evidence: `dist/brsprechstundenbuch-store-v0.1.0-signed.evidence.json`.
   **Store-Release geliefert.** Ab jetzt gilt ADR 0005 (Production: keine
   breaking changes an öffentlichen APIs, Schema, Berechtigungen, Metadaten).
5. **Hotfix 0.1.2 (04.12.2026)**: 0.1.0/0.1.1 registrierten den RetentionJob über
   `IRegistrationContext::registerBackgroundJob()` — die Methode existiert in
   NC 33–35 nicht und verursachte bei jedem App-Request einen 500er
   („Error during app service registration“, reqId z. B. lAUAqdEjnQE7PoPXmXVZ).
   Fix (Commit 83789e2): Registrierung ausschließlich über `info.xml`
   `<background-jobs>`. In DDEV verifiziert: Upgrade auf 0.1.2, Job in
   `background-job:list`, `background-job:execute` schreibt das
   `retention_last_run`-Audit, keine Logfehler. Signiertes Paket
   `dist/brsprechstundenbuch-store-v0.1.2-signed.tar.gz` (sha256
   99c3c713…da205), GitHub-Release v0.1.2, Store-Upload HTTP 201 — Store-Seite
   listet v0.1.2.

## 0.2.0 Store-Release-Kandidat (06.12.2026, Freigabe Simon: „commit, push, push to store")

- Commits auf `feat/store-auftritt`: `6fd4043` (feat(ui): UI-Ausbau, 45 Dateien) und
  `ab7bbb1` (chore(release): Version 0.2.0 — MINOR/additiv nach ADR 0005); Branch gepusht.
- Kandidaten-Gate: `scripts/build-app-store-candidate.sh --app brsprechstundenbuch
  --label 0.2.0 --commit ab7bbb1` exit 0 → `dist/brsprechstundenbuch-store-0.2.0.tar.gz`
  (sha256 `a6791eb2…c41f`, 156 Dateien, Handbuch-PDF eingebettet, PHP-Lint, kein LocalBase).
- Signierung (DDEV NC 35.0.3, Zertifikat CN=brsprechstundenbuch aus `~/.nextcloud/certificates`):
  `occ integrity:sign-app --path=<staged candidate>` exit 0; Verifikation aller 118 sha512-Hashes
  in `appinfo/signature.json`: 0 mismatches; Negativtest (manipuliertes CHANGELOG.md): erkannt;
  danach Restore. Signiertes Paket: `dist/brsprechstundenbuch-store-v0.2.0-signed.tar.gz`
  (sha256 `b1c548e8…4211f`, Evidence `…-signed.evidence.json`). Schlüssel/Zertifikat nach dem
  Signieren aus dem Container entfernt.
- GitHub-Release **v0.2.0** auf Filzmann/nextcloud-brsprechstundenbuch mit signiertem Asset
  (HTTP 200 verifiziert).
- **RC-Kompatibilitaetsgate vor Upload (06.12.2026)**: volle Matrix Majors 33–36
  (fresh 33/34/35/36 + Upgrades 33→34, 34→35, 35→36), brsprechstundenbuch gepinnt auf
  Kandidaten-Commit `ab7bbb1`: **RC=0** (18:26Z), Evidence
  `/home/filzmann/br-compat-gate/work/evidence-20261206` — PHP+JS-Suite je Stage grün,
  UI-Render je Stage OK.
- **Store-Upload erledigt (06.12.2026 ~18:30Z)**: `POST /api/v1/apps/releases`
  (JSON download+signature, `Authorization: Token <Account-API-Token>`) → **HTTP 201**.
  Verifiziert: apps.nextcloud.com/apps/brsprechstundenbuch listet **0.2.0** mit Download
  `…/releases/download/v0.2.0/brsprechstundenbuch-store-v0.2.0-signed.tar.gz`.
  Token wurde nur als 600-Tmpfile genutzt und danach shreddert (nicht im Workspace).
- Gates: PHP/JS-Suite grün, Parent `check-apps` + `check-js-runtime-coverage` +
  UI-Consistency-Vertrag + `check-app-manuals` grün; Browser-Smoke (DDEV, CDP) grün 06.12.2026
  gegen aufgeräumte Daten. Vollständige NC-Kompatibilitätsmatrix wurde zuletzt 05.12.2026
  5/5 grün ausgeführt (nur brsprechstundenbuch seitdem geändert); ein erneuter Lauf vor
  Veröffentlichung bleibt als RC-Gate offen.

## 0.2.1 signiertes Paket (07.12.2026, Maschine — Upload offen)

- Kandidaten-Gate: `scripts/build-app-store-candidate.sh --app brsprechstundenbuch
  --label 0.2.1` exit 0 aus HEAD `9635ab6` (Arbeitsbaum clean) →
  `dist/brsprechstundenbuch-store-0.2.1.tar.gz` (sha256
  `11802347993282081e1249ac893fcb8e7d696914064a59aa26a0a796a3a7246d`, Evidence
  `…0.2.1.evidence.json`, Handbuch-PDF eingebettet).
- Signierung (DDEV NC 35.0.3.2, Zertifikat CN=brsprechstundenbuch aus
  `~/.nextcloud/certificates`, PR #1541 merged): Kandidat nach
  `nextcloud-dev/sign-src/brsprechstundenbuch` entpackt,
  `occ integrity:sign-app --path=/var/www/html/sign-src/brsprechstundenbuch --privateKey=… --certificate=…` exit 0.
  Verifikation: alle **118 sha512-Hashes** in `appinfo/signature.json` per Re-Hash
  geprüft — 0 mismatches; Negativtest (manipuliertes CHANGELOG.md) — 1 mismatch
  erkannt; danach Restore + erneutes Signieren (0 mismatches). Zertifikatskette
  liegt in `signature.json[certificate]`. Schlüssel/Zertifikat nach dem Signieren
  aus dem Worktree/Container entfernt (`sign-src/.signing` gelöscht).
- Signiertes Paket (reproduzierbar, SOURCE_DATE_EPOCH = Commit-Zeit von `9635ab6`):
  `dist/brsprechstundenbuch-store-v0.2.1-signed.tar.gz` (sha256
  `266a2a8bc065c601b0447874a63f1382907df0b1fc0695a02f16394435f75c93`,
  `…-signed.tar.gz.sha256`, Evidence
  `dist/brsprechstundenbuch-store-v0.2.1-signed.evidence.json`).
- **Offen (menschliches Delivery-Ereignis, Freigabe Simon):** GitHub-Release v0.2.1
  auf Filzmann/nextcloud-brsprechstundenbuch mit signiertem Asset, Store-Upload
  `POST /api/v1/apps/releases` (HTTP 201 erwartet), Store-Seite prüfen
  (listet 0.2.1). Store-API-Credentials liegen nicht im Workspace.

## Rebrand/technische Identität

App-ID und Repo (`nextcloud-brsprechstundenbuch`) sind store-konform. Der
Store-Anzeigename wurde mit **0.2.1** auf **„Filzmann BR-Sprechstundenbuch“**
angehoben (Suite-Markenmuster „Filzmann …“ wie Filzmann Kalender/Rooms/
Urlaubsplanung), damit die App in Store und NC-App-Suche über „filzmann“
gefunden wird; App-ID, APIs, Schema und Berechtigungen bleiben unverändert
(PATCH, nicht-brechend nach ADR 0005). Menü-Eintrag und In-App-Überschrift
bleiben „BR-Sprechstundenbuch“ (Bedienungsbeständigkeit).
Suite-Einstieg über öffentlichen `SuiteMenuCapability`-Vertrag inkl.
`menu_apps`-Fallback (orgsuite PR #14), kein LocalBase.

## Stand 2026-12-08 (Store-Release 0.2.1 — LIVE)

- Release-POST `POST https://apps.nextcloud.com/api/v1/apps/releases` (Account-API-Token, JSON `download` + `signature` = base64-SHA512 des signierten Archivs mit `brsprechstundenbuch.key`): **HTTP 201** am 2026-12-08 (Simon).
- Download: `https://github.com/Filzmann/nextcloud-brsprechstundenbuch/releases/download/v0.2.1/brsprechstundenbuch-store-v0.2.1-signed.tar.gz`, SHA-256 `266a2a8bc065c601b0447874a63f1382907df0b1fc0695a02f16394435f75c93`.
- Store-Seite `https://apps.nextcloud.com/apps/brsprechstundenbuch` listet **0.2.1** (geprüft 2026-12-08).
- Ab diesem Release: ADR 0005 Production — keine breaking changes an öffentlichen APIs, Verträgen, Schema, Berechtigungen, Store-Metadaten.
