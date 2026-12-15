# hypetech-buchung

Reservierungssystem für HYPE:TECH-Kundenseiten mit Verleih (zuerst Elektroboote für Selbstfahrer): Standorte, Bootstypen und Boote, Stunden-/Halbtags-/Tages-/Mehrtagestarife, Anfrage mit Bestätigung durch den Betreiber, Mails, Google-Kalender.

Setzt das Kern-Plugin [`hypetech-core`](https://github.com/HYPE-TECH-GmbH/hypetech-core) voraus. Spezifikation: [`docs/SPEC.md`](docs/SPEC.md).

Stand: Stufe 1 in Arbeit (Plan: [`docs/plans/2026-12-14-stufe-1.md`](docs/plans/2026-12-14-stufe-1.md)).

| Datei | Aufgabe |
|---|---|
| `includes/engine/` | Verfügbarkeit, Preise und Ablauf ohne WordPress (Öffnungszeiten, Feiertage, Kandidaten, Puffer, Zuteilung, Preise, Status-Übergänge, Tokens, Stammdaten ↔ Formular, Zeitleiste) |
| `blocks/buchung/` + `includes/block.php` | Block `hypetech/buchung` (Plain-JS): eine Seite mit Karten – Tag → Dauer (Preis je Stunde, Ersparnis, „Beliebt“/„Bestpreis“, Hinweis auf längere Dauer) → Startzeit → Belegung als Leiste → Ihre Daten → „Jetzt reservieren“ |
| `includes/rest.php` | REST `hypetech-buchung/v1`: Katalog, Verfügbarkeit, Preis, Anfrage, Kunden-/Betreiberlinks |
| `includes/mails.php` | Mailvorlagen DE/EN, Versand, Kalenderdatei |
| `includes/links.php` | Seiten hinter den Mail-Links (ansehen, stornieren, bestätigen, ablehnen) |
| `includes/cron.php` | Stündlich: Erinnerungen, Verfallen, Erledigt, Anonymisierung |
| `includes/buchungen.php` | Buchungen anlegen (mit Sperre), Status ändern, umbuchen, Protokoll, Kunden-/Betreiber-Tokens |
| `includes/installer.php` | Tabellen `{prefix}hypetech_b_*`, Schema-Version |
| `includes/rechte.php` | Rechte `hypetech_buchungen` / `hypetech_buchung_stammdaten` |
| `includes/admin.php` + `admin/` | Menü „Buchungen“, gemeinsame Helfer, Status-Felder; CSS/JS des Backends |
| `includes/admin-buchungen.php` | Anfragen und Buchungen (Liste, Einzelansicht, entscheiden, umbuchen, Zeit ändern, CSV), Neue Buchung |
| `includes/admin-kalender.php` | Tageszeitleiste je Boot, Sperrzeiten |
| `includes/admin-stammdaten.php` | Standorte, Bootstypen und Boote, Tarife, Mailtexte, Einstellungen |
| `includes/import.php` | Import von `site.json → buchung` (Kern-Filter `hypetech_import_site`) |
| `includes/updater.php` | Selbst-Update über `update.json` aus GitHub-Releases |

## Einbau in eine Website

So kommt der Buchungskalender in ein Kundenprojekt aus der Vorlage (Entscheidungen #31, #32, #34; Beispiel: Bootsvermietung Konstanz, Seite `/reservieren/`):

1. **Stammdaten** in `content/site.json → buchung` nach `docs/SPEC.md` Abschnitt 10 (Standorte, Bootstypen mit Booten, Tarife, Fristen). Das schaltet das Plugin für setup, check, deploy und zip ein. Optional am Slot-Tarif `"beliebt": <Stunden>` (Schild „Beliebt“).
2. **Formular** in `site.json → buchung → formular`: `"adresse": true` (Straße, PLZ, Ort als Pflicht), `"agb": "/agb/"` (AGB-Häkchen mit Link; nur setzen, wenn die Seite existiert), `"telefon": true` (Telefon als Pflicht). Ohne Angabe: aus.
3. **Seite** `content/seiten/<slug>.json` mit `seitenkopf` (H1) und dem Pattern **`buchung`** (Eyebrow, H2, Einleitung, Block `hypetech/buchung`), in `site.json → seiten` mit `beschreibung`; dann `npm run seiten`. Den Block höchstens einmal je Seite verwenden. Block-Attribute (`standort`, `bootstyp`) sind nur nötig, wenn eine Seite einen bestimmten Standort oder Bootstyp zeigen soll.
4. **Prüfen:** `npm run check` (Block nur mit `buchung`, einmal je Seite; Budget der Buchungsseite), `npm run import`, `npm run check:editor` (Seite gültig; Menü „Buchungen“ für den Kundenzugang erlaubt), Klicktest `node ../../hypetech-buchung/tests/browser/block.mjs http://localhost:<port>/<slug>/`. Danach die lokalen Tabellen `buchungen` und `protokoll` leeren.
5. **Anrede und Wortwahl:** `site.json → buchung → anrede: "du"`, wenn die Website duzt (Standard `sie`), und `begriff: "buchen"`, wenn die Website von „buchen“ statt „reservieren“ spricht (Knopf „Jetzt buchen“, „Buchungsanfrage“). Beides gilt für Block, Kundenmails und Linkseiten; eigene Mailtexte aus dem Backend („Mailtexte“) bleiben unverändert.
6. **Aussehen:** Schrift und Primärfarbe kommen aus `theme.json`. Andere Farben bei Bedarf im Theme über die CSS-Variablen `--htb-…` (siehe `blocks/buchung/style.css`), nicht im Plugin.

Der Import legt Stammdaten nur an, wenn sie fehlen; danach pflegt der Betreiber sie im Backend („Buchungen“). Einstellungen (Fristen, Formular) überschreibt nur der Import-Modus `erzwingen` (`npm run import` lokal).

## Entwickeln
- Tests: `npm test` (Engine, PHP 8.2 in Docker).
- In WordPress (jedes Kundenprojekt mit dem Plugin): `npm run wp -- eval-file wp-content/plugins/hypetech-buchung/tests/wp/buchungen.php`. Die Tests bringen ihren eigenen Datensatz mit (`tests/wp/testdaten.php`, Schlüssel `test-…`, nur während des Laufs aktiv) und hängen nicht an Kundendaten. REST: `tests/wp/rest.php`, Mails und Cron: `tests/wp/mails.php` (braucht eine Umgebung ohne Buchungen), Backend: `tests/wp/backend.php` genauso. Doppelbuchungsschutz unter Last: `tests/wp/gleichzeitig.php vorbereiten`, dann mehrfach parallel `buchen <datum>`, danach einmal `auswerten <datum>`.
- Im Browser (nur lokal, aus dem Kundenprojekt, nutzt dessen puppeteer-core): Block `node ../../hypetech-buchung/tests/browser/block.mjs http://localhost:<port>/<seite>/ [breite]` (legt eine Anfrage an und zieht sie zurück); Backend `node ../../hypetech-buchung/tests/browser/backend.mjs http://localhost:<port> [benutzer] [passwort]` (legt eine Buchung von Hand an, ändert sie, storniert sie; speichert jedes Stammdaten-Formular unverändert und vergleicht).
- Lokal in einem Kundenprojekt: `site.json → buchung` setzen, dann `npm run setup` (hängt das Repo als Geschwisterordner bzw. über `HYPETECH_BUCHUNG_PATH` ein und aktiviert es vor dem Import).

## Release
1. Version in `hypetech-buchung.php` an zwei Stellen erhöhen (Header und `HYPETECH_BUCHUNG_VERSION`), `CHANGELOG.md` ergänzen; bei Tabellenänderung `HYPETECH_BUCHUNG_DB_VERSION` erhöhen.
2. `npm run release -- "Kurzbeschreibung"` → `dist/hypetech-buchung.zip` + `dist/update.json`.
3. GitHub-Release `v<Version>` mit beiden Dateien anlegen. Repo ist öffentlich: nie Geheimnisse oder Kundendaten committen.
