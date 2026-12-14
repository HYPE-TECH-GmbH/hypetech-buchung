<?php
/**
 * Engine: Richtpreis einer Buchung (SPEC 4). Alles in Cent, keine Fließkomma-Summen.
 *
 * Der Preis wird angezeigt und mit der Buchung gespeichert; maßgeblich ist die Bestätigung
 * des Betreibers (Stufe 1 ohne Zahlung).
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Preis aus Staffel: größte Stufe ≤ Menge, Rest über den Zusatzpreis je Einheit (aufgerundet).
 * Kleiner als die kleinste Stufe oder Rest ohne Zusatzpreis: null.
 *
 * @param array    $staffel Menge => Cent, aufsteigend.
 * @param int      $menge   Menge (Minuten oder Tage).
 * @param int|null $weitere Cent je weitere Einheit.
 * @param int      $einheit Größe einer Einheit (60 bei Minuten, 1 bei Tagen).
 */
function hypetech_buchung_staffelpreis( array $staffel, int $menge, ?int $weitere, int $einheit ): ?int {
	$basis = null;
	$stufe = 0;
	foreach ( $staffel as $k => $cent ) {
		if ( $k <= $menge ) {
			$basis = $cent;
			$stufe = $k;
		}
	}
	if ( null === $basis ) {
		return null;
	}
	$rest = $menge - $stufe;
	if ( 0 === $rest ) {
		return $basis;
	}
	return null === $weitere ? null : $basis + (int) ceil( $rest / $einheit ) * $weitere;
}

/**
 * Trifft eine Aufschlags-Bedingung auf das Startdatum zu? Alle angegebenen Bedingungen müssen passen,
 * innerhalb von „tage“ reicht einer (Pseudotag „feiertag“).
 */
function hypetech_buchung_aufschlag_passt( array $a, string $datum, string $land ): bool {
	if ( $a['tage'] ) {
		$tage = array( hypetech_buchung_wochentag( $datum ) );
		if ( hypetech_buchung_ist_feiertag( $datum, $land ) ) {
			$tage[] = 'feiertag';
		}
		if ( ! array_intersect( $tage, $a['tage'] ) ) {
			return false;
		}
	}
	return ! $a['zeitraum'] || hypetech_buchung_im_zeitraum( $datum, $a['zeitraum'] );
}

/**
 * Euro-Anzeige „1.234,50 €“ (ohne WordPress-Lokalisierung, für Mails/Tests).
 */
function hypetech_buchung_euro( int $cent ): string {
	$text = number_format( $cent / 100, 2, ',', '.' );
	return ( str_ends_with( $text, ',00' ) ? substr( $text, 0, -3 ) : $text ) . ' €';
}

/**
 * Richtpreis für einen Kandidaten.
 *
 * @param array $kandidat ['start','ende','dauer'(Minuten), optional 'tage'].
 * @return array{summe:?int,posten:array} summe null = „Preis auf Anfrage“.
 */
function hypetech_buchung_preis( array $tarif, array $standort, array $kandidat ): array {
	$p     = $tarif['preise'];
	$basis = null;
	$text  = '';
	switch ( $tarif['art'] ) {
		case 'slot':
			$d = (int) $kandidat['dauer'];
			if ( $p['staffel'] ) {
				$basis = hypetech_buchung_staffelpreis( $p['staffel'], $d, $p['weitere_stunde'], 60 );
			}
			if ( null === $basis && null !== $p['stunde'] ) {
				$basis = (int) round( $p['stunde'] * $d / 60 );
			}
			$h    = $d / 60;
			$text = ( floor( $h ) == $h ? (string) (int) $h : str_replace( '.', ',', (string) round( $h, 2 ) ) ) . ( 1.0 === (float) $h ? ' Stunde' : ' Stunden' );
			break;
		case 'halbtag':
			$basis = $p['preis'];
			$text  = 'Halber Tag';
			break;
		case 'tag':
			$basis = $p['preis'];
			$text  = 'Ganzer Tag';
			break;
		case 'mehrtag':
			$tage = (int) ( $kandidat['tage'] ?? 0 );
			if ( $p['staffel'] ) {
				$basis = hypetech_buchung_staffelpreis( $p['staffel'], $tage, $p['je_tag'], 1 );
			}
			if ( null === $basis && null !== $p['je_tag'] ) {
				$basis = $p['je_tag'] * $tage;
			}
			$text = $tage . ' Tage';
			break;
	}
	if ( null === $basis ) {
		return array( 'summe' => null, 'posten' => array( array( 'text' => $text, 'betrag' => null ) ) );
	}
	$posten = array( array( 'text' => $text, 'betrag' => $basis ) );
	$summe  = $basis;
	$datum  = hypetech_buchung_datum_von( $kandidat['start'], $standort['zeitzone'] );
	foreach ( $p['aufschlaege'] as $a ) {
		if ( hypetech_buchung_aufschlag_passt( $a, $datum, $standort['bundesland'] ) ) {
			$betrag   = (int) round( $basis * $a['prozent'] / 100 );
			$posten[] = array( 'text' => $a['text'], 'betrag' => $betrag );
			$summe   += $betrag;
		}
	}
	return array( 'summe' => $summe, 'posten' => $posten );
}
