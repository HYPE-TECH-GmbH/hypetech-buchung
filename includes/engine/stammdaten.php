<?php
/**
 * Engine: Stammdaten normalisieren (Standort, Bootstyp, Tarif).
 *
 * Eingabe ist die Kurzform aus site.json → buchung (oder das, was das Backend speichert),
 * Ausgabe die einheitliche Form, mit der Verfügbarkeit und Preis rechnen. Dauern und Uhrzeiten
 * in Minuten, Geld in Cent. Ungültiges wird verworfen und in $hinweise gemeldet, nie geraten.
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

const HYPETECH_BUCHUNG_ARTEN = array( 'slot', 'halbtag', 'tag', 'mehrtag' );

/**
 * Schlüssel säubern (a–z, 0–9, -).
 */
function hypetech_buchung_schluessel( $wert ): string {
	$s = strtolower( trim( (string) $wert ) );
	$s = strtr( $s, array( 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss' ) );
	return trim( preg_replace( '/[^a-z0-9]+/', '-', $s ), '-' );
}

/**
 * Euro-Betrag (Zahl oder „12,50“) in Cent. Ungültig: null.
 */
function hypetech_buchung_cent( $euro ): ?int {
	if ( is_string( $euro ) ) {
		$euro = str_replace( array( '€', ' ' ), '', str_replace( ',', '.', $euro ) );
	}
	if ( ! is_numeric( $euro ) || $euro < 0 ) {
		return null;
	}
	return (int) round( (float) $euro * 100 );
}

/**
 * Stunden (auch 1.5) in Minuten. Ungültig: null.
 */
function hypetech_buchung_stunden_minuten( $stunden ): ?int {
	if ( ! is_numeric( $stunden ) || $stunden <= 0 ) {
		return null;
	}
	return (int) round( (float) $stunden * 60 );
}

/**
 * Standort normalisieren.
 */
function hypetech_buchung_standort_normalisieren( array $e, array &$hinweise = array() ): ?array {
	$schluessel = hypetech_buchung_schluessel( $e['schluessel'] ?? ( $e['name'] ?? '' ) );
	if ( '' === $schluessel ) {
		$hinweise[] = 'Standort ohne Schlüssel/Namen verworfen.';
		return null;
	}
	$zeitzone = (string) ( $e['zeitzone'] ?? 'Europe/Berlin' );
	if ( ! in_array( $zeitzone, timezone_identifiers_list(), true ) ) {
		$hinweise[] = "Standort {$schluessel}: Zeitzone „{$zeitzone}“ unbekannt, Europe/Berlin verwendet.";
		$zeitzone   = 'Europe/Berlin';
	}
	$saison = array();
	if ( isset( $e['saison'] ) && is_array( $e['saison'] ) && 2 === count( $e['saison'] ) ) {
		$saison = array_map( 'strval', array_values( $e['saison'] ) );
		if ( ! preg_match( '/^\d{2}-\d{2}$/', $saison[0] ) || ! preg_match( '/^\d{2}-\d{2}$/', $saison[1] ) ) {
			$hinweise[] = "Standort {$schluessel}: Saison muss [\"MM-TT\",\"MM-TT\"] sein, ignoriert.";
			$saison     = array();
		}
	}
	$sonder = array();
	foreach ( (array) ( $e['sonderzeiten'] ?? array() ) as $datum => $zeiten ) {
		if ( hypetech_buchung_datum_gueltig( (string) $datum ) ) {
			$sonder[ (string) $datum ] = hypetech_buchung_fenster_liste( $zeiten );
		}
	}
	$oeffnung = hypetech_buchung_oeffnung_normalisieren( $e['oeffnungszeiten'] ?? ( $e['oeffnung'] ?? array() ) );
	if ( ! array_filter( $oeffnung ) && ! $sonder ) {
		$hinweise[] = "Standort {$schluessel}: keine Öffnungszeiten – nichts buchbar.";
	}
	return array(
		'schluessel'   => $schluessel,
		'name'         => trim( (string) ( $e['name'] ?? $schluessel ) ),
		'adresse'      => trim( (string) ( $e['adresse'] ?? '' ) ),
		'zeitzone'     => $zeitzone,
		'bundesland'   => strtoupper( (string) ( $e['bundesland'] ?? '' ) ),
		'oeffnung'     => $oeffnung,
		'saison'       => $saison,
		'geschlossen'  => array_values( array_map( 'strval', (array) ( $e['geschlossen'] ?? array() ) ) ),
		'sonderzeiten' => $sonder,
		'vorlauf_min'  => max( 0, (int) ( $e['vorlauf_min'] ?? 120 ) ),
		'vorlauf_max'  => max( 1, (int) ( $e['vorlauf_max'] ?? 180 ) ),
		'mail'         => trim( (string) ( $e['mail'] ?? '' ) ),
	);
}

/**
 * Bootstyp normalisieren. Puffer in Minuten; puffer_nach = fix + faktor × Fahrdauer, höchstens max.
 */
function hypetech_buchung_typ_normalisieren( array $e, array &$hinweise = array() ): ?array {
	$schluessel = hypetech_buchung_schluessel( $e['schluessel'] ?? ( $e['name'] ?? '' ) );
	if ( '' === $schluessel ) {
		$hinweise[] = 'Bootstyp ohne Schlüssel/Namen verworfen.';
		return null;
	}
	$nach = $e['puffer_nach'] ?? 0;
	if ( ! is_array( $nach ) ) {
		$nach = array( 'fix' => $nach );
	}
	$boote = array();
	foreach ( (array) ( $e['boote'] ?? array() ) as $boot ) {
		$name = trim( (string) ( is_array( $boot ) ? ( $boot['name'] ?? '' ) : $boot ) );
		if ( '' !== $name ) {
			$boote[] = $name;
		}
	}
	if ( ! $boote ) {
		$hinweise[] = "Bootstyp {$schluessel}: keine Boote angegeben.";
	}
	return array(
		'schluessel'   => $schluessel,
		'name'         => trim( (string) ( $e['name'] ?? $schluessel ) ),
		'beschreibung' => trim( (string) ( $e['beschreibung'] ?? '' ) ),
		'personen_max' => max( 1, (int) ( $e['personen_max'] ?? 1 ) ),
		'fuehrerschein' => in_array( $e['fuehrerschein'] ?? 'nein', array( 'nein', 'ja', 'hinweis' ), true ) ? $e['fuehrerschein'] ?? 'nein' : 'nein',
		'puffer_vor'   => max( 0, (int) ( $e['puffer_vor'] ?? 0 ) ),
		'puffer_nach'  => array(
			'fix'    => max( 0, (int) ( $nach['fix'] ?? 0 ) ),
			'faktor' => max( 0.0, (float) ( $nach['faktor'] ?? 0 ) ),
			'max'    => max( 0, (int) ( $nach['max'] ?? 1440 ) ),
		),
		'standort'     => hypetech_buchung_schluessel( $e['standort'] ?? '' ),
		'boote'        => $boote,
	);
}

/**
 * Preise eines Tarifs normalisieren (Cent).
 *
 * slot:    staffel {Stunden: Euro} + weitere_stunde, oder stunde (linear)
 * halbtag/tag: preis
 * mehrtag: je_tag, optional staffel {Tage: Euro}
 * alle:    aufschlaege [{wenn:{tage:[sa,so,feiertag], zeitraum:[MM-TT,MM-TT]}, prozent, text}]
 */
function hypetech_buchung_preise_normalisieren( array $p, string $art, string $wo, array &$hinweise ): array {
	$aus = array( 'staffel' => array(), 'weitere_stunde' => null, 'stunde' => null, 'preis' => null, 'je_tag' => null, 'aufschlaege' => array() );
	foreach ( (array) ( $p['staffel'] ?? array() ) as $menge => $euro ) {
		$cent  = hypetech_buchung_cent( $euro );
		$menge = 'mehrtag' === $art ? ( is_numeric( $menge ) && $menge >= 1 ? (int) $menge : null ) : hypetech_buchung_stunden_minuten( $menge );
		if ( null === $cent || null === $menge ) {
			$hinweise[] = "{$wo}: Staffelpreis ungültig, ignoriert.";
			continue;
		}
		$aus['staffel'][ $menge ] = $cent;
	}
	ksort( $aus['staffel'] );
	foreach ( array( 'weitere_stunde', 'stunde', 'preis', 'je_tag' ) as $feld ) {
		if ( isset( $p[ $feld ] ) ) {
			$aus[ $feld ] = hypetech_buchung_cent( $p[ $feld ] );
		}
	}
	foreach ( (array) ( $p['aufschlaege'] ?? array() ) as $a ) {
		if ( ! is_array( $a ) || ! is_numeric( $a['prozent'] ?? null ) ) {
			continue;
		}
		$wenn = (array) ( $a['wenn'] ?? array() );
		$aus['aufschlaege'][] = array(
			'tage'     => array_values( array_intersect( array_map( 'strtolower', (array) ( $wenn['tage'] ?? array() ) ), array_merge( HYPETECH_BUCHUNG_TAGE, array( 'feiertag' ) ) ) ),
			'zeitraum' => isset( $wenn['zeitraum'] ) && 2 === count( (array) $wenn['zeitraum'] ) ? array_values( array_map( 'strval', $wenn['zeitraum'] ) ) : array(),
			'prozent'  => (float) $a['prozent'],
			'text'     => trim( (string) ( $a['text'] ?? 'Aufschlag' ) ),
		);
	}
	$ok = match ( $art ) {
		'slot'    => $aus['staffel'] || null !== $aus['stunde'],
		'mehrtag' => null !== $aus['je_tag'] || $aus['staffel'],
		default   => null !== $aus['preis'],
	};
	if ( ! $ok ) {
		$hinweise[] = "{$wo}: kein Preis angegeben – Preis wird als „auf Anfrage“ angezeigt.";
	}
	return $aus;
}

/**
 * Tarif normalisieren.
 *
 * slot:    dauern [Stunden] oder dauer {min,max,schritt} (Standard: kleinste Staffel bis 8 h), raster (Minuten, Standard 60),
 *          beliebt (Stunden, optional: Dauer mit Schild „Beliebt“ im Block)
 * halbtag: bloecke ["09:00-13:30","14:00-18:30"]
 * tag:     zeit "09:00-18:30" (leer = ganze Öffnungszeit)
 * mehrtag: abholung "09:00", rueckgabe "18:00", tage_min, tage_max
 */
function hypetech_buchung_tarif_normalisieren( array $e, array &$hinweise = array() ): ?array {
	$art = (string) ( $e['art'] ?? '' );
	if ( ! in_array( $art, HYPETECH_BUCHUNG_ARTEN, true ) ) {
		$hinweise[] = "Tarif mit unbekannter Art „{$art}“ verworfen.";
		return null;
	}
	$schluessel = hypetech_buchung_schluessel( $e['schluessel'] ?? ( $e['name'] ?? $art ) );
	$wo         = "Tarif {$schluessel}";
	$tarif      = array(
		'schluessel' => $schluessel,
		'name'       => trim( (string) ( $e['name'] ?? '' ) ),
		'art'        => $art,
		'bootstyp'   => '*' === ( $e['bootstyp'] ?? '*' ) ? '*' : hypetech_buchung_schluessel( $e['bootstyp'] ),
		'preise'     => hypetech_buchung_preise_normalisieren( (array) ( $e['preise'] ?? array() ), $art, $wo, $hinweise ),
	);
	switch ( $art ) {
		case 'slot':
			$dauern = array();
			if ( isset( $e['dauern'] ) ) {
				foreach ( (array) $e['dauern'] as $h ) {
					$dauern[] = hypetech_buchung_stunden_minuten( $h );
				}
			} else {
				$d      = (array) ( $e['dauer'] ?? array() );
				$staffel = array_keys( $tarif['preise']['staffel'] );
				$min    = hypetech_buchung_stunden_minuten( $d['min'] ?? 0 ) ?? ( $staffel ? $staffel[0] : 60 );
				$max    = hypetech_buchung_stunden_minuten( $d['max'] ?? 8 ) ?? 480;
				$schritt = hypetech_buchung_stunden_minuten( $d['schritt'] ?? 1 ) ?? 60;
				for ( $m = $min; $m <= $max; $m += $schritt ) {
					$dauern[] = $m;
				}
			}
			$dauern = array_values( array_unique( array_filter( $dauern ) ) );
			sort( $dauern );
			if ( ! $dauern ) {
				$hinweise[] = "{$wo}: keine Dauern – verworfen.";
				return null;
			}
			$tarif['dauern'] = $dauern;
			$tarif['raster'] = max( 5, (int) ( $e['raster'] ?? 60 ) );
			// „Beliebt“-Schild im Block: eine der angebotenen Dauern, sonst keins.
			$beliebt          = hypetech_buchung_stunden_minuten( $e['beliebt'] ?? 0 );
			$tarif['beliebt'] = $beliebt && in_array( $beliebt, $dauern, true ) ? $beliebt : 0;
			if ( ! empty( $e['beliebt'] ) && ! $tarif['beliebt'] ) {
				$hinweise[] = "{$wo}: „beliebt“ ist keine der Dauern – ignoriert.";
			}
			break;
		case 'halbtag':
			$tarif['bloecke'] = hypetech_buchung_fenster_liste( $e['bloecke'] ?? array() );
			if ( ! $tarif['bloecke'] ) {
				$hinweise[] = "{$wo}: keine Blöcke – verworfen.";
				return null;
			}
			break;
		case 'tag':
			$zeit          = hypetech_buchung_fenster_liste( $e['zeit'] ?? array() );
			$tarif['zeit'] = $zeit ? array( $zeit[0][0], $zeit[ count( $zeit ) - 1 ][1] ) : array();
			break;
		case 'mehrtag':
			$tarif['abholung']  = hypetech_buchung_minuten( $e['abholung'] ?? '' );
			$tarif['rueckgabe'] = hypetech_buchung_minuten( $e['rueckgabe'] ?? '' );
			$tarif['tage_min']  = max( 2, (int) ( $e['tage_min'] ?? 2 ) );
			$tarif['tage_max']  = max( $tarif['tage_min'], (int) ( $e['tage_max'] ?? 14 ) );
			if ( null === $tarif['abholung'] || null === $tarif['rueckgabe'] ) {
				$hinweise[] = "{$wo}: Abholung/Rückgabe fehlen – verworfen.";
				return null;
			}
			break;
	}
	return $tarif;
}
