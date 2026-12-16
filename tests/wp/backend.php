<?php
/**
 * Integrationstest Backend (Teil 8) mit dem festen Testdatensatz (tests/wp/testdaten.php):
 *   npm run wp -- eval-file wp-content/plugins/hypetech-buchung/tests/wp/backend.php
 *
 * Prüft Zeit ändern (mit Mail und Kalendersequenz), Umbuchen, Sperrzeiten, Telefon-Pflicht, Liste/Filter,
 * CSV-Zellen, Stammdaten-Formulare und dass jede Backend-Seite ohne PHP-Warnung rendert. Mails werden
 * abgefangen. Räumt am Ende auf.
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
$code = static fn( $r ) => is_wp_error( $r ) ? $r->get_error_data()['code'] : ( true === $r ? 'ok' : ( is_array( $r ) ? 'ok' : 'falsch' ) );

require __DIR__ . '/testdaten.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
$typ   = $GLOBALS['htb_test']['typ'];
$tarif = $GLOBALS['htb_test']['tarif'];
$boote = $GLOBALS['htb_test']['boote'];
$tb    = hypetech_buchung_tabelle( 'buchungen' );
$tp    = hypetech_buchung_tabelle( 'protokoll' );
$ts    = hypetech_buchung_tabelle( 'sperrzeiten' );

$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
wp_set_current_user( (int) ( $admin[0] ?? 1 ) );
$ich = 'nutzer:' . get_current_user_id();

// Testtag: ein Dienstag in der Saison, mindestens 30 Tage voraus (anderer als in buchungen.php).
$kontext = hypetech_buchung_kontext( $typ, $tarif );
$datum   = '';
for ( $i = 37; $i < 170 && ! $datum; $i++ ) {
	$d = wp_date( 'Y-m-d', time() + $i * DAY_IN_SECONDS );
	if ( 'di' === hypetech_buchung_wochentag( $d ) && hypetech_buchung_tag_fenster( $kontext['standort'], $d ) ) {
		$datum = $d;
	}
}
$um = static fn( string $uhr ) => hypetech_buchung_ts( $datum, hypetech_buchung_minuten( $uhr ), 'Europe/Berlin' );
if ( ! $datum || (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$tb}` WHERE start >= %d AND start < %d", $um( '00:00' ), $um( '23:59' ) ) ) ) {
	echo "Kein freier Testtag (oder schon Buchungen am {$datum}) – Test abgebrochen.\n";
	exit( 1 );
}

$GLOBALS['post'] = array();
add_filter(
	'pre_wp_mail',
	static function ( $r, $atts ) {
		$ics = '';
		foreach ( (array) $atts['attachments'] as $datei ) {
			$ics .= is_file( $datei ) ? file_get_contents( $datei ) : '';
		}
		$GLOBALS['post'][] = array( 'an' => $atts['to'], 'betreff' => $atts['subject'], 'text' => $atts['message'], 'ics' => $ics );
		return true;
	},
	99,
	2
);
$post = static function (): array {
	$p               = $GLOBALS['post'];
	$GLOBALS['post'] = array();
	return $p;
};
$meldungen = static function (): string {
	$m = (array) get_transient( 'htb_meldung_' . get_current_user_id() );
	delete_transient( 'htb_meldung_' . get_current_user_id() );
	return implode( ' | ', array_column( array_filter( $m ), 'text' ) );
};
$basis = array( 'typ' => $typ, 'tarif' => $tarif, 'dauer' => 120, 'personen' => 2, 'name' => 'Backend Test', 'mail' => 'backend@example.org', 'sprache' => 'de', 'durch' => 'kunde' );

// --- Zeit ändern ---------------------------------------------------------------------------------
$a = hypetech_buchung_anlegen( array( 'start' => $um( '10:00' ) ) + $basis );
pruefe( $code( $a ), 'ok', 'Anfrage 10:00' );
hypetech_buchung_status_setzen( $a['id'], 'bestaetigt', $ich );
$post();
$r = hypetech_buchung_verschieben( $a['id'], array( 'start' => $um( '13:00' ), 'dauer' => 180 ), $ich, 'Neuer Treffpunkt: Steg 2' );
$b = hypetech_buchung_laden( $a['id'] );
$p = $post();
pruefe( array( $code( $r ), $b['start'], $b['ende'], $b['boot_id'], $b['preis'], $b['status'] ), array( 'ok', $um( '13:00' ), $um( '16:00' ), $a['boot'], 26500, 'bestaetigt' ), 'verschoben auf 13–16 Uhr, Boot bleibt, Preis neu' );
pruefe( array( count( $p ), $p[0]['an'] ?? '', str_starts_with( $p[0]['betreff'] ?? '', 'Geändert' ), str_contains( $p[0]['text'] ?? '', 'Steg 2' ), str_contains( $p[0]['ics'] ?? '', 'SEQUENCE:1' ), str_contains( $p[0]['ics'] ?? '', 'DTSTART:' . gmdate( 'Ymd\THis\Z', $um( '13:00' ) ) ) ), array( 1, 'backend@example.org', true, true, true, true ), 'Mail „Geändert“ mit Text und Kalenderdatei (Sequenz 1)' );
$letzte = $wpdb->get_row( $wpdb->prepare( "SELECT aktion, durch, info FROM `{$tp}` WHERE buchung_id = %d AND aktion = 'verschoben' ORDER BY id DESC LIMIT 1", $a['id'] ), ARRAY_A );
pruefe( array( $letzte['durch'] ?? '', str_contains( $letzte['info'] ?? '', '10:00 → ' ) ), array( $ich, true ), 'Protokoll: verschoben mit alter und neuer Zeit' );

hypetech_buchung_verschieben( $a['id'], array( 'start' => $um( '14:00' ), 'dauer' => 180 ), $ich );
$p = $post();
pruefe( array( count( $p ), str_contains( $p[0]['ics'] ?? '', 'SEQUENCE:2' ), str_contains( (string) hypetech_buchung_laden( $a['id'] )['mails'], 'kunde.geaendert' ) ), array( 1, true, false ), 'zweite Änderung: wieder Mail, Sequenz 2, nicht als „einmal gesendet“ gemerkt' );

add_filter( 'hypetech_buchung_mail_senden', '__return_false' );
hypetech_buchung_verschieben( $a['id'], array( 'start' => $um( '13:00' ), 'dauer' => 180 ), $ich );
remove_filter( 'hypetech_buchung_mail_senden', '__return_false' );
pruefe( count( $post() ), 0, 'Kunden nicht informieren: keine Mail' );

pruefe( $code( hypetech_buchung_verschieben( $a['id'], array( 'start' => $um( '14:30' ), 'dauer' => 120 ), $ich ) ), 'zeit', 'Startzeit außerhalb des Rasters' );
pruefe( $code( hypetech_buchung_verschieben( $a['id'], array( 'start' => $um( '10:00' ), 'dauer' => 120 ), 'kunde' ) ), 'rolle', 'Kunde darf nicht verschieben' );
pruefe( $code( hypetech_buchung_verschieben( $a['id'], array( 'start' => $um( '17:00' ), 'dauer' => 120 ), $ich ) ), 'zeit', 'über Ladenschluss' );

$fest = hypetech_buchung_anlegen( array( 'start' => $um( '10:00' ), 'durch' => $ich, 'status' => 'bestaetigt', 'boot' => $boote[1] === $a['boot'] ? $boote[2] : $boote[1] ) + $basis );
pruefe( $code( hypetech_buchung_verschieben( $a['id'], array( 'start' => $um( '10:00' ), 'dauer' => 120, 'boot' => $fest['boot'] ), $ich ) ), 'belegt', 'festes Boot belegt' );
pruefe( array( $code( hypetech_buchung_verschieben( $a['id'], array( 'start' => $um( '10:00' ), 'dauer' => 120 ), $ich ) ), hypetech_buchung_laden( $a['id'] )['boot_id'] ), array( 'ok', $a['boot'] ), 'ohne Boot: bisheriges Boot bleibt, wenn frei' );
$bl = hypetech_buchung_anlegen( array( 'start' => $um( '15:00' ), 'durch' => $ich, 'status' => 'bestaetigt', 'boot' => $fest['boot'], 'mail' => '' ) + $basis );
$r  = hypetech_buchung_verschieben( $fest['id'], array( 'start' => $um( '15:00' ), 'dauer' => 120 ), $ich );
$nb = hypetech_buchung_laden( $fest['id'] )['boot_id'];
pruefe( array( $code( $r ), $nb !== $fest['boot'], in_array( $nb, $boote, true ) ), array( 'ok', true, true ), 'eigenes Boot belegt → anderes freies Boot' );
$post();
hypetech_buchung_status_setzen( $bl['id'], 'storniert', $ich );
pruefe( $code( hypetech_buchung_verschieben( $bl['id'], array( 'start' => $um( '12:00' ), 'dauer' => 120 ), $ich ) ), 'status', 'stornierte Buchung nicht verschiebbar' );

// --- Umbuchen ------------------------------------------------------------------------------------
$frei = array_values( array_diff( $boote, array( $a['boot'], $fest['boot'] ) ) )[0];
pruefe( $code( hypetech_buchung_umbuchen( $a['id'], $frei, $ich ) ), 'ok', 'Umbuchen auf freies Boot' );
pruefe( count( $post() ), 0, 'Umbuchen: keine Mail an den Kunden' );

// --- Sperrzeiten ---------------------------------------------------------------------------------
$sp = hypetech_buchung_sperrzeit_anlegen( 0, $GLOBALS['htb_test']['standort'], $um( '11:00' ), $um( '12:00' ), 'Sturm' );
pruefe( array( $code( $sp ), $sp['betroffen'] ?? null ), array( 'ok', array( $a['id'] ) ), 'Sperrzeit Standort: betroffene Buchung genannt' );
pruefe( $code( hypetech_buchung_anlegen( array( 'start' => $um( '11:00' ) ) + $basis ) ), 'voll', 'Sperrzeit blockiert Anfragen' );
$sp2 = hypetech_buchung_sperrzeit_anlegen( $boote[3], 0, $um( '16:30' ), $um( '18:00' ), 'Wartung' );
pruefe( array( $code( $sp2 ), (int) $wpdb->get_var( $wpdb->prepare( "SELECT standort_id FROM `{$ts}` WHERE id = %d", $sp2['id'] ) ) ), array( 'ok', $GLOBALS['htb_test']['standort'] ), 'Sperrzeit Boot: Standort ergänzt' );
pruefe( $code( hypetech_buchung_sperrzeit_anlegen( $boote[0], 0, $um( '12:00' ), $um( '11:00' ), '' ) ), 'zeit', 'Sperrzeit: Ende vor Beginn' );
pruefe( array( hypetech_buchung_sperrzeit_loeschen( $sp['id'] ), hypetech_buchung_sperrzeit_loeschen( $sp['id'] ) ), array( true, false ), 'Sperrzeit löschen (einmal)' );

// --- Telefon als Pflichtfeld ---------------------------------------------------------------------
$e_alt = get_option( 'hypetech_buchung_einstellungen' );
update_option( 'hypetech_buchung_einstellungen', array( 'telefon_pflicht' => 1 ) + (array) $e_alt );
pruefe( $code( hypetech_buchung_anlegen( array( 'start' => $um( '16:00' ) ) + $basis ) ), 'telefon', 'Telefon Pflicht: Kunde ohne Telefon' );
$mit = hypetech_buchung_anlegen( array( 'start' => $um( '16:00' ), 'telefon' => '07531 123' ) + $basis );
pruefe( $code( $mit ), 'ok', 'Telefon Pflicht: mit Telefon' );
$k = rest_do_request( new WP_REST_Request( 'GET', '/hypetech-buchung/v1/katalog' ) )->get_data();
pruefe( $k['telefon_pflicht'] ?? null, true, 'Katalog meldet Telefon-Pflicht' );
false === $e_alt ? delete_option( 'hypetech_buchung_einstellungen' ) : update_option( 'hypetech_buchung_einstellungen', $e_alt );
$post();

// --- Import: neue Einstellungen ergänzen, bestehende behalten -------------------------------------
$e_alt = get_option( 'hypetech_buchung_einstellungen' );
update_option( 'hypetech_buchung_einstellungen', array( 'anrede' => 'du', 'telefon_pflicht' => 1 ), false );
$imp = hypetech_buchung_import_daten( array( 'anrede' => 'sie', 'begriff' => 'buchen' ), false );
$e   = get_option( 'hypetech_buchung_einstellungen' );
pruefe( array( $e['anrede'], $e['telefon_pflicht'], $e['begriff'] ?? null, str_contains( implode( ' ', $imp['hinweise'] ), 'begriff' ) ), array( 'du', 1, 'buchen', true ), 'Import ergänzt fehlende Einstellung, behält bestehende' );
hypetech_buchung_import_daten( array( 'begriff' => 'reservieren' ), false );
pruefe( get_option( 'hypetech_buchung_einstellungen' )['begriff'], 'buchen', 'Import überschreibt vorhandene Einstellung nicht' );
hypetech_buchung_import_daten( array( 'begriff' => 'reservieren' ), true );
pruefe( get_option( 'hypetech_buchung_einstellungen' )['begriff'], 'reservieren', 'Import mit Überschreiben setzt sie' );
false === $e_alt ? delete_option( 'hypetech_buchung_einstellungen' ) : update_option( 'hypetech_buchung_einstellungen', $e_alt, false );

// --- Liste, Filter, CSV --------------------------------------------------------------------------
list( $zeilen, $anzahl ) = hypetech_buchung_admin_abfrage( hypetech_buchung_admin_filter( array( 'zeit' => 'alle', 's' => 'Backend Test' ) ) );
pruefe( array( $zeilen[0]['status'] ?? '', $anzahl ), array( 'angefragt', 4 ), 'Liste: offene Anfragen zuerst' );
list( , $n ) = hypetech_buchung_admin_abfrage( hypetech_buchung_admin_filter( array( 'zeit' => 'alle', 'status' => 'offen', 's' => 'Backend Test' ) ) );
pruefe( $n, 1, 'Filter „offen“' );
list( $z ) = hypetech_buchung_admin_abfrage( hypetech_buchung_admin_filter( array( 'zeit' => 'alle', 's' => $a['nummer'] ) ) );
pruefe( array_column( $z, 'id' ), array( $a['id'] ), 'Suche nach Nummer' );
list( , $n ) = hypetech_buchung_admin_abfrage( hypetech_buchung_admin_filter( array( 'von' => $datum, 'bis' => $datum, 'standort' => $GLOBALS['htb_test']['standort'] ) ) );
pruefe( $n, 4, 'Filter Datum und Standort' );
pruefe( array( hypetech_buchung_csv_zelle( '=SUMME(A1)' ), hypetech_buchung_csv_zelle( '-5' ), hypetech_buchung_csv_zelle( 'Anna' ) ), array( "'=SUMME(A1)", "'-5", 'Anna' ), 'CSV: keine Formeln' );

// --- Backend-Seiten rendern ohne Warnung ---------------------------------------------------------
$warnungen = array();
set_error_handler(
	static function ( $nr, $text, $datei, $zeile ) use ( &$warnungen ) {
		if ( str_contains( $datei, 'hypetech-buchung' ) ) {
			$warnungen[] = basename( $datei ) . ":{$zeile} {$text}";
		}
		return false;
	}
);
$seite = static function ( callable $f, array $get ): string {
	$_GET = $get;
	ob_start();
	$f();
	return (string) ob_get_clean();
};
$html = $seite( 'hypetech_buchung_seite_liste', array( 'zeit' => 'alle' ) );
pruefe( array( str_contains( $html, $a['nummer'] ), str_contains( $html, 'Backend Test' ), str_contains( $html, 'Bestätigen' ) ), array( true, true, true ), 'Seite Liste' );
$html = $seite( 'hypetech_buchung_seite_liste', array( 'buchung' => $a['id'] ) );
pruefe( array( str_contains( $html, 'Zeit ändern' ), str_contains( $html, 'Zeit geändert' ), str_contains( $html, 'Anderes Boot' ), str_contains( $html, 'backend@example.org' ) ), array( true, true, true, true ), 'Seite Einzelansicht' );
$html = $seite( 'hypetech_buchung_seite_kalender', array( 'datum' => $datum, 'standort' => $GLOBALS['htb_test']['standort'] ) );
pruefe( array( str_contains( $html, 'htb-balken--bestaetigt' ), str_contains( $html, 'htb-balken--puffer' ), str_contains( $html, 'htb-balken--sperre' ), str_contains( $html, $a['nummer'] ), substr_count( $html, 'htb-zeile__spur' ) ), array( true, true, true, true, 5 ), 'Seite Kalender: Balken, Puffer, Sperre, 4 Boote + Skala' );
$html = $seite( 'hypetech_buchung_seite_neu', array() );
pruefe( array( str_contains( $html, 'Boot und Tarif' ), str_contains( $html, 'data-art="slot"' ) ), array( true, true ), 'Seite Neue Buchung' );
$html = $seite( 'hypetech_buchung_seite_sperrzeiten', array() );
pruefe( str_contains( $html, 'Wartung' ), true, 'Seite Sperrzeiten' );
foreach ( array( 'bootstypen' => $typ, 'tarife' => $tarif, 'standorte' => $GLOBALS['htb_test']['standort'] ) as $reiter => $id ) {
	$liste = $seite( 'hypetech_buchung_seite_stammdaten', array( 'reiter' => $reiter ) );
	$form  = $seite( 'hypetech_buchung_seite_stammdaten', array( 'reiter' => $reiter, 'id' => $id ) );
	$neu   = $seite( 'hypetech_buchung_seite_stammdaten', array( 'reiter' => $reiter, 'id' => 'neu' ) );
	pruefe( array( str_contains( strtolower( $liste ), 'test' ), str_contains( $form, 'name="reiter" value="' . $reiter . '"' ), str_contains( $neu, 'value="neu"' ) ), array( true, true, true ), "Seite Stammdaten {$reiter}" );
}
$html = $seite( 'hypetech_buchung_seite_stammdaten', array( 'reiter' => 'mails' ) );
pruefe( array( substr_count( $html, '<details' ), str_contains( $html, 'Geändert: Ihre Buchung' ) ), array( 12, true ), 'Seite Mailtexte' );
$html = $seite( 'hypetech_buchung_seite_stammdaten', array( 'reiter' => 'einstellungen' ) );
pruefe( str_contains( $html, 'telefon_pflicht' ), true, 'Seite Einstellungen' );
$tarif_form = $seite( 'hypetech_buchung_seite_stammdaten', array( 'reiter' => 'tarife', 'id' => $tarif ) );
pruefe( array( str_contains( $tarif_form, '2 = 180' ), str_contains( $tarif_form, 'value="2, 3, 4, 5, 6, 7, 8"' ) ), array( true, true ), 'Tarif-Formular zeigt Kurzform (Staffel, Dauern)' );
restore_error_handler();
$_GET = array();
pruefe( $warnungen, array(), 'keine PHP-Warnungen beim Rendern' );
$meldungen();

// --- Stammdaten speichern ------------------------------------------------------------------------
$form = array( 'name' => 'Testtarif', 'bootstyp' => 'test-e-boot', 'art' => 'slot', 'dauern' => '2, 3, 4, 1.5', 'raster' => '60', 'staffel' => "2 = 180\n3 = 265\n4 = 350", 'weitere_stunde' => '80', 'aufschlaege' => '10 | sa, so | | Wochenende', 'aktiv' => '1', 'sortierung' => '0' );
pruefe( hypetech_buchung_stamm_speichern_tarife( $tarif, $form ), $tarif, 'Tarif speichern' );
$d = hypetech_buchung_admin_daten( true )['tarife'][ $tarif ];
pruefe( array( $d['d']['dauern'], $d['d']['preise']['staffel'], count( $d['d']['preise']['aufschlaege'] ), (int) $d['typ_id'], $d['name'] ), array( array( 90, 120, 180, 240 ), array( 120 => 18000, 180 => 26500, 240 => 35000 ), 1, $typ, 'Testtarif' ), 'Tarif gespeichert wie Import (Minuten, Cent, Typ)' );
pruefe( hypetech_buchung_stamm_speichern_tarife( $tarif, array( 'dauern' => '' ) + $form ), null, 'Tarif ohne Dauern wird abgelehnt' );
pruefe( str_contains( $meldungen(), 'keine Dauern' ), true, 'Tarif: Grund als Meldung' );

// Eine Woche später, damit sie den Testtag nicht berührt.
$hb = hypetech_buchung_anlegen( array( 'start' => $um( '10:00' ) + 7 * DAY_IN_SECONDS, 'durch' => $ich, 'status' => 'bestaetigt', 'boot' => $boote[3], 'mail' => '' ) + $basis );
$boot_form = array();
foreach ( $boote as $i => $bid ) {
	$boot_form[ $bid ] = array( 'name' => 'Testboot ' . ( $i + 1 ), 'kennung' => 'KN-' . $i, 'sortierung' => $i, 'aktiv' => 3 === $i ? '' : '1' );
}
$r = hypetech_buchung_stamm_speichern_bootstypen( $typ, array( 'name' => 'Testboot', 'standort_id' => $GLOBALS['htb_test']['standort'], 'personen_max' => '8', 'fuehrerschein' => 'nein', 'puffer_vor' => '0', 'puffer_fix' => '15', 'puffer_je_stunde' => '30', 'puffer_max' => '60', 'aktiv' => '1', 'boot' => $boot_form, 'boote_neu' => 'Testboot 5' ) );
$m  = $meldungen();
$dt = hypetech_buchung_admin_daten( true )['bootstypen'][ $typ ]['d'];
$neu_boot = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM `' . hypetech_buchung_tabelle( 'boote' ) . "` WHERE typ_id = %d AND name = 'Testboot 5'", $typ ) );
pruefe( array( $r, $dt['personen_max'], $dt['puffer_nach'], count( $dt['boote'] ), (bool) $neu_boot ), array( $typ, 8, array( 'fix' => 15, 'faktor' => 0.5, 'max' => 60 ), 5, true ), 'Bootstyp speichern: Puffer je Stunde, neues Boot' );
pruefe( str_contains( $m, 'kommende Buchungen' ), true, 'Boot deaktiviert mit Buchung: Hinweis' );
pruefe( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT kennung = %s FROM `' . hypetech_buchung_tabelle( 'boote' ) . '` WHERE id = %d', 'KN-0', $boote[0] ) ), 1, 'Kennzeichen gespeichert' );

$r = hypetech_buchung_stamm_speichern_standorte(
	$GLOBALS['htb_test']['standort'],
	array( 'name' => 'Teststandort', 'oeffnung_mo' => '10:00-18:00', 'oeffnung_di' => 'quatsch', 'oeffnung_mi' => '', 'oeffnung_do' => '10:00-12:00, 13:00-18:00', 'oeffnung_fr' => '10:00-18:00', 'oeffnung_sa' => 'zu', 'oeffnung_so' => '10:00-18:00', 'saison_von' => '04-01', 'saison_bis' => '10-15', 'geschlossen' => "2027-12-24\nkaputt", 'sonderzeiten' => "2027-08-07 = 10:00-22:00\nmorgen = 10:00-11:00", 'vorlauf_min' => '1,5', 'vorlauf_max' => '90', 'mail' => 'falsch', 'bundesland' => 'BW', 'zeitzone' => 'Europe/Berlin', 'aktiv' => '1' )
);
$m  = $meldungen();
$ds = hypetech_buchung_admin_daten( true )['standorte'][ $GLOBALS['htb_test']['standort'] ]['d'];
pruefe( array( $r, $ds['oeffnung']['di'], $ds['oeffnung']['mi'], count( $ds['oeffnung']['do'] ), $ds['geschlossen'], array_keys( $ds['sonderzeiten'] ), $ds['vorlauf_min'], $ds['vorlauf_max'], $ds['mail'] ), array( $GLOBALS['htb_test']['standort'], array(), array(), 2, array( '2027-12-24' ), array( '2027-08-07' ), 90, 90, '' ), 'Standort speichern: Öffnung, Schließtage, Sonderzeiten, Vorlauf' );
pruefe( array( str_contains( $m, 'DI nicht verstanden' ), str_contains( $m, '„kaputt“' ), str_contains( $m, '„morgen“' ), str_contains( $m, 'Mailadresse' ) ), array( true, true, true, true ), 'Standort: Hinweise zu unverständlichen Eingaben' );

// --- Personendaten nie im Protokoll --------------------------------------------------------------
$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT id FROM `{$tb}` WHERE typ_id = %d", $typ ) ) );
$in  = implode( ',', $ids );
$pro = wp_json_encode( $wpdb->get_results( "SELECT aktion, durch, info FROM `{$tp}` WHERE buchung_id IN ($in)" ), JSON_UNESCAPED_UNICODE );
pruefe( array( str_contains( $pro, 'example.org' ), str_contains( $pro, 'Backend Test' ), str_contains( $pro, '07531' ) ), array( false, false, false ), 'Protokoll ohne Personendaten' );

// Aufräumen (Testdaten selbst stellt der nächste Lauf von testdaten.php wieder her).
$wpdb->query( "DELETE FROM `{$tb}` WHERE id IN ($in)" );
$wpdb->query( "DELETE FROM `{$tp}` WHERE buchung_id IN ($in)" );
$wpdb->query( $wpdb->prepare( "DELETE FROM `{$ts}` WHERE standort_id = %d", $GLOBALS['htb_test']['standort'] ) );
$wpdb->query( $wpdb->prepare( 'DELETE FROM `' . hypetech_buchung_tabelle( 'boote' ) . "` WHERE typ_id = %d AND name = 'Testboot 5'", $typ ) );
$wpdb->query( $wpdb->prepare( 'UPDATE `' . hypetech_buchung_tabelle( 'boote' ) . "` SET kennung = '' WHERE typ_id = %d", $typ ) );
$meldungen();

$fehler = $GLOBALS['fehler'];
$anzahl = $GLOBALS['anzahl'];
echo $fehler ? "{$fehler} von {$anzahl} Backend-Prüfungen fehlgeschlagen.\n" : "{$anzahl} Backend-Prüfungen bestanden (Testtag {$datum}).\n";
exit( $fehler ? 1 : 0 );
