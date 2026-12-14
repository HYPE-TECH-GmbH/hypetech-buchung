# hypetech-buchung – Regeln für Claude Code

Reservierungssystem (zuerst Elektroboot-Verleih) als eigenes Plugin neben `hypetech-core`. Spezifikation: `docs/SPEC.md`, Entscheidung #31 in `../Wordpress_Vorlage/docs/ENTSCHEIDUNGEN.md`.

- PHP 8.2, WordPress-Coding-Standards, Präfix `hypetech_buchung_` bzw. Tabellen `{prefix}hypetech_b_`, deutsche Kommentare und Texte.
- Keine Abhängigkeiten (kein Composer, kein Build-Schritt), Editor-/Frontend-JS als Plain-JS mit `*.asset.php`.
- Setzt `hypetech-core` voraus und nutzt dessen SMTP, Rolle und Schutzmechanismen, statt sie nachzubauen.
- Speichert personenbezogene Daten nur in der Tabelle `buchungen`; nie in Logs, Protokoll oder Fehlermeldungen. Anonymisierung nach Frist ist Pflicht.
- Verfügbarkeit und Kollisionen immer serverseitig und gesperrt prüfen; die Engine (`includes/engine/`) bleibt frei von WordPress-Aufrufen und hat Tests.
- Rückwärtskompatibel: Tabellen, Optionen, Block-Attribute und REST-Routen nie umbenennen.
- Version erhöhen (SemVer) und `CHANGELOG.md` ergänzen.
- Das Repo ist **öffentlich** (Updates ohne Zugangsdaten): nie Geheimnisse, Schlüssel, Kundendaten oder Buchungsdaten committen; Commits mit der GitHub-noreply-Adresse (lokal eingestellt).
