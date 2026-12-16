# Änderungen

## 0.1.2
- Import: Einstellungen, die eine neuere Version hinzugefügt hat (z. B. `begriff`), werden aus `site.json` ergänzt, auch wenn schon Einstellungen gespeichert sind; vorhandene Werte bleiben unverändert. Der Import meldet „Einstellungen ergänzt: …“.

## 0.1.1
- Kundenmails und Linkseiten in Du-Form, wenn `anrede = du` (eigene Mailtexte aus dem Backend bleiben).
- Wortwahl „buchen“ statt „reservieren“ als Einstellung (`begriff`, aus `site.json → buchung → begriff` und im Backend).
- Dauer und Preis in den Dauer-Kacheln brechen mobil nicht mehr um.

## 0.1.0
- Engine: Öffnungszeiten, Feiertage, Kandidaten, Puffer, Zuteilung, Monatsübersicht, Preise (Stufe 1, Teil 1).
- Plugin-Gerüst: Tabellen, Schema-Version, Rechte, Menü „Buchungen“, Updater, Release-Skript, Deinstallation (Teil 2).
- Import von `site.json → buchung` über den Kern-Filter, Status-Felder für das Monitoring (Teil 3, Kern ≥ 1.6.0).
- Buchungen anlegen mit Doppelbuchungsschutz, Status-Übergänge, Umbuchen, Protokoll, Kunden- und Betreiber-Tokens; Schema 2 (Index `token_hash`) (Teil 4).
- REST `hypetech-buchung/v1`: Katalog, Verfügbarkeit, Preis, Anfrage, Kunden- und Betreiberlinks mit Honeypot, Zeit-Token, Rate-Limit, Cache (Teil 5).
- Mails DE/EN mit Kalenderdatei, Seiten hinter den Mail-Links, stündlicher Cron (Erinnerungen, Verfallen, Erledigt, Anonymisierung), Status-Felder `mail_fehler` und `cron`; Kundenlinks jetzt signiert (Teil 6).
- Block `hypetech/buchung`: Monatskalender mit frei/knapp/ausgebucht, Dauer und Startzeit, Kontakt, Zusammenfassung mit Preis, Anfrage ohne Neuladen; Tastatur und Screenreader, mobil zuerst, DE/EN; Anfrage-Antwort enthält den Kundenlink (Teil 7).
- Backend „Buchungen“: Liste mit offenen Anfragen zuerst, Filter, Suche und CSV; Einzelansicht mit Entscheiden, anderem Boot, Zeit ändern (Mail „Termin geändert“ mit Kalenderdatei) und Stornieren/Absagen; Tageszeitleiste je Boot; Neue Buchung; Sperrzeiten; Formulare für Standorte, Bootstypen und Boote, Tarife, Mailtexte und Einstellungen; Telefon als Pflichtfeld einstellbar; Filter `hypetech_buchung_mail_senden`; WP-Tests mit eigenem Testdatensatz (Teil 8).
- Block neu gestaltet (Teil 7b): eine Seite mit Karten statt Schritt-Assistent, erster freier Tag vorgewählt, Dauer-Kacheln mit Preis je Stunde, Ersparnis und Schildern „Beliebt“ (Tarif-Feld `beliebt`) und „Bestpreis“ (automatisch), Hinweis „Nur X € mehr …“, Startzeiten mit Endzeit, Tagesbelegung als Leiste ohne Bootsanzahl (`verfuegbarkeit?datum=` liefert `belegung`), Vor- und Nachname, Anschrift und AGB-Häkchen als Einstellung (`adresse_pflicht`, `agb_url`, aus `site.json → buchung → formular`), Knopf „Jetzt reservieren“; Anrede „du“ als Einstellung (`anrede`, aus `site.json → buchung → anrede`,); Schema 3 (Spalten `strasse`, `plz`, `ort`, `agb`), Anschrift in Mails, Linkseite, Backend und CSV, Anonymisierung leert sie.
