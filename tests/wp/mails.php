<?php
/**
 * Integrationstest Mails und Cron (wie tests/wp/buchungen.php, gleiche Testdaten):
 *   npm run wp -- eval-file wp-content/plugins/hypetech-buchung/tests/wp/mails.php
 * Mails werden abgefangen (pre_wp_mail), nichts wird versendet. Erwartet eine Umgebung ohne andere Buchungen
 * (der Cron-Lauf betrifft alle). Räumt am Ende auf.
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
$tb = hypetech_buchung_tabelle( 'buchungen' );
$tp = hypetech_buchung_tabelle( 'protokoll' );
if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$tb}`" ) ) {
	echo "Es gibt schon Buchungen – dieser Test braucht eine leere Umgebung.\n";
	exit( 1 );
}

$GLOBALS['post'] = array();
$GLOBALS['mail_ok'] = true;
add_filter(
	'pre_wp_mail',
	static function ( $r, $atts ) {
		$ics = '';
		foreach ( (array) $atts['attachments'] as $datei ) {
			$ics .= is_file( $datei ) ? file_get_contents( $datei ) : '';
		}
		$GLOBALS['post'][] = array( 'an' => $atts['to'], 'betreff' => $atts['subject'], 'text' => $atts['message'], 'kopf' => implode( "\n", (array) $atts['headers'] ), 'ics' => $ics );
		return $GLOBALS['mail_ok'];
	},
	99,
	2
);
$neu_post = static function (): array {
	$p = $GLOBALS['post'];
	$GLOBALS['post'] = array();
	return $p;
};

require __DIR__ . '/testdaten.php';
$typ   = $GLOBALS['htb_test']['typ'];
$tarif = $GLOBALS['htb_test']['tarif'];
$k     = hypetech_buchung_kontext( $typ, $tarif );
$datum = '';
for ( $i = 30; $i < 170 && ! $datum; $i++ ) {
	$d = wp_date( 'Y-m-d', time() + $i * DAY_IN_SECONDS );
	if ( 'di' === hypetech_buchung_wochentag( $d ) && hypetech_buchung_tag_fenster( $k['standort'], $d ) ) {
		$datum = $d;
	}
}
$um      = static fn( string $uhr ) => hypetech_buchung_ts( $datum, hypetech_buchung_minuten( $uhr ), 'Europe/Berlin' );
$betrieb = hypetech_buchung_betreiber_mail( $k['standort'] );
$basis   = array( 'typ' => $typ, 'tarif' => $tarif, 'dauer' => 120, 'personen' => 3, 'name' => 'Mia Muster', 'mail' => 'mia@example.org', 'telefon' => '0170 123', 'anmerkung' => 'Mit Hund', 'sprache' => 'de' );

// Neue Anfrage.
$a = hypetech_buchung_anlegen( array( 'start' => $um( '10:00' ) ) + $basis );
$p = $neu_post();
pruefe( array_column( $p, 'an' ), array( 'mia@example.org', $betrieb ), 'Anfrage: Mail an Kunde und Betreiber' );
pruefe( str_contains( $p[0]['betreff'], $a['nummer'] ) && str_contains( $p[0]['text'], 'Guten Tag Mia Muster' ), true, 'Kundenmail: Betreff mit Nummer, Anrede' );
pruefe( str_contains( $p[0]['text'], '?buchung=' . $a['token'] ) && str_contains( $p[0]['text'], ', 10:00–12:00 Uhr' ) && str_contains( $p[0]['text'], '180 €' ), true, 'Kundenmail: Link, Zeitraum, Preis' );
pruefe( str_contains( $p[0]['text'], '0170' ) || str_contains( $p[0]['text'], 'Mit Hund' ), false, 'Kundenmail ohne Telefon/Anmerkung' );
pruefe( str_contains( $p[1]['text'], '?buchung-betreiber=' ) && str_contains( $p[1]['text'], 'Telefon: 0170 123' ) && str_contains( $p[1]['text'], 'Anmerkung: Mit Hund' ), true, 'Betreibermail: Link, Kontakt, Anmerkung' );
pruefe( str_contains( $p[1]['kopf'], 'Reply-To: mia@example.org' ), true, 'Betreibermail: Antwort geht an den Kunden' );
pruefe( 1 === preg_match( '/\{[a-z_]+\}/', $p[0]['text'] . $p[1]['text'] . $p[0]['betreff'] ), false, 'keine offenen Platzhalter' );
hypetech_buchung_mails_neu( $a['id'] );
pruefe( count( $neu_post() ), 0, 'jede Mail nur einmal' );

// Bestätigen mit Nachricht → Kalenderdatei.
hypetech_buchung_status_setzen( $a['id'], 'bestaetigt', 'nutzer:1', 'Bitte 10 Minuten früher da sein.' );
$p = $neu_post();
pruefe( array( count( $p ), $p[0]['an'] ?? '' ), array( 1, 'mia@example.org' ), 'Bestätigung an den Kunden' );
pruefe( str_contains( $p[0]['text'], 'Bitte 10 Minuten früher da sein.' ) && str_contains( $p[0]['text'], 'Stornieren können Sie bis' ), true, 'Bestätigung: Nachricht und Stornofrist' );
pruefe( array( str_contains( $p[0]['ics'], 'METHOD:PUBLISH' ), str_contains( $p[0]['ics'], 'DTSTART:' . gmdate( 'Ymd\THis\Z', $um( '10:00' ) ) ), str_contains( $p[0]['ics'], 'UID:' . $a['nummer'] . '@' ) ), array( true, true, true ), 'Bestätigung: .ics-Anhang' );

// Kunde storniert → Absage-Kalenderdatei + Betreiber informiert.
hypetech_buchung_status_setzen( $a['id'], 'storniert', 'kunde' );
$p = $neu_post();
pruefe( array_column( $p, 'an' ), array( 'mia@example.org', $betrieb ), 'Storno: Mails an beide' );
pruefe( str_contains( $p[0]['ics'], 'METHOD:CANCEL' ), true, 'Storno: Kalender-Absage' );

// Ablehnen mit Grund, englische Anfrage.
$e = hypetech_buchung_anlegen( array( 'start' => $um( '13:00' ), 'sprache' => 'en_GB', 'mail' => 'sam@example.org', 'name' => 'Sam' ) + $basis );
$p = $neu_post();
pruefe( str_starts_with( $p[0]['betreff'], 'Your request' ) && str_contains( $p[0]['text'], 'Tuesday' ), true, 'englische Kundenmail' );
pruefe( str_starts_with( $p[1]['betreff'], 'Neue Anfrage' ), true, 'Betreibermail in Sprache der Website' );
hypetech_buchung_status_setzen( $e['id'], 'abgelehnt', 'betreiber-link', 'Fully booked, how about 3 pm?' );
$p = $neu_post();
pruefe( str_contains( $p[0]['text'] ?? '', 'how about 3 pm?' ), true, 'Ablehnung mit Grund' );

// Betreiber legt an.
hypetech_buchung_anlegen( array( 'start' => $um( '14:00' ), 'durch' => 'nutzer:1', 'status' => 'bestaetigt' ) + $basis );
$p = $neu_post();
pruefe( array( count( $p ), str_contains( $p[0]['betreff'] ?? '', 'Bestätigt' ), '' !== ( $p[0]['ics'] ?? '' ) ), array( 1, true, true ), 'Telefonbuchung: nur Bestätigung an den Kunden' );
hypetech_buchung_anlegen( array( 'start' => $um( '16:00' ), 'durch' => 'nutzer:1', 'mail' => '' ) + $basis );
pruefe( count( $neu_post() ), 0, 'ohne Mailadresse keine Mail' );

// Mailfehler wird protokolliert.
$GLOBALS['mail_ok'] = false;
$f = hypetech_buchung_anlegen( array( 'start' => $um( '15:00' ), 'mail' => 'fehler@example.org' ) + $basis );
$neu_post();
$GLOBALS['mail_ok'] = true;
pruefe( array( hypetech_buchung_laden( $f['id'] )['mails'], hypetech_buchung_mail_fehler() >= 2 ), array( '', true ), 'Mailfehler: nicht als gesendet gemerkt, im Status gezählt' );
hypetech_buchung_status_setzen( $f['id'], 'storniert', 'nutzer:1' );
$neu_post();

// Cron.
$cron = static function () use ( $neu_post ): array {
	$n = hypetech_buchung_cron_laufen();
	return array( $n, $neu_post() );
};
$c = hypetech_buchung_anlegen( array( 'start' => $um( '10:00' ) ) + $basis );
$neu_post();
$wpdb->update( $tb, array( 'angefragt' => time() - 25 * 3600 ), array( 'id' => $c['id'] ) );
list( $n, $p ) = $cron();
pruefe( array( $n['erinnerung_betreiber'], $p[0]['an'] ?? '', str_starts_with( $p[0]['betreff'] ?? '', 'Noch offen' ) ), array( 1, $betrieb, true ), 'Cron: Erinnerung an den Betreiber nach 24 h' );
list( $n, $p ) = $cron();
pruefe( array( $n['erinnerung_betreiber'], count( $p ) ), array( 0, 0 ), 'Cron: Erinnerung nur einmal' );
$wpdb->update( $tb, array( 'angefragt' => time() - 49 * 3600 ), array( 'id' => $c['id'] ) );
list( $n, $p ) = $cron();
pruefe( array( $n['verfallen'], hypetech_buchung_laden( $c['id'] )['status'], array_column( $p, 'an' ) ), array( 1, 'verfallen', array( 'mia@example.org', $betrieb ) ), 'Cron: verfallen nach 48 h, Mails an beide' );

$r = hypetech_buchung_anlegen( array( 'start' => $um( '12:00' ), 'mail' => 'rita@example.org', 'durch' => 'nutzer:1', 'status' => 'bestaetigt' ) + $basis );
$neu_post();
$wpdb->update( $tb, array( 'start' => time() + 20 * 3600, 'ende' => time() + 22 * 3600, 'entschieden' => time() - 2 * DAY_IN_SECONDS ), array( 'id' => $r['id'] ) );
list( $n, $p ) = $cron();
pruefe( array( $n['erinnerung_kunde'], $p[0]['an'] ?? '', str_starts_with( $p[0]['betreff'] ?? '', 'Erinnerung' ) ), array( 1, 'rita@example.org', true ), 'Cron: Erinnerung an den Kunden am Vortag' );

$wpdb->update( $tb, array( 'start' => time() - 4 * 3600, 'ende' => time() - 2 * 3600 ), array( 'id' => $r['id'] ) );
list( $n, $p ) = $cron();
pruefe( array( $n['erledigt'], hypetech_buchung_laden( $r['id'] )['status'] ), array( 1, 'erledigt' ), 'Cron: erledigt nach Ende' );

$alt_token = hypetech_buchung_kunden_token_fuer( hypetech_buchung_laden( $r['id'] ) );
$wpdb->update( $tb, array( 'ende' => strtotime( '-13 months' ), 'start' => strtotime( '-13 months' ) - 7200 ), array( 'id' => $r['id'] ) );
list( $n, $p ) = $cron();
$anon = hypetech_buchung_laden( $r['id'] );
pruefe( array( $n['anonymisiert'] >= 1, $anon['name'], $anon['mail'], $anon['telefon'], $anon['anmerkung'], $anon['anonymisiert'] > 0, $anon['nummer'] === $r['nummer'] ), array( true, '', '', '', '', true, true ), 'Cron: Anonymisierung nach 12 Monaten, Nummer bleibt' );
pruefe( hypetech_buchung_per_kundentoken( $alt_token ), null, 'nach Anonymisierung: Kundenlink ungültig' );
$pro = wp_json_encode( $wpdb->get_results( "SELECT aktion, durch, info FROM `{$tp}`" ), JSON_UNESCAPED_UNICODE );
pruefe( str_contains( $pro, 'example.org' ) || str_contains( $pro, 'Muster' ) || str_contains( $pro, 'früher' ), false, 'Protokoll ohne Personendaten' );

// Anrede „du“ und Wortwahl „buchen“ (Einstellungen anrede, begriff).
$einst_alt = get_option( 'hypetech_buchung_einstellungen' );
update_option( 'hypetech_buchung_einstellungen', array_merge( (array) $einst_alt, array( 'anrede' => 'du', 'begriff' => 'buchen' ) ), false );
list( $betreff, $text ) = hypetech_buchung_mail_vorlage( 'kunde.eingang', 'de' );
pruefe( array( $betreff, str_contains( $text, 'Hallo {name}' ), str_contains( $text, 'deine Buchungsanfrage' ), (bool) preg_match( '/\b(Sie|Ihre?)\b|eservier/', $text ) ), array( 'Deine Anfrage {nummer} bei {firma}', true, true, false ), 'du + buchen: Eingangsmail' );
$sie = array();
foreach ( hypetech_buchung_mail_vorlagen() as $v => $sprachen ) {
	if ( str_starts_with( $v, 'kunde.' ) && preg_match( '/\b(Sie|Ihre?n?|Ihnen)\b/', implode( ' ', hypetech_buchung_mail_vorlage( $v, 'de' ) ) ) ) {
		$sie[] = $v;
	}
}
pruefe( $sie, array(), 'du: keine Kundenmail mit „Sie“' );
pruefe( str_contains( hypetech_buchung_mail_vorlage( 'kunde.eingang', 'en' )[1], 'thank you' ), true, 'du: englische Mail unverändert' );
pruefe( str_contains( hypetech_buchung_mail_vorlage( 'betreiber.neu', 'de' )[1], 'Neue Buchungsanfrage' ), true, 'buchen: Betreibermail' );
$mails_alt = get_option( 'hypetech_buchung_mails', array() );
update_option( 'hypetech_buchung_mails', array( 'kunde.eingang' => array( 'de' => array( '', 'Eigener Text, Reservierung' ) ) ), false );
pruefe( hypetech_buchung_mail_vorlage( 'kunde.eingang', 'de' )[1], 'Eigener Text, Reservierung', 'eigener Mailtext bleibt unverändert' );
update_option( 'hypetech_buchung_mails', $mails_alt, false );
update_option( 'hypetech_buchung_einstellungen', $einst_alt, false );
pruefe( hypetech_buchung_mail_vorlage( 'kunde.eingang', 'de' )[0], 'Ihre Anfrage {nummer} bei {firma}', 'Standard: Sie' );

// Aufräumen.
$wpdb->query( "DELETE FROM `{$tb}`" );
$wpdb->query( "DELETE FROM `{$tp}`" );
hypetech_buchung_cache_leeren();

$fehler = $GLOBALS['fehler'];
$anzahl = $GLOBALS['anzahl'];
echo $fehler ? "{$fehler} von {$anzahl} Mail-/Cron-Prüfungen fehlgeschlagen.\n" : "{$anzahl} Mail-/Cron-Prüfungen bestanden.\n";
exit( $fehler ? 1 : 0 );
