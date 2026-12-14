<?php
/**
 * Engine: Texte für Mails und Kalender (SPEC 6) – Datumstext, Platzhalter, .ics. Ohne WordPress.
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sprache einer Buchung für Mails an den Kunden: en oder de (Standard).
 */
function hypetech_buchung_sprache( string $sprache ): string {
	return str_starts_with( strtolower( $sprache ), 'en' ) ? 'en' : 'de';
}

/**
 * Datum als Text, z. B. „Dienstag, 18. Mai 2027“ bzw. „Tuesday, 18 May 2027“.
 */
function hypetech_buchung_datum_text( string $datum, string $sprache ): string {
	$d = new DateTimeImmutable( $datum );
	if ( 'en' === $sprache ) {
		return $d->format( 'l, j F Y' );
	}
	$tage   = array( 'Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag' );
	$monate = array( 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember' );
	return $tage[ (int) $d->format( 'w' ) ] . ', ' . $d->format( 'j' ) . '. ' . $monate[ (int) $d->format( 'n' ) - 1 ] . ' ' . $d->format( 'Y' );
}

/**
 * Zeitpunkt als Text, z. B. „Dienstag, 18. Mai 2027, 10:00 Uhr“ bzw. „Tuesday, 18 May 2027, 10:00“.
 */
function hypetech_buchung_zeitpunkt_text( int $ts, string $tz, string $sprache ): string {
	$d = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( new DateTimeZone( $tz ) );
	return hypetech_buchung_datum_text( $d->format( 'Y-m-d' ), $sprache ) . ', ' . $d->format( 'H:i' ) . ( 'en' === $sprache ? '' : ' Uhr' );
}

/**
 * Zeitraum einer Buchung als Text: gleicher Tag „Dienstag, 18. Mai 2027, 10:00–12:00 Uhr“,
 * mehrere Tage „Dienstag, 18. Mai 2027, 10:00 Uhr – Donnerstag, 20. Mai 2027, 18:00 Uhr“.
 */
function hypetech_buchung_zeitraum_text( int $start, int $ende, string $tz, string $sprache ): string {
	$zone = new DateTimeZone( $tz );
	$s    = ( new DateTimeImmutable( '@' . $start ) )->setTimezone( $zone );
	$e    = ( new DateTimeImmutable( '@' . $ende ) )->setTimezone( $zone );
	$uhr  = 'en' === $sprache ? '' : ' Uhr';
	$tag  = static fn( DateTimeImmutable $d ) => hypetech_buchung_datum_text( $d->format( 'Y-m-d' ), $sprache );
	if ( $s->format( 'Y-m-d' ) === $e->format( 'Y-m-d' ) ) {
		return $tag( $s ) . ', ' . $s->format( 'H:i' ) . '–' . $e->format( 'H:i' ) . $uhr;
	}
	return $tag( $s ) . ', ' . $s->format( 'H:i' ) . $uhr . ' – ' . $tag( $e ) . ', ' . $e->format( 'H:i' ) . $uhr;
}

/**
 * Platzhalter {name} ersetzen. Unbekannte bleiben stehen (fällt beim Lesen der Vorlage auf).
 * Leere Zeilen, die nur aus einem leeren Platzhalter bestanden, fallen weg.
 */
function hypetech_buchung_platzhalter( string $text, array $werte ): string {
	$paare = array();
	foreach ( $werte as $k => $v ) {
		$paare[ '{' . $k . '}' ] = (string) $v;
	}
	$zeilen = array();
	foreach ( explode( "\n", str_replace( "\r\n", "\n", $text ) ) as $zeile ) {
		$neu = strtr( $zeile, $paare );
		if ( '' === trim( $neu ) && '' !== trim( $zeile ) ) {
			continue;
		}
		$zeilen[] = $neu;
	}
	return implode( "\n", $zeilen );
}

/**
 * Text für iCalendar escapen (RFC 5545, 3.3.11).
 */
function hypetech_buchung_ics_text( string $text ): string {
	return str_replace( array( '\\', ';', ',', "\r\n", "\n" ), array( '\\\\', '\\;', '\\,', '\\n', '\\n' ), $text );
}

/**
 * Zeile auf 75 Oktette falten, ohne UTF-8-Zeichen zu zerschneiden.
 */
function hypetech_buchung_ics_falten( string $zeile ): string {
	$aus   = '';
	$laenge = 0;
	foreach ( preg_split( '//u', $zeile, -1, PREG_SPLIT_NO_EMPTY ) as $zeichen ) {
		$b = strlen( $zeichen );
		if ( $laenge + $b > 75 ) {
			$aus   .= "\r\n ";
			$laenge = 1;
		}
		$aus    .= $zeichen;
		$laenge += $b;
	}
	return $aus;
}

/**
 * Kalenderdatei für eine Buchung.
 *
 * @param array $e uid, start, ende, jetzt, titel, ort, beschreibung, abgesagt (bool), sequenz (int).
 */
function hypetech_buchung_ics( array $e ): string {
	$utc      = static fn( int $ts ) => gmdate( 'Ymd\THis\Z', $ts );
	$abgesagt = ! empty( $e['abgesagt'] );
	$zeilen   = array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'PRODID:-//HYPE:TECH//hypetech-buchung//DE',
		'CALSCALE:GREGORIAN',
		'METHOD:' . ( $abgesagt ? 'CANCEL' : 'PUBLISH' ),
		'BEGIN:VEVENT',
		'UID:' . $e['uid'],
		'SEQUENCE:' . (int) ( $e['sequenz'] ?? 0 ),
		'DTSTAMP:' . $utc( (int) $e['jetzt'] ),
		'DTSTART:' . $utc( (int) $e['start'] ),
		'DTEND:' . $utc( (int) $e['ende'] ),
		'SUMMARY:' . hypetech_buchung_ics_text( (string) $e['titel'] ),
		'STATUS:' . ( $abgesagt ? 'CANCELLED' : 'CONFIRMED' ),
	);
	if ( '' !== (string) ( $e['ort'] ?? '' ) ) {
		$zeilen[] = 'LOCATION:' . hypetech_buchung_ics_text( (string) $e['ort'] );
	}
	if ( '' !== (string) ( $e['beschreibung'] ?? '' ) ) {
		$zeilen[] = 'DESCRIPTION:' . hypetech_buchung_ics_text( (string) $e['beschreibung'] );
	}
	$zeilen[] = 'END:VEVENT';
	$zeilen[] = 'END:VCALENDAR';
	return implode( "\r\n", array_map( 'hypetech_buchung_ics_falten', $zeilen ) ) . "\r\n";
}
