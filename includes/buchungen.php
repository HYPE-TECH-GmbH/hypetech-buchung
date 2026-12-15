<?php
/**
 * Buchungen anlegen, Status ändern, umbuchen (SPEC 5). Gemeinsame Grundlage für REST (Teil 5),
 * Mails/Cron (Teil 6) und Backend (Teil 8).
 *
 * Doppelbuchungsschutz: Jede Änderung an der Belegung eines Bootstyps läuft unter einer MySQL-Sperre
 * (GET_LOCK je Bootstyp) und prüft die Belegung darin erneut. Statuswechsel sind zusätzlich optimistisch
 * abgesichert (UPDATE … WHERE status = alter Status).
 *
 * Haken für spätere Teile:
 * - do_action( 'hypetech_buchung_neu', $id )                            nach dem Anlegen
 * - do_action( 'hypetech_buchung_status', $id, $alt, $neu, $durch, $text ) nach jedem Statuswechsel
 * - do_action( 'hypetech_buchung_verschoben', $id, $alt, $text )          nach einer Zeitänderung durch den Betreiber (alte Zeile)
 * - do_action( 'hypetech_buchung_geaendert', $id )                       nach jeder Änderung der Belegung (Cache)
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

/** Wie lange auf die Sperre eines Bootstyps gewartet wird (Sekunden). */
const HYPETECH_BUCHUNG_SPERRE_S = 5;

/**
 * Einstellungen (aus site.json → buchung → fristen, im Backend änderbar) mit Standardwerten.
 */
function hypetech_buchung_einstellungen(): array {
	return wp_parse_args(
		(array) get_option( 'hypetech_buchung_einstellungen', array() ),
		array( 'bestaetigen_h' => 24, 'verfallen_h' => 48, 'storno_h' => 24, 'loeschen_monate' => 12, 'max_offen' => 3, 'telefon_pflicht' => 0, 'adresse_pflicht' => 0, 'agb_url' => '', 'anrede' => 'sie', 'begriff' => 'reservieren' )
	);
}

/**
 * AGB-Adresse aus Backend oder site.json: relativer Pfad („/agb/“) oder http(s)-URL, sonst leer.
 */
function hypetech_buchung_agb_url( string $wert ): string {
	$wert = trim( $wert );
	if ( '' === $wert ) {
		return '';
	}
	if ( preg_match( '#^https?://#i', $wert ) ) {
		return esc_url_raw( $wert );
	}
	return '/' . ltrim( sanitize_text_field( $wert ), '/' );
}

/**
 * Anschrift einer Buchung als eine Zeile („Seestraße 1, 78462 Konstanz“), leer wenn nicht angegeben.
 */
function hypetech_buchung_adresse_text( array $b ): string {
	$ort = trim( ( $b['plz'] ?? '' ) . ' ' . ( $b['ort'] ?? '' ) );
	return implode( ', ', array_filter( array( trim( (string) ( $b['strasse'] ?? '' ) ), $ort ) ) );
}

/**
 * Fehler mit verständlichem Text (auch für REST und Backend).
 */
function hypetech_buchung_fehler( string $code ): WP_Error {
	$texte = array(
		'stammdaten' => __( 'Dieses Angebot ist nicht (mehr) buchbar.', 'hypetech-buchung' ),
		'zeit'       => __( 'Diese Startzeit oder Dauer wird nicht angeboten.', 'hypetech-buchung' ),
		'dauer'      => __( 'Die Mietdauer liegt außerhalb der erlaubten Tage.', 'hypetech-buchung' ),
		'geschlossen' => __( 'An diesem Tag oder zu dieser Uhrzeit ist geschlossen.', 'hypetech-buchung' ),
		'vorlauf'    => __( 'Dieser Termin ist zu kurzfristig oder zu weit im Voraus.', 'hypetech-buchung' ),
		'voll'       => __( 'Für diesen Termin ist leider kein Boot mehr frei.', 'hypetech-buchung' ),
		'belegt'     => __( 'Das gewählte Boot ist zu dieser Zeit belegt.', 'hypetech-buchung' ),
		'personen'   => __( 'So viele Personen sind auf diesem Boot nicht erlaubt.', 'hypetech-buchung' ),
		'kontakt'    => __( 'Bitte Name und eine gültige Mailadresse angeben.', 'hypetech-buchung' ),
		'telefon'    => __( 'Bitte eine Telefonnummer angeben.', 'hypetech-buchung' ),
		'adresse'    => __( 'Bitte Straße, PLZ und Ort angeben.', 'hypetech-buchung' ),
		'agb'        => __( 'Bitte bestätigen Sie, dass Sie die AGB akzeptieren.', 'hypetech-buchung' ),
		'sperre'     => __( 'Gerade wird viel gebucht. Bitte in einem Moment noch einmal versuchen.', 'hypetech-buchung' ),
		'speichern'  => __( 'Die Buchung konnte nicht gespeichert werden.', 'hypetech-buchung' ),
		'unbekannt'  => __( 'Buchung nicht gefunden.', 'hypetech-buchung' ),
		'status'     => __( 'Diese Änderung ist im aktuellen Status nicht möglich.', 'hypetech-buchung' ),
		'rolle'      => __( 'Diese Änderung ist nicht erlaubt.', 'hypetech-buchung' ),
		'frist'      => __( 'Die Frist für eine Stornierung ist abgelaufen. Bitte melden Sie sich direkt beim Verleih.', 'hypetech-buchung' ),
		'zu_frueh'   => __( 'Die Buchung ist noch nicht vorbei.', 'hypetech-buchung' ),
		'konflikt'   => __( 'Die Buchung wurde inzwischen geändert. Bitte neu laden.', 'hypetech-buchung' ),
	);
	return new WP_Error( 'hypetech_buchung_' . $code, $texte[ $code ] ?? $texte['speichern'], array( 'code' => $code ) );
}

/**
 * Stammdaten für eine Buchung: Standort, Bootstyp, Tarif (jeweils normalisierte Daten + id) und aktive Boote.
 *
 * @return array{standort:array,typ:array,tarif:array,boote:array<int,string>}|WP_Error
 */
function hypetech_buchung_kontext( int $typ_id, int $tarif_id ) {
	global $wpdb;
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	$typ = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM `' . hypetech_buchung_tabelle( 'bootstypen' ) . '` WHERE id = %d AND aktiv = 1', $typ_id ), ARRAY_A );
	$tarif = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM `' . hypetech_buchung_tabelle( 'tarife' ) . '` WHERE id = %d AND aktiv = 1', $tarif_id ), ARRAY_A );
	$standort = $typ ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM `' . hypetech_buchung_tabelle( 'standorte' ) . '` WHERE id = %d AND aktiv = 1', $typ['standort_id'] ), ARRAY_A ) : null;
	$boote = $typ ? $wpdb->get_results( $wpdb->prepare( 'SELECT id, name FROM `' . hypetech_buchung_tabelle( 'boote' ) . '` WHERE typ_id = %d AND aktiv = 1 ORDER BY sortierung, id', $typ_id ), ARRAY_A ) : array();
	// phpcs:enable
	if ( ! $typ || ! $tarif || ! $standort || ! $boote || ( (int) $tarif['typ_id'] && (int) $tarif['typ_id'] !== $typ_id ) ) {
		return hypetech_buchung_fehler( 'stammdaten' );
	}
	$daten = static fn( array $zeile ): array => array( 'id' => (int) $zeile['id'] ) + (array) json_decode( $zeile['daten'], true );
	return array(
		'standort' => $daten( $standort ),
		'typ'      => $daten( $typ ),
		'tarif'    => $daten( $tarif ),
		'boote'    => array_column( $boote, 'name', 'id' ),
	);
}

/**
 * Belegungen je Boot im Zeitraum [von, bis): Buchungen (angefragt/bestätigt) samt gespeichertem Puffer
 * und Sperrzeiten (des Boots oder des ganzen Standorts). Jedes Boot kommt vor, auch ohne Belegung.
 *
 * @param int[] $boot_ids
 * @return array<int,array> boot_id => [[von, bis], …]
 */
function hypetech_buchung_belegungen( array $boot_ids, int $standort_id, int $von, int $bis, int $ohne_buchung = 0 ): array {
	global $wpdb;
	$boot_ids = array_map( 'intval', $boot_ids );
	$ergebnis = array_fill_keys( $boot_ids, array() );
	if ( ! $boot_ids ) {
		return $ergebnis;
	}
	$in     = implode( ',', $boot_ids );
	$status = "'" . implode( "','", HYPETECH_BUCHUNG_STATUS_BELEGT ) . "'";
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	$buchungen = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT boot_id, start - puffer_vor AS a, ende + puffer_nach AS b FROM `' . hypetech_buchung_tabelle( 'buchungen' ) . "`
			WHERE boot_id IN ($in) AND status IN ($status) AND id <> %d AND start - puffer_vor < %d AND ende + puffer_nach > %d",
			$ohne_buchung,
			$bis,
			$von
		),
		ARRAY_A
	);
	$sperren = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT boot_id, start AS a, ende AS b FROM `' . hypetech_buchung_tabelle( 'sperrzeiten' ) . "`
			WHERE ( boot_id IN ($in) OR ( boot_id = 0 AND standort_id = %d ) ) AND start < %d AND ende > %d",
			$standort_id,
			$bis,
			$von
		),
		ARRAY_A
	);
	// phpcs:enable
	foreach ( $buchungen as $z ) {
		$ergebnis[ (int) $z['boot_id'] ][] = array( (int) $z['a'], (int) $z['b'] );
	}
	foreach ( $sperren as $z ) {
		$ziele = (int) $z['boot_id'] ? array( (int) $z['boot_id'] ) : $boot_ids;
		foreach ( $ziele as $boot ) {
			$ergebnis[ $boot ][] = array( (int) $z['a'], (int) $z['b'] );
		}
	}
	foreach ( $ergebnis as &$liste ) {
		usort( $liste, static fn( $x, $y ) => $x[0] <=> $y[0] );
	}
	return $ergebnis;
}

/**
 * Sperre je Bootstyp (MySQL GET_LOCK, serverweit – deshalb mit Datenbank und Präfix im Namen).
 */
function hypetech_buchung_sperren( int $typ_id ): bool {
	global $wpdb;
	return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', hypetech_buchung_sperrname( $typ_id ), HYPETECH_BUCHUNG_SPERRE_S ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

function hypetech_buchung_entsperren( int $typ_id ): void {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', hypetech_buchung_sperrname( $typ_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

function hypetech_buchung_sperrname( int $typ_id ): string {
	global $wpdb;
	return 'htb_' . substr( md5( DB_NAME . '|' . $wpdb->prefix ), 0, 12 ) . '_typ_' . $typ_id;
}

/**
 * Kandidat aus der Kundenwahl: muss exakt einem angebotenen Kandidaten entsprechen.
 *
 * @param array $e slot/halbtag/tag: start (Zeitstempel), dauer (Minuten, nur slot); mehrtag: von, bis (Y-m-d).
 * @return array|WP_Error
 */
function hypetech_buchung_kandidat_finden( array $standort, array $tarif, array $e ) {
	if ( 'mehrtag' === $tarif['art'] ) {
		$k = hypetech_buchung_kandidat_mehrtag( $standort, $tarif, (string) ( $e['von'] ?? '' ), (string) ( $e['bis'] ?? '' ) );
		if ( is_string( $k ) ) {
			return hypetech_buchung_fehler( 'ungueltig' === $k ? 'zeit' : $k );
		}
		return $k;
	}
	$start = (int) ( $e['start'] ?? 0 );
	$datum = hypetech_buchung_datum_von( $start, $standort['zeitzone'] );
	foreach ( hypetech_buchung_kandidaten( $standort, $tarif, $datum ) as $k ) {
		if ( $k['start'] === $start && ( 'slot' !== $tarif['art'] || (int) ( $e['dauer'] ?? 0 ) === $k['dauer'] ) ) {
			return $k;
		}
	}
	return hypetech_buchung_fehler( hypetech_buchung_tag_fenster( $standort, $datum ) ? 'zeit' : 'geschlossen' );
}

/**
 * Buchung anlegen.
 *
 * @param array $e typ, tarif, start+dauer bzw. von+bis, personen, name, mail, telefon, strasse, plz, ort,
 *                 agb (true = AGB akzeptiert), anmerkung, sprache,
 *                 durch ('kunde' oder 'nutzer:<ID>'), quelle ('web'|'backend'),
 *                 nur Betreiber: boot (festes Boot), status ('angefragt'|'bestaetigt'), vorlauf (false = ohne Vorlauf).
 * @return array{id:int,nummer:string,token:string,boot:int,preis:?int}|WP_Error
 */
function hypetech_buchung_anlegen( array $e ) {
	global $wpdb;
	$durch     = (string) ( $e['durch'] ?? 'kunde' );
	$betreiber = 'betreiber' === hypetech_buchung_rolle( $durch );
	$kontext   = hypetech_buchung_kontext( (int) ( $e['typ'] ?? 0 ), (int) ( $e['tarif'] ?? 0 ) );
	if ( is_wp_error( $kontext ) ) {
		return $kontext;
	}
	list( 'standort' => $standort, 'typ' => $typ, 'tarif' => $tarif, 'boote' => $boote ) = $kontext;

	// Kontaktdaten (Betreiber darf ohne Mail anlegen, z. B. telefonische Buchung).
	$name = mb_substr( sanitize_text_field( (string) ( $e['name'] ?? '' ) ), 0, 190 );
	$mail = sanitize_email( (string) ( $e['mail'] ?? '' ) );
	if ( '' === $name || ( ( ! $betreiber || '' !== $mail ) && ! is_email( $mail ) ) ) {
		return hypetech_buchung_fehler( 'kontakt' );
	}
	if ( ! $betreiber && hypetech_buchung_einstellungen()['telefon_pflicht'] && '' === trim( (string) ( $e['telefon'] ?? '' ) ) ) {
		return hypetech_buchung_fehler( 'telefon' );
	}
	$adresse = array(
		'strasse' => mb_substr( sanitize_text_field( (string) ( $e['strasse'] ?? '' ) ), 0, 190 ),
		'plz'     => mb_substr( sanitize_text_field( (string) ( $e['plz'] ?? '' ) ), 0, 16 ),
		'ort'     => mb_substr( sanitize_text_field( (string) ( $e['ort'] ?? '' ) ), 0, 190 ),
	);
	if ( ! $betreiber && hypetech_buchung_einstellungen()['adresse_pflicht'] && in_array( '', array_map( 'trim', $adresse ), true ) ) {
		return hypetech_buchung_fehler( 'adresse' );
	}
	$agb = ! empty( $e['agb'] );
	if ( ! $betreiber && '' !== (string) hypetech_buchung_einstellungen()['agb_url'] && ! $agb ) {
		return hypetech_buchung_fehler( 'agb' );
	}
	$personen = (int) ( $e['personen'] ?? 1 );
	if ( $personen < 1 || $personen > $typ['personen_max'] ) {
		return hypetech_buchung_fehler( 'personen' );
	}

	$k = hypetech_buchung_kandidat_finden( $standort, $tarif, $e );
	if ( is_wp_error( $k ) ) {
		return $k;
	}
	if ( $betreiber && false === ( $e['vorlauf'] ?? true ) ) {
		$standort['vorlauf_min'] = 0;
		$standort['vorlauf_max'] = 3650;
	}
	$preis = hypetech_buchung_preis( $tarif, $standort, $k );

	if ( ! hypetech_buchung_sperren( $typ['id'] ) ) {
		return hypetech_buchung_fehler( 'sperre' );
	}
	try {
		$belegt = hypetech_buchung_belegungen( array_keys( $boote ), $standort['id'], $k['start'] - HYPETECH_BUCHUNG_TAG_S, $k['ende'] + HYPETECH_BUCHUNG_TAG_S );
		$wunsch = $betreiber ? (int) ( $e['boot'] ?? 0 ) : 0;
		if ( $wunsch ) {
			if ( ! isset( $belegt[ $wunsch ] ) ) {
				return hypetech_buchung_fehler( 'stammdaten' );
			}
			$belegt = array( $wunsch => $belegt[ $wunsch ] );
		}
		$r = hypetech_buchung_pruefen( $standort, $typ, $belegt, $k, time() );
		if ( is_string( $r ) ) {
			return hypetech_buchung_fehler( 'voll' === $r && $wunsch ? 'belegt' : $r );
		}

		$geheimnis = hypetech_buchung_geheimnis_neu();
		$status = $betreiber && 'bestaetigt' === ( $e['status'] ?? '' ) ? 'bestaetigt' : 'angefragt';
		$jetzt  = time();
		$zeile  = array(
			'standort_id' => $standort['id'],
			'typ_id'      => $typ['id'],
			'boot_id'     => $r['boot'],
			'tarif_id'    => $tarif['id'],
			'start'       => $k['start'],
			'ende'        => $k['ende'],
			'puffer_vor'  => $r['puffer'][0],
			'puffer_nach' => $r['puffer'][1],
			'status'      => $status,
			'personen'    => $personen,
			'extras'      => '[]',
			'preis'       => $preis['summe'],
			'preis_posten' => (string) wp_json_encode( $preis['posten'], JSON_UNESCAPED_UNICODE ),
			'name'        => $name,
			'mail'        => $mail,
			'telefon'     => mb_substr( sanitize_text_field( (string) ( $e['telefon'] ?? '' ) ), 0, 64 ),
			'strasse'     => $adresse['strasse'],
			'plz'         => $adresse['plz'],
			'ort'         => $adresse['ort'],
			'agb'         => $agb ? $jetzt : 0,
			'anmerkung'   => mb_substr( sanitize_textarea_field( (string) ( $e['anmerkung'] ?? '' ) ), 0, 2000 ),
			'sprache'     => substr( sanitize_key( (string) ( $e['sprache'] ?? '' ) ), 0, 10 ),
			'token_hash'  => $geheimnis,
			'quelle'      => $betreiber ? 'backend' : 'web',
			'angefragt'   => $jetzt,
			'entschieden' => 'bestaetigt' === $status ? $jetzt : 0,
		);
		$id = hypetech_buchung_einfuegen( $zeile );
	} finally {
		hypetech_buchung_entsperren( $typ['id'] );
	}
	if ( ! $id ) {
		return hypetech_buchung_fehler( 'speichern' );
	}

	hypetech_buchung_protokoll( $id, $status, $durch, $boote[ $r['boot'] ] );
	do_action( 'hypetech_buchung_neu', $id );
	do_action( 'hypetech_buchung_geaendert', $id );
	return array(
		'id'     => $id,
		'nummer' => (string) $wpdb->get_var( $wpdb->prepare( 'SELECT nummer FROM `' . hypetech_buchung_tabelle( 'buchungen' ) . '` WHERE id = %d', $id ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		'token'  => hypetech_buchung_kunden_token( $id, $geheimnis, hypetech_buchung_geheim() ),
		'boot'   => $r['boot'],
		'preis'  => $preis['summe'],
	);
}

/**
 * Zeile mit der nächsten freien Buchungsnummer des Jahres einfügen. Bei gleichzeitigem Anlegen in einem
 * anderen Bootstyp kann die Nummer schon vergeben sein (UNIQUE KEY) – dann mit der nächsten erneut.
 */
function hypetech_buchung_einfuegen( array $zeile ): int {
	global $wpdb;
	$t     = hypetech_buchung_tabelle( 'buchungen' );
	$jahr  = (int) wp_date( 'Y' );
	$alt   = $wpdb->suppress_errors( true );
	$id    = 0;
	for ( $versuch = 0; $versuch < 5 && ! $id; $versuch++ ) {
		$letzte = (string) $wpdb->get_var( $wpdb->prepare( "SELECT nummer FROM `{$t}` WHERE nummer LIKE %s ORDER BY CHAR_LENGTH(nummer) DESC, nummer DESC LIMIT 1", "B-{$jahr}-%" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		$zeile['nummer'] = hypetech_buchung_nummer( $jahr, hypetech_buchung_nummer_laufend( $letzte ) + 1 );
		if ( $wpdb->insert( $t, $zeile ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$id = (int) $wpdb->insert_id;
		}
	}
	$wpdb->suppress_errors( $alt );
	return $id;
}

/**
 * Protokolleintrag (ohne personenbezogene Inhalte: nur Aktion, wer, kurze technische Info).
 */
function hypetech_buchung_protokoll( int $buchung_id, string $aktion, string $durch, string $info = '' ): void {
	global $wpdb;
	$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		hypetech_buchung_tabelle( 'protokoll' ),
		array(
			'buchung_id' => $buchung_id,
			'zeit'       => time(),
			'aktion'     => substr( sanitize_key( $aktion ), 0, 32 ),
			'durch'      => substr( $durch, 0, 64 ),
			'info'       => mb_substr( sanitize_text_field( $info ), 0, 255 ),
		)
	);
}

/**
 * Buchung laden (JSON-Spalten dekodiert, Zahlen als int).
 */
function hypetech_buchung_laden( int $id ): ?array {
	global $wpdb;
	$z = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM `' . hypetech_buchung_tabelle( 'buchungen' ) . '` WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	if ( ! $z ) {
		return null;
	}
	foreach ( array( 'id', 'standort_id', 'typ_id', 'boot_id', 'tarif_id', 'start', 'ende', 'puffer_vor', 'puffer_nach', 'personen', 'angefragt', 'entschieden', 'anonymisiert' ) as $f ) {
		$z[ $f ] = (int) $z[ $f ];
	}
	$z['preis']        = null === $z['preis'] ? null : (int) $z['preis'];
	$z['extras']       = (array) json_decode( (string) $z['extras'], true );
	$z['preis_posten'] = (array) json_decode( (string) $z['preis_posten'], true );
	return $z;
}

/**
 * Buchung über den Kundentoken (Link in den Mails an den Kunden). Nach der Anonymisierung ungültig.
 */
function hypetech_buchung_per_kundentoken( string $token ): ?array {
	$id = hypetech_buchung_kunden_token_id( $token );
	$b  = $id ? hypetech_buchung_laden( $id ) : null;
	if ( ! $b || ! hypetech_buchung_kunden_token_pruefen( $token, $id, $b['token_hash'], hypetech_buchung_geheim() ) ) {
		return null;
	}
	return $b;
}

/**
 * Geheimnis für Betreiber-Links (aus den Salts von wp-config.php, nie in der Datenbank).
 */
function hypetech_buchung_geheim(): string {
	return wp_salt( 'auth' ) . '|hypetech-buchung';
}

/**
 * Kundentoken für eine Buchung (für jede Mail neu erzeugbar).
 */
function hypetech_buchung_kunden_token_fuer( array $buchung ): string {
	return hypetech_buchung_kunden_token( $buchung['id'], $buchung['token_hash'], hypetech_buchung_geheim() );
}

/**
 * Betreiber-Token für eine Buchung (gültig bis Buchungsbeginn).
 */
function hypetech_buchung_betreiber_token_fuer( array $buchung ): string {
	return hypetech_buchung_betreiber_token( $buchung['id'], $buchung['start'], $buchung['token_hash'], hypetech_buchung_geheim() );
}

/**
 * Buchung über einen Betreiber-Token; null bei falschem, abgelaufenem oder fremdem Token.
 */
function hypetech_buchung_per_betreibertoken( string $token ): ?array {
	$t = hypetech_buchung_betreiber_token_lesen( $token );
	$b = $t ? hypetech_buchung_laden( $t['id'] ) : null;
	if ( ! $b || true !== hypetech_buchung_betreiber_token_pruefen( $token, $b['id'], $b['token_hash'], hypetech_buchung_geheim(), time() ) ) {
		return null;
	}
	return $b;
}

/**
 * Status ändern (bestätigen, ablehnen, stornieren, absagen, verfallen, erledigt).
 *
 * @param string $durch 'kunde', 'system', 'betreiber-link' oder 'nutzer:<ID>'.
 * @param string $text  Optionaler Text an den Kunden (z. B. Ablehnungsgrund) – nur für die Mail, nie ins Protokoll.
 * @return true|WP_Error
 */
function hypetech_buchung_status_setzen( int $id, string $neu, string $durch, string $text = '' ) {
	global $wpdb;
	$b = hypetech_buchung_laden( $id );
	if ( ! $b ) {
		return hypetech_buchung_fehler( 'unbekannt' );
	}
	$ok = hypetech_buchung_uebergang( $b, $neu, $durch, time(), (int) hypetech_buchung_einstellungen()['storno_h'] );
	if ( true !== $ok ) {
		return hypetech_buchung_fehler( $ok );
	}
	$werte = array( 'status' => $neu );
	if ( 'angefragt' === $b['status'] && in_array( $neu, array( 'bestaetigt', 'abgelehnt' ), true ) ) {
		$werte['entschieden'] = time();
	}
	$geaendert = $wpdb->update( hypetech_buchung_tabelle( 'buchungen' ), $werte, array( 'id' => $id, 'status' => $b['status'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( 1 !== $geaendert ) {
		return hypetech_buchung_fehler( 'konflikt' );
	}
	hypetech_buchung_protokoll( $id, $neu, $durch );
	do_action( 'hypetech_buchung_status', $id, $b['status'], $neu, $durch, sanitize_textarea_field( $text ) );
	do_action( 'hypetech_buchung_geaendert', $id );
	return true;
}

/**
 * Auf ein anderes Boot desselben Typs umbuchen (Zeit und Puffer bleiben).
 *
 * @return true|WP_Error
 */
function hypetech_buchung_umbuchen( int $id, int $boot_id, string $durch ) {
	global $wpdb;
	$b = hypetech_buchung_laden( $id );
	if ( ! $b ) {
		return hypetech_buchung_fehler( 'unbekannt' );
	}
	if ( 'betreiber' !== hypetech_buchung_rolle( $durch ) ) {
		return hypetech_buchung_fehler( 'rolle' );
	}
	if ( ! in_array( $b['status'], HYPETECH_BUCHUNG_STATUS_BELEGT, true ) ) {
		return hypetech_buchung_fehler( 'status' );
	}
	$boote = $wpdb->get_results( $wpdb->prepare( 'SELECT id, name FROM `' . hypetech_buchung_tabelle( 'boote' ) . '` WHERE typ_id = %d AND aktiv = 1', $b['typ_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	$namen = array_column( $boote, 'name', 'id' );
	if ( ! isset( $namen[ $boot_id ] ) ) {
		return hypetech_buchung_fehler( 'stammdaten' );
	}
	if ( $boot_id === $b['boot_id'] ) {
		return true;
	}
	if ( ! hypetech_buchung_sperren( $b['typ_id'] ) ) {
		return hypetech_buchung_fehler( 'sperre' );
	}
	try {
		$von    = $b['start'] - $b['puffer_vor'];
		$bis    = $b['ende'] + $b['puffer_nach'];
		$belegt = hypetech_buchung_belegungen( array( $boot_id ), $b['standort_id'], $von, $bis, $id );
		if ( hypetech_buchung_kollidiert( $von, $bis, $belegt[ $boot_id ] ) ) {
			return hypetech_buchung_fehler( 'belegt' );
		}
		$geaendert = $wpdb->update( hypetech_buchung_tabelle( 'buchungen' ), array( 'boot_id' => $boot_id ), array( 'id' => $id, 'boot_id' => $b['boot_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	} finally {
		hypetech_buchung_entsperren( $b['typ_id'] );
	}
	if ( 1 !== $geaendert ) {
		return hypetech_buchung_fehler( 'konflikt' );
	}
	hypetech_buchung_protokoll( $id, 'umgebucht', $durch, ( $namen[ $b['boot_id'] ] ?? '#' . $b['boot_id'] ) . ' → ' . $namen[ $boot_id ] );
	do_action( 'hypetech_buchung_geaendert', $id );
	return true;
}

/**
 * Zeit einer Buchung ändern (nur Betreiber). Die neue Zeit muss wie beim Anlegen ein angebotener Kandidat
 * des Tarifs sein; Vorlauf gilt nicht, nur die Vergangenheit ist ausgeschlossen. Das bisherige Boot bleibt,
 * wenn es frei ist, sonst wird wie beim Anlegen zugeteilt; mit $e['boot'] ein festes Boot. Puffer und Richtpreis
 * werden neu berechnet.
 *
 * @param array  $e    start+dauer (slot), start (halbtag/tag) oder von+bis (mehrtag); optional boot.
 * @param string $text Optionaler Text an den Kunden (nur für die Mail).
 * @return true|WP_Error
 */
function hypetech_buchung_verschieben( int $id, array $e, string $durch, string $text = '' ) {
	global $wpdb;
	$b = hypetech_buchung_laden( $id );
	if ( ! $b ) {
		return hypetech_buchung_fehler( 'unbekannt' );
	}
	if ( 'betreiber' !== hypetech_buchung_rolle( $durch ) ) {
		return hypetech_buchung_fehler( 'rolle' );
	}
	if ( ! in_array( $b['status'], HYPETECH_BUCHUNG_STATUS_BELEGT, true ) ) {
		return hypetech_buchung_fehler( 'status' );
	}
	$kontext = hypetech_buchung_kontext( $b['typ_id'], $b['tarif_id'] );
	if ( is_wp_error( $kontext ) ) {
		return $kontext;
	}
	list( 'standort' => $standort, 'typ' => $typ, 'tarif' => $tarif, 'boote' => $boote ) = $kontext;
	$k = hypetech_buchung_kandidat_finden( $standort, $tarif, $e );
	if ( is_wp_error( $k ) ) {
		return $k;
	}
	$standort['vorlauf_min'] = 0;
	$standort['vorlauf_max'] = 3650;
	$wunsch                  = (int) ( $e['boot'] ?? 0 );
	if ( $wunsch && ! isset( $boote[ $wunsch ] ) ) {
		return hypetech_buchung_fehler( 'stammdaten' );
	}
	$preis = hypetech_buchung_preis( $tarif, $standort, $k );

	if ( ! hypetech_buchung_sperren( $typ['id'] ) ) {
		return hypetech_buchung_fehler( 'sperre' );
	}
	try {
		$belegt = hypetech_buchung_belegungen( array_keys( $boote ), $standort['id'], $k['start'] - HYPETECH_BUCHUNG_TAG_S, $k['ende'] + HYPETECH_BUCHUNG_TAG_S, $id );
		$r      = 'voll';
		// Reihenfolge: festes Boot, sonst erst das bisherige, dann beste Zuteilung über alle.
		$versuche = $wunsch ? array( array( $wunsch ) ) : array( array( $b['boot_id'] ), array_keys( $belegt ) );
		foreach ( $versuche as $ids ) {
			$r = hypetech_buchung_pruefen( $standort, $typ, array_intersect_key( $belegt, array_flip( $ids ) ), $k, time() );
			if ( is_array( $r ) ) {
				break;
			}
		}
		if ( is_string( $r ) ) {
			return hypetech_buchung_fehler( 'voll' === $r && $wunsch ? 'belegt' : $r );
		}
		$geaendert = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			hypetech_buchung_tabelle( 'buchungen' ),
			array(
				'boot_id'      => $r['boot'],
				'start'        => $k['start'],
				'ende'         => $k['ende'],
				'puffer_vor'   => $r['puffer'][0],
				'puffer_nach'  => $r['puffer'][1],
				'preis'        => $preis['summe'],
				'preis_posten' => (string) wp_json_encode( $preis['posten'], JSON_UNESCAPED_UNICODE ),
			),
			array( 'id' => $id, 'start' => $b['start'], 'ende' => $b['ende'], 'boot_id' => $b['boot_id'], 'status' => $b['status'] )
		);
	} finally {
		hypetech_buchung_entsperren( $typ['id'] );
	}
	if ( 1 !== $geaendert ) {
		return hypetech_buchung_fehler( 'konflikt' );
	}
	$tz = $standort['zeitzone'];
	hypetech_buchung_protokoll( $id, 'verschoben', $durch, hypetech_buchung_kurzzeit( $b['start'], $tz ) . ' → ' . hypetech_buchung_kurzzeit( $k['start'], $tz ) . ', ' . $boote[ $r['boot'] ] );
	do_action( 'hypetech_buchung_verschoben', $id, $b, sanitize_textarea_field( $text ) );
	do_action( 'hypetech_buchung_geaendert', $id );
	return true;
}

/**
 * Kurze Ortszeit für Protokoll und Listen, z. B. „18.05.2027 10:00“.
 */
function hypetech_buchung_kurzzeit( int $ts, string $tz ): string {
	return ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( new DateTimeZone( $tz ) )->format( 'd.m.Y H:i' );
}

/**
 * Sperrzeit anlegen (Wartung, Wetter, Veranstaltung). boot_id = 0: alle Boote des Standorts.
 * Bestehende Buchungen bleiben unberührt; die Antwort nennt die betroffenen, damit der Betreiber sie absagen
 * oder umbuchen kann.
 *
 * @return array{id:int,betroffen:int[]}|WP_Error
 */
function hypetech_buchung_sperrzeit_anlegen( int $boot_id, int $standort_id, int $start, int $ende, string $grund ) {
	global $wpdb;
	if ( $ende <= $start || ( ! $boot_id && ! $standort_id ) ) {
		return new WP_Error( 'hypetech_buchung_sperrzeit', __( 'Bitte einen gültigen Zeitraum und ein Boot oder einen Standort wählen.', 'hypetech-buchung' ), array( 'code' => 'zeit' ) );
	}
	if ( $boot_id ) {
		$standort_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT standort_id FROM `' . hypetech_buchung_tabelle( 'boote' ) . '` WHERE id = %d', $boot_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	}
	$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		hypetech_buchung_tabelle( 'sperrzeiten' ),
		array( 'boot_id' => $boot_id, 'standort_id' => $standort_id, 'start' => $start, 'ende' => $ende, 'grund' => mb_substr( sanitize_text_field( $grund ), 0, 190 ), 'quelle' => 'manuell' )
	);
	if ( ! $ok ) {
		return hypetech_buchung_fehler( 'speichern' );
	}
	$id     = (int) $wpdb->insert_id;
	$status = "'" . implode( "','", HYPETECH_BUCHUNG_STATUS_BELEGT ) . "'";
	$wo     = $boot_id ? $wpdb->prepare( 'boot_id = %d', $boot_id ) : $wpdb->prepare( 'standort_id = %d', $standort_id );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	$betroffen = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM `' . hypetech_buchung_tabelle( 'buchungen' ) . "` WHERE {$wo} AND status IN ($status) AND start - puffer_vor < %d AND ende + puffer_nach > %d ORDER BY start", $ende, $start ) );
	do_action( 'hypetech_buchung_geaendert', 0 );
	return array( 'id' => $id, 'betroffen' => array_map( 'intval', $betroffen ) );
}

/**
 * Sperrzeit löschen (nur manuell angelegte; Google-Belegt-Zeiten verwaltet der Abgleich).
 */
function hypetech_buchung_sperrzeit_loeschen( int $id ): bool {
	global $wpdb;
	$ok = (bool) $wpdb->delete( hypetech_buchung_tabelle( 'sperrzeiten' ), array( 'id' => $id, 'quelle' => 'manuell' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( $ok ) {
		do_action( 'hypetech_buchung_geaendert', 0 );
	}
	return $ok;
}
