<?php
/**
 * Engine: Stammdaten ↔ Formular (Backend, Teil 8) und Geometrie der Zeitleiste.
 *
 * Das Backend zeigt und speichert die Kurzform aus site.json (Uhrzeiten als „HH:MM“, Geld in Euro,
 * Dauern in Stunden) und schickt sie durch dieselben Normalisierer wie der Import. So gibt es nur
 * eine Stelle, die Regeln prüft. Für jede Normalform gilt: normalisieren( kurzform( x ) ) === x.
 *
 * Reines PHP ohne WordPress-Aufrufe (testbar mit tests/engine.php).
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Minuten seit Mitternacht als „HH:MM“.
 */
function hypetech_buchung_uhrzeit( int $minuten ): string {
	return sprintf( '%02d:%02d', intdiv( $minuten, 60 ), $minuten % 60 );
}

/**
 * Zeitfenster [[600,1080],…] als „10:00-18:00, …“ (leer = geschlossen).
 */
function hypetech_buchung_fenster_text( array $fenster ): string {
	return implode( ', ', array_map( static fn( $f ) => hypetech_buchung_uhrzeit( $f[0] ) . '-' . hypetech_buchung_uhrzeit( $f[1] ), $fenster ) );
}

/**
 * Cent als Euro-Zahl für Formulare (18000 → 180, 1250 → 12.5). null bleibt null.
 */
function hypetech_buchung_euro_zahl( ?int $cent ) {
	if ( null === $cent ) {
		return null;
	}
	return 0 === $cent % 100 ? intdiv( $cent, 100 ) : $cent / 100;
}

/**
 * Minuten als Stunden-Zahl (120 → 2, 90 → 1.5).
 */
function hypetech_buchung_minuten_stunden( int $minuten ) {
	return 0 === $minuten % 60 ? intdiv( $minuten, 60 ) : $minuten / 60;
}

/**
 * Textfeld mit Zeilen „Schlüssel = Wert“ in ein Array (leere und kaputte Zeilen fallen weg).
 */
function hypetech_buchung_zeilen_lesen( string $text ): array {
	$aus = array();
	foreach ( preg_split( '/\R/', $text ) as $zeile ) {
		if ( ! str_contains( $zeile, '=' ) ) {
			continue;
		}
		list( $k, $v ) = array_map( 'trim', explode( '=', $zeile, 2 ) );
		if ( '' !== $k && '' !== $v ) {
			$aus[ $k ] = $v;
		}
	}
	return $aus;
}

/**
 * Array als Zeilen „Schlüssel = Wert“.
 */
function hypetech_buchung_zeilen_text( array $werte ): string {
	$zeilen = array();
	foreach ( $werte as $k => $v ) {
		$zeilen[] = $k . ' = ' . ( is_float( $v ) ? str_replace( '.', ',', (string) $v ) : $v );
	}
	return implode( "\n", $zeilen );
}

/**
 * Liste (eine Angabe je Zeile oder durch Komma getrennt) lesen.
 */
function hypetech_buchung_liste_lesen( string $text ): array {
	return array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', $text ) ), 'strlen' ) );
}

/**
 * Aufschläge als Zeilen: „Prozent | Tage | Zeitraum | Text“, z. B. „10 | sa, so, feiertag | 07-01..08-31 | Ferien“.
 * Tage und Zeitraum dürfen leer sein (gilt dann immer).
 */
function hypetech_buchung_aufschlaege_lesen( string $text ): array {
	$aus = array();
	foreach ( preg_split( '/\R/', $text ) as $zeile ) {
		$teile = array_map( 'trim', explode( '|', $zeile ) );
		$proz  = str_replace( array( '%', ',' ), array( '', '.' ), $teile[0] );
		if ( '' === $proz || ! is_numeric( $proz ) ) {
			continue;
		}
		$wenn = array();
		if ( '' !== ( $teile[1] ?? '' ) ) {
			$wenn['tage'] = hypetech_buchung_liste_lesen( strtolower( $teile[1] ) );
		}
		if ( preg_match( '/^(\d{2}-\d{2})\s*\.\.\s*(\d{2}-\d{2})$/', $teile[2] ?? '', $m ) ) {
			$wenn['zeitraum'] = array( $m[1], $m[2] );
		}
		$aus[] = array( 'wenn' => $wenn, 'prozent' => (float) $proz, 'text' => '' !== ( $teile[3] ?? '' ) ? $teile[3] : 'Aufschlag' );
	}
	return $aus;
}

/**
 * Aufschläge (normalisiert) als Zeilen.
 */
function hypetech_buchung_aufschlaege_text( array $aufschlaege ): string {
	$zeilen = array();
	foreach ( $aufschlaege as $a ) {
		$p        = (float) $a['prozent'];
		$zeilen[] = implode(
			' | ',
			array(
				str_replace( '.', ',', (string) ( floor( $p ) === $p ? (int) $p : $p ) ),
				implode( ', ', $a['tage'] ),
				$a['zeitraum'] ? $a['zeitraum'][0] . '..' . $a['zeitraum'][1] : '',
				$a['text'],
			)
		);
	}
	return implode( "\n", $zeilen );
}

/**
 * Standort (normalisiert) zurück in die Kurzform.
 */
function hypetech_buchung_standort_kurzform( array $s ): array {
	$oeffnung = array();
	foreach ( $s['oeffnung'] as $tag => $fenster ) {
		$oeffnung[ $tag ] = $fenster ? hypetech_buchung_fenster_text( $fenster ) : 'zu';
	}
	$sonder = array();
	foreach ( $s['sonderzeiten'] as $datum => $fenster ) {
		$sonder[ $datum ] = $fenster ? hypetech_buchung_fenster_text( $fenster ) : 'zu';
	}
	return array(
		'schluessel'      => $s['schluessel'],
		'name'            => $s['name'],
		'adresse'         => $s['adresse'],
		'zeitzone'        => $s['zeitzone'],
		'bundesland'      => $s['bundesland'],
		'oeffnungszeiten' => $oeffnung,
		'saison'          => $s['saison'],
		'geschlossen'     => $s['geschlossen'],
		'sonderzeiten'    => $sonder,
		'vorlauf_min'     => $s['vorlauf_min'],
		'vorlauf_max'     => $s['vorlauf_max'],
		'mail'            => $s['mail'],
	);
}

/**
 * Bootstyp (normalisiert) zurück in die Kurzform.
 */
function hypetech_buchung_typ_kurzform( array $t ): array {
	return array(
		'schluessel'    => $t['schluessel'],
		'name'          => $t['name'],
		'beschreibung'  => $t['beschreibung'],
		'personen_max'  => $t['personen_max'],
		'fuehrerschein' => $t['fuehrerschein'],
		'puffer_vor'    => $t['puffer_vor'],
		'puffer_nach'   => $t['puffer_nach'],
		'standort'      => $t['standort'],
		'boote'         => $t['boote'],
	);
}

/**
 * Tarif (normalisiert) zurück in die Kurzform.
 */
function hypetech_buchung_tarif_kurzform( array $t ): array {
	$p       = $t['preise'];
	$staffel = array();
	foreach ( $p['staffel'] as $menge => $cent ) {
		$staffel[ (string) ( 'mehrtag' === $t['art'] ? $menge : hypetech_buchung_minuten_stunden( (int) $menge ) ) ] = hypetech_buchung_euro_zahl( $cent );
	}
	$preise = array( 'staffel' => $staffel );
	foreach ( array( 'weitere_stunde', 'stunde', 'preis', 'je_tag' ) as $feld ) {
		if ( null !== $p[ $feld ] ) {
			$preise[ $feld ] = hypetech_buchung_euro_zahl( $p[ $feld ] );
		}
	}
	$preise['aufschlaege'] = array_map(
		static fn( $a ) => array( 'wenn' => array_filter( array( 'tage' => $a['tage'], 'zeitraum' => $a['zeitraum'] ) ), 'prozent' => $a['prozent'], 'text' => $a['text'] ),
		$p['aufschlaege']
	);
	$aus = array(
		'schluessel' => $t['schluessel'],
		'name'       => $t['name'],
		'art'        => $t['art'],
		'bootstyp'   => $t['bootstyp'],
		'preise'     => $preise,
	);
	switch ( $t['art'] ) {
		case 'slot':
			$aus['dauern'] = array_map( 'hypetech_buchung_minuten_stunden', $t['dauern'] );
			$aus['raster'] = $t['raster'];
			if ( ! empty( $t['beliebt'] ) ) {
				$aus['beliebt'] = hypetech_buchung_minuten_stunden( (int) $t['beliebt'] );
			}
			break;
		case 'halbtag':
			$aus['bloecke'] = hypetech_buchung_fenster_text( $t['bloecke'] );
			break;
		case 'tag':
			$aus['zeit'] = $t['zeit'] ? hypetech_buchung_fenster_text( array( $t['zeit'] ) ) : '';
			break;
		case 'mehrtag':
			$aus['abholung']  = hypetech_buchung_uhrzeit( $t['abholung'] );
			$aus['rueckgabe'] = hypetech_buchung_uhrzeit( $t['rueckgabe'] );
			$aus['tage_min']  = $t['tage_min'];
			$aus['tage_max']  = $t['tage_max'];
			break;
	}
	return $aus;
}

/**
 * Balken der Zeitleiste: Lage in Prozent der Spanne [von, bis). Was ganz außerhalb liegt, fällt weg;
 * angeschnittene Balken werden abgeschnitten und markiert.
 *
 * @param array $eintraege [['start'=>ts,'ende'=>ts, …beliebige weitere Felder], …]
 * @return array Einträge plus links, breite (Prozent, 3 Nachkommastellen), schnitt_links, schnitt_rechts.
 */
function hypetech_buchung_zeitleiste( int $von, int $bis, array $eintraege ): array {
	$spanne = max( 1, $bis - $von );
	$aus    = array();
	foreach ( $eintraege as $e ) {
		$a = max( $von, (int) $e['start'] );
		$b = min( $bis, (int) $e['ende'] );
		if ( $b <= $a ) {
			continue;
		}
		$aus[] = $e + array(
			'links'          => round( ( $a - $von ) * 100 / $spanne, 3 ),
			'breite'         => round( ( $b - $a ) * 100 / $spanne, 3 ),
			'schnitt_links'  => (int) $e['start'] < $von,
			'schnitt_rechts' => (int) $e['ende'] > $bis,
		);
	}
	return $aus;
}

/**
 * Sichtbare Spanne eines Tages für die Zeitleiste: frühestes Öffnen bis spätestes Schließen, auf volle
 * Stunden gerundet; geschlossen: 08:00–20:00. Ergebnis [von_ts, bis_ts].
 */
function hypetech_buchung_zeitleiste_spanne( array $standort, string $datum ): array {
	$fenster = hypetech_buchung_tag_fenster( $standort, $datum );
	$tz      = $standort['zeitzone'];
	if ( ! $fenster ) {
		return array( hypetech_buchung_ts( $datum, 480, $tz ), hypetech_buchung_ts( $datum, 1200, $tz ) );
	}
	$a = hypetech_buchung_lokale_minute( $fenster[0][0], $datum, $tz );
	$b = hypetech_buchung_lokale_minute( $fenster[ count( $fenster ) - 1 ][1], $datum, $tz );
	return array( hypetech_buchung_ts( $datum, intdiv( $a, 60 ) * 60, $tz ), hypetech_buchung_ts( $datum, min( 1440, (int) ceil( $b / 60 ) * 60 ), $tz ) );
}
