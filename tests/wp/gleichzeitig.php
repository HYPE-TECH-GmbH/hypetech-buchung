<?php
/**
 * Doppelbuchungsschutz unter Last: mehrere Prozesse buchen gleichzeitig denselben Termin.
 *   wp eval-file …/tests/wp/gleichzeitig.php buchen <datum>     (mehrfach parallel starten)
 *   wp eval-file …/tests/wp/gleichzeitig.php auswerten <datum>  (zählt und räumt auf)
 * Erwartung bei 4 Booten: genau 4 Buchungen, kein Boot doppelt.
 *
 * @package HypetechBuchung
 */

// phpcs:disable -- Testskript, kein Plugin-Code.

global $wpdb;
list( $modus, $datum ) = array( $args[0] ?? '', $args[1] ?? '' );
$typ   = (int) $wpdb->get_var( "SELECT id FROM `" . hypetech_buchung_tabelle( 'bootstypen' ) . "` WHERE schluessel = 'e-boot-7m'" );
$tarif = (int) $wpdb->get_var( "SELECT id FROM `" . hypetech_buchung_tabelle( 'tarife' ) . "` WHERE schluessel = 'stunden'" );
$start = hypetech_buchung_ts( $datum, 600, 'Europe/Berlin' );
$tb    = hypetech_buchung_tabelle( 'buchungen' );

if ( 'buchen' === $modus ) {
	$r = hypetech_buchung_anlegen( array( 'typ' => $typ, 'tarif' => $tarif, 'start' => $start, 'dauer' => 120, 'personen' => 2, 'name' => 'Last', 'mail' => 'last@example.org', 'anmerkung' => 'gleichzeitig-test' ) );
	echo is_wp_error( $r ) ? 'ERGEBNIS ' . $r->get_error_data()['code'] . "\n" : "ERGEBNIS ok {$r['nummer']}\n";
	exit;
}

$zeilen = $wpdb->get_results( $wpdb->prepare( "SELECT id, boot_id, nummer FROM `{$tb}` WHERE start = %d AND anmerkung = 'gleichzeitig-test'", $start ), ARRAY_A );
$boote  = array_column( $zeilen, 'boot_id' );
$nummern = array_column( $zeilen, 'nummer' );
echo 'Buchungen: ' . count( $zeilen ) . ', Boote verschieden: ' . count( array_unique( $boote ) ) . ', Nummern verschieden: ' . count( array_unique( $nummern ) ) . "\n";
$ok = 4 === count( $zeilen ) && 4 === count( array_unique( $boote ) ) && 4 === count( array_unique( $nummern ) );
if ( $zeilen ) {
	$in = implode( ',', array_map( 'intval', array_column( $zeilen, 'id' ) ) );
	$wpdb->query( "DELETE FROM `{$tb}` WHERE id IN ($in)" );
	$wpdb->query( 'DELETE FROM `' . hypetech_buchung_tabelle( 'protokoll' ) . "` WHERE buchung_id IN ($in)" );
}
echo $ok ? "Doppelbuchungsschutz ok.\n" : "FEHLER: Doppelbuchung oder fehlende Buchung.\n";
exit( $ok ? 0 : 1 );
