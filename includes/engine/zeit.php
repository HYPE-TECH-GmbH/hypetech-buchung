<?php
/**
 * Engine: Öffnungszeiten, Tagesfenster, Feiertage.
 *
 * Reines PHP ohne WordPress-Aufrufe (testbar mit tests/engine.php). Alle Zeitpunkte sind
 * Unix-Zeitstempel (UTC), Regeln gelten in der Zeitzone des Standorts. Uhrzeiten in Regeln
 * sind Minuten seit Mitternacht (600 = 10:00).
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

const HYPETECH_BUCHUNG_TAGE = array( 'mo', 'di', 'mi', 'do', 'fr', 'sa', 'so' );

/** Bundesländer mit ihren landesweiten Feiertagen (zusätzlich zu den bundesweiten). */
const HYPETECH_BUCHUNG_LAENDER_FEIERTAGE = array(
	'heilige_drei_koenige' => array( 'BW', 'BY', 'ST' ),
	'frauentag'            => array( 'BE', 'MV' ),
	'fronleichnam'         => array( 'BW', 'BY', 'HE', 'NW', 'RP', 'SL' ),
	'mariae_himmelfahrt'   => array( 'SL' ),
	'weltkindertag'        => array( 'TH' ),
	'reformationstag'      => array( 'BB', 'HB', 'HH', 'MV', 'NI', 'SH', 'SN', 'ST', 'TH' ),
	'allerheiligen'        => array( 'BW', 'BY', 'NW', 'RP', 'SL' ),
	'buss_und_bettag'      => array( 'SN' ),
);

/**
 * „HH:MM“ in Minuten seit Mitternacht. „24:00“ ist erlaubt. Ungültig: null.
 */
function hypetech_buchung_minuten( $uhrzeit ): ?int {
	if ( is_int( $uhrzeit ) ) {
		return ( $uhrzeit >= 0 && $uhrzeit <= 1440 ) ? $uhrzeit : null;
	}
	if ( ! preg_match( '/^\s*(\d{1,2})[:.](\d{2})\s*$/', (string) $uhrzeit, $m ) ) {
		return null;
	}
	$min = (int) $m[1] * 60 + (int) $m[2];
	return ( (int) $m[2] < 60 && $min <= 1440 ) ? $min : null;
}

/**
 * Wochentags-Schlüssel wie „mo-fr“, „sa,so“, „fr-mo“ in eine Liste. Sonderschlüssel „feiertag“ bleibt erhalten.
 */
function hypetech_buchung_tage_liste( string $schluessel ): array {
	$liste = array();
	foreach ( explode( ',', strtolower( str_replace( ' ', '', $schluessel ) ) ) as $teil ) {
		if ( 'feiertag' === $teil || in_array( $teil, HYPETECH_BUCHUNG_TAGE, true ) ) {
			$liste[] = $teil;
			continue;
		}
		if ( preg_match( '/^([a-z]{2})-([a-z]{2})$/', $teil, $m ) ) {
			$a = array_search( $m[1], HYPETECH_BUCHUNG_TAGE, true );
			$b = array_search( $m[2], HYPETECH_BUCHUNG_TAGE, true );
			if ( false === $a || false === $b ) {
				continue;
			}
			for ( $i = $a; ; $i = ( $i + 1 ) % 7 ) {
				$liste[] = HYPETECH_BUCHUNG_TAGE[ $i ];
				if ( $i === $b ) {
					break;
				}
			}
		}
	}
	return array_values( array_unique( $liste ) );
}

/**
 * Zeitfenster eines Tages normalisieren: „10:00-18:00, 19:00-21:00“, „zu“, Liste von Strings
 * oder schon normalisiert [[600,1080]]. Ergebnis sortiert und ohne Überlappungen.
 */
function hypetech_buchung_fenster_liste( $wert ): array {
	if ( is_string( $wert ) ) {
		$wert = preg_split( '/[,;]/', $wert );
	}
	if ( ! is_array( $wert ) ) {
		return array();
	}
	$fenster = array();
	foreach ( $wert as $f ) {
		if ( is_array( $f ) && 2 === count( $f ) ) {
			list( $a, $b ) = array_values( $f );
		} elseif ( is_string( $f ) && str_contains( $f, '-' ) ) {
			list( $a, $b ) = array_map( 'trim', explode( '-', $f, 2 ) );
		} else {
			continue;
		}
		$a = hypetech_buchung_minuten( $a );
		$b = hypetech_buchung_minuten( $b );
		if ( null !== $a && null !== $b && $b > $a ) {
			$fenster[] = array( $a, $b );
		}
	}
	usort( $fenster, static fn( $x, $y ) => $x[0] <=> $y[0] );
	$ergebnis = array();
	foreach ( $fenster as $f ) {
		$letztes = count( $ergebnis ) - 1;
		if ( $letztes >= 0 && $f[0] <= $ergebnis[ $letztes ][1] ) {
			$ergebnis[ $letztes ][1] = max( $ergebnis[ $letztes ][1], $f[1] );
		} else {
			$ergebnis[] = $f;
		}
	}
	return $ergebnis;
}

/**
 * Öffnungszeiten aus der Kurzform in eine Liste je Wochentag (+ optional „feiertag“).
 * Eingabe: {"mo-fr":"10:00-18:00","sa-so":"09:00-19:00","di":"zu","feiertag":"10:00-17:00"}.
 * Spätere Schlüssel überschreiben frühere.
 */
function hypetech_buchung_oeffnung_normalisieren( $eingabe ): array {
	$tage = array_fill_keys( HYPETECH_BUCHUNG_TAGE, array() );
	if ( ! is_array( $eingabe ) ) {
		return $tage;
	}
	foreach ( $eingabe as $schluessel => $wert ) {
		$fenster = hypetech_buchung_fenster_liste( $wert );
		foreach ( hypetech_buchung_tage_liste( (string) $schluessel ) as $tag ) {
			$tage[ $tag ] = $fenster;
		}
	}
	return $tage;
}

/**
 * Gültiges Datum „Y-m-d“? (Kalenderprüfung, keine Zeitzone.)
 */
function hypetech_buchung_datum_gueltig( $datum ): bool {
	if ( ! is_string( $datum ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $datum, $m ) ) {
		return false;
	}
	return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
}

/**
 * Datum um n Tage verschieben.
 */
function hypetech_buchung_datum_plus( string $datum, int $tage ): string {
	return ( new DateTimeImmutable( $datum . ' 12:00', new DateTimeZone( 'UTC' ) ) )->modify( ( $tage >= 0 ? '+' : '' ) . $tage . ' days' )->format( 'Y-m-d' );
}

/**
 * Wochentags-Schlüssel (mo…so) eines Datums.
 */
function hypetech_buchung_wochentag( string $datum ): string {
	$n = (int) ( new DateTimeImmutable( $datum . ' 12:00', new DateTimeZone( 'UTC' ) ) )->format( 'N' );
	return HYPETECH_BUCHUNG_TAGE[ $n - 1 ];
}

/**
 * Zeitstempel für Datum + Minuten in einer Zeitzone (Sommer-/Winterzeit korrekt). 1440 = Mitternacht danach.
 */
function hypetech_buchung_ts( string $datum, int $minuten, string $zeitzone ): int {
	$tz = new DateTimeZone( $zeitzone );
	$d  = new DateTimeImmutable( $datum . ' 00:00', $tz );
	if ( $minuten >= 1440 ) {
		return $d->modify( '+1 day' )->getTimestamp() + ( $minuten - 1440 ) * 60;
	}
	return $d->setTime( intdiv( $minuten, 60 ), $minuten % 60 )->getTimestamp();
}

/**
 * Datum „Y-m-d“ eines Zeitstempels in einer Zeitzone.
 */
function hypetech_buchung_datum_von( int $ts, string $zeitzone ): string {
	return ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( new DateTimeZone( $zeitzone ) )->format( 'Y-m-d' );
}

/**
 * Ostersonntag (gregorianisch, anonymer Algorithmus) – ohne die PHP-Erweiterung calendar.
 */
function hypetech_buchung_ostern( int $jahr ): string {
	$a = $jahr % 19;
	$b = intdiv( $jahr, 100 );
	$c = $jahr % 100;
	$d = intdiv( $b, 4 );
	$e = $b % 4;
	$f = intdiv( $b + 8, 25 );
	$g = intdiv( $b - $f + 1, 3 );
	$h = ( 19 * $a + $b - $d - $g + 15 ) % 30;
	$i = intdiv( $c, 4 );
	$k = $c % 4;
	$l = ( 32 + 2 * $e + 2 * $i - $h - $k ) % 7;
	$m = intdiv( $a + 11 * $h + 22 * $l, 451 );
	$monat = intdiv( $h + $l - 7 * $m + 114, 31 );
	$tag   = ( ( $h + $l - 7 * $m + 114 ) % 31 ) + 1;
	return sprintf( '%04d-%02d-%02d', $jahr, $monat, $tag );
}

/**
 * Gesetzliche Feiertage eines Jahres für ein Bundesland (Kürzel wie „BW“). Ergebnis: Datum => Name.
 * Nur landesweite Feiertage; örtliche (z. B. Augsburger Friedensfest) über „sonderzeiten“ pflegen.
 */
function hypetech_buchung_feiertage( int $jahr, string $land = '' ): array {
	static $cache = array();
	$land = strtoupper( $land );
	if ( isset( $cache[ $jahr . $land ] ) ) {
		return $cache[ $jahr . $land ];
	}
	$ostern = hypetech_buchung_ostern( $jahr );
	$o      = static fn( int $n ) => hypetech_buchung_datum_plus( $ostern, $n );
	$liste  = array(
		"$jahr-01-01" => 'Neujahr',
		$o( -2 )      => 'Karfreitag',
		$ostern       => 'Ostersonntag',
		$o( 1 )       => 'Ostermontag',
		"$jahr-05-01" => 'Tag der Arbeit',
		$o( 39 )      => 'Christi Himmelfahrt',
		$o( 49 )      => 'Pfingstsonntag',
		$o( 50 )      => 'Pfingstmontag',
		"$jahr-10-03" => 'Tag der Deutschen Einheit',
		"$jahr-12-25" => '1. Weihnachtstag',
		"$jahr-12-26" => '2. Weihnachtstag',
	);
	// Buß- und Bettag: Mittwoch vor dem 23. November.
	$bb       = new DateTimeImmutable( "$jahr-11-22 12:00", new DateTimeZone( 'UTC' ) );
	$bb       = $bb->modify( '-' . ( ( (int) $bb->format( 'N' ) - 3 + 7 ) % 7 ) . ' days' )->format( 'Y-m-d' );
	$laender  = array(
		'heilige_drei_koenige' => array( "$jahr-01-06", 'Heilige Drei Könige' ),
		'frauentag'            => array( "$jahr-03-08", 'Internationaler Frauentag' ),
		'fronleichnam'         => array( $o( 60 ), 'Fronleichnam' ),
		'mariae_himmelfahrt'   => array( "$jahr-08-15", 'Mariä Himmelfahrt' ),
		'weltkindertag'        => array( "$jahr-09-20", 'Weltkindertag' ),
		'reformationstag'      => array( "$jahr-10-31", 'Reformationstag' ),
		'allerheiligen'        => array( "$jahr-11-01", 'Allerheiligen' ),
		'buss_und_bettag'      => array( $bb, 'Buß- und Bettag' ),
	);
	foreach ( $laender as $schluessel => list( $datum, $name ) ) {
		if ( in_array( $land, HYPETECH_BUCHUNG_LAENDER_FEIERTAGE[ $schluessel ], true ) ) {
			$liste[ $datum ] = $name;
		}
	}
	ksort( $liste );
	return $cache[ $jahr . $land ] = $liste;
}

/**
 * Ist das Datum ein Feiertag im Bundesland des Standorts?
 */
function hypetech_buchung_ist_feiertag( string $datum, string $land ): bool {
	return isset( hypetech_buchung_feiertage( (int) substr( $datum, 0, 4 ), $land )[ $datum ] );
}

/**
 * Liegt „MM-TT“ des Datums im Zeitraum [von, bis] (beide „MM-TT“, auch über den Jahreswechsel)?
 */
function hypetech_buchung_im_zeitraum( string $datum, array $zeitraum ): bool {
	if ( 2 !== count( $zeitraum ) ) {
		return true;
	}
	list( $von, $bis ) = array_values( $zeitraum );
	$md                = substr( $datum, 5 );
	return $von <= $bis ? ( $md >= $von && $md <= $bis ) : ( $md >= $von || $md <= $bis );
}

/**
 * Liegt das Datum in einer der Angaben „Y-m-d“ oder „Y-m-d..Y-m-d“?
 */
function hypetech_buchung_datum_in_liste( string $datum, array $liste ): bool {
	foreach ( $liste as $eintrag ) {
		$teile = explode( '..', (string) $eintrag, 2 );
		$von   = trim( $teile[0] );
		$bis   = trim( $teile[1] ?? $von );
		if ( $datum >= $von && $datum <= $bis ) {
			return true;
		}
	}
	return false;
}

/**
 * Öffnungsfenster eines Standorts an einem Datum als Liste [[start_ts, ende_ts], …].
 * Reihenfolge: geschlossen → Sonderzeiten → außerhalb der Saison → Feiertag (eigene Zeiten oder wie Sonntag) → Wochentag.
 *
 * @param array $standort Normalisiert (hypetech_buchung_standort_normalisieren).
 */
function hypetech_buchung_tag_fenster( array $standort, string $datum ): array {
	if ( ! hypetech_buchung_datum_gueltig( $datum ) || hypetech_buchung_datum_in_liste( $datum, $standort['geschlossen'] ) ) {
		return array();
	}
	if ( isset( $standort['sonderzeiten'][ $datum ] ) ) {
		$minuten = $standort['sonderzeiten'][ $datum ];
	} elseif ( $standort['saison'] && ! hypetech_buchung_im_zeitraum( $datum, $standort['saison'] ) ) {
		return array();
	} elseif ( hypetech_buchung_ist_feiertag( $datum, $standort['bundesland'] ) ) {
		$minuten = $standort['oeffnung']['feiertag'] ?? $standort['oeffnung']['so'];
	} else {
		$minuten = $standort['oeffnung'][ hypetech_buchung_wochentag( $datum ) ];
	}
	$fenster = array();
	foreach ( $minuten as list( $a, $b ) ) {
		$fenster[] = array( hypetech_buchung_ts( $datum, $a, $standort['zeitzone'] ), hypetech_buchung_ts( $datum, $b, $standort['zeitzone'] ) );
	}
	return $fenster;
}
