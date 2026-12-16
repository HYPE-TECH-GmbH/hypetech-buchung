# Spezifikation: HYPE:TECH Buchung (`hypetech-buchung`)

Stand: 14.12.2026 · Entscheidung #31 in `Wordpress_Vorlage/docs/ENTSCHEIDUNGEN.md`

Reservierungssystem für Verleih-Betriebe, zuerst **Elektroboote für Selbstfahrer**. Eigenes Plugin neben `hypetech-core`, nur auf Seiten aktiv, die es brauchen. Ausbaustufe 1: **Reservierung mit Bestätigung durch den Betreiber, ohne Online-Zahlung.**

## 1. Abgrenzung zum Kern

| Thema | Kern (`hypetech-core`) | Buchung (`hypetech-buchung`) |
|---|---|---|
| Läuft auf | allen Kundenseiten | nur auf Seiten mit `site.json → buchung` |
| Personenbezogene Daten | werden nie gespeichert | werden gespeichert (Buchungen), mit Löschfrist |
| Externe Requests | nur Update-Manifest | Update-Manifest + Google-Kalender (wenn eingerichtet) |
| Mailversand | SMTP-Konfiguration (`smtp.php`) | nutzt `wp_mail()` über den Kern-SMTP |
| Updates | eigener Updater | eigener Updater nach demselben Muster, eigenes `update.json`; Repo **öffentlich** wie der Kern (#27) |

Header: `Requires Plugins: hypetech-core`. Wiederverwendet aus dem Kern: SMTP, Kundenrolle `hypetech_kunde`, Einwilligung, Rate-Limit/Honeypot/Zeit-Token-Muster aus dem Formular, signierte Links (Muster `hypetech_formular_signatur`). Der Kern bekommt einen Haken `do_action( 'hypetech_import_site', $site, $root, $modus )` im Importer (Kern 1.6.0), damit `site.json → buchung` ohne Kopplung importiert wird.

## 2. Grundidee: alles ist ein Zeitintervall

Der Trick bei „Stunden, halbe Tage, ganze Tage, mehrere Tage gemischt“: Intern gibt es **nur belegte Intervalle `[start, ende)` je Boot**, plus Puffer. Jede Buchungsart ist nur eine Regel, die aus einer Kundenwahl ein Intervall macht. Dadurch kollidiert eine 2-Stunden-Fahrt korrekt mit einer Halbtagsbuchung und einer Mehrtagesmiete, ohne Sonderfälle.

```
belegt(boot) = Buchungen (angefragt + bestätigt) ∪ Sperrzeiten ∪ Google-Belegt-Zeiten
               jeweils erweitert um Puffer davor/danach
frei(boot, intervall) = intervall liegt in Öffnungszeit des Standorts
                        und schneidet kein belegt(boot)
```

Alle Zeiten intern in UTC, Anzeige und Regeln in der WordPress-Zeitzone (`wp_timezone()`), Sommer-/Winterzeit wird beim Umrechnen berücksichtigt.

## 3. Datenmodell

Eigene Tabellen (Präfix `{$wpdb->prefix}hypetech_b_`), weil Überschneidungsabfragen auf Post-Meta zu langsam und nicht sperrbar sind. Stammdaten sind klein und könnten Custom Post Types sein; einheitlich Tabellen für einfache Abfragen und Export.

| Tabelle | Wichtige Felder |
|---|---|
| `standorte` | id, name, adresse, geo, zeitzone (Standard WP), oeffnungszeiten (JSON je Wochentag), saison_von/bis, vorlauf_min (z. B. 2 h), vorlauf_max (z. B. 180 Tage), mail_betreiber, aktiv |
| `bootstypen` | id, name, beschreibung, bild_id, personen_max, fuehrerschein (nein/ja/Hinweis), reichweite_h, kaution (nur Anzeige), aktiv, sortierung |
| `boote` | id, typ_id, standort_id, name/kennung, aktiv, google_kalender_id |
| `tarife` | id, typ_id (oder alle), art (`slot` / `halbtag` / `tag` / `mehrtag`), regeln (JSON, siehe 4), preise (JSON), aktiv |
| `sperrzeiten` | id, boot_id oder standort_id, start, ende, grund (Wartung, Wetter, Event) |
| `extras` | id, name, preis, je (Buchung/Stunde/Tag/Person), menge_max, bestand (optional, z. B. 4 Schwimmwesten Kind), aktiv |
| `buchungen` | id, nummer (lesbar, z. B. `B-2026-0142`), boot_id, typ_id, tarif_id, start, ende, puffer_vor/nach, status, personen, extras (JSON), preis_summe (Anzeige, kein Zahlbetrag), name, mail, telefon, anmerkung, sprache, token_hash (Geheimnis je Buchung für signierte Kunden-/Betreiberlinks), mails (gesendete Vorlagen), google_event_id, angefragt_am, entschieden_am, anonymisiert_am |
| `protokoll` | buchung_id, zeit, aktion, durch (Nutzer-ID oder „Kunde“/„System“), ohne personenbezogene Inhalte |

Der Kunde bucht einen **Bootstyp**, nicht ein bestimmtes Boot. Das System teilt beim Anfragen ein freies Boot zu (das am wenigsten fragmentierende, damit lange Lücken für Ganztags-/Mehrtagesbuchungen frei bleiben). Der Betreiber kann im Backend umbuchen.

## 4. Buchungsarten und Tarife

Ein Bootstyp kann mehrere Tarife gleichzeitig anbieten; der Kunde wählt im Kalender.

| Art | Regeln (JSON) | Ergebnis-Intervall |
|---|---|---|
| `slot` | `dauern` (z. B. `[1,2,3,4]` h), `raster` (Startzeiten alle 30/60 min), `min`/`max` | Start + gewählte Dauer |
| `halbtag` | `bloecke` (z. B. `09:00–13:30`, `14:00–18:30`) | fester Block |
| `tag` | `von`/`bis` (z. B. `09:00–18:30`) | ganzer Öffnungstag |
| `mehrtag` | `abholung`, `rueckgabe` (Uhrzeiten), `tage_min`/`tage_max`, Ruhetage zählen ja/nein | Abholtag `abholung` bis Rückgabetag `rueckgabe` |

**Preise:** Grundpreis je Art plus Regeln, in dieser Reihenfolge: Saison (Haupt-/Nebensaison nach Datum), Wochentag/Wochenende/Feiertag, Staffel nach Dauer (z. B. „ab 3 h −10 %“), Mindestpreis. Ergebnis wird als Richtpreis angezeigt und mit der Buchung gespeichert; maßgeblich ist die Bestätigung des Betreibers.

**Puffer (Laden und Reinigen):** je Bootstyp `puffer_vor` und `puffer_nach`. Für E-Boote zusätzlich **Ladezeit abhängig von der Fahrdauer**: `puffer_nach = fix + faktor × fahrdauer`, gedeckelt (z. B. 15 min + 0,5 × Fahrzeit, max. 3 h). Nach Ladenschluss wird nicht gerechnet: Ladung über Nacht gilt als voll.

**Feiertage:** gesetzliche Feiertage je Bundesland werden berechnet (Ostern-Formel, keine externe Quelle), Bundesland je Standort.

## 5. Ablauf einer Reservierung

```
Kunde wählt Standort → Bootstyp → Tarif → Datum/Zeit → Extras → Kontaktdaten → Zusammenfassung → Anfrage
    → Status "angefragt" (Zeit ist für alle anderen belegt)
    → Mail an Kunde: "Anfrage eingegangen" · Mail an Betreiber mit Knöpfen Bestätigen / Ablehnen
Betreiber bestätigt (Mail-Link oder Backend) → "bestaetigt" → Mail an Kunde mit .ics-Anhang + Storno-Link
Betreiber lehnt ab (optional mit Text / Alternativvorschlag) → "abgelehnt" → Mail an Kunde, Zeit wieder frei
Keine Entscheidung nach N Stunden (Standard 24 h) → Erinnerung an Betreiber; nach M Stunden optional automatisch "verfallen"
Kunde storniert per Link (bis X Stunden vorher, je Standort) → "storniert" → Mails an beide
Betreiber sagt ab (z. B. Wetter, auch für einen ganzen Tag/Standort auf einmal) → "abgesagt" → Mail an alle Betroffenen
Erinnerung an Kunde am Vortag (bestätigte Buchungen)
```

Status: `angefragt`, `bestaetigt`, `abgelehnt`, `verfallen`, `storniert`, `abgesagt`, `erledigt` (nach Ende automatisch).

**Doppelbuchungsschutz:** Anfrage läuft in einer Transaktion mit `SELECT … FOR UPDATE` auf die Buchungen des Boots (InnoDB) bzw. `GET_LOCK('hypetech_b_boot_<id>')`. Prüfung immer serverseitig, das Frontend zeigt nur an.

**Spam/Missbrauch:** Honeypot, Zeit-Token, Rate-Limit je IP (wie Kern-Formular), maximal N offene Anfragen je Mailadresse. Keine Mail-Bestätigung durch den Kunden in Stufe 1 (Betreiber bestätigt ohnehin).

## 6. Mails

Vorlagen je Sprache (DE/EN, Polylang-fähig), Platzhalter wie `{nummer}`, `{boot}`, `{start}`, `{standort}`, `{storno_link}`. Texte im Backend änderbar, Standardtexte im Plugin. Versand über `wp_mail()` (SMTP aus dem Kern ist Pflicht, siehe Entscheidung #19). Betreiber-Mails enthalten signierte Ein-Klick-Links (Bestätigen/Ablehnen), gültig bis zum Buchungsbeginn, mit Bestätigungsseite (kein Auslösen durch Mail-Vorschauen/Linkscanner: GET zeigt Seite, POST entscheidet).

Ereignisse: Anfrage eingegangen (Kunde, Betreiber), bestätigt, abgelehnt, verfallen, Erinnerung Betreiber, Erinnerung Kunde, storniert, abgesagt. Mails werden per WP-Cron (Fallback: bei Seitenaufruf) verschickt; der Runner-Server/Hostinger-Cron ruft `wp-cron.php` echt auf (siehe HOSTING.md).

## 7. Google-Kalender

**Zweiwege, über ein Dienstkonto** (Service Account) statt OAuth-Login: auf Shared Hosting robust, kein Token-Ablauf. Schlüssel als Konstante `HYPETECH_BUCHUNG_GOOGLE_KEY` (Pfad zur JSON-Datei außerhalb des Webroots) in `wp-config.php`, nie in der Datenbank oder im Repo. Der Betreiber gibt seinen Kalender für die Dienstkonto-Adresse frei.

- **Ausgehend:** je Boot (oder je Standort) ein Kalender. Bestätigte Buchungen werden als Termin angelegt, geändert, gelöscht. Angefragte optional als „vorläufig“. Inhalt: Nummer, Bootstyp, Personen, Extras; Name/Telefon nur, wenn der Betreiber es einschaltet (Datenschutz: Google wird Auftragsverarbeiter, Hinweis in die Datenschutzerklärung).
- **Eingehend:** Belegt-Zeiten (`freeBusy`) aus denselben oder zusätzlichen Kalendern sperren Boote, z. B. wenn der Betreiber vor Ort oder telefonisch bucht. Abfrage gecacht (5 min) und per Cron alle 15 min, nicht bei jedem Seitenaufruf.
- Fehler beim Abgleich blockieren nie eine Buchung; sie landen im Backend als Hinweis und im Status-Endpunkt des Kerns.
- Zusätzlich ein **iCal-Feed je Boot/Standort** (signierte URL, nur lesend) für Betreiber ohne Google.

## 8. Frontend

Block **`hypetech/buchung`** (Plain-JS ohne Build, wie die Kern-Blöcke, einmal je Seite), Attribute: `standort`, `bootstyp` (optional vorgewählt), `privacyUrl` (leer = Datenschutzseite von WordPress). Eine Seite mit Karten (Teil 7b): Tag (erster freier vorgewählt) → Dauer mit Preis, Preis je Stunde, Ersparnis, Schildern „Beliebt“ (Tarif) und „Bestpreis“ (automatisch) und Hinweis auf die nächstlängere Dauer → Startzeit mit Endzeit → Belegung des Tages als Leiste (frei/wenig frei/ausgebucht, keine Bootsanzahl) → Ihre Daten (Vor-/Nachname, Anschrift und AGB je nach Einstellung, Telefon, Mail, Personen, Anmerkung) → „Jetzt reservieren“. Weitere Blöcke: `hypetech/bootstypen` (Karten mit „Jetzt reservieren“), später `hypetech/verfuegbarkeit` (Kurzübersicht heute/morgen).

REST unter `hypetech-buchung/v1`: `GET katalog` (Standorte, Bootstypen, Tarife, Zeit-Token), `GET verfuegbarkeit` (`monat`: Tage mit frei/knapp/voll/zu/vorbei; `datum`: Startzeiten mit frei ja/nein und Preis, dazu `belegung` als Tagesleiste; `von`/`bis` bei Mehrtag), `GET preis`, `POST anfrage` (Antwort mit Kundenansicht, `token` und `link`), `GET/POST kunde/{token}` (ansehen, stornieren), `GET/POST betreiber/{token}` (ansehen mit Kontaktdaten, bestätigen, ablehnen). Verfügbarkeiten werden 60 s gecacht und bei jeder Buchungsänderung verworfen. Antworten tragen `Cache-Control: no-store` (auch für LiteSpeed). Fehler: `{ ok: false, code, message }`, HTTP 409 bei belegt, 429 bei zu vielen Anfragen. Die Anzahl der Boote wird nie ausgegeben, nur frei ja/nein bzw. knapp.

Barrierearm (Tastatur, Screenreader-Beschriftungen, kein reiner Farbcode für frei/belegt), mobil zuerst, funktioniert ohne Einwilligung (keine Drittanbieter im Frontend).

## 9. Backend

Menü „Buchungen“ (mit Zahl offener Anfragen), freigegeben für `hypetech_kunde` (Fähigkeiten `hypetech_buchungen`, `hypetech_buchung_stammdaten`, siehe `includes/rechte.php`). Stand Stufe 1, Teil 8:

- **Anfragen und Buchungen** (Startseite): offene Anfragen zuerst, Filter nach Status, Standort, Zeitraum (ab heute/vergangen/alle oder von–bis), Suche (Nummer, Name, Mail, Telefon), CSV-Export (Semikolon, BOM, ohne Formeln). „Bestätigen“ direkt in der Liste.
- **Einzelansicht:** Daten, Kunde, Verlauf (Protokoll); bestätigen/ablehnen mit Nachricht an den Kunden, anderes Boot (ohne Mail), **Zeit ändern** (gleiche Prüfung wie eine Anfrage, ohne Vorlauf; Mail „Termin geändert“ mit neuer Kalenderdatei), stornieren/absagen. Bei jeder Aktion „Kunden per Mail informieren“ abwählbar.
- **Kalender:** Tageszeitleiste mit Booten als Zeilen (nach Bootstyp), Buchungen als Balken (angefragt gestrichelt), Puffer schraffiert, Sperrzeiten, geschlossene Zeit hinterlegt; darunter dieselben Termine als Liste. Wochenansicht und Umbuchen per Ziehen: Stufe 2.
- **Neue Buchung** (Telefon/vor Ort): Boot automatisch oder fest, sofort bestätigt oder als Anfrage, ohne Vorlauf, Mail optional.
- **Sperrzeiten** je Boot oder Standort (ganztägig oder mit Uhrzeit); nennt betroffene Buchungen, ändert sie aber nicht. **Tag absagen** (alle Buchungen auf einmal): Stufe 2.
- **Boote, Preise, Einstellungen:** Standorte (Öffnungszeiten je Wochentag und Feiertag, Saison, Schließtage, Sonderöffnungen, Buchungsfenster), Bootstypen mit Booten (Bild, Personen, Puffer, Boote hinzufügen/deaktivieren), Tarife (alle vier Arten, Staffel, Aufschläge), Mailtexte DE/EN, Einstellungen (Fristen, Löschfrist, Telefon als Pflichtfeld, Stammdaten für den Kundenzugang). Zusatzoptionen und Google: Stufe 2.

## 10. Einrichtung über `site.json`

Claude baut die Erstbefüllung aus dem Briefing (wie Formulare, #29):

```json
"buchung": {
  "standorte": [{ "schluessel": "hafen", "name": "…", "oeffnungszeiten": { "mo-fr": "10:00-18:00", "sa-so": "09:00-19:00" }, "saison": ["04-01", "10-15"], "bundesland": "BY" }],
  "bootstypen": [{ "schluessel": "e-boot-5", "name": "E-Boot bis 5 Personen", "personen_max": 5, "fuehrerschein": "nein", "puffer_nach": { "fix": 15, "faktor": 0.5, "max": 180 }, "boote": ["Möwe", "Kranich"] }],
  "tarife": [{ "bootstyp": "*", "art": "slot", "dauern": [1, 2, 3, 4], "raster": 30, "beliebt": 3, "preise": { "stunde": 59 } }],
  "extras": [],
  "formular": { "telefon": false, "adresse": true, "agb": "/agb/" },
  "anrede": "sie",
  "begriff": "reservieren",
  "fristen": { "bestaetigen_h": 24, "verfallen_h": 48, "storno_h": 24, "max_offen": 3 },
  "loeschen_monate": 12
}
```

Der Import legt Stammdaten nur an, wenn sie fehlen (Schlüssel `schluessel`); danach pflegt der Kunde sie im Backend, ein erneuter Import überschreibt nichts. Ausnahme: Einstellungen, die eine neuere Plugin-Version hinzugefügt hat und die auf der Website noch nie gespeichert wurden, ergänzt er aus `site.json`.

## 11. Datenschutz

- Nur nötige Felder; Telefon optional je Standort.
- **Anonymisierung** per Cron `loeschen_monate` nach Buchungsende (Name, Mail, Telefon, Anmerkung und Link-Geheimnis geleert, alle Links ungültig; Statistik bleibt).
- Keine personenbezogenen Daten in Logs, Protokoll oder Fehlermeldungen.
- Export und Löschung je Person über die WordPress-Werkzeuge (Personal Data Exporter/Eraser).
- Textbaustein für die Datenschutzerklärung (Buchungen, Google-Kalender) in `docs/`, Rechtstexte schreibt der Kunde bzw. sein Anwalt (#06).

## 12. Ausbaustufen

| Stufe | Inhalt |
|---|---|
| 1 | Datenmodell, Verfügbarkeits-Engine mit Tests, Slot/Halbtag/Tag/Mehrtag, Puffer/Ladezeit, Anfrage → Bestätigung, Mails + .ics, Backend-Liste und -Kalender, site.json-Import, Updater, Anonymisierung |
| 2 | Google-Kalender zweiwege, iCal-Feed, Extras (sobald geklärt), Tag absagen, Umbuchen per Ziehen |
| 3 | Online-Zahlung/Anzahlung/Kaution (Stripe), Gutscheine, Wartelisten |

## 13. Offen

- Extras/Zusatzoptionen (noch nichts festgelegt): welche genau (Ausrüstung, Verpflegung, Personen-Aufpreis)? Mit Bestand?
- Erster Kunde: Bootsvermietung Konstanz. Anzahl Standorte und Boote, Öffnungszeiten und Preise (Briefing).
- Bootsführerschein: E-Boote meist führerscheinfrei; trotzdem Pflichtangaben (Alter ≥ 18, Einweisung) als Häkchen im Formular?
- Kaution: nur Hinweis in Stufe 1 (vor Ort) – bestätigen.
