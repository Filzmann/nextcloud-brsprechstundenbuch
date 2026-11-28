# Changelog

## Unreleased

- ZM-08-Entscheidungen (Simon, 28.11.2026) umgesetzt: Rechtsgrundlage Art. 6 Abs. 1 lit. c DSGVO, Retention Amtszeitende + 1 Jahr (delete), Sichtbarkeit alle BR-Mitglieder (lesen) / nur eigene Sprechstunde (schreiben), alle 7 Bereiche aktiv, Bericht als vorausgefüllte (Sub-)TOPs in brtop geplant, vorerst kein Store-Release. Katalog und Service angepasst.
- Zweite Vertical (v0.1.0-dev.3): Einträge je Sprechstunde — Migration `brsprech_eintraege` (bereich/absender/kurzinhalt/aktion/digital/wichtig), `SprechstundenService::addEntry/listEntries` mit Eigentümerprüfung (fremde ID erteilt keinen Zugriff), JSON-API `GET/POST /api/sprechstunden/{id}/eintraege`, UI-Tabelle und Erfassungsformular je Sprechstunde; Service-/Schema-/CSRF-/Runtime-Tests erweitert.
- Erste fachliche Vertical (v0.1.0-dev.2): Sprechstunde anlegen/auflisten — Migration `brsprech_sp` (unique member_uid+datum), `SprechstundenService` mit fail-closed BR-Rollen-Gate über `flz_permission_matrix` V1, JSON-API (`GET/POST /api/sprechstunden`, CSRF auf POST), UI-Liste und Anlageformular; testgetrieben mit Service-, Schema-, CSRF- und Runtime-Tests.
- Initiales App-Scaffold `brsprechstundenbuch` (v0.1.0-dev.1): Einstiegsseite, Standalone-Navigation (Order 89), Processing-Metadata-Provider mit Katalog `resources/privacy-processing.json`, Fast-Tests und CI; keine fachlichen Funktionen, keine Datenbank.
- L10N (ZM-06): deutsche Quelltexte mit `t()`/`IL10N::t()` markiert, Kataloge `l10n/en.*` + `l10n/en_GB.*`, JS-Adapter `js/l10n.js`, Inventar `docs/l10n-inventory.md`; Vertragstests erzwingen Katalogvollständigkeit und Template-Markierung.
