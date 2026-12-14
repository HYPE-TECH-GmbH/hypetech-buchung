<?php
/**
 * Block hypetech/buchung (SPEC 8): Reservierung auf der Website, Plain-JS ohne Build wie die Kern-Blöcke.
 *
 * Das HTML enthält keine Daten, die veralten können (kein Token, keine Verfügbarkeit): Alles kommt beim
 * Laden über REST (`katalog`). Dadurch funktioniert der Block auch auf Seiten im Seiten-Cache.
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	static function (): void {
		register_block_type( HYPETECH_BUCHUNG_DIR . '/blocks/buchung' );
	}
);

/*
 * Editor: Standorte und Bootstypen für die Vorauswahl im Seitenpanel (nur Namen, keine Belegung).
 */
add_action(
	'enqueue_block_editor_assets',
	static function (): void {
		$katalog = hypetech_buchung_rest_katalog()->get_data();
		$daten   = array(
			'standorte'  => array_map( static fn( $s ) => array( 'id' => $s['id'], 'name' => $s['name'] ), $katalog['standorte'] ),
			'bootstypen' => array_map( static fn( $t ) => array( 'id' => $t['id'], 'name' => $t['name'], 'standort' => $t['standort'] ), $katalog['bootstypen'] ),
		);
		wp_add_inline_script( 'hypetech-buchung-editor-script', 'window.hypetechBuchungEditor = ' . wp_json_encode( $daten ) . ';', 'before' );
	}
);

/**
 * Sprache des Blocks: „en“ bei englischer Website (oder Polylang/WPML-Sprache), sonst „de“.
 */
function hypetech_buchung_block_sprache(): string {
	return hypetech_buchung_sprache( determine_locale() );
}
