<?php
/**
 * Backend-Menü „Buchungen“ (SPEC 9). In Teil 2 nur Gerüst mit Übersicht über den Stand;
 * Liste, Zeitleiste und Stammdaten-Formulare folgen in Teil 8.
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	static function (): void {
		add_menu_page(
			__( 'Buchungen', 'hypetech-buchung' ),
			__( 'Buchungen', 'hypetech-buchung' ),
			'hypetech_buchungen',
			'hypetech-buchung',
			'hypetech_buchung_seite_uebersicht',
			'dashicons-calendar-alt',
			26
		);
	}
);

/**
 * Anzahl Einträge je Tabelle (für die Übersicht und den Status).
 */
function hypetech_buchung_zaehlen(): array {
	global $wpdb;
	$zahlen = array();
	foreach ( array( 'standorte', 'bootstypen', 'boote', 'tarife', 'extras', 'buchungen' ) as $name ) {
		$tabelle          = hypetech_buchung_tabelle( $name );
		$zahlen[ $name ] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$tabelle}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	}
	$offen            = hypetech_buchung_tabelle( 'buchungen' );
	$zahlen['offen'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$offen}` WHERE status = %s", 'angefragt' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	return $zahlen;
}

/**
 * Übersichtsseite (vorläufig).
 */
function hypetech_buchung_seite_uebersicht(): void {
	if ( ! current_user_can( 'hypetech_buchungen' ) ) {
		wp_die( esc_html__( 'Dieser Bereich ist für Ihren Zugang nicht freigeschaltet.', 'hypetech-buchung' ), 403 );
	}
	$zahlen = hypetech_buchung_zaehlen();
	$namen  = array(
		'standorte'  => __( 'Standorte', 'hypetech-buchung' ),
		'bootstypen' => __( 'Bootstypen', 'hypetech-buchung' ),
		'boote'      => __( 'Boote', 'hypetech-buchung' ),
		'tarife'     => __( 'Tarife', 'hypetech-buchung' ),
		'extras'     => __( 'Zusatzoptionen', 'hypetech-buchung' ),
		'buchungen'  => __( 'Buchungen gesamt', 'hypetech-buchung' ),
		'offen'      => __( 'Offene Anfragen', 'hypetech-buchung' ),
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Buchungen', 'hypetech-buchung' ); ?></h1>
		<p><?php esc_html_e( 'Der Buchungskalender wird gerade eingerichtet. Hier erscheinen bald Anfragen, Kalender und Stammdaten.', 'hypetech-buchung' ); ?></p>
		<table class="widefat striped" style="max-width:32rem">
			<tbody>
			<?php foreach ( $namen as $schluessel => $text ) : ?>
				<tr><th scope="row"><?php echo esc_html( $text ); ?></th><td><?php echo esc_html( (string) $zahlen[ $schluessel ] ); ?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description">
			<?php
			/* translators: 1: Plugin-Version, 2: Schema-Version */
			echo esc_html( sprintf( __( 'Version %1$s · Datenbank-Schema %2$d', 'hypetech-buchung' ), HYPETECH_BUCHUNG_VERSION, (int) get_option( 'hypetech_buchung_db_version', 0 ) ) );
			?>
		</p>
	</div>
	<?php
}

/*
 * Status-Endpunkt des Kerns (Kern ≥ 1.6.0, /wp-json/hypetech/v1/status): Version, Schema, offene Anfragen.
 * Keine personenbezogenen Daten.
 */
add_filter(
	'hypetech_status',
	static function ( array $status ): array {
		$zahlen             = hypetech_buchung_zaehlen();
		$status['buchung'] = array(
			'version'   => HYPETECH_BUCHUNG_VERSION,
			'schema'    => (int) get_option( 'hypetech_buchung_db_version', 0 ),
			'boote'     => $zahlen['boote'],
			'offen'     => $zahlen['offen'],
			// Fehlgeschlagene Mails der letzten 7 Tage (SMTP prüfen) und nächster Cron-Lauf (0 = WP-Cron läuft nicht).
			'mail_fehler' => hypetech_buchung_mail_fehler(),
			'cron'        => (int) wp_next_scheduled( 'hypetech_buchung_cron' ),
		);
		return $status;
	}
);

/**
 * Anzahl fehlgeschlagener Mails der letzten 7 Tage (aus dem Protokoll).
 */
function hypetech_buchung_mail_fehler(): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . hypetech_buchung_tabelle( 'protokoll' ) . "` WHERE aktion = 'mail_fehler' AND zeit > %d", time() - 7 * DAY_IN_SECONDS ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
}
