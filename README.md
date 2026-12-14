# hypetech-buchung

Reservierungssystem für HYPE:TECH-Kundenseiten mit Verleih (zuerst Elektroboote für Selbstfahrer): Standorte, Bootstypen und Boote, Stunden-/Halbtags-/Tages-/Mehrtagestarife, Anfrage mit Bestätigung durch den Betreiber, Mails, Google-Kalender.

Setzt das Kern-Plugin [`hypetech-core`](https://github.com/HYPE-TECH-GmbH/hypetech-core) voraus. Spezifikation: [`docs/SPEC.md`](docs/SPEC.md).

Stand: Stufe 1 in Arbeit (Plan: [`docs/plans/2026-12-14-stufe-1.md`](docs/plans/2026-12-14-stufe-1.md)).

| Datei | Aufgabe |
|---|---|
| `includes/engine/` | Verfügbarkeit und Preise ohne WordPress (Öffnungszeiten, Feiertage, Kandidaten, Puffer, Zuteilung, Preise) |
| `includes/installer.php` | Tabellen `{prefix}hypetech_b_*`, Schema-Version |
| `includes/rechte.php` | Rechte `hypetech_buchungen` / `hypetech_buchung_stammdaten` |
| `includes/admin.php` | Menü „Buchungen“, Status-Felder |
| `includes/import.php` | Import von `site.json → buchung` (Kern-Filter `hypetech_import_site`) |
| `includes/updater.php` | Selbst-Update über `update.json` aus GitHub-Releases |

## Entwickeln
- Tests: `npm test` (PHP 8.2 in Docker).
- Lokal in einem Kundenprojekt: `site.json → buchung` setzen, dann `npm run setup` (hängt das Repo als Geschwisterordner bzw. über `HYPETECH_BUCHUNG_PATH` ein und aktiviert es vor dem Import).

## Release
1. Version in `hypetech-buchung.php` an zwei Stellen erhöhen (Header und `HYPETECH_BUCHUNG_VERSION`), `CHANGELOG.md` ergänzen; bei Tabellenänderung `HYPETECH_BUCHUNG_DB_VERSION` erhöhen.
2. `npm run release -- "Kurzbeschreibung"` → `dist/hypetech-buchung.zip` + `dist/update.json`.
3. GitHub-Release `v<Version>` mit beiden Dateien anlegen. Repo ist öffentlich: nie Geheimnisse oder Kundendaten committen.
