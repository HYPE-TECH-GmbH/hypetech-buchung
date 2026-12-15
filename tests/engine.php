<?php
/**
 * Tests der Engine (ohne WordPress). Start über `npm test` (Docker, php:8.2-cli-alpine)
 * oder direkt: php tests/engine.php
 *
 * Szenario angelehnt an den ersten Kunden: 4 baugleiche E-Boote, Stundenstaffel 2 h 180 €, 3 h 265 €,
 * 4 h 350 €, jede weitere Stunde 80 €. Öffnungszeiten/Puffer sind Testwerte, keine Kundenangaben.
 *
 * @package HypetechBuchung
 */

// phpcs:disable -- Testskript, kein Plugin-Code.

define( 'ABSPATH', __DIR__ . '/' );
foreach ( array( 'zeit', 'stammdaten', 'verfuegbarkeit', 'preis', 'ablauf', 'texte', 'formular' ) as $datei ) {
	require __DIR__ . '/../includes/engine/' . $datei . '.php';
}

$fehler = 0;
$anzahl = 0;
function gleich( $ist, $soll, string $titel ): void {
	global $fehler, $anzahl;
	$anzahl++;
	if ( $ist !== $soll ) {
		$fehler++;
		echo "FEHLER {$titel}:\n  ist      " . json_encode( $ist, JSON_UNESCAPED_UNICODE ) . "\n  erwartet " . json_encode( $soll, JSON_UNESCAPED_UNICODE ) . "\n";
	}
}
$tz = 'Europe/Berlin';
$t  = static fn( string $datum, string $uhr ) => hypetech_buchung_ts( $datum, hypetech_buchung_minuten( $uhr ), 'Europe/Berlin' );
$utc = static fn( int $ts ) => gmdate( 'Y-m-d H:i', $ts );

// --- Zeiten -----------------------------------------------------------------------------------
gleich( hypetech_buchung_minuten( '09:30' ), 570, 'minuten 09:30' );
gleich( hypetech_buchung_minuten( '24:00' ), 1440, 'minuten 24:00' );
gleich( hypetech_buchung_minuten( '25:00' ), null, 'minuten ungültig' );
gleich( hypetech_buchung_tage_liste( 'fr-mo' ), array( 'fr', 'sa', 'so', 'mo' ), 'tage über Wochenende' );
gleich( hypetech_buchung_tage_liste( 'sa, so,feiertag' ), array( 'sa', 'so', 'feiertag' ), 'tage Liste' );
gleich( hypetech_buchung_fenster_liste( '14:00-18:00, 09:00-12:00, 11:00-13:00' ), array( array( 540, 780 ), array( 840, 1080 ) ), 'fenster sortiert + vereinigt' );
gleich( hypetech_buchung_fenster_liste( 'zu' ), array(), 'fenster zu' );
$oe = hypetech_buchung_oeffnung_normalisieren( array( 'mo-so' => '09:00-19:00', 'di' => 'zu' ) );
gleich( array( $oe['mo'], $oe['di'] ), array( array( array( 540, 1140 ) ), array() ), 'öffnung: späterer Schlüssel überschreibt' );

// --- Feiertage ----------------------------------------------------------------------------------
gleich( hypetech_buchung_ostern( 2026 ), '2026-04-05', 'Ostern 2026' );
gleich( hypetech_buchung_ostern( 2027 ), '2027-03-28', 'Ostern 2027' );
gleich( hypetech_buchung_ostern( 2038 ), '2038-04-25', 'Ostern 2038 (spät)' );
$bw = hypetech_buchung_feiertage( 2026, 'BW' );
gleich( array( $bw['2026-06-04'] ?? null, $bw['2026-01-06'] ?? null, isset( $bw['2026-10-31'] ) ), array( 'Fronleichnam', 'Heilige Drei Könige', false ), 'Feiertage BW 2026' );
gleich( hypetech_buchung_feiertage( 2026, 'SN' )['2026-11-18'] ?? null, 'Buß- und Bettag', 'Buß- und Bettag 2026' );
gleich( count( hypetech_buchung_feiertage( 2026, 'BW' ) ), 14, 'Anzahl Feiertage BW (inkl. Oster-/Pfingstsonntag)' );

// --- Stammdaten ---------------------------------------------------------------------------------
$h        = array();
$standort = hypetech_buchung_standort_normalisieren(
	array(
		'name'            => 'Hafen Konstanz',
		'bundesland'      => 'BW',
		'oeffnungszeiten' => array( 'mo-so' => '09:00-19:00', 'feiertag' => '10:00-18:00' ),
		'saison'          => array( '04-01', '10-15' ),
		'geschlossen'     => array( '2026-07-20..2026-07-21' ),
		'sonderzeiten'    => array( '2026-10-25' => '09:00-19:00', '2026-08-08' => '10:00-17:00' ),
		'vorlauf_min'     => 120,
	),
	$h
);
$typ   = hypetech_buchung_typ_normalisieren(
	array(
		'name'         => 'E-Boot 7 m',
		'personen_max' => 10,
		'puffer_nach'  => array( 'fix' => 15, 'faktor' => 0.25, 'max' => 60 ),
		'boote'        => array( 'Boot 1', 'Boot 2', 'Boot 3', 'Boot 4' ),
	),
	$h
);
$slot  = hypetech_buchung_tarif_normalisieren(
	array(
		'art'    => 'slot',
		'raster' => 30,
		'dauer'  => array( 'max' => 8 ),
		'preise' => array(
			'staffel'        => array( '2' => 180, '3' => 265, '4' => 350 ),
			'weitere_stunde' => 80,
			'aufschlaege'    => array( array( 'wenn' => array( 'tage' => array( 'sa', 'so', 'feiertag' ) ), 'prozent' => 10, 'text' => 'Wochenende/Feiertag' ) ),
		),
	),
	$h
);
$halb  = hypetech_buchung_tarif_normalisieren( array( 'art' => 'halbtag', 'bloecke' => array( '09:00-13:30', '14:00-18:30' ), 'preise' => array( 'preis' => 340 ) ), $h );
$mehr  = hypetech_buchung_tarif_normalisieren( array( 'art' => 'mehrtag', 'abholung' => '09:00', 'rueckgabe' => '18:00', 'tage_max' => 7, 'preise' => array( 'je_tag' => 600, 'staffel' => array( '3' => 1500 ) ) ), $h );
gleich( $h, array(), 'Stammdaten ohne Hinweise' );
gleich( $standort['schluessel'], 'hafen-konstanz', 'Schlüssel aus Name' );
gleich( $slot['dauern'], array( 120, 180, 240, 300, 360, 420, 480 ), 'Dauern ab kleinster Staffel bis 8 h' );
gleich( $slot['preise']['staffel'], array( 120 => 18000, 180 => 26500, 240 => 35000 ), 'Staffel in Minuten/Cent' );
$h2 = array();
gleich( hypetech_buchung_tarif_normalisieren( array( 'art' => 'stunde' ), $h2 ), null, 'unbekannte Art verworfen' );
gleich( count( $h2 ), 1, 'Hinweis bei unbekannter Art' );

// --- Tagesfenster -------------------------------------------------------------------------------
$f = hypetech_buchung_tag_fenster( $standort, '2026-07-01' );
gleich( array( $utc( $f[0][0] ), $utc( $f[0][1] ) ), array( '2026-07-01 07:00', '2026-07-01 17:00' ), 'Fenster Sommerzeit (UTC)' );
$f = hypetech_buchung_tag_fenster( $standort, '2026-10-25' );
gleich( array( $utc( $f[0][0] ), $utc( $f[0][1] ) ), array( '2026-10-25 08:00', '2026-10-25 18:00' ), 'Fenster am Umstellungstag (Sonderzeit außerhalb Saison)' );
gleich( hypetech_buchung_tag_fenster( $standort, '2026-03-31' ), array(), 'außerhalb der Saison zu' );
gleich( hypetech_buchung_tag_fenster( $standort, '2026-07-21' ), array(), 'geschlossen (Zeitraum)' );
$f = hypetech_buchung_tag_fenster( $standort, '2026-06-04' );
gleich( $utc( $f[0][0] ), '2026-06-04 08:00', 'Fronleichnam mit Feiertagszeiten 10:00' );

// --- Kandidaten ---------------------------------------------------------------------------------
$k = hypetech_buchung_kandidaten( $standort, $slot, '2026-07-01' );
gleich( count( $k ), 77, 'Slot-Kandidaten 09–19 Uhr, Raster 30, 2–8 h' );
$zwei = array_values( array_filter( $k, static fn( $x ) => 120 === $x['dauer'] ) );
gleich( array( count( $zwei ), $utc( end( $zwei )['start'] ) ), array( 17, '2026-07-01 15:00' ), 'letzter 2-h-Start 17:00' );
gleich( count( hypetech_buchung_kandidaten( $standort, $halb, '2026-07-01' ) ), 2, 'Halbtag: 2 Blöcke' );
gleich( count( hypetech_buchung_kandidaten( $standort, $halb, '2026-08-08' ) ), 0, 'Halbtag passt nicht in verkürzte Sonderzeit' );
$m = hypetech_buchung_kandidat_mehrtag( $standort, $mehr, '2026-07-03', '2026-07-05' );
gleich( array( $m['tage'], $utc( $m['start'] ), $utc( $m['ende'] ) ), array( 3, '2026-07-03 07:00', '2026-07-05 16:00' ), 'Mehrtag Fr–So' );
gleich( hypetech_buchung_kandidat_mehrtag( $standort, $mehr, '2026-07-03', '2026-07-03' ), 'dauer', 'Mehrtag zu kurz' );
gleich( hypetech_buchung_kandidat_mehrtag( $standort, $mehr, '2026-10-14', '2026-10-16' ), 'geschlossen', 'Mehrtag Rückgabe nach Saisonende' );

// --- Preise -------------------------------------------------------------------------------------
$preis = static fn( string $datum, int $min ) => hypetech_buchung_preis( $slot, $standort, array( 'start' => $t( $datum, '10:00' ), 'ende' => $t( $datum, '10:00' ) + $min * 60, 'dauer' => $min ) )['summe'];
gleich( array( $preis( '2026-07-01', 120 ), $preis( '2026-07-01', 180 ), $preis( '2026-07-01', 240 ) ), array( 18000, 26500, 35000 ), 'Staffel 2/3/4 h' );
gleich( array( $preis( '2026-07-01', 300 ), $preis( '2026-07-01', 480 ) ), array( 43000, 67000 ), 'weitere Stunden +80 €' );
gleich( $preis( '2026-07-01', 60 ), null, 'unter Mindeststaffel: auf Anfrage' );
gleich( $preis( '2026-07-04', 120 ), 19800, 'Samstag +10 %' );
gleich( $preis( '2026-06-04', 120 ), 19800, 'Feiertag +10 %' );
$pm = hypetech_buchung_preis( $mehr, $standort, $m );
gleich( $pm['summe'], 150000, 'Mehrtag Staffel 3 Tage' );
gleich( hypetech_buchung_preis( $mehr, $standort, array( 'start' => $m['start'], 'tage' => 5 ) )['summe'], 270000, 'Mehrtag 5 Tage = Staffel + 2 × je Tag' );
gleich( hypetech_buchung_euro( 43000 ), '430 €', 'Euro-Anzeige' );
gleich( hypetech_buchung_euro( 123450 ), '1.234,50 €', 'Euro-Anzeige mit Cent' );

// --- Puffer -------------------------------------------------------------------------------------
gleich( hypetech_buchung_puffer( $typ, $standort, $t( '2026-07-01', '10:00' ), $t( '2026-07-01', '12:00' ) ), array( 0, 2700 ), 'Ladepuffer 15 + 0,25 × 120 min = 45 min' );
gleich( hypetech_buchung_puffer( $typ, $standort, $t( '2026-07-01', '09:00' ), $t( '2026-07-01', '17:00' ) ), array( 0, 3600 ), 'Ladepuffer gedeckelt auf 60 min' );
gleich( hypetech_buchung_puffer( $typ, $standort, $t( '2026-07-01', '17:00' ), $t( '2026-07-01', '19:00' ) ), array( 0, 0 ), 'kein Puffer nach Schluss (Laden über Nacht)' );

// --- Kollision und Zuteilung ------------------------------------------------------------------
$jetzt = $t( '2026-06-15', '10:00' );
$boote = array(
	1 => array( array( $t( '2026-07-01', '10:00' ), $t( '2026-07-01', '12:45' ) ) ),
	2 => array(),
	3 => array(),
	4 => array(),
);
$r = hypetech_buchung_pruefen( $standort, $typ, $boote, array( 'start' => $t( '2026-07-01', '13:00' ), 'ende' => $t( '2026-07-01', '15:00' ) ), $jetzt );
gleich( array( $r['boot'], $r['frei'] ), array( 1, 4 ), 'Best Fit: angebrochenes Boot zuerst' );
$r = hypetech_buchung_pruefen( $standort, $typ, $boote, array( 'start' => $t( '2026-07-01', '12:00' ), 'ende' => $t( '2026-07-01', '14:00' ) ), $jetzt );
gleich( array( $r['boot'], $r['frei'] ), array( 2, 3 ), 'Puffer von Boot 1 belegt bis 12:45' );
$r = hypetech_buchung_pruefen( $standort, $typ, $boote, array( 'start' => $t( '2026-07-01', '12:45' ), 'ende' => $t( '2026-07-01', '14:45' ) ), $jetzt );
gleich( $r['boot'], 1, 'direkt nach dem Puffer wieder frei' );
gleich( hypetech_buchung_pruefen( $standort, $typ, $boote, array( 'start' => $t( '2026-06-15', '11:00' ), 'ende' => $t( '2026-06-15', '13:00' ) ), $jetzt ), 'vorlauf', 'zu kurzfristig (Vorlauf 2 h)' );
gleich( hypetech_buchung_pruefen( $standort, $typ, $boote, array( 'start' => $t( '2027-06-15', '11:00' ), 'ende' => $t( '2027-06-15', '13:00' ) ), $jetzt ), 'vorlauf', 'zu weit im Voraus (180 Tage)' );
$tag   = array( array( $t( '2026-07-02', '09:00' ), $t( '2026-07-02', '19:00' ) ) );
$voll  = array( 1 => $tag, 2 => $tag, 3 => $tag, 4 => $tag );
gleich( hypetech_buchung_pruefen( $standort, $typ, $voll, array( 'start' => $t( '2026-07-02', '13:00' ), 'ende' => $t( '2026-07-02', '15:00' ) ), $jetzt ), 'voll', 'alle Boote belegt' );
// Mehrtag sucht über Nacht: Boot 1 ist am 2. Tag belegt.
$boote_m = array( 1 => array( array( $t( '2026-07-04', '14:00' ), $t( '2026-07-04', '16:00' ) ) ), 2 => array() );
$r       = hypetech_buchung_pruefen( $standort, $typ, $boote_m, $m, $jetzt );
gleich( $r['boot'], 2, 'Mehrtag nimmt Boot ohne Termine dazwischen' );

// --- Tagesangebote und Monat ------------------------------------------------------------------
$angebote = hypetech_buchung_tag_angebote( $standort, $typ, $slot, $boote, '2026-07-01', $jetzt );
gleich( count( $angebote ), 77, 'Angebote = Kandidaten (alle im Vorlauf)' );
$a = array_values( array_filter( $angebote, static fn( $x ) => 120 === $x['dauer'] && $x['start'] === $t( '2026-07-01', '11:00' ) ) )[0];
gleich( $a['frei'], 3, '11:00 für 2 h: 3 Boote frei' );
$heute = hypetech_buchung_tag_angebote( $standort, $typ, $slot, $boote, '2026-06-15', $jetzt );
gleich( $utc( $heute[0]['start'] ), '2026-06-15 10:00', 'heute erst ab jetzt + 2 h (12:00)' );

$fast  = array( 1 => $tag, 2 => $tag, 3 => $tag, 4 => array() );
$monat = hypetech_buchung_monat_status( $standort, $typ, $slot, $fast, '2026-07', $jetzt );
gleich( array( $monat['2026-07-01'], $monat['2026-07-02'], $monat['2026-07-20'] ), array( 'frei', 'knapp', 'zu' ), 'Monat: frei / knapp / zu' );
$monat = hypetech_buchung_monat_status( $standort, $typ, $slot, $voll, '2026-07', $jetzt );
gleich( $monat['2026-07-02'], 'voll', 'Monat: voll' );
$monat = hypetech_buchung_monat_status( $standort, $typ, $slot, $boote, '2026-06', $jetzt );
gleich( array( $monat['2026-06-14'], $monat['2026-06-15'] ), array( 'vorbei', 'frei' ), 'Monat: Vergangenheit' );

// --- Tagesleiste ohne Bootsanzahl -----------------------------------------------------------------
$leiste = static fn( array $b ) => array_map( static fn( $x ) => sprintf( '%s-%s %s', hypetech_buchung_uhrzeit( $x['von'] ), hypetech_buchung_uhrzeit( $x['bis'] ), $x['stufe'] ), $b['abschnitte'] );
$bel    = hypetech_buchung_tag_belegung( $standort, $boote, '2026-07-01', $jetzt );
gleich( array( $bel['von'], $bel['bis'], $leiste( $bel ) ), array( 540, 1140, array( '09:00-19:00 frei' ) ), 'Leiste: 3 von 4 frei bleibt frei, Abschnitte zusammengefasst' );
gleich( $leiste( hypetech_buchung_tag_belegung( $standort, $fast, '2026-07-02', $jetzt ) ), array( '09:00-19:00 knapp' ), 'Leiste: nur noch ein Boot = knapp' );
$zwei = array(
	1 => array( array( $t( '2026-07-01', '12:00' ), $t( '2026-07-01', '14:00' ) ) ),
	2 => array( array( $t( '2026-07-01', '12:30' ), $t( '2026-07-01', '15:15' ) ) ),
);
gleich( $leiste( hypetech_buchung_tag_belegung( $standort, $zwei, '2026-07-01', $t( '2026-07-01', '08:00' ) ) ), array( '09:00-10:00 vorbei', '10:00-12:00 frei', '12:00-12:30 knapp', '12:30-14:00 voll', '14:00-15:15 knapp', '15:15-19:00 frei' ), 'Leiste: vorbei (Vorlauf), frei, knapp, voll' );
gleich( hypetech_buchung_tag_belegung( $standort, $zwei, '2026-07-20', $jetzt )['abschnitte'], array(), 'Leiste: geschlossener Tag leer' );

// --- Ablauf: Status, Nummern, Tokens ------------------------------------------------------------
$b0 = array( 'status' => 'angefragt', 'start' => 100000, 'ende' => 107200 );
$b1 = array( 'status' => 'bestaetigt' ) + $b0;
gleich( hypetech_buchung_uebergang( $b0, 'bestaetigt', 'nutzer:3', 0, 24 ), true, 'Betreiber bestätigt' );
gleich( hypetech_buchung_uebergang( $b0, 'bestaetigt', 'betreiber-link', 0, 24 ), true, 'Betreiber-Link bestätigt' );
gleich( hypetech_buchung_uebergang( $b0, 'bestaetigt', 'kunde', 0, 24 ), 'rolle', 'Kunde darf nicht bestätigen' );
gleich( hypetech_buchung_uebergang( $b0, 'erledigt', 'system', 200000, 24 ), 'status', 'angefragt → erledigt nicht möglich' );
gleich( hypetech_buchung_uebergang( $b0, 'storniert', 'kunde', 99999, 24 ), true, 'Anfrage stornieren bis kurz vor Beginn' );
gleich( hypetech_buchung_uebergang( $b1, 'storniert', 'kunde', 100000 - 24 * 3600 - 1, 24 ), true, 'Bestätigt: Storno vor der Frist' );
gleich( hypetech_buchung_uebergang( $b1, 'storniert', 'kunde', 100000 - 24 * 3600, 24 ), 'frist', 'Bestätigt: Storno nach der Frist' );
gleich( hypetech_buchung_uebergang( $b1, 'storniert', 'nutzer:3', 99999, 24 ), true, 'Betreiber storniert jederzeit' );
gleich( hypetech_buchung_uebergang( $b1, 'erledigt', 'system', 107199, 24 ), 'zu_frueh', 'erledigt erst nach Ende' );
gleich( hypetech_buchung_uebergang( $b1, 'erledigt', 'system', 107200, 24 ), true, 'erledigt nach Ende' );
gleich( hypetech_buchung_uebergang( array( 'status' => 'abgelehnt' ) + $b0, 'bestaetigt', 'nutzer:3', 0, 24 ), 'status', 'abgelehnt ist endgültig' );
gleich( array( hypetech_buchung_nummer( 2026, 142 ), hypetech_buchung_nummer( 2026, 12345 ) ), array( 'B-2026-0142', 'B-2026-12345' ), 'Buchungsnummer' );
gleich( array( hypetech_buchung_nummer_laufend( 'B-2026-0142' ), hypetech_buchung_nummer_laufend( 'X' ) ), array( 142, 0 ), 'laufende Nummer' );
$hash = hypetech_buchung_geheimnis_neu();
gleich( (bool) preg_match( '/^[0-9a-f]{64}$/', $hash ), true, 'Geheimnis je Buchung' );
$kt = hypetech_buchung_kunden_token( 7, $hash, 'geheim' );
gleich( array( hypetech_buchung_kunden_token_id( $kt ), hypetech_buchung_kunden_token_pruefen( $kt, 7, $hash, 'geheim' ) ), array( 7, true ), 'Kundentoken gültig' );
gleich( $kt, hypetech_buchung_kunden_token( 7, $hash, 'geheim' ), 'Kundentoken reproduzierbar (jede Mail)' );
gleich( hypetech_buchung_kunden_token_pruefen( $kt, 7, $hash, 'anders' ), false, 'Kundentoken: Datenbank allein reicht nicht' );
gleich( hypetech_buchung_kunden_token_pruefen( str_replace( '7-', '8-', $kt ), 8, $hash, 'geheim' ), false, 'Kundentoken: andere ID' );
gleich( hypetech_buchung_kunden_token_pruefen( $kt, 7, '', 'geheim' ), false, 'Kundentoken nach Anonymisierung' );
$bt   = hypetech_buchung_betreiber_token( 7, 5000, $hash, 'geheim' );
gleich( hypetech_buchung_betreiber_token_pruefen( $bt, 7, $hash, 'geheim', 4999 ), true, 'Betreiber-Token gültig' );
gleich( hypetech_buchung_betreiber_token_pruefen( $bt, 7, $hash, 'geheim', 5000 ), 'abgelaufen', 'Betreiber-Token abgelaufen' );
gleich( hypetech_buchung_betreiber_token_pruefen( $bt, 8, $hash, 'geheim', 0 ), 'format', 'Betreiber-Token fremde Buchung' );
gleich( hypetech_buchung_betreiber_token_pruefen( $bt, 7, $hash, 'anders', 0 ), 'signatur', 'Betreiber-Token falsches Geheimnis' );
gleich( hypetech_buchung_betreiber_token_pruefen( $bt, 7, '', 'geheim', 0 ), 'format', 'nach Anonymisierung ungültig' );
gleich( hypetech_buchung_betreiber_token_pruefen( str_replace( '.5000.', '.9000.', $bt ), 7, $hash, 'geheim', 0 ), 'signatur', 'verlängerter Ablauf fällt auf' );

// --- Texte: Datum, Platzhalter, Kalender --------------------------------------------------------
gleich( array( hypetech_buchung_sprache( 'en_GB' ), hypetech_buchung_sprache( 'de' ), hypetech_buchung_sprache( '' ) ), array( 'en', 'de', 'de' ), 'Sprache' );
gleich( hypetech_buchung_datum_text( '2027-05-18', 'de' ), 'Dienstag, 18. Mai 2027', 'Datum deutsch' );
gleich( hypetech_buchung_datum_text( '2027-03-01', 'en' ), 'Monday, 1 March 2027', 'Datum englisch' );
gleich( hypetech_buchung_zeitraum_text( $t( '2027-05-18', '10:00' ), $t( '2027-05-18', '12:00' ), $tz, 'de' ), 'Dienstag, 18. Mai 2027, 10:00–12:00 Uhr', 'Zeitraum ein Tag' );
gleich( hypetech_buchung_zeitraum_text( $t( '2027-05-18', '10:00' ), $t( '2027-05-20', '18:00' ), $tz, 'en' ), 'Tuesday, 18 May 2027, 10:00 – Thursday, 20 May 2027, 18:00', 'Zeitraum mehrere Tage' );
gleich( hypetech_buchung_zeitpunkt_text( $t( '2027-10-31', '09:30' ), $tz, 'de' ), 'Sonntag, 31. Oktober 2027, 09:30 Uhr', 'Zeitpunkt nach Zeitumstellung' );
gleich( hypetech_buchung_platzhalter( "Hallo {name},\n{text}\nNummer {nummer} {unbekannt}", array( 'name' => 'Anna', 'text' => '', 'nummer' => 'B-1' ) ), "Hallo Anna,\nNummer B-1 {unbekannt}", 'Platzhalter, leere Zeile fällt weg' );
$ics = hypetech_buchung_ics( array( 'uid' => 'B-2027-0001@example.org', 'start' => $t( '2027-05-18', '10:00' ), 'ende' => $t( '2027-05-18', '12:00' ), 'jetzt' => 0, 'titel' => 'E-Boot; 7 m, Konstanz', 'ort' => 'Hafen', 'beschreibung' => "Zeile 1\nZeile 2" ) );
gleich( array( str_contains( $ics, "DTSTART:20270518T080000Z\r\n" ), str_contains( $ics, 'SUMMARY:E-Boot\; 7 m\, Konstanz' ), str_contains( $ics, 'DESCRIPTION:Zeile 1\nZeile 2' ), str_contains( $ics, 'METHOD:PUBLISH' ) ), array( true, true, true, true ), 'ics: UTC, Escapes, Methode' );
$abs = hypetech_buchung_ics( array( 'uid' => 'x', 'start' => 0, 'ende' => 1, 'jetzt' => 0, 'titel' => 't', 'abgesagt' => true, 'sequenz' => 1 ) );
gleich( array( str_contains( $abs, 'METHOD:CANCEL' ), str_contains( $abs, 'STATUS:CANCELLED' ), str_contains( $abs, 'SEQUENCE:1' ) ), array( true, true, true ), 'ics: Absage' );
$lang = hypetech_buchung_ics_falten( 'DESCRIPTION:' . str_repeat( 'ä', 50 ) );
$ok   = true;
foreach ( explode( "\r\n", $lang ) as $z ) {
	$ok = $ok && strlen( $z ) <= 75 && mb_check_encoding( $z, 'UTF-8' );
}
gleich( array( $ok, str_replace( "\r\n ", '', $lang ) ), array( true, 'DESCRIPTION:' . str_repeat( 'ä', 50 ) ), 'ics: Falten nach 75 Oktetten ohne Zeichen zu zerschneiden' );

// --- Formular: Kurzform hin und zurück, Zeitleiste -----------------------------------------------
$tag      = hypetech_buchung_tarif_normalisieren( array( 'art' => 'tag', 'zeit' => '09:00-18:30', 'preise' => array( 'preis' => 520.5 ) ), $h );
$slot_eur = hypetech_buchung_tarif_normalisieren( array( 'art' => 'slot', 'dauern' => array( 1.5, 2 ), 'preise' => array( 'stunde' => '59,90', 'aufschlaege' => array( array( 'wenn' => array( 'zeitraum' => array( '07-01', '08-31' ) ), 'prozent' => 7.5, 'text' => 'Ferien' ) ) ) ), $h );
foreach ( array( 'Standort' => array( $standort, 'standort' ), 'Bootstyp' => array( $typ, 'typ' ), 'Slot' => array( $slot, 'tarif' ), 'Slot 1,5 h/Cent' => array( $slot_eur, 'tarif' ), 'Halbtag' => array( $halb, 'tarif' ), 'Tag' => array( $tag, 'tarif' ), 'Mehrtag' => array( $mehr, 'tarif' ) ) as $titel => list( $norm, $art ) ) {
	$h3  = array();
	$neu = call_user_func_array( "hypetech_buchung_{$art}_normalisieren", array( call_user_func( "hypetech_buchung_{$art}_kurzform", $norm ), &$h3 ) );
	gleich( $neu, $norm, "Kurzform hin und zurück: {$titel}" );
}
gleich( hypetech_buchung_standort_kurzform( $standort )['oeffnungszeiten']['mo'], '09:00-19:00', 'Kurzform: Öffnung als Text' );
$h  = array();
$tb = hypetech_buchung_tarif_normalisieren( array( 'art' => 'slot', 'dauern' => array( 2, 3, 4 ), 'preise' => array( 'stunde' => 50 ), 'beliebt' => 4 ), $h );
gleich( array( $tb['beliebt'], hypetech_buchung_tarif_kurzform( $tb )['beliebt'], $h ), array( 240, 4, array() ), 'Tarif: beliebt in Minuten, Kurzform in Stunden' );
$tb = hypetech_buchung_tarif_normalisieren( array( 'art' => 'slot', 'dauern' => array( 2, 3 ), 'preise' => array( 'stunde' => 50 ), 'beliebt' => 5 ), $h );
gleich( array( $tb['beliebt'], count( $h ), isset( hypetech_buchung_tarif_kurzform( $tb )['beliebt'] ) ), array( 0, 1, false ), 'Tarif: beliebt außerhalb der Dauern ignoriert mit Hinweis' );
gleich( hypetech_buchung_tarif_kurzform( $slot )['preise']['staffel'], array( '2' => 180, '3' => 265, '4' => 350 ), 'Kurzform: Staffel in Stunden/Euro' );
gleich( hypetech_buchung_zeilen_lesen( "2 = 180\n\nkaputt\n 3=250,50 \n= 9" ), array( '2' => '180', '3' => '250,50' ), 'Zeilen lesen' );
gleich( hypetech_buchung_zeilen_text( array( '2' => 180, '1.5' => 12.5 ) ), "2 = 180\n1.5 = 12,5", 'Zeilen schreiben' );
gleich( hypetech_buchung_liste_lesen( "2026-07-20..2026-07-21\n, 2026-08-01 \n" ), array( '2026-07-20..2026-07-21', '2026-08-01' ), 'Liste lesen' );
$auf = hypetech_buchung_aufschlaege_lesen( "10 % | Sa, so | | Wochenende\n7,5 | | 07-01..08-31 | Ferien\nunsinn | x" );
gleich( $auf, array( array( 'wenn' => array( 'tage' => array( 'sa', 'so' ) ), 'prozent' => 10.0, 'text' => 'Wochenende' ), array( 'wenn' => array( 'zeitraum' => array( '07-01', '08-31' ) ), 'prozent' => 7.5, 'text' => 'Ferien' ) ), 'Aufschläge lesen' );
gleich( hypetech_buchung_aufschlaege_text( $slot_eur['preise']['aufschlaege'] ), '7,5 |  | 07-01..08-31 | Ferien', 'Aufschläge schreiben' );
$von    = $t( '2026-07-01', '10:00' );
$bis    = $t( '2026-07-01', '20:00' );
$balken = hypetech_buchung_zeitleiste( $von, $bis, array( array( 'start' => $t( '2026-07-01', '12:00' ), 'ende' => $t( '2026-07-01', '14:30' ) ), array( 'start' => $t( '2026-06-30', '18:00' ), 'ende' => $t( '2026-07-01', '11:00' ) ), array( 'start' => $t( '2026-07-02', '10:00' ), 'ende' => $t( '2026-07-02', '12:00' ) ) ) );
gleich( array_map( static fn( $x ) => array( $x['links'], $x['breite'], $x['schnitt_links'] ), $balken ), array( array( 20.0, 25.0, false ), array( 0.0, 10.0, true ) ), 'Zeitleiste: Lage in Prozent, angeschnitten, außerhalb weg' );
$sp = hypetech_buchung_zeitleiste_spanne( $standort, '2026-07-01' );
gleich( array( $utc( $sp[0] ), $utc( $sp[1] ) ), array( '2026-07-01 07:00', '2026-07-01 17:00' ), 'Zeitleiste: Spanne = Öffnungszeit' );
$sp = hypetech_buchung_zeitleiste_spanne( $standort, '2026-03-31' );
gleich( array( $utc( $sp[0] ), $utc( $sp[1] ) ), array( '2026-03-31 06:00', '2026-03-31 18:00' ), 'Zeitleiste: geschlossen 08–20 Uhr' );

echo $fehler ? "{$fehler} von {$anzahl} PHP-Prüfungen fehlgeschlagen.\n" : "{$anzahl} PHP-Prüfungen bestanden.\n";
exit( $fehler ? 1 : 0 );
