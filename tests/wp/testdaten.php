<?php
/**
 * Fester Testdatensatz für die WP-Integrationstests, unabhängig von den Kundendaten der Umgebung.
 *
 * Eigene Schlüssel (test-…), damit Kundendaten nie überschrieben werden: Standort Mo–So 10–18 Uhr
 * (Saison 1.4.–15.10., Baden-Württemberg, Vorlauf 2 h bis 180 Tage), Bootstyp mit 4 Booten bis
 * 10 Personen und 15 min Puffer, Stundentarif 2–8 h im 60-min-Raster, Staffel 180/265/350 €, jede weitere
 * Stunde 80 €. Die Daten sind nur während eines Testlaufs aktiv (danach wieder inaktiv, also auf der
 * Website unsichtbar). Einstellungen der Umgebung bleiben unverändert.
 *
 * Einbinden: require __DIR__ . '/testdaten.php'; danach $GLOBALS['htb_test'] = [standort, typ, tarif, boote].
 * $GLOBALS['htb_test_modus'] vorher setzen, wenn mehrere Prozesse beteiligt sind (gleichzeitig.php):
 *   laufen (Standard) importieren, aktivieren, am Ende deaktivieren · aktivieren · lesen · deaktivieren
 *
 * @package HypetechBuchung
 */

// phpcs:disable -- Testskript, kein Plugin-Code.

global $wpdb;
$htb_modus = $GLOBALS['htb_test_modus'] ?? 'laufen';
if ( in_array( $htb_modus, array( 'laufen', 'aktivieren' ), true ) ) {
$einstellungen = get_option( 'hypetech_buchung_einstellungen' );
hypetech_buchung_import_daten(
	array(
		'standorte'  => array(
			array(
				'schluessel'      => 'test-standort',
				'name'            => 'Teststandort',
				'bundesland'      => 'BW',
				'oeffnungszeiten' => array( 'mo-so' => '10:00-18:00' ),
				'saison'          => array( '04-01', '10-15' ),
				'vorlauf_min'     => 120,
				'vorlauf_max'     => 180,
			),
		),
		'bootstypen' => array(
			array(
				'schluessel'   => 'test-e-boot',
				'name'         => 'Testboot',
				'standort'     => 'test-standort',
				'personen_max' => 10,
				'puffer_nach'  => array( 'fix' => 15, 'faktor' => 0, 'max' => 15 ),
				'boote'        => array( 'Testboot 1', 'Testboot 2', 'Testboot 3', 'Testboot 4' ),
			),
		),
		'tarife'     => array(
			array(
				'schluessel' => 'test-stunden',
				'art'        => 'slot',
				'bootstyp'   => 'test-e-boot',
				'raster'     => 60,
				'dauer'      => array( 'min' => 2, 'max' => 8 ),
				'preise'     => array( 'staffel' => array( '2' => 180, '3' => 265, '4' => 350 ), 'weitere_stunde' => 80 ),
			),
		),
	),
	true
);
if ( false === $einstellungen ) {
	delete_option( 'hypetech_buchung_einstellungen' );
} else {
	update_option( 'hypetech_buchung_einstellungen', $einstellungen, false );
}
}

$htb_id = static fn( string $tabelle, string $schluessel ): int => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM `' . hypetech_buchung_tabelle( $tabelle ) . '` WHERE schluessel = %s', $schluessel ) );
$GLOBALS['htb_test'] = array(
	'standort' => $htb_id( 'standorte', 'test-standort' ),
	'typ'      => $htb_id( 'bootstypen', 'test-e-boot' ),
	'tarif'    => $htb_id( 'tarife', 'test-stunden' ),
);
if ( 'lesen' !== $htb_modus && 'deaktivieren' !== $htb_modus ) {
	$wpdb->query( $wpdb->prepare( 'UPDATE `' . hypetech_buchung_tabelle( 'boote' ) . '` SET aktiv = 1, standort_id = %d WHERE typ_id = %d', $GLOBALS['htb_test']['standort'], $GLOBALS['htb_test']['typ'] ) );
}
$GLOBALS['htb_test']['boote'] = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM `' . hypetech_buchung_tabelle( 'boote' ) . '` WHERE typ_id = %d ORDER BY sortierung, id', $GLOBALS['htb_test']['typ'] ) ) );

$htb_aktiv = static function ( int $aktiv ): void {
	global $wpdb;
	foreach ( array( 'standorte' => 'standort', 'bootstypen' => 'typ', 'tarife' => 'tarif' ) as $tabelle => $feld ) {
		$wpdb->update( hypetech_buchung_tabelle( $tabelle ), array( 'aktiv' => $aktiv ), array( 'id' => $GLOBALS['htb_test'][ $feld ] ) );
	}
	hypetech_buchung_cache_leeren();
};
if ( 'laufen' === $htb_modus ) {
	$htb_aktiv( 1 );
	register_shutdown_function( $htb_aktiv, 0 );
} elseif ( 'aktivieren' === $htb_modus ) {
	$htb_aktiv( 1 );
} elseif ( 'deaktivieren' === $htb_modus ) {
	register_shutdown_function( $htb_aktiv, 0 );
}
