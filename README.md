# hypetech-buchung

Reservierungssystem für HYPE:TECH-Kundenseiten mit Verleih (zuerst Elektroboote für Selbstfahrer): Standorte, Bootstypen und Boote, Stunden-/Halbtags-/Tages-/Mehrtagestarife, Anfrage mit Bestätigung durch den Betreiber, Mails, Google-Kalender.

Setzt das Kern-Plugin [`hypetech-core`](https://github.com/HYPE-TECH-GmbH/hypetech-core) voraus. Spezifikation: [`docs/SPEC.md`](docs/SPEC.md).

Stand: Stufe 1 in Arbeit (Plan: [`docs/plans/2026-12-14-stufe-1.md`](docs/plans/2026-12-14-stufe-1.md)).

| Datei | Aufgabe |
|---|---|
| `includes/engine/` | Verfügbarkeit, Preise und Ablauf ohne WordPress (Öffnungszeiten, Feiertage, Kandidaten, Puffer, Zuteilung, Preise, Status-Übergänge, Tokens) |
| `blocks/buchung/` + `includes/block.php` | Block `hypetech/buchung` (Plain-JS): Datum → Uhrzeit/Dauer → Kontakt → Prüfen → Anfrage |
| `includes/rest.php` | REST `hypetech-buchung/v1`: Katalog, Verfügbarkeit, Preis, Anfrage, Kunden-/Betreiberlinks |
| `includes/mails.php` | Mailvorlagen DE/EN, Versand, Kalenderdatei |
| `includes/links.php` | Seiten hinter den Mail-Links (ansehen, stornieren, bestätigen, ablehnen) |
| `includes/cron.php` | Stündlich: Erinnerungen, Verfallen, Erledigt, Anonymisierung |
| `includes/buchungen.php` | Buchungen anlegen (mit Sperre), Status ändern, umbuchen, Protokoll, Kunden-/Betreiber-Tokens |
| `includes/installer.php` | Tabellen `{prefix}hypetech_b_*`, Schema-Version |
| `includes/rechte.php` | Rechte `hypetech_buchungen` / `hypetech_buchung_stammdaten` |
| `includes/admin.php` | Menü „Buchungen“, Status-Felder |
| `includes/import.php` | Import von `site.json → buchung` (Kern-Filter `hypetech_import_site`) |
| `includes/updater.php` | Selbst-Update über `update.json` aus GitHub-Releases |

## Entwickeln
- Tests: `npm test` (Engine, PHP 8.2 in Docker).
- In WordPress (Kundenprojekt mit den Testdaten von Konstanz): `npm run wp -- eval-file wp-content/plugins/hypetech-buchung/tests/wp/buchungen.php`. REST: `tests/wp/rest.php`, Mails und Cron: `tests/wp/mails.php` (braucht eine Umgebung ohne Buchungen) genauso. Doppelbuchungsschutz unter Last: `tests/wp/gleichzeitig.php` mehrfach parallel mit `buchen <datum>` starten, danach einmal `auswerten <datum>`. Block im Browser (legt eine Anfrage an und zieht sie über den Kundenlink zurück, nur lokal): aus dem Kundenprojekt `node ../../hypetech-buchung/tests/browser/block.mjs http://localhost:<port>/<seite>/ [breite]`.
- Lokal in einem Kundenprojekt: `site.json → buchung` setzen, dann `npm run setup` (hängt das Repo als Geschwisterordner bzw. über `HYPETECH_BUCHUNG_PATH` ein und aktiviert es vor dem Import).

## Release
1. Version in `hypetech-buchung.php` an zwei Stellen erhöhen (Header und `HYPETECH_BUCHUNG_VERSION`), `CHANGELOG.md` ergänzen; bei Tabellenänderung `HYPETECH_BUCHUNG_DB_VERSION` erhöhen.
2. `npm run release -- "Kurzbeschreibung"` → `dist/hypetech-buchung.zip` + `dist/update.json`.
3. GitHub-Release `v<Version>` mit beiden Dateien anlegen. Repo ist öffentlich: nie Geheimnisse oder Kundendaten committen.
