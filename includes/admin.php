<?php
/**
 * Backend „Buchungen“ (SPEC 9): Menü, gemeinsame Helfer, Status für den Kern.
 *
 * Seiten:
 * - hypetech-buchung              Anfragen und Buchungen (Liste, offene zuerst; mit &buchung=ID die Einzelansicht)
 * - hypetech-buchung-kalender     Tageszeitleiste je Boot
 * - hypetech-buchung-neu          Buchung von Hand anlegen (Telefon, vor Ort)
 * - hypetech-buchung-sperrzeiten  Wartung, Wetter, Veranstaltung
 * - hypetech-buchung-stammdaten   Standorte, Bootstypen und Boote, Tarife, Mailtexte, Einstellungen
 *
 * Jedes Formular geht an admin-post.php (Nonce + Recht), danach Redirect zurück mit einer Meldung, die
 * je Nutzer kurz zwischengespeichert wird (keine Texte oder Personendaten in der URL).
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/admin-buchungen.php';
require_once __DIR__ . '/admin-kalender.php';
require_once __DIR__ . '/admin-stammdaten.php';

add_action(
	'admin_menu',
	static function (): void {
		$offen = current_user_can( 'hypetech_buchungen' ) ? hypetech_buchung_offen_anzahl() : 0;
		$blase = $offen ? ' <span class="awaiting-mod count-' . $offen . '"><span class="pending-count">' . $offen . '</span></span>' : '';
		add_menu_page( __( 'Buchungen', 'hypetech-buchung' ), __( 'Buchungen', 'hypetech-buchung' ) . $blase, 'hypetech_buchungen', 'hypetech-buchung', 'hypetech_buchung_seite_liste', 'dashicons-calendar-alt', 26 );
		$seiten = array(
			array( 'hypetech-buchung', __( 'Anfragen und Buchungen', 'hypetech-buchung' ), 'hypetech_buchungen', 'hypetech_buchung_seite_liste' ),
			array( 'hypetech-buchung-kalender', __( 'Kalender', 'hypetech-buchung' ), 'hypetech_buchungen', 'hypetech_buchung_seite_kalender' ),
			array( 'hypetech-buchung-neu', __( 'Neue Buchung', 'hypetech-buchung' ), 'hypetech_buchungen', 'hypetech_buchung_seite_neu' ),
			array( 'hypetech-buchung-sperrzeiten', __( 'Sperrzeiten', 'hypetech-buchung' ), 'hypetech_buchungen', 'hypetech_buchung_seite_sperrzeiten' ),
			array( 'hypetech-buchung-stammdaten', __( 'Boote, Preise, Einstellungen', 'hypetech-buchung' ), 'hypetech_buchung_stammdaten', 'hypetech_buchung_seite_stammdaten' ),
		);
		foreach ( $seiten as list( $slug, $titel, $recht, $funktion ) ) {
			add_submenu_page( 'hypetech-buchung', $titel, $titel, $recht, $slug, $funktion );
		}
	}
);

add_action(
	'admin_enqueue_scripts',
	static function ( string $hook ): void {
		if ( ! str_contains( $hook, 'hypetech-buchung' ) ) {
			return;
		}
		$v = HYPETECH_BUCHUNG_VERSION . '-' . (int) filemtime( HYPETECH_BUCHUNG_DIR . '/admin/admin.js' );
		wp_enqueue_style( 'hypetech-buchung-admin', plugins_url( 'admin/admin.css', HYPETECH_BUCHUNG_FILE ), array(), $v );
		wp_enqueue_script( 'hypetech-buchung-admin', plugins_url( 'admin/admin.js', HYPETECH_BUCHUNG_FILE ), array(), $v, true );
		if ( str_contains( $hook, 'stammdaten' ) && current_user_can( 'upload_files' ) ) {
			wp_enqueue_media();
		}
	}
);

/**
 * Anzahl offener Anfragen (Menü, Status).
 */
function hypetech_buchung_offen_anzahl(): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . hypetech_buchung_tabelle( 'buchungen' ) . '` WHERE status = %s', 'angefragt' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
}

/**
 * Anzahl Einträge je Tabelle (für Einstellungen und Status).
 */
function hypetech_buchung_zaehlen(): array {
	global $wpdb;
	$zahlen = array();
	foreach ( array( 'standorte', 'bootstypen', 'boote', 'tarife', 'extras', 'buchungen' ) as $name ) {
		$tabelle         = hypetech_buchung_tabelle( $name );
		$zahlen[ $name ] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$tabelle}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	}
	$zahlen['offen'] = hypetech_buchung_offen_anzahl();
	return $zahlen;
}

/*
 * Status-Endpunkt des Kerns (Kern ≥ 1.6.0, /wp-json/hypetech/v1/status): Version, Schema, offene Anfragen.
 * Keine personenbezogenen Daten.
 */
add_filter(
	'hypetech_status',
	static function ( array $status ): array {
		$zahlen            = hypetech_buchung_zaehlen();
		$status['buchung'] = array(
			'version'     => HYPETECH_BUCHUNG_VERSION,
			'schema'      => (int) get_option( 'hypetech_buchung_db_version', 0 ),
			'boote'       => $zahlen['boote'],
			'offen'       => $zahlen['offen'],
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

// --- Gemeinsame Helfer -----------------------------------------------------------------------------

/**
 * Adresse einer Backend-Seite.
 */
function hypetech_buchung_admin_url( string $seite, array $args = array() ): string {
	return add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $args ) ), admin_url( 'admin.php?page=' . $seite ) );
}

/**
 * Wer handelt (für Protokoll und Rollenprüfung).
 */
function hypetech_buchung_durch(): string {
	return 'nutzer:' . get_current_user_id();
}

/**
 * Seite nur mit Recht anzeigen.
 */
function hypetech_buchung_admin_recht( string $recht ): void {
	if ( ! current_user_can( $recht ) ) {
		wp_die( esc_html__( 'Dieser Bereich ist für Ihren Zugang nicht freigeschaltet.', 'hypetech-buchung' ), 403 );
	}
}

/**
 * Meldung für die nächste Seite merken; $alt = Formularwerte, die nach einem Fehler wieder erscheinen.
 */
function hypetech_buchung_admin_meldung( string $text, string $typ = 'success', array $alt = array() ): void {
	$liste   = (array) get_transient( 'htb_meldung_' . get_current_user_id() );
	$liste[] = array( 'text' => $text, 'typ' => $typ, 'alt' => $alt );
	set_transient( 'htb_meldung_' . get_current_user_id(), array_values( array_filter( $liste ) ), 5 * MINUTE_IN_SECONDS );
}

/**
 * Gemerkte Meldungen ausgeben; liefert die Formularwerte der letzten Fehlermeldung.
 */
function hypetech_buchung_admin_meldungen(): array {
	$liste = (array) get_transient( 'htb_meldung_' . get_current_user_id() );
	delete_transient( 'htb_meldung_' . get_current_user_id() );
	$alt = array();
	foreach ( array_filter( $liste ) as $m ) {
		$typ = in_array( $m['typ'], array( 'success', 'error', 'warning', 'info' ), true ) ? $m['typ'] : 'info';
		echo '<div class="notice notice-' . esc_attr( $typ ) . ' is-dismissible"><p>' . wp_kses( $m['text'], array( 'a' => array( 'href' => array() ), 'br' => array(), 'strong' => array() ) ) . '</p></div>';
		$alt = $m['alt'] ? $m['alt'] : $alt;
	}
	return $alt;
}

/**
 * Formular-Ziel registrieren: admin-post.php?action=<aktion>. Prüft Recht und Nonce, ruft $fn auf
 * und leitet auf die zurückgegebene Adresse um.
 */
function hypetech_buchung_admin_aktion( string $aktion, string $recht, callable $fn ): void {
	add_action(
		'admin_post_' . $aktion,
		static function () use ( $aktion, $recht, $fn ): void {
			if ( ! current_user_can( $recht ) ) {
				wp_die( esc_html__( 'Dieser Bereich ist für Ihren Zugang nicht freigeschaltet.', 'hypetech-buchung' ), 403 );
			}
			check_admin_referer( $aktion );
			$ziel = $fn( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- oben geprüft.
			if ( is_string( $ziel ) ) {
				wp_safe_redirect( $ziel );
			}
			exit;
		}
	);
}

/**
 * Anfang eines Formulars an admin-post.php.
 */
function hypetech_buchung_admin_form( string $aktion, string $klasse = '' ): void {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $klasse ? ' class="' . esc_attr( $klasse ) . '"' : '' ) . '>';
	echo '<input type="hidden" name="action" value="' . esc_attr( $aktion ) . '">';
	wp_nonce_field( $aktion );
}

/**
 * Statusnamen für die Anzeige.
 */
function hypetech_buchung_status_namen(): array {
	return array(
		'angefragt'  => __( 'Angefragt', 'hypetech-buchung' ),
		'bestaetigt' => __( 'Bestätigt', 'hypetech-buchung' ),
		'abgelehnt'  => __( 'Abgelehnt', 'hypetech-buchung' ),
		'verfallen'  => __( 'Verfallen', 'hypetech-buchung' ),
		'storniert'  => __( 'Storniert', 'hypetech-buchung' ),
		'abgesagt'   => __( 'Abgesagt', 'hypetech-buchung' ),
		'erledigt'   => __( 'Erledigt', 'hypetech-buchung' ),
	);
}

/**
 * Status als Kennzeichnung (Text plus Farbe, nie nur Farbe).
 */
function hypetech_buchung_status_marke( string $status ): string {
	$namen = hypetech_buchung_status_namen();
	return '<span class="htb-status htb-status--' . esc_attr( $status ) . '">' . esc_html( $namen[ $status ] ?? $status ) . '</span>';
}

/**
 * Alle Stammdaten fürs Backend (auch inaktive), je Tabelle nach id: Spalten plus dekodierte Daten unter 'd'.
 */
function hypetech_buchung_admin_daten( bool $neu_laden = false ): array {
	static $cache = null;
	if ( null !== $cache && ! $neu_laden ) {
		return $cache;
	}
	global $wpdb;
	$cache = array();
	foreach ( array( 'standorte', 'bootstypen', 'boote', 'tarife' ) as $name ) {
		$zeilen = $wpdb->get_results( 'SELECT * FROM `' . hypetech_buchung_tabelle( $name ) . '` ORDER BY sortierung, id', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$cache[ $name ] = array();
		foreach ( $zeilen as $z ) {
			$z['d']                        = isset( $z['daten'] ) ? (array) json_decode( (string) $z['daten'], true ) : array();
			$cache[ $name ][ (int) $z['id'] ] = $z;
		}
	}
	return $cache;
}

/**
 * Zeitzone eines Standorts (Standard: WordPress).
 */
function hypetech_buchung_admin_tz( int $standort_id ): string {
	return (string) ( hypetech_buchung_admin_daten()['standorte'][ $standort_id ]['d']['zeitzone'] ?? wp_timezone_string() );
}

/**
 * Datum „Y-m-d“ und Uhrzeit „HH:MM“ aus einem Formular als Zeitstempel (null bei ungültiger Eingabe).
 */
function hypetech_buchung_admin_zeit( string $datum, string $uhr, string $tz ): ?int {
	$min = hypetech_buchung_minuten( $uhr );
	return hypetech_buchung_datum_gueltig( $datum ) && null !== $min ? hypetech_buchung_ts( $datum, $min, $tz ) : null;
}

/**
 * Wahl aus Formularfeldern (datum, zeit, dauer in Stunden, bis) für anlegen/verschieben je nach Tarifart.
 */
function hypetech_buchung_admin_wahl( array $p, string $art, string $tz ): array {
	if ( 'mehrtag' === $art ) {
		return array( 'von' => (string) ( $p['datum'] ?? '' ), 'bis' => (string) ( $p['bis'] ?? '' ) );
	}
	return array(
		'start' => (int) hypetech_buchung_admin_zeit( (string) ( $p['datum'] ?? '' ), (string) ( $p['zeit'] ?? '' ), $tz ),
		'dauer' => (int) round( (float) str_replace( ',', '.', (string) ( $p['dauer'] ?? '0' ) ) * 60 ),
	);
}

/**
 * Wer hat gehandelt (Protokoll), lesbar.
 */
function hypetech_buchung_durch_text( string $durch ): string {
	if ( str_starts_with( $durch, 'nutzer:' ) ) {
		$nutzer = get_userdata( (int) substr( $durch, 7 ) );
		return $nutzer ? $nutzer->display_name : __( 'gelöschter Nutzer', 'hypetech-buchung' );
	}
	return array(
		'kunde'          => __( 'Kunde', 'hypetech-buchung' ),
		'system'         => __( 'System', 'hypetech-buchung' ),
		'betreiber-link' => __( 'Link in der Mail', 'hypetech-buchung' ),
	)[ $durch ] ?? $durch;
}

/**
 * Fehlermeldung aus WP_Error als Text.
 */
function hypetech_buchung_fehler_text( $fehler ): string {
	return is_wp_error( $fehler ) ? $fehler->get_error_message() : __( 'Das hat nicht geklappt.', 'hypetech-buchung' );
}
