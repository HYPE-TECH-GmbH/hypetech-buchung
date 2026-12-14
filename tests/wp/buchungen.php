<?php
/**
 * Integrationstest in einer echten WordPress-Umgebung (wp-env eines Kundenprojekts mit site.json → buchung):
 *   npm run wp -- eval-file wp-content/plugins/hypetech-buchung/tests/wp/buchungen.php
 *
 * Erwartet die Testdaten des ersten Kunden: Bootstyp „e-boot-7m“ mit 4 Booten, Tarif „stunden“
 * (Slots, Raster 60, 2–8 h), Öffnung 10–18 Uhr in der Saison, 15 min Puffer. Legt Buchungen an einem Tag
 * in der Zukunft an und löscht am Ende alles, was es angelegt hat.
 *
 * @package HypetechBuchung
 */

// phpcs:disable -- Testskript, kein Plugin-Code.

global $wpdb;
$GLOBALS["fehler"] = 0;
$GLOBALS["anzahl"] = 0;
$ids    = array();
function pruefe( $ist, $soll, string $titel ): void {
	global $fehler, $anzahl;
	$anzahl++;
	if ( $ist !== $soll ) {
		$fehler++;
		echo "FEHLER {$titel}:\n  ist      " . wp_json_encode( $ist, JSON_UNESCAPED_UNICODE ) . "\n  erwartet " . wp_json_encode( $soll, JSON_UNESCAPED_UNICODE ) . "\n";
	}
}
$code = static fn( $r ) => is_wp_error( $r ) ? $r->get_error_data()['code'] : 'ok';

$typ   = (int) $wpdb->get_var( "SELECT id FROM `" . hypetech_buchung_tabelle( 'bootstypen' ) . "` WHERE schluessel = 'e-boot-7m'" );
$tarif = (int) $wpdb->get_var( "SELECT id FROM `" . hypetech_buchung_tabelle( 'tarife' ) . "` WHERE schluessel = 'stunden'" );
$boote = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM `' . hypetech_buchung_tabelle( 'boote' ) . '` WHERE typ_id = %d ORDER BY sortierung, id', $typ ) ) );
if ( ! $typ || ! $tarif || 4 !== count( $boote ) ) {
	echo "Testdaten fehlen (npm run import im Kundenprojekt).\n";
	exit( 1 );
}

// Ein Dienstag in der Saison, innerhalb des Vorlaufs (180 Tage) – ab „heute + 30 Tage“ gesucht.
$tz    = 'Europe/Berlin';
$kontext = hypetech_buchung_kontext( $typ, $tarif );
$datum = '';
for ( $i = 30; $i < 170 && ! $datum; $i++ ) {
	$d = wp_date( 'Y-m-d', time() + $i * DAY_IN_SECONDS );
	if ( 'di' === hypetech_buchung_wochentag( $d ) && hypetech_buchung_tag_fenster( $kontext['standort'], $d ) ) {
		$datum = $d;
	}
}
if ( ! $datum ) {
	echo "Kein geöffneter Testtag in den nächsten 170 Tagen.\n";
	exit( 1 );
}
$um = static fn( string $uhr ) => hypetech_buchung_ts( $datum, hypetech_buchung_minuten( $uhr ), $tz );
$tb = hypetech_buchung_tabelle( 'buchungen' );
$belegt_vorher = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$tb}` WHERE start >= %d AND start < %d", $um( '00:00' ), $um( '23:59' ) ) );
if ( $belegt_vorher ) {
	echo "Am Testtag {$datum} gibt es schon Buchungen – Test abgebrochen.\n";
	exit( 1 );
}

$haken = array( 'neu' => 0, 'status' => 0, 'geaendert' => 0 );
add_action( 'hypetech_buchung_neu', static function () use ( &$haken ) { $haken['neu']++; } );
add_action( 'hypetech_buchung_status', static function () use ( &$haken ) { $haken['status']++; } );
add_action( 'hypetech_buchung_geaendert', static function () use ( &$haken ) { $haken['geaendert']++; } );

$basis = array( 'typ' => $typ, 'tarif' => $tarif, 'dauer' => 120, 'personen' => 4, 'name' => 'Test Person', 'mail' => 'test@example.org', 'telefon' => '0123', 'anmerkung' => 'Testlauf' );
$buche = static function ( array $mehr ) use ( $basis, &$ids ) {
	$r = hypetech_buchung_anlegen( $mehr + $basis );
	if ( is_array( $r ) ) {
		$ids[] = $r['id'];
	}
	return $r;
};

// Anlegen und Nummer.
$a = $buche( array( 'start' => $um( '10:00' ) ) );
pruefe( $code( $a ), 'ok', 'Anfrage 10:00 angelegt' );
pruefe( (bool) preg_match( '/^B-\d{4}-\d{4,}$/', $a['nummer'] ?? '' ), true, 'Buchungsnummer B-JJJJ-NNNN' );
pruefe( array( $a['boot'] ?? 0, $a['preis'] ?? 0 ), array( $boote[0], 18000 ), 'erstes Boot, 180 €' );
$zeile = hypetech_buchung_laden( $a['id'] );
pruefe( array( $zeile['status'], $zeile['puffer_vor'], $zeile['puffer_nach'], $zeile['quelle'] ), array( 'angefragt', 0, 900, 'web' ), 'Status, Puffer in Sekunden, Quelle' );
pruefe( hypetech_buchung_per_kundentoken( $a['token'] )['id'] ?? 0, $a['id'], 'Kundentoken findet die Buchung' );
pruefe( hypetech_buchung_per_kundentoken( strrev( $a['token'] ) ), null, 'falscher Kundentoken' );
pruefe( strlen( $zeile['token_hash'] ) === 64 && false === strpos( $zeile['token_hash'], $a['token'] ), true, 'nur Hash gespeichert' );

// Alle vier Boote, dann voll.
$weitere = array();
for ( $i = 0; $i < 4; $i++ ) {
	$weitere[] = $code( $buche( array( 'start' => $um( '10:00' ) ) ) );
}
pruefe( $weitere, array( 'ok', 'ok', 'ok', 'voll' ), 'vier Boote, dann voll' );
pruefe( $code( $buche( array( 'start' => $um( '11:00' ) ) ) ), 'voll', '11:00 überschneidet alle' );
pruefe( $code( $buche( array( 'start' => $um( '12:00' ) ) ) ), 'voll', '12:00 liegt im Puffer (bis 12:15)' );

// Ungültige Eingaben.
pruefe( $code( $buche( array( 'start' => $um( '13:00' ), 'dauer' => 150 ) ) ), 'zeit', 'Dauer nicht im Angebot' );
pruefe( $code( $buche( array( 'start' => $um( '13:30' ) ) ) ), 'zeit', 'Startzeit nicht im Raster' );
pruefe( $code( $buche( array( 'start' => $um( '09:00' ) ) ) ), 'zeit', 'vor Öffnung' );
pruefe( $code( $buche( array( 'start' => hypetech_buchung_ts( substr( $datum, 0, 4 ) + 1 . '-01-12', 600, $tz ) ) ) ), 'geschlossen', 'außerhalb der Saison' );
pruefe( $code( $buche( array( 'start' => $um( '13:00' ), 'personen' => 11 ) ) ), 'personen', 'zu viele Personen' );
pruefe( $code( $buche( array( 'start' => $um( '13:00' ), 'mail' => 'kaputt' ) ) ), 'kontakt', 'Mail ungültig' );
$dreizehn = $buche( array( 'start' => $um( '13:00' ), 'boot' => $boote[0] ) );
pruefe( $code( $dreizehn ), 'ok', 'Kunde kann kein Boot wählen (wird ignoriert)' );
pruefe( $code( hypetech_buchung_anlegen( array( 'typ' => $typ, 'tarif' => 999999 ) + $basis + array( 'start' => $um( '13:00' ) ) ) ), 'stammdaten', 'unbekannter Tarif' );
pruefe( $code( $buche( array( 'start' => time() + 1800 - ( time() % 3600 ) ) ) ) !== 'ok', true, 'kurzfristig nicht buchbar' );

// Status.
pruefe( hypetech_buchung_status_setzen( $a['id'], 'bestaetigt', 'kunde' )->get_error_data()['code'], 'rolle', 'Kunde kann nicht bestätigen' );
pruefe( hypetech_buchung_status_setzen( $a['id'], 'bestaetigt', 'nutzer:1' ), true, 'Betreiber bestätigt' );
pruefe( hypetech_buchung_laden( $a['id'] )['entschieden'] > 0, true, 'Entscheidungszeit gesetzt' );
pruefe( $code( hypetech_buchung_status_setzen( $a['id'], 'bestaetigt', 'nutzer:1' ) ), 'status', 'zweimal bestätigen' );
pruefe( hypetech_buchung_status_setzen( $a['id'], 'storniert', 'kunde' ), true, 'Kunde storniert (lange vor Beginn)' );
$neu = $buche( array( 'start' => $um( '10:00' ) ) );
pruefe( array( $code( $neu ), $neu['boot'] ?? 0 ), array( 'ok', $boote[0] ), 'stornierte Zeit wieder frei, gleiches Boot' );

// Betreiber-Link.
$b  = hypetech_buchung_laden( $neu['id'] );
$bt = hypetech_buchung_betreiber_token_fuer( $b );
pruefe( hypetech_buchung_per_betreibertoken( $bt )['id'] ?? 0, $neu['id'], 'Betreiber-Token gültig' );
pruefe( hypetech_buchung_per_betreibertoken( substr( $bt, 0, -1 ) . ( 'a' === substr( $bt, -1 ) ? 'b' : 'a' ) ), null, 'Betreiber-Token manipuliert' );
pruefe( hypetech_buchung_status_setzen( $neu['id'], 'abgelehnt', 'betreiber-link', 'Leider schon vergeben' ), true, 'Ablehnen per Link' );

// Umbuchen.
$x = $buche( array( 'start' => $um( '14:00' ) ) );
$y = $buche( array( 'start' => $um( '14:00' ) ) );
pruefe( array( $code( $x ), $code( $y ) ), array( 'ok', 'ok' ), 'zwei Buchungen 14:00' );
pruefe( $code( hypetech_buchung_umbuchen( $x['id'], $y['boot'], 'nutzer:1' ) ), 'belegt', 'Umbuchen auf belegtes Boot' );
$frei = array_values( array_diff( $boote, array( $x['boot'], $y['boot'], $dreizehn['boot'] ) ) )[0];
pruefe( hypetech_buchung_umbuchen( $x['id'], $frei, 'nutzer:1' ), true, 'Umbuchen auf freies Boot' );
pruefe( hypetech_buchung_laden( $x['id'] )['boot_id'], $frei, 'Boot geändert' );
pruefe( $code( hypetech_buchung_umbuchen( $x['id'], $boote[0], 'kunde' ) ), 'rolle', 'Kunde kann nicht umbuchen' );

// Sperrzeit für den ganzen Standort.
$ts = hypetech_buchung_tabelle( 'sperrzeiten' );
$wpdb->insert( $ts, array( 'standort_id' => $kontext['standort']['id'], 'start' => $um( '16:00' ), 'ende' => $um( '18:00' ), 'grund' => 'Test' ) );
$sperre = (int) $wpdb->insert_id;
pruefe( $code( $buche( array( 'start' => $um( '16:00' ) ) ) ), 'voll', 'Sperrzeit Standort blockiert alle Boote' );
$wpdb->delete( $ts, array( 'id' => $sperre ) );

// Betreiber: telefonische Buchung ohne Mail, sofort bestätigt, festes Boot.
$t = $buche( array( 'start' => $um( '16:00' ), 'mail' => '', 'durch' => 'nutzer:1', 'status' => 'bestaetigt', 'boot' => $dreizehn['boot'] ) );
pruefe( $code( $t ), 'ok', 'Betreiber legt ohne Mail an' );
$tz_zeile = hypetech_buchung_laden( $t['id'] );
pruefe( array( $tz_zeile['status'], $tz_zeile['boot_id'], $tz_zeile['quelle'] ), array( 'bestaetigt', $dreizehn['boot'], 'backend' ), 'bestätigt, festes Boot, Quelle backend' );
pruefe( $code( $buche( array( 'start' => $um( '16:00' ), 'durch' => 'nutzer:1', 'boot' => $dreizehn['boot'] ) ) ), 'belegt', 'festes Boot belegt' );

// Protokoll und Haken.
$tp  = hypetech_buchung_tabelle( 'protokoll' );
$in  = implode( ',', array_map( 'intval', $ids ) );
$pro = $wpdb->get_results( "SELECT aktion, durch, info FROM `{$tp}` WHERE buchung_id IN ($in)", ARRAY_A );
$txt = wp_json_encode( $pro, JSON_UNESCAPED_UNICODE );
pruefe( false === strpos( $txt, 'Test Person' ) && false === strpos( $txt, 'example.org' ) && false === strpos( $txt, 'Leider' ), true, 'Protokoll ohne personenbezogene Daten' );
pruefe( in_array( 'umgebucht', array_column( $pro, 'aktion' ), true ), true, 'Umbuchung protokolliert' );
pruefe( array( $haken['neu'], $haken['status'] ), array( count( $ids ), 3 ), 'Haken neu/status ausgelöst' );

// Aufräumen.
$wpdb->query( "DELETE FROM `{$tb}` WHERE id IN ($in)" );
$wpdb->query( "DELETE FROM `{$tp}` WHERE buchung_id IN ($in)" );

$fehler = $GLOBALS["fehler"]; $anzahl = $GLOBALS["anzahl"];
echo $fehler ? "{$fehler} von {$anzahl} WP-Prüfungen fehlgeschlagen (Testtag {$datum}).\n" : "{$anzahl} WP-Prüfungen bestanden (Testtag {$datum}).\n";
exit( $fehler ? 1 : 0 );
