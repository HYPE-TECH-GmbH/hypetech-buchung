<?php
/**
 * REST-Schnittstelle hypetech-buchung/v1 (SPEC 8) für den Buchungs-Block und die Links in den Mails.
 *
 * Öffentlich:  GET  katalog                     Standorte, Bootstypen, Tarife + Zeit-Token für die Anfrage
 *              GET  verfuegbarkeit              ?typ&tarif&monat=JJJJ-MM | &datum=JJJJ-MM-TT | &von&bis (mehrtag)
 *              GET  preis                       ?typ&tarif&start&dauer | &von&bis
 *              POST anfrage                     Reservierungsanfrage (Honeypot, Zeit-Token, Rate-Limit, max. offene je Mail)
 * Kundenlink:  GET  kunde/<token>               Buchung ansehen
 *              POST kunde/<token>               aktion=stornieren
 * Betreiber:   GET  betreiber/<token>           Buchung mit Kontaktdaten ansehen (GET ändert nie etwas – Linkscanner)
 *              POST betreiber/<token>           aktion=bestaetigen|ablehnen, text (optional, an den Kunden)
 *
 * Antworten werden nie von Browser oder Seiten-Cache gespeichert. Verfügbarkeiten werden serverseitig
 * kurz zwischengespeichert; jede Änderung einer Buchung macht den Zwischenspeicher ungültig.
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

const HYPETECH_BUCHUNG_REST_NS     = 'hypetech-buchung/v1';
const HYPETECH_BUCHUNG_MIN_S       = 3;       // Mindestzeit zwischen Laden und Absenden.
const HYPETECH_BUCHUNG_TOKEN_MAX_S = 43200;   // Zeit-Token gilt 12 h.
const HYPETECH_BUCHUNG_CACHE_S     = 60;

add_action( 'rest_api_init', 'hypetech_buchung_rest_routen' );
add_action( 'hypetech_buchung_geaendert', 'hypetech_buchung_cache_leeren' );

function hypetech_buchung_rest_routen(): void {
	$offen = '__return_true';
	$id    = array( 'type' => 'integer', 'required' => true, 'minimum' => 1 );
	register_rest_route(
		HYPETECH_BUCHUNG_REST_NS,
		'/katalog',
		array( 'methods' => 'GET', 'permission_callback' => $offen, 'callback' => 'hypetech_buchung_rest_katalog' )
	);
	register_rest_route(
		HYPETECH_BUCHUNG_REST_NS,
		'/verfuegbarkeit',
		array(
			'methods'             => 'GET',
			'permission_callback' => $offen,
			'callback'            => 'hypetech_buchung_rest_verfuegbarkeit',
			'args'                => array( 'typ' => $id, 'tarif' => $id ),
		)
	);
	register_rest_route(
		HYPETECH_BUCHUNG_REST_NS,
		'/preis',
		array(
			'methods'             => 'GET',
			'permission_callback' => $offen,
			'callback'            => 'hypetech_buchung_rest_preis',
			'args'                => array( 'typ' => $id, 'tarif' => $id ),
		)
	);
	register_rest_route(
		HYPETECH_BUCHUNG_REST_NS,
		'/anfrage',
		array( 'methods' => 'POST', 'permission_callback' => $offen, 'callback' => 'hypetech_buchung_rest_anfrage' )
	);
	register_rest_route(
		HYPETECH_BUCHUNG_REST_NS,
		'/kunde/(?P<token>\d{1,19}-[0-9a-f]{32})',
		array(
			array( 'methods' => 'GET', 'permission_callback' => $offen, 'callback' => 'hypetech_buchung_rest_kunde' ),
			array( 'methods' => 'POST', 'permission_callback' => $offen, 'callback' => 'hypetech_buchung_rest_kunde' ),
		)
	);
	register_rest_route(
		HYPETECH_BUCHUNG_REST_NS,
		'/betreiber/(?P<token>\d{1,19}\.\d{1,19}\.[0-9a-f]{32})',
		array(
			array( 'methods' => 'GET', 'permission_callback' => $offen, 'callback' => 'hypetech_buchung_rest_betreiber' ),
			array( 'methods' => 'POST', 'permission_callback' => $offen, 'callback' => 'hypetech_buchung_rest_betreiber' ),
		)
	);
}

/*
 * Kein Cache im Browser oder auf dem Server (LiteSpeed) für alles unter hypetech-buchung/v1.
 */
add_filter(
	'rest_post_dispatch',
	static function ( $antwort, $server, WP_REST_Request $request ) {
		if ( $antwort instanceof WP_REST_Response && str_starts_with( ltrim( $request->get_route(), '/' ), HYPETECH_BUCHUNG_REST_NS ) ) {
			$antwort->header( 'Cache-Control', 'no-store, private' );
			$antwort->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
		}
		return $antwort;
	},
	10,
	3
);

// --- Hilfen --------------------------------------------------------------------------------------

/**
 * Fehlerantwort: { ok: false, code, message } mit HTTP-Status.
 */
function hypetech_buchung_rest_fehler( $fehler, int $status = 422 ): WP_REST_Response {
	if ( is_string( $fehler ) ) {
		$fehler = hypetech_buchung_fehler( $fehler );
	}
	$code = $fehler->get_error_data()['code'] ?? 'speichern';
	if ( in_array( $code, array( 'voll', 'belegt', 'konflikt' ), true ) ) {
		$status = 409;
	} elseif ( in_array( $code, array( 'sperre', 'zu_viele' ), true ) ) {
		$status = 429;
	} elseif ( 'unbekannt' === $code ) {
		$status = 404;
	}
	return new WP_REST_Response( array( 'ok' => false, 'code' => $code, 'message' => $fehler->get_error_message() ), $status );
}

/**
 * Rate-Limit je IP über den Kern (Transients, IP nur gehasht).
 */
function hypetech_buchung_limit( string $topf, int $max, int $fenster ): bool {
	return function_exists( 'hypetech_rate_limited' ) && hypetech_rate_limited( 'buchung_' . $topf, $max, $fenster );
}

/**
 * Signiertes Zeit-Token: Anfrage frühestens HYPETECH_BUCHUNG_MIN_S nach dem Laden, höchstens 12 h später.
 */
function hypetech_buchung_zeit_token( ?int $zeit = null ): string {
	$t = (string) ( $zeit ?? time() );
	return $t . '.' . substr( hash_hmac( 'sha256', 'zeit|' . $t, wp_salt( 'nonce' ) . '|hypetech-buchung' ), 0, 20 );
}

function hypetech_buchung_zeit_token_ok( string $token ): bool {
	$teile = explode( '.', $token );
	if ( 2 !== count( $teile ) || ! ctype_digit( $teile[0] ) ) {
		return false;
	}
	$alter = time() - (int) $teile[0];
	return hash_equals( hypetech_buchung_zeit_token( (int) $teile[0] ), $token ) && $alter >= HYPETECH_BUCHUNG_MIN_S && $alter <= HYPETECH_BUCHUNG_TOKEN_MAX_S;
}

function hypetech_buchung_cache_leeren(): void {
	update_option( 'hypetech_buchung_cache', (int) get_option( 'hypetech_buchung_cache', 0 ) + 1, true );
}

/**
 * Zwischenspeicher für Verfügbarkeiten (Version wird bei jeder Buchungsänderung erhöht).
 */
function hypetech_buchung_cache( string $schluessel, callable $berechnen ) {
	$key  = 'htb_v_' . md5( (int) get_option( 'hypetech_buchung_cache', 0 ) . '|' . $schluessel );
	$wert = get_transient( $key );
	if ( false === $wert ) {
		$wert = $berechnen();
		set_transient( $key, $wert, HYPETECH_BUCHUNG_CACHE_S );
	}
	return $wert;
}

/**
 * Ortszeit-Darstellung eines Zeitstempels (für die Anzeige; maßgeblich ist der Zeitstempel).
 */
function hypetech_buchung_ortszeit( int $ts, string $tz ): array {
	$d = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( new DateTimeZone( $tz ) );
	return array( 'datum' => $d->format( 'Y-m-d' ), 'zeit' => $d->format( 'H:i' ) );
}

/**
 * Preis für die Ausgabe: Cent, Text („180 €“ bzw. „auf Anfrage“) und Posten.
 */
function hypetech_buchung_preis_ausgabe( array $preis ): array {
	return array(
		'summe'  => $preis['summe'],
		'text'   => null === $preis['summe'] ? __( 'Preis auf Anfrage', 'hypetech-buchung' ) : hypetech_buchung_euro( $preis['summe'] ),
		'posten' => array_map(
			static fn( $p ) => array( 'text' => $p['text'], 'betrag' => $p['betrag'], 'betrag_text' => null === $p['betrag'] ? '' : hypetech_buchung_euro( $p['betrag'] ) ),
			$preis['posten']
		),
	);
}

/**
 * Kontext + Belegung aller Boote im Zeitraum (mit einem Tag Rand für Puffer und Zuteilung).
 */
function hypetech_buchung_lage( WP_REST_Request $r, int $von, int $bis ) {
	$k = hypetech_buchung_kontext( (int) $r['typ'], (int) $r['tarif'] );
	if ( is_wp_error( $k ) ) {
		return $k;
	}
	$k['belegt'] = hypetech_buchung_belegungen( array_keys( $k['boote'] ), $k['standort']['id'], $von - HYPETECH_BUCHUNG_TAG_S, $bis + HYPETECH_BUCHUNG_TAG_S );
	return $k;
}

// --- Öffentliche Endpunkte -----------------------------------------------------------------------

/**
 * Alles, was der Block zum Aufbau braucht (keine Belegung, keine Personendaten).
 */
function hypetech_buchung_rest_katalog(): WP_REST_Response {
	global $wpdb;
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	$standorte = $wpdb->get_results( 'SELECT id, daten FROM `' . hypetech_buchung_tabelle( 'standorte' ) . '` WHERE aktiv = 1 ORDER BY sortierung, id', ARRAY_A );
	$typen     = $wpdb->get_results( 'SELECT t.id, t.standort_id, t.bild_id, t.daten, COUNT(b.id) AS boote FROM `' . hypetech_buchung_tabelle( 'bootstypen' ) . '` t JOIN `' . hypetech_buchung_tabelle( 'boote' ) . '` b ON b.typ_id = t.id AND b.aktiv = 1 WHERE t.aktiv = 1 GROUP BY t.id ORDER BY t.sortierung, t.id', ARRAY_A );
	$tarife    = $wpdb->get_results( 'SELECT id, typ_id, daten FROM `' . hypetech_buchung_tabelle( 'tarife' ) . '` WHERE aktiv = 1 ORDER BY sortierung, id', ARRAY_A );
	// phpcs:enable
	$einst = hypetech_buchung_einstellungen();
	$agb   = (string) $einst['agb_url'];
	if ( '' !== $agb && ! preg_match( '#^https?://#', $agb ) ) {
		$agb = home_url( $agb );
	}
	$aus = array(
		'standorte'       => array(),
		'bootstypen'      => array(),
		'token'           => hypetech_buchung_zeit_token(),
		'telefon_pflicht' => (bool) $einst['telefon_pflicht'],
		'anrede'          => 'du' === $einst['anrede'] ? 'du' : 'sie',
		'begriff'         => 'buchen' === $einst['begriff'] ? 'buchen' : 'reservieren',
		'adresse_pflicht' => (bool) $einst['adresse_pflicht'],
		'agb_url'         => '' === $agb ? '' : esc_url_raw( $agb ),
	);
	foreach ( $standorte as $z ) {
		$s                   = (array) json_decode( $z['daten'], true );
		$aus['standorte'][] = array(
			'id'          => (int) $z['id'],
			'name'        => $s['name'] ?? '',
			'adresse'     => $s['adresse'] ?? '',
			'zeitzone'    => $s['zeitzone'] ?? 'Europe/Berlin',
			'vorlauf_min' => (int) ( $s['vorlauf_min'] ?? 0 ),
			'vorlauf_max' => (int) ( $s['vorlauf_max'] ?? 0 ),
		);
	}
	foreach ( $typen as $z ) {
		$t      = (array) json_decode( $z['daten'], true );
		$liste  = array();
		foreach ( $tarife as $tz ) {
			if ( (int) $tz['typ_id'] && (int) $tz['typ_id'] !== (int) $z['id'] ) {
				continue;
			}
			$tarif   = (array) json_decode( $tz['daten'], true );
			$eintrag = array( 'id' => (int) $tz['id'], 'art' => $tarif['art'], 'name' => $tarif['name'] ?? '' );
			if ( 'slot' === $tarif['art'] ) {
				$eintrag += array( 'dauern' => $tarif['dauern'], 'raster' => $tarif['raster'], 'beliebt' => (int) ( $tarif['beliebt'] ?? 0 ) );
			} elseif ( 'mehrtag' === $tarif['art'] ) {
				$eintrag += array( 'tage_min' => $tarif['tage_min'], 'tage_max' => $tarif['tage_max'] );
			}
			$liste[] = $eintrag;
		}
		if ( ! $liste ) {
			continue;
		}
		$aus['bootstypen'][] = array(
			'id'            => (int) $z['id'],
			'standort'      => (int) $z['standort_id'],
			'name'          => $t['name'] ?? '',
			'beschreibung'  => $t['beschreibung'] ?? '',
			'bild'          => (int) $z['bild_id'] ? wp_get_attachment_image_url( (int) $z['bild_id'], 'large' ) : null,
			'personen_max'  => (int) ( $t['personen_max'] ?? 1 ),
			'fuehrerschein' => $t['fuehrerschein'] ?? 'nein',
			'tarife'        => $liste,
		);
	}
	return new WP_REST_Response( $aus );
}

/**
 * Verfügbarkeit: Monat (Tagesstatus), Tag (Angebote mit Preis) oder Mehrtag (von–bis frei?).
 */
function hypetech_buchung_rest_verfuegbarkeit( WP_REST_Request $r ): WP_REST_Response {
	if ( hypetech_buchung_limit( 'lesen', 300, 10 * MINUTE_IN_SECONDS ) ) {
		return hypetech_buchung_rest_fehler( new WP_Error( 'x', __( 'Zu viele Abfragen. Bitte kurz warten.', 'hypetech-buchung' ), array( 'code' => 'zu_viele' ) ) );
	}
	$monat = (string) $r['monat'];
	$datum = (string) $r['datum'];
	$jetzt = time();

	if ( '' !== (string) $r['von'] ) {
		return hypetech_buchung_rest_preis( $r );
	}
	if ( preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $monat ) ) {
		$schluessel = "m|{$r['typ']}|{$r['tarif']}|{$monat}|" . intdiv( $jetzt, HYPETECH_BUCHUNG_CACHE_S );
		$tage       = hypetech_buchung_cache(
			$schluessel,
			static function () use ( $r, $monat, $jetzt ) {
				$k0 = hypetech_buchung_kontext( (int) $r['typ'], (int) $r['tarif'] );
				if ( is_wp_error( $k0 ) ) {
					return $k0->get_error_data()['code'];
				}
				$von = hypetech_buchung_ts( $monat . '-01', 0, $k0['standort']['zeitzone'] );
				$k   = hypetech_buchung_lage( $r, $von, $von + 32 * HYPETECH_BUCHUNG_TAG_S );
				return hypetech_buchung_monat_status( $k['standort'], $k['typ'], $k['tarif'], $k['belegt'], $monat, $jetzt );
			}
		);
		return is_string( $tage ) ? hypetech_buchung_rest_fehler( $tage ) : new WP_REST_Response( array( 'monat' => $monat, 'tage' => $tage ) );
	}
	if ( hypetech_buchung_datum_gueltig( $datum ) ) {
		$schluessel = "d2|{$r['typ']}|{$r['tarif']}|{$datum}|" . intdiv( $jetzt, HYPETECH_BUCHUNG_CACHE_S );
		$angebote   = hypetech_buchung_cache(
			$schluessel,
			static function () use ( $r, $datum, $jetzt ) {
				$k0 = hypetech_buchung_kontext( (int) $r['typ'], (int) $r['tarif'] );
				if ( is_wp_error( $k0 ) ) {
					return $k0->get_error_data()['code'];
				}
				if ( 'mehrtag' === $k0['tarif']['art'] ) {
					return 'zeit';
				}
				$tz  = $k0['standort']['zeitzone'];
				$von = hypetech_buchung_ts( $datum, 0, $tz );
				$k   = hypetech_buchung_lage( $r, $von, $von + HYPETECH_BUCHUNG_TAG_S );
				$aus = array();
				foreach ( hypetech_buchung_tag_angebote( $k['standort'], $k['typ'], $k['tarif'], $k['belegt'], $datum, $jetzt ) as $a ) {
					$aus[] = array(
						'start' => $a['start'],
						'ende'  => $a['ende'],
						'dauer' => $a['dauer'],
						'von'   => hypetech_buchung_ortszeit( $a['start'], $tz )['zeit'],
						'bis'   => hypetech_buchung_ortszeit( $a['ende'], $tz )['zeit'],
						'frei'  => $a['frei'] > 0,
						'preis' => hypetech_buchung_preis_ausgabe( hypetech_buchung_preis( $k['tarif'], $k['standort'], $a ) ),
					);
				}
				// Tagesleiste für den Block: nur Stufen, keine Bootsanzahl.
				return array( 'angebote' => $aus, 'belegung' => hypetech_buchung_tag_belegung( $k['standort'], $k['belegt'], $datum, $jetzt ) );
			}
		);
		return is_string( $angebote ) ? hypetech_buchung_rest_fehler( $angebote ) : new WP_REST_Response( array( 'datum' => $datum ) + $angebote );
	}
	return hypetech_buchung_rest_fehler( 'zeit', 400 );
}

/**
 * Preis und Verfügbarkeit genau einer Wahl (für die Zusammenfassung und für Mehrtagesmieten).
 */
function hypetech_buchung_rest_preis( WP_REST_Request $r ): WP_REST_Response {
	if ( hypetech_buchung_limit( 'lesen', 300, 10 * MINUTE_IN_SECONDS ) ) {
		return hypetech_buchung_rest_fehler( new WP_Error( 'x', __( 'Zu viele Abfragen. Bitte kurz warten.', 'hypetech-buchung' ), array( 'code' => 'zu_viele' ) ) );
	}
	$k0 = hypetech_buchung_kontext( (int) $r['typ'], (int) $r['tarif'] );
	if ( is_wp_error( $k0 ) ) {
		return hypetech_buchung_rest_fehler( $k0 );
	}
	$kand = hypetech_buchung_kandidat_finden( $k0['standort'], $k0['tarif'], hypetech_buchung_wahl( $r ) );
	if ( is_wp_error( $kand ) ) {
		return hypetech_buchung_rest_fehler( $kand );
	}
	$k   = hypetech_buchung_lage( $r, $kand['start'], $kand['ende'] );
	$p   = hypetech_buchung_pruefen( $k['standort'], $k['typ'], $k['belegt'], $kand, time() );
	$tz  = $k['standort']['zeitzone'];
	return new WP_REST_Response(
		array(
			'start' => $kand['start'],
			'ende'  => $kand['ende'],
			'von'   => hypetech_buchung_ortszeit( $kand['start'], $tz ),
			'bis'   => hypetech_buchung_ortszeit( $kand['ende'], $tz ),
			'frei'  => is_array( $p ),
			'grund' => is_array( $p ) ? null : $p,
			'preis' => hypetech_buchung_preis_ausgabe( hypetech_buchung_preis( $k['tarif'], $k['standort'], $kand ) ),
		)
	);
}

/**
 * Die Zeitwahl aus einer Anfrage (start+dauer oder von+bis).
 */
function hypetech_buchung_wahl( WP_REST_Request $r ): array {
	return array(
		'start' => (int) $r['start'],
		'dauer' => (int) $r['dauer'],
		'von'   => (string) $r['von'],
		'bis'   => (string) $r['bis'],
	);
}

/**
 * Reservierungsanfrage.
 */
function hypetech_buchung_rest_anfrage( WP_REST_Request $r ): WP_REST_Response {
	// Honeypot: Bots füllen das versteckte Feld – so tun, als hätte es geklappt.
	if ( '' !== trim( (string) $r['website'] ) ) {
		return new WP_REST_Response( array( 'ok' => true, 'status' => 'angefragt' ), 201 );
	}
	if ( ! hypetech_buchung_zeit_token_ok( (string) $r['_ht'] ) ) {
		return hypetech_buchung_rest_fehler( new WP_Error( 'x', __( 'Die Anfrage wurde zu schnell abgeschickt oder die Seite war zu lange offen. Bitte noch einmal versuchen.', 'hypetech-buchung' ), array( 'code' => 'token' ) ), 400 );
	}
	if ( hypetech_buchung_limit( 'anfrage', 5, 10 * MINUTE_IN_SECONDS ) ) {
		return hypetech_buchung_rest_fehler( new WP_Error( 'x', __( 'Zu viele Anfragen in kurzer Zeit. Bitte später noch einmal versuchen oder anrufen.', 'hypetech-buchung' ), array( 'code' => 'zu_viele' ) ) );
	}
	$mail = sanitize_email( (string) $r['mail'] );
	if ( $mail && hypetech_buchung_offene_anfragen( $mail ) >= (int) hypetech_buchung_einstellungen()['max_offen'] ) {
		return hypetech_buchung_rest_fehler( new WP_Error( 'x', __( 'Für diese Mailadresse sind schon mehrere Anfragen offen. Bitte warten Sie auf die Antwort des Verleihs.', 'hypetech-buchung' ), array( 'code' => 'zu_viele' ) ) );
	}
	$e = hypetech_buchung_wahl( $r ) + array(
		'typ'       => (int) $r['typ'],
		'tarif'     => (int) $r['tarif'],
		'personen'  => (int) $r['personen'],
		'name'      => (string) $r['name'],
		'mail'      => $mail,
		'telefon'   => (string) $r['telefon'],
		'strasse'   => (string) $r['strasse'],
		'plz'       => (string) $r['plz'],
		'ort'       => (string) $r['ort'],
		'agb'       => rest_sanitize_boolean( $r['agb'] ),
		'anmerkung' => (string) $r['anmerkung'],
		'sprache'   => (string) $r['sprache'],
		'durch'     => 'kunde',
	);
	$b = hypetech_buchung_anlegen( $e );
	if ( is_wp_error( $b ) ) {
		return hypetech_buchung_rest_fehler( $b );
	}
	$zeile = hypetech_buchung_laden( $b['id'] );
	return new WP_REST_Response( array( 'ok' => true, 'token' => $b['token'], 'link' => hypetech_buchung_link( 'kunde', $b['token'] ) ) + hypetech_buchung_ansicht( $zeile, false ), 201 );
}

/**
 * Offene Anfragen einer Mailadresse (Spam-Bremse).
 */
function hypetech_buchung_offene_anfragen( string $mail ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . hypetech_buchung_tabelle( 'buchungen' ) . "` WHERE mail = %s AND status = 'angefragt' AND ende > %d", $mail, time() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
}

// --- Links aus den Mails -------------------------------------------------------------------------

/**
 * Darstellung einer Buchung. Kontaktdaten nur für den Betreiber.
 */
function hypetech_buchung_ansicht( array $b, bool $betreiber ): array {
	global $wpdb;
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	$standort = (array) json_decode( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT daten FROM `' . hypetech_buchung_tabelle( 'standorte' ) . '` WHERE id = %d', $b['standort_id'] ) ), true );
	$typ      = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM `' . hypetech_buchung_tabelle( 'bootstypen' ) . '` WHERE id = %d', $b['typ_id'] ) );
	$boot     = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM `' . hypetech_buchung_tabelle( 'boote' ) . '` WHERE id = %d', $b['boot_id'] ) );
	// phpcs:enable
	$tz    = $standort['zeitzone'] ?? 'Europe/Berlin';
	$jetzt = time();
	$storno_h = (int) hypetech_buchung_einstellungen()['storno_h'];
	$aus   = array(
		'nummer'   => $b['nummer'],
		'status'   => $b['status'],
		'start'    => $b['start'],
		'ende'     => $b['ende'],
		'von'      => hypetech_buchung_ortszeit( $b['start'], $tz ),
		'bis'      => hypetech_buchung_ortszeit( $b['ende'], $tz ),
		'bootstyp' => $typ,
		'standort' => array( 'name' => $standort['name'] ?? '', 'adresse' => $standort['adresse'] ?? '' ),
		'personen' => $b['personen'],
		'preis'    => hypetech_buchung_preis_ausgabe( array( 'summe' => $b['preis'], 'posten' => $b['preis_posten'] ) ),
	);
	if ( $betreiber ) {
		$aktionen = array();
		foreach ( array( 'bestaetigen' => 'bestaetigt', 'ablehnen' => 'abgelehnt' ) as $aktion => $neu ) {
			if ( true === hypetech_buchung_uebergang( $b, $neu, 'betreiber-link', $jetzt, $storno_h ) ) {
				$aktionen[] = $aktion;
			}
		}
		$aus += array(
			'boot'      => $boot,
			'name'      => $b['name'],
			'mail'      => $b['mail'],
			'telefon'   => $b['telefon'],
			'adresse'   => hypetech_buchung_adresse_text( $b ),
			'anmerkung' => (string) $b['anmerkung'],
			'aktionen'  => $aktionen,
		);
	} else {
		$storno             = true === hypetech_buchung_uebergang( $b, 'storniert', 'kunde', $jetzt, $storno_h );
		$aus['stornierbar'] = $storno;
		$aus['storno_bis']  = 'bestaetigt' === $b['status'] ? $b['start'] - $storno_h * 3600 : $b['start'];
	}
	return $aus;
}

/**
 * Kundenlink: ansehen (GET) oder stornieren (POST aktion=stornieren).
 */
function hypetech_buchung_rest_kunde( WP_REST_Request $r ): WP_REST_Response {
	if ( hypetech_buchung_limit( 'link', 30, 10 * MINUTE_IN_SECONDS ) ) {
		return hypetech_buchung_rest_fehler( new WP_Error( 'x', __( 'Zu viele Abfragen. Bitte kurz warten.', 'hypetech-buchung' ), array( 'code' => 'zu_viele' ) ) );
	}
	$b = hypetech_buchung_per_kundentoken( (string) $r['token'] );
	if ( ! $b ) {
		return hypetech_buchung_rest_fehler( 'unbekannt' );
	}
	if ( 'POST' === $r->get_method() ) {
		if ( 'stornieren' !== $r['aktion'] ) {
			return hypetech_buchung_rest_fehler( 'status', 400 );
		}
		$ok = hypetech_buchung_status_setzen( $b['id'], 'storniert', 'kunde' );
		if ( is_wp_error( $ok ) ) {
			return hypetech_buchung_rest_fehler( $ok );
		}
		$b = hypetech_buchung_laden( $b['id'] );
	}
	return new WP_REST_Response( array( 'ok' => true ) + hypetech_buchung_ansicht( $b, false ) );
}

/**
 * Betreiberlink: ansehen (GET) oder entscheiden (POST aktion=bestaetigen|ablehnen, text).
 */
function hypetech_buchung_rest_betreiber( WP_REST_Request $r ): WP_REST_Response {
	if ( hypetech_buchung_limit( 'link', 30, 10 * MINUTE_IN_SECONDS ) ) {
		return hypetech_buchung_rest_fehler( new WP_Error( 'x', __( 'Zu viele Abfragen. Bitte kurz warten.', 'hypetech-buchung' ), array( 'code' => 'zu_viele' ) ) );
	}
	$b = hypetech_buchung_per_betreibertoken( (string) $r['token'] );
	if ( ! $b ) {
		return hypetech_buchung_rest_fehler( new WP_Error( 'x', __( 'Dieser Link ist ungültig oder abgelaufen. Bitte im Backend entscheiden.', 'hypetech-buchung' ), array( 'code' => 'unbekannt' ) ) );
	}
	if ( 'POST' === $r->get_method() ) {
		$neu = array( 'bestaetigen' => 'bestaetigt', 'ablehnen' => 'abgelehnt' )[ (string) $r['aktion'] ] ?? '';
		if ( ! $neu ) {
			return hypetech_buchung_rest_fehler( 'status', 400 );
		}
		$ok = hypetech_buchung_status_setzen( $b['id'], $neu, 'betreiber-link', mb_substr( (string) $r['text'], 0, 2000 ) );
		if ( is_wp_error( $ok ) ) {
			return hypetech_buchung_rest_fehler( $ok );
		}
		$b = hypetech_buchung_laden( $b['id'] );
	}
	return new WP_REST_Response( array( 'ok' => true ) + hypetech_buchung_ansicht( $b, true ) );
}
