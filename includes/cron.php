<?php
/**
 * Automatische Abläufe (SPEC 5, 11), stündlich über WP-Cron:
 * 1. Erinnerung an den Betreiber, wenn eine Anfrage länger als bestaetigen_h offen ist (einmal).
 * 2. Verfallen: Anfrage länger als verfallen_h offen (0 = aus) oder Beginn erreicht → verfallen, Mails an beide.
 * 3. Erledigt: bestätigte Buchungen nach ihrem Ende.
 * 4. Erinnerung an den Kunden: bestätigte Buchung beginnt in den nächsten 24 h (nicht kurzfristiger als 2 h,
 *    und nur, wenn die Bestätigung mehr als 24 h vor Beginn kam – sonst ist sie selbst die Erinnerung).
 * 5. Anonymisierung: loeschen_monate nach Ende werden Name, Mail, Telefon, Anmerkung und das Geheimnis
 *    der Links geleert. Nummer, Zeiten, Boot, Personen, Preis und Status bleiben für die Statistik.
 *
 * Je Lauf höchstens HYPETECH_BUCHUNG_CRON_MAX Buchungen je Schritt, damit ein Lauf kurz bleibt.
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

const HYPETECH_BUCHUNG_CRON_MAX = 50;

add_action( 'hypetech_buchung_cron', 'hypetech_buchung_cron_laufen' );
add_action(
	'init',
	static function (): void {
		if ( ! wp_next_scheduled( 'hypetech_buchung_cron' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'hypetech_buchung_cron' );
		}
	}
);

/**
 * IDs für einen Schritt (SQL-Bedingung mit Platzhaltern).
 */
function hypetech_buchung_cron_ids( string $wo, array $werte ): array {
	global $wpdb;
	$sql = 'SELECT id FROM `' . hypetech_buchung_tabelle( 'buchungen' ) . "` WHERE {$wo} ORDER BY start LIMIT " . HYPETECH_BUCHUNG_CRON_MAX;
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $sql, $werte ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery
}

/**
 * Ein Lauf. Ergebnis: Anzahl je Schritt (für Tests und WP-CLI).
 */
function hypetech_buchung_cron_laufen(): array {
	global $wpdb;
	$e     = hypetech_buchung_einstellungen();
	$jetzt = time();
	$n     = array( 'erinnerung_betreiber' => 0, 'verfallen' => 0, 'erledigt' => 0, 'erinnerung_kunde' => 0, 'anonymisiert' => 0 );

	// 1. Erinnerung an den Betreiber.
	foreach ( hypetech_buchung_cron_ids( "status = 'angefragt' AND angefragt <= %d AND start > %d AND FIND_IN_SET('betreiber.offen', mails) = 0", array( $jetzt - (int) $e['bestaetigen_h'] * 3600, $jetzt ) ) as $id ) {
		$n['erinnerung_betreiber'] += (int) hypetech_buchung_mail_senden( hypetech_buchung_laden( $id ), 'betreiber.offen' );
	}

	// 2. Verfallen.
	$frist = (int) $e['verfallen_h'] > 0 ? $jetzt - (int) $e['verfallen_h'] * 3600 : 0;
	foreach ( hypetech_buchung_cron_ids( "status = 'angefragt' AND ( angefragt <= %d OR start <= %d )", array( $frist, $jetzt ) ) as $id ) {
		$n['verfallen'] += (int) ( true === hypetech_buchung_status_setzen( $id, 'verfallen', 'system' ) );
	}

	// 3. Erledigt.
	foreach ( hypetech_buchung_cron_ids( "status = 'bestaetigt' AND ende <= %d", array( $jetzt ) ) as $id ) {
		$n['erledigt'] += (int) ( true === hypetech_buchung_status_setzen( $id, 'erledigt', 'system' ) );
	}

	// 4. Erinnerung an den Kunden.
	foreach ( hypetech_buchung_cron_ids( "status = 'bestaetigt' AND mail <> '' AND start > %d AND start <= %d AND entschieden < start - %d AND FIND_IN_SET('kunde.erinnerung', mails) = 0", array( $jetzt + 2 * 3600, $jetzt + 24 * 3600, 24 * 3600 ) ) as $id ) {
		$n['erinnerung_kunde'] += (int) hypetech_buchung_mail_senden( hypetech_buchung_laden( $id ), 'kunde.erinnerung' );
	}

	// 5. Anonymisierung (nur abgeschlossene Buchungen).
	$grenze = ( new DateTimeImmutable( '@' . $jetzt ) )->modify( '-' . max( 1, (int) $e['loeschen_monate'] ) . ' months' )->getTimestamp();
	$offen  = "'" . implode( "','", HYPETECH_BUCHUNG_STATUS_BELEGT ) . "'";
	foreach ( hypetech_buchung_cron_ids( "anonymisiert = 0 AND ende <= %d AND status NOT IN ({$offen})", array( $grenze ) ) as $id ) {
		$n['anonymisiert'] += (int) hypetech_buchung_anonymisieren( $id );
	}

	if ( array_sum( $n ) ) {
		update_option( 'hypetech_buchung_cron_letzter', array( 'zeit' => $jetzt ) + $n, false );
	}
	return $n;
}

/**
 * Personenbezogene Daten einer Buchung leeren. Danach sind Kunden- und Betreiber-Links ungültig.
 */
function hypetech_buchung_anonymisieren( int $id ): bool {
	global $wpdb;
	$ok = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		hypetech_buchung_tabelle( 'buchungen' ),
		array( 'name' => '', 'mail' => '', 'telefon' => '', 'strasse' => '', 'plz' => '', 'ort' => '', 'anmerkung' => '', 'token_hash' => '', 'anonymisiert' => time() ),
		array( 'id' => $id, 'anonymisiert' => 0 )
	);
	if ( 1 === $ok ) {
		hypetech_buchung_protokoll( $id, 'anonymisiert', 'system' );
		return true;
	}
	return false;
}
