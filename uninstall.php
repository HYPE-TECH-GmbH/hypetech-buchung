<?php
/**
 * Deinstallation: Buchungsdaten bleiben standardmäßig erhalten (versehentliches Löschen im Backend
 * darf keine Kundenbuchungen vernichten). Nur mit define( 'HYPETECH_BUCHUNG_DATEN_LOESCHEN', true )
 * in wp-config.php werden Tabellen und Optionen entfernt.
 *
 * @package HypetechBuchung
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! defined( 'HYPETECH_BUCHUNG_DATEN_LOESCHEN' ) || true !== HYPETECH_BUCHUNG_DATEN_LOESCHEN ) {
	return;
}
global $wpdb;
foreach ( array( 'standorte', 'bootstypen', 'boote', 'tarife', 'extras', 'sperrzeiten', 'buchungen', 'protokoll' ) as $name ) {
	$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}hypetech_b_{$name}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
}
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'hypetech\\_buchung\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
delete_site_transient( 'hypetech_buchung_manifest' );
