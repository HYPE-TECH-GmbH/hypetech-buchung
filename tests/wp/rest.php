<?php
/**
 * Integrationstest der REST-Schnittstelle (wie tests/wp/buchungen.php, gleiche Testdaten):
 *   npm run wp -- eval-file wp-content/plugins/hypetech-buchung/tests/wp/rest.php
 * Räumt seine Buchungen und Rate-Limit-Zähler am Ende auf.
 *
 * @package HypetechBuchung
 */

// phpcs:disable -- Testskript, kein Plugin-Code.

global $wpdb;
$GLOBALS['fehler'] = 0;
$GLOBALS['anzahl'] = 0;
function pruefe( $ist, $soll, string $titel ): void {
	$GLOBALS['anzahl']++;
	if ( $ist !== $soll ) {
		$GLOBALS['fehler']++;
		echo "FEHLER {$titel}:\n  ist      " . wp_json_encode( $ist, JSON_UNESCAPED_UNICODE ) . "\n  erwartet " . wp_json_encode( $soll, JSON_UNESCAPED_UNICODE ) . "\n";
	}
}
function rufe( string $methode, string $pfad, array $daten = array() ): array {
	$r = new WP_REST_Request( $methode, '/hypetech-buchung/v1' . $pfad );
	if ( 'GET' === $methode ) {
		$r->set_query_params( $daten );
	} else {
		$r->set_body_params( $daten );
	}
	$a = rest_do_request( $r );
	return array( $a->get_status(), $a->get_data() );
}
$limits_leeren = static function (): void {
	foreach ( array( 'anfrage', 'lesen', 'link' ) as $topf ) {
		delete_transient( hypetech_ip_key( 'buchung_' . $topf ) );
	}
};
$limits_leeren();

// Katalog.
require __DIR__ . '/testdaten.php';
list( $s, $k ) = rufe( 'GET', '/katalog' );
pruefe( $s, 200, 'katalog 200' );
$typ   = current( array_filter( $k['bootstypen'] ?? array(), static fn( $t ) => $t['id'] === $GLOBALS['htb_test']['typ'] ) ) ?: array();
$tarif = $typ['tarife'][0] ?? array();
pruefe( array( in_array( $GLOBALS['htb_test']['standort'], array_column( $k['standorte'], 'id' ), true ), $typ['personen_max'] ?? 0, $tarif['art'] ?? '', $tarif['dauern'] ?? array() ), array( true, 10, 'slot', array( 120, 180, 240, 300, 360, 420, 480 ) ), 'katalog: Standort, Bootstyp, Tarif' );
pruefe( (bool) preg_match( '/^\d+\.[0-9a-f]{20}$/', $k['token'] ?? '' ), true, 'katalog: Zeit-Token' );
pruefe( false === strpos( wp_json_encode( $k ), '"boote"' ), true, 'katalog verrät keine Bootsanzahl' );
$q = array( 'typ' => $typ['id'], 'tarif' => $tarif['id'] );

// Testtag wie in buchungen.php.
$kontext = hypetech_buchung_kontext( $typ['id'], $tarif['id'] );
$datum   = '';
for ( $i = 30; $i < 170 && ! $datum; $i++ ) {
	$d = wp_date( 'Y-m-d', time() + $i * DAY_IN_SECONDS );
	if ( 'di' === hypetech_buchung_wochentag( $d ) && hypetech_buchung_tag_fenster( $kontext['standort'], $d ) ) {
		$datum = $d;
	}
}
$um = static fn( string $uhr ) => hypetech_buchung_ts( $datum, hypetech_buchung_minuten( $uhr ), 'Europe/Berlin' );
$tb = hypetech_buchung_tabelle( 'buchungen' );
if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$tb}` WHERE start >= %d AND start < %d", $um( '00:00' ), $um( '23:59' ) ) ) ) {
	echo "Am Testtag {$datum} gibt es schon Buchungen – Test abgebrochen.\n";
	exit( 1 );
}

// Verfügbarkeit.
list( $s, $m ) = rufe( 'GET', '/verfuegbarkeit', $q + array( 'monat' => substr( $datum, 0, 7 ) ) );
pruefe( array( $s, $m['tage'][ $datum ] ?? '' ), array( 200, 'frei' ), 'Monat: Testtag frei' );
list( $s, $t ) = rufe( 'GET', '/verfuegbarkeit', $q + array( 'datum' => $datum ) );
$erstes = $t['angebote'][0] ?? array();
pruefe( array( $s, count( $t['angebote'] ?? array() ), $erstes['von'] ?? '', $erstes['bis'] ?? '', $erstes['frei'] ?? null, $erstes['preis']['text'] ?? '' ), array( 200, 28, '10:00', '12:00', true, '180 €' ), 'Tag: 28 Angebote, erstes 10–12 Uhr frei, 180 €' );
pruefe( rufe( 'GET', '/verfuegbarkeit', $q + array( 'datum' => 'gestern' ) )[0], 400, 'Tag ungültig' );
pruefe( rufe( 'GET', '/verfuegbarkeit', array( 'typ' => $typ['id'], 'tarif' => 999999, 'datum' => $datum ) )[1]['code'] ?? '', 'stammdaten', 'Tarif unbekannt' );
list( $s, $p ) = rufe( 'GET', '/preis', $q + array( 'start' => $um( '10:00' ), 'dauer' => 180 ) );
pruefe( array( $s, $p['frei'], $p['preis']['summe'], $p['bis']['zeit'] ), array( 200, true, 26500, '13:00' ), 'Preis 3 h = 265 €' );
pruefe( rufe( 'GET', '/preis', $q + array( 'start' => $um( '10:00' ), 'dauer' => 600 ) )[1]['code'] ?? '', 'zeit', 'Preis: Dauer nicht im Angebot' );

// Anfrage.
$alt     = hypetech_buchung_zeit_token( time() - 10 );
$anfrage = $q + array( 'start' => $um( '10:00' ), 'dauer' => 120, 'personen' => 4, 'name' => 'Rest Test', 'mail' => 'rest-1@example.org', '_ht' => $alt, 'sprache' => 'de' );
pruefe( rufe( 'POST', '/anfrage', array( '_ht' => hypetech_buchung_zeit_token() ) + $anfrage )[1]['code'] ?? '', 'token', 'zu schnell abgeschickt' );
pruefe( rufe( 'POST', '/anfrage', array( '_ht' => hypetech_buchung_zeit_token( time() - 50000 ) ) + $anfrage )[1]['code'] ?? '', 'token', 'Seite zu lange offen' );
pruefe( rufe( 'POST', '/anfrage', array( '_ht' => '123.abc' ) + $anfrage )[1]['code'] ?? '', 'token', 'Zeit-Token gefälscht' );
list( $s, $h ) = rufe( 'POST', '/anfrage', array( 'website' => 'spam' ) + $anfrage );
pruefe( array( $s, isset( $h['token'] ) ), array( 201, false ), 'Honeypot: scheinbar ok, nichts angelegt' );
list( $s, $a ) = rufe( 'POST', '/anfrage', $anfrage );
pruefe( array( $s, $a['status'] ?? '', (bool) preg_match( '/^\d+-[0-9a-f]{32}$/', $a['token'] ?? '' ), $a['stornierbar'] ?? null, $a['von']['zeit'] ?? '', isset( $a['mail'] ) ), array( 201, 'angefragt', true, true, '10:00', false ), 'Anfrage angelegt, Kundenansicht ohne Mail' );
pruefe( $a['link'] ?? '', hypetech_buchung_link( 'kunde', $a['token'] ?? '' ), 'Antwort enthält den Kundenlink' );
$limits_leeren();
for ( $i = 2; $i <= 4; $i++ ) {
	rufe( 'POST', '/anfrage', array( 'mail' => "rest-{$i}@example.org" ) + $anfrage );
}
list( $s, $t ) = rufe( 'GET', '/verfuegbarkeit', $q + array( 'datum' => $datum ) );
pruefe( $t['angebote'][0]['frei'] ?? null, false, 'Cache nach Buchung verworfen: 10:00 belegt' );
list( $s, $v ) = rufe( 'POST', '/anfrage', array( 'mail' => 'rest-5@example.org' ) + $anfrage );
pruefe( array( $s, $v['code'] ?? '' ), array( 409, 'voll' ), 'fünfte Anfrage: voll (409)' );
list( $s, $v ) = rufe( 'POST', '/anfrage', array( 'mail' => 'rest-5@example.org', 'start' => $um( '14:00' ) ) + $anfrage );
pruefe( $s, 201, 'fünfte Anfrage im Zeitfenster noch erlaubt' );
list( $s, $v ) = rufe( 'POST', '/anfrage', array( 'mail' => 'rest-6@example.org', 'start' => $um( '16:00' ) ) + $anfrage );
pruefe( array( $s, $v['code'] ?? '' ), array( 429, 'zu_viele' ), 'Rate-Limit je IP (5 in 10 min)' );
$limits_leeren();
foreach ( array( '13:00', '14:00' ) as $uhr ) {
	rufe( 'POST', '/anfrage', array( 'start' => $um( $uhr ) ) + $anfrage );
}
list( $s, $v ) = rufe( 'POST', '/anfrage', array( 'start' => $um( '15:00' ) ) + $anfrage );
pruefe( array( $s, $v['code'] ?? '' ), array( 429, 'zu_viele' ), 'höchstens 3 offene Anfragen je Mail' );
$limits_leeren();

// Kundenlink.
list( $s, $kd ) = rufe( 'GET', '/kunde/' . $a['token'] );
pruefe( array( $s, $kd['nummer'], $kd['bootstyp'] !== '', isset( $kd['name'] ), isset( $kd['boot'] ) ), array( 200, $a['nummer'], true, false, false ), 'Kundenansicht ohne Kontaktdaten und Boot' );
pruefe( rufe( 'GET', '/kunde/1-' . str_repeat( 'a', 32 ) )[0], 404, 'unbekannter Kundentoken' );
pruefe( rufe( 'POST', '/kunde/' . $a['token'], array( 'aktion' => 'loeschen' ) )[0], 400, 'unbekannte Aktion' );

// Betreiberlink.
$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$tb}` WHERE nummer = %s", $a['nummer'] ) );
$bt = hypetech_buchung_betreiber_token_fuer( hypetech_buchung_laden( $id ) );
list( $s, $be ) = rufe( 'GET', '/betreiber/' . $bt );
pruefe( array( $s, $be['mail'] ?? '', $be['aktionen'] ?? array(), $be['status'] ), array( 200, 'rest-1@example.org', array( 'bestaetigen', 'ablehnen' ), 'angefragt' ), 'Betreiberansicht mit Kontakt, GET ändert nichts' );
pruefe( rufe( 'GET', '/betreiber/' . $id . '.1.' . str_repeat( '0', 32 ) )[0], 404, 'Betreiber-Token falsch' );
list( $s, $be ) = rufe( 'POST', '/betreiber/' . $bt, array( 'aktion' => 'bestaetigen' ) );
pruefe( array( $s, $be['status'], $be['aktionen'] ), array( 200, 'bestaetigt', array() ), 'per Link bestätigt' );
pruefe( rufe( 'POST', '/betreiber/' . $bt, array( 'aktion' => 'ablehnen' ) )[1]['code'] ?? '', 'status', 'nach Bestätigung nicht mehr ablehnbar' );
list( $s, $kd ) = rufe( 'POST', '/kunde/' . $a['token'], array( 'aktion' => 'stornieren' ) );
pruefe( array( $s, $kd['status'], $kd['stornierbar'] ), array( 200, 'storniert', false ), 'Kunde storniert per Link' );

// Block: nur der Rahmen mit REST-Adresse, kein Zeit-Token und keine Verfügbarkeit im HTML (Seiten-Cache).
$html = render_block( array( 'blockName' => 'hypetech/buchung', 'attrs' => array( 'bootstyp' => 7, 'privacyUrl' => '/ds/' ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );
pruefe(
	array(
		str_contains( $html, 'data-rest="' . esc_attr( esc_url_raw( rest_url( 'hypetech-buchung/v1/' ) ) ) . '"' ),
		str_contains( $html, 'data-bootstyp="7"' ),
		str_contains( $html, 'data-datenschutz="' . esc_attr( home_url( '/ds/' ) ) . '"' ),
		str_contains( $html, 'htb__ohne-js' ),
		(bool) preg_match( '/\d{10}\.[0-9a-f]{20}/', $html ),
	),
	array( true, true, true, true, false ),
	'Block-Ausgabe'
);
pruefe( wp_script_is( 'hypetech-buchung-view-script', 'enqueued' ), true, 'Block lädt view.js' );

// Aufräumen.
$ids = array_map( 'intval', $wpdb->get_col( "SELECT id FROM `{$tb}` WHERE mail LIKE 'rest-%@example.org'" ) );
if ( $ids ) {
	$in = implode( ',', $ids );
	$wpdb->query( "DELETE FROM `{$tb}` WHERE id IN ($in)" );
	$wpdb->query( 'DELETE FROM `' . hypetech_buchung_tabelle( 'protokoll' ) . "` WHERE buchung_id IN ($in)" );
}
$limits_leeren();
hypetech_buchung_cache_leeren();

$fehler = $GLOBALS['fehler'];
$anzahl = $GLOBALS['anzahl'];
echo $fehler ? "{$fehler} von {$anzahl} REST-Prüfungen fehlgeschlagen (Testtag {$datum}).\n" : "{$anzahl} REST-Prüfungen bestanden (Testtag {$datum}).\n";
exit( $fehler ? 1 : 0 );
