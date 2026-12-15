<?php
/**
 * Mails (SPEC 6): Standardvorlagen DE/EN, Platzhalter, Versand über wp_mail() (SMTP aus dem Kern),
 * Kalenderdatei bei Bestätigung und Absage.
 *
 * Jede Mail geht je Buchung höchstens einmal raus (Spalte `mails` merkt sich die gesendeten Vorlagen).
 * Vorlagen lassen sich überschreiben: Option hypetech_buchung_mails[<vorlage>][de|en] = [betreff, text].
 * Filter hypetech_buchung_mail_senden( true, $vorlage, $buchung ) kann einzelne Mails unterdrücken.
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

add_action( 'hypetech_buchung_neu', 'hypetech_buchung_mails_neu' );
add_action( 'hypetech_buchung_status', 'hypetech_buchung_mails_status', 10, 5 );
add_action( 'hypetech_buchung_verschoben', 'hypetech_buchung_mails_verschoben', 10, 3 );

/** Vorlagen, die je Buchung mehrfach gehen dürfen (jede Zeitänderung). */
const HYPETECH_BUCHUNG_MAILS_WIEDERHOLBAR = array( 'kunde.geaendert' );

/**
 * Standardvorlagen. Schlüssel: kunde.* an den Kunden (Sprache der Buchung), betreiber.* an den Standort.
 * Zeilen, die nur aus einem leeren Platzhalter bestehen, fallen weg.
 * de_du: Kundenmails in Du-Form (Einstellung anrede = du).
 */
function hypetech_buchung_mail_vorlagen(): array {
	$fuss_de = "\n\nViele Grüße\n{firma}\n{website}";
	$fuss_en = "\n\nKind regards\n{firma}\n{website}";
	$daten_de = "Nummer: {nummer}\nBoot: {bootstyp}\nTermin: {zeitraum}\nOrt: {ort}\nPersonen: {personen}\nRichtpreis: {preis}";
	$daten_en = "Number: {nummer}\nBoat: {bootstyp}\nDate: {zeitraum}\nLocation: {ort}\nPersons: {personen}\nPrice (guide): {preis}";
	$daten_b  = "Nummer: {nummer}\nBoot: {bootstyp} – {boot}\nTermin: {zeitraum}\nPersonen: {personen}\nRichtpreis: {preis}\n\n{kontakt}\n{anmerkung}";
	$daten_be = "Number: {nummer}\nBoat: {bootstyp} – {boot}\nDate: {zeitraum}\nPersons: {personen}\nPrice (guide): {preis}\n\n{kontakt}\n{anmerkung}";
	return array(
		'kunde.eingang'      => array(
			'de' => array( 'Ihre Anfrage {nummer} bei {firma}', "Guten Tag {name},\n\nvielen Dank für Ihre Reservierungsanfrage. Wir prüfen sie und melden uns so bald wie möglich mit einer Bestätigung. Bis dahin ist der Termin für Sie vorgemerkt; verbindlich wird er erst mit unserer Bestätigung.\n\n{$daten_de}\n\nAnfrage ansehen oder zurückziehen:\n{link}{$fuss_de}" ),
			'de_du' => array( 'Deine Anfrage {nummer} bei {firma}', "Hallo {name},\n\nvielen Dank für deine Reservierungsanfrage. Wir prüfen sie und melden uns so bald wie möglich mit einer Bestätigung. Bis dahin ist der Termin für dich vorgemerkt; verbindlich wird er erst mit unserer Bestätigung.\n\n{$daten_de}\n\nAnfrage ansehen oder zurückziehen:\n{link}{$fuss_de}" ),
			'en' => array( 'Your request {nummer} at {firma}', "Hello {name},\n\nthank you for your reservation request. We will check it and get back to you with a confirmation as soon as possible. Until then the date is held for you; it becomes binding only with our confirmation.\n\n{$daten_en}\n\nView or withdraw your request:\n{link}{$fuss_en}" ),
		),
		'kunde.bestaetigt'   => array(
			'de' => array( 'Bestätigt: Ihre Buchung {nummer} bei {firma}', "Guten Tag {name},\n\nIhre Buchung ist bestätigt. Wir freuen uns auf Sie!\n\n{$daten_de}\n\n{text}\n\nDen Termin finden Sie im Anhang als Kalenderdatei. Stornieren können Sie bis {storno_bis} über diesen Link, danach melden Sie sich bitte direkt bei uns:\n{link}{$fuss_de}" ),
			'de_du' => array( 'Bestätigt: Deine Buchung {nummer} bei {firma}', "Hallo {name},\n\ndeine Buchung ist bestätigt. Wir freuen uns auf dich!\n\n{$daten_de}\n\n{text}\n\nDen Termin findest du im Anhang als Kalenderdatei. Stornieren kannst du bis {storno_bis} über diesen Link, danach melde dich bitte direkt bei uns:\n{link}{$fuss_de}" ),
			'en' => array( 'Confirmed: your booking {nummer} at {firma}', "Hello {name},\n\nyour booking is confirmed. We look forward to seeing you!\n\n{$daten_en}\n\n{text}\n\nThe attached calendar file contains the date. You can cancel until {storno_bis} using this link; after that, please contact us directly:\n{link}{$fuss_en}" ),
		),
		'kunde.abgelehnt'    => array(
			'de' => array( 'Ihre Anfrage {nummer} bei {firma}', "Guten Tag {name},\n\nleider können wir Ihre Anfrage für {zeitraum} nicht bestätigen.\n\n{text}\n\nGerne können Sie einen anderen Termin anfragen.{$fuss_de}" ),
			'de_du' => array( 'Deine Anfrage {nummer} bei {firma}', "Hallo {name},\n\nleider können wir deine Anfrage für {zeitraum} nicht bestätigen.\n\n{text}\n\nGerne kannst du einen anderen Termin anfragen.{$fuss_de}" ),
			'en' => array( 'Your request {nummer} at {firma}', "Hello {name},\n\nunfortunately we cannot confirm your request for {zeitraum}.\n\n{text}\n\nYou are welcome to request another date.{$fuss_en}" ),
		),
		'kunde.storniert'    => array(
			'de' => array( 'Storniert: {nummer} bei {firma}', "Guten Tag {name},\n\nIhre Buchung bzw. Anfrage {nummer} für {zeitraum} ist storniert. Der Termin ist wieder freigegeben.{$fuss_de}" ),
			'de_du' => array( 'Storniert: {nummer} bei {firma}', "Hallo {name},\n\ndeine Buchung bzw. Anfrage {nummer} für {zeitraum} ist storniert. Der Termin ist wieder freigegeben.{$fuss_de}" ),
			'en' => array( 'Cancelled: {nummer} at {firma}', "Hello {name},\n\nyour booking or request {nummer} for {zeitraum} has been cancelled. The date has been released.{$fuss_en}" ),
		),
		'kunde.abgesagt'     => array(
			'de' => array( 'Absage: Ihre Buchung {nummer} bei {firma}', "Guten Tag {name},\n\nleider müssen wir Ihre Buchung {nummer} für {zeitraum} absagen.\n\n{text}\n\nBitte entschuldigen Sie die Umstände. Gerne können Sie einen neuen Termin anfragen.{$fuss_de}" ),
			'de_du' => array( 'Absage: Deine Buchung {nummer} bei {firma}', "Hallo {name},\n\nleider müssen wir deine Buchung {nummer} für {zeitraum} absagen.\n\n{text}\n\nBitte entschuldige die Umstände. Gerne kannst du einen neuen Termin anfragen.{$fuss_de}" ),
			'en' => array( 'Cancellation: your booking {nummer} at {firma}', "Hello {name},\n\nunfortunately we have to cancel your booking {nummer} for {zeitraum}.\n\n{text}\n\nWe apologise for the inconvenience. You are welcome to request a new date.{$fuss_en}" ),
		),
		'kunde.verfallen'    => array(
			'de' => array( 'Ihre Anfrage {nummer} bei {firma}', "Guten Tag {name},\n\nIhre Anfrage {nummer} für {zeitraum} konnten wir leider nicht rechtzeitig bestätigen. Der Termin ist deshalb wieder freigegeben. Gerne können Sie erneut anfragen oder uns direkt kontaktieren.{$fuss_de}" ),
			'de_du' => array( 'Deine Anfrage {nummer} bei {firma}', "Hallo {name},\n\ndeine Anfrage {nummer} für {zeitraum} konnten wir leider nicht rechtzeitig bestätigen. Der Termin ist deshalb wieder freigegeben. Gerne kannst du erneut anfragen oder dich direkt bei uns melden.{$fuss_de}" ),
			'en' => array( 'Your request {nummer} at {firma}', "Hello {name},\n\nunfortunately we could not confirm your request {nummer} for {zeitraum} in time, so the date has been released. You are welcome to request again or contact us directly.{$fuss_en}" ),
		),
		'kunde.geaendert'    => array(
			'de' => array( 'Geändert: Ihre Buchung {nummer} bei {firma}', "Guten Tag {name},\n\nwir haben den Termin Ihrer Buchung bzw. Anfrage geändert. So sieht sie jetzt aus:\n\n{$daten_de}\n\n{text}\n\nBuchung ansehen:\n{link}{$fuss_de}" ),
			'de_du' => array( 'Geändert: Deine Buchung {nummer} bei {firma}', "Hallo {name},\n\nwir haben den Termin deiner Buchung bzw. Anfrage geändert. So sieht sie jetzt aus:\n\n{$daten_de}\n\n{text}\n\nBuchung ansehen:\n{link}{$fuss_de}" ),
			'en' => array( 'Changed: your booking {nummer} at {firma}', "Hello {name},\n\nwe have changed the date of your booking or request. This is how it looks now:\n\n{$daten_en}\n\n{text}\n\nView your booking:\n{link}{$fuss_en}" ),
		),
		'kunde.erinnerung'   => array(
			'de' => array( 'Erinnerung: Ihre Buchung {nummer} bei {firma}', "Guten Tag {name},\n\nwir erinnern Sie an Ihre Buchung:\n\n{$daten_de}\n\nBuchung ansehen:\n{link}{$fuss_de}" ),
			'de_du' => array( 'Erinnerung: Deine Buchung {nummer} bei {firma}', "Hallo {name},\n\nwir erinnern dich an deine Buchung:\n\n{$daten_de}\n\nBuchung ansehen:\n{link}{$fuss_de}" ),
			'en' => array( 'Reminder: your booking {nummer} at {firma}', "Hello {name},\n\nthis is a reminder of your booking:\n\n{$daten_en}\n\nView your booking:\n{link}{$fuss_en}" ),
		),
		'betreiber.neu'      => array(
			'de' => array( 'Neue Anfrage {nummer}: {zeitraum}', "Neue Reservierungsanfrage über {website}\n\n{$daten_b}\n\nBestätigen oder ablehnen (ein Klick öffnet nur die Übersicht):\n{betreiber_link}\n\nIm Backend: {backend_link}" ),
			'en' => array( 'New request {nummer}: {zeitraum}', "New reservation request via {website}\n\n{$daten_be}\n\nConfirm or decline (the link only opens the overview):\n{betreiber_link}\n\nIn the backend: {backend_link}" ),
		),
		'betreiber.offen'    => array(
			'de' => array( 'Noch offen: Anfrage {nummer} ({zeitraum})', "Diese Anfrage wartet seit {offen_seit} auf eine Entscheidung. Ohne Antwort verfällt sie automatisch.\n\n{$daten_b}\n\nBestätigen oder ablehnen:\n{betreiber_link}" ),
			'en' => array( 'Still open: request {nummer} ({zeitraum})', "This request has been waiting for a decision since {offen_seit}. Without an answer it will expire automatically.\n\n{$daten_be}\n\nConfirm or decline:\n{betreiber_link}" ),
		),
		'betreiber.storniert' => array(
			'de' => array( 'Storniert durch Kunden: {nummer} ({zeitraum})', "Der Kunde hat storniert. Der Termin ist wieder frei.\n\n{$daten_b}" ),
			'en' => array( 'Cancelled by customer: {nummer} ({zeitraum})', "The customer has cancelled. The date is free again.\n\n{$daten_be}" ),
		),
		'betreiber.verfallen' => array(
			'de' => array( 'Verfallen: Anfrage {nummer} ({zeitraum})', "Diese Anfrage wurde nicht rechtzeitig entschieden und ist verfallen. Der Kunde wurde informiert, der Termin ist wieder frei.\n\n{$daten_b}" ),
			'en' => array( 'Expired: request {nummer} ({zeitraum})', "This request was not decided in time and has expired. The customer has been informed and the date is free again.\n\n{$daten_be}" ),
		),
	);
}

/**
 * Wortwahl der Website (Einstellung begriff): „buchen“ statt „reservieren“ in den deutschen Standardtexten.
 */
function hypetech_buchung_begriff( string $text ): string {
	if ( 'buchen' !== hypetech_buchung_einstellungen()['begriff'] ) {
		return $text;
	}
	return str_replace( array( 'Online-Reservierung', 'Jetzt reservieren', 'Reservierungsanfrage', 'Reservierung', 'reservieren' ), array( 'Online-Buchung', 'Jetzt buchen', 'Buchungsanfrage', 'Buchung', 'buchen' ), $text );
}

/**
 * Vorlage mit Überschreibungen aus dem Backend.
 *
 * @return array{0:string,1:string} [betreff, text]
 */
function hypetech_buchung_mail_vorlage( string $vorlage, string $sprache ): array {
	$alle     = hypetech_buchung_mail_vorlagen()[ $vorlage ] ?? array();
	$einst    = hypetech_buchung_einstellungen();
	$standard = ( 'de' === $sprache && 'du' === $einst['anrede'] ? ( $alle['de_du'] ?? null ) : null ) ?? $alle[ $sprache ] ?? array( '', '' );
	if ( 'de' === $sprache ) {
		$standard = array_map( 'hypetech_buchung_begriff', $standard );
	}
	$eigen    = (array) ( get_option( 'hypetech_buchung_mails', array() )[ $vorlage ][ $sprache ] ?? array() );
	return array(
		'' !== trim( (string) ( $eigen[0] ?? '' ) ) ? (string) $eigen[0] : $standard[0],
		'' !== trim( (string) ( $eigen[1] ?? '' ) ) ? (string) $eigen[1] : $standard[1],
	);
}

/**
 * Sprache der Website für Mails an den Betreiber.
 */
function hypetech_buchung_sprache_seite(): string {
	return str_starts_with( get_locale(), 'de' ) ? 'de' : 'en';
}

/**
 * Empfänger der Betreiber-Mails: Mail des Standorts, sonst Formular-Empfänger des Kerns, sonst Admin.
 */
function hypetech_buchung_betreiber_mail( array $standort ): string {
	foreach ( array( $standort['mail'] ?? '', get_option( 'hypetech_contact_recipient', '' ), get_option( 'admin_email' ) ) as $mail ) {
		if ( is_email( $mail ) ) {
			return (string) $mail;
		}
	}
	return '';
}

/**
 * Seite für die Links aus den Mails (Kunde: ansehen/stornieren, Betreiber: bestätigen/ablehnen).
 * Der Buchungs-Block (Teil 7) kann über den Filter auf seine eigene Seite verweisen.
 */
function hypetech_buchung_link( string $art, string $token ): string {
	$url = add_query_arg( 'kunde' === $art ? 'buchung' : 'buchung-betreiber', rawurlencode( $token ), home_url( '/' ) );
	return (string) apply_filters( 'hypetech_buchung_link', $url, $art, $token );
}

/**
 * Stammdaten zu einer Buchung für Texte (auch nach Deaktivierung von Bootstyp oder Standort).
 */
function hypetech_buchung_texte_kontext( array $b ): array {
	global $wpdb;
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	$standort = (array) json_decode( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT daten FROM `' . hypetech_buchung_tabelle( 'standorte' ) . '` WHERE id = %d', $b['standort_id'] ) ), true );
	$typ      = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM `' . hypetech_buchung_tabelle( 'bootstypen' ) . '` WHERE id = %d', $b['typ_id'] ) );
	$boot     = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM `' . hypetech_buchung_tabelle( 'boote' ) . '` WHERE id = %d', $b['boot_id'] ) );
	// phpcs:enable
	return array( 'standort' => $standort, 'typ' => $typ, 'boot' => $boot );
}

/**
 * Platzhalterwerte einer Buchung.
 */
function hypetech_buchung_mail_werte( array $b, string $sprache, array $extra = array() ): array {
	$k        = hypetech_buchung_texte_kontext( $b );
	$tz       = $k['standort']['zeitzone'] ?? wp_timezone_string();
	$storno_h = (int) hypetech_buchung_einstellungen()['storno_h'];
	$en       = 'en' === $sprache;
	$ort      = implode( ', ', array_filter( array( $k['standort']['name'] ?? '', $k['standort']['adresse'] ?? '' ) ) );
	$zeit     = static fn( int $ts ): string => hypetech_buchung_zeitpunkt_text( $ts, $tz, $sprache );
	$kontakt  = array_filter(
		array(
			'Name: ' . $b['name'],
			$b['mail'] ? ( $en ? 'Email: ' : 'Mail: ' ) . $b['mail'] : '',
			$b['telefon'] ? ( $en ? 'Phone: ' : 'Telefon: ' ) . $b['telefon'] : '',
			hypetech_buchung_adresse_text( $b ) ? ( $en ? 'Address: ' : 'Anschrift: ' ) . hypetech_buchung_adresse_text( $b ) : '',
		)
	);
	return $extra + array(
		'nummer'         => $b['nummer'],
		'name'           => $b['name'],
		'bootstyp'       => $k['typ'],
		'boot'           => $k['boot'],
		'ort'            => $ort,
		'zeitraum'       => hypetech_buchung_zeitraum_text( $b['start'], $b['ende'], $tz, $sprache ),
		'personen'       => (string) $b['personen'],
		'preis'          => null === $b['preis'] ? ( $en ? 'on request' : 'auf Anfrage' ) : hypetech_buchung_euro( $b['preis'] ),
		'storno_bis'     => $zeit( $b['start'] - ( 'angefragt' === $b['status'] ? 0 : $storno_h * 3600 ) ),
		'offen_seit'     => $zeit( $b['angefragt'] ),
		'link'           => hypetech_buchung_link( 'kunde', hypetech_buchung_kunden_token_fuer( $b ) ),
		'betreiber_link' => hypetech_buchung_link( 'betreiber', hypetech_buchung_betreiber_token_fuer( $b ) ),
		'backend_link'   => admin_url( 'admin.php?page=hypetech-buchung&buchung=' . $b['id'] ),
		'kontakt'        => implode( "\n", $kontakt ),
		'anmerkung'      => '' !== trim( (string) $b['anmerkung'] ) ? ( $en ? 'Note: ' : 'Anmerkung: ' ) . $b['anmerkung'] : '',
		'text'           => '',
		'firma'          => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		'website'        => home_url( '/' ),
	);
}

/**
 * Kalenderdatei einer Buchung (Bestätigung bzw. Absage).
 */
function hypetech_buchung_ics_fuer( array $b, bool $abgesagt ): string {
	$k = hypetech_buchung_texte_kontext( $b );
	return hypetech_buchung_ics(
		array(
			'uid'          => $b['nummer'] . '@' . wp_parse_url( home_url(), PHP_URL_HOST ),
			'start'        => $b['start'],
			'ende'         => $b['ende'],
			'jetzt'        => time(),
			'titel'        => $k['typ'] . ' – ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . ' (' . $b['nummer'] . ')',
			'ort'          => implode( ', ', array_filter( array( $k['standort']['name'] ?? '', $k['standort']['adresse'] ?? '' ) ) ),
			'beschreibung' => $b['nummer'] . "\n" . hypetech_buchung_link( 'kunde', hypetech_buchung_kunden_token_fuer( $b ) ),
			'abgesagt'     => $abgesagt,
			// Jede Zeitänderung erhöht die Sequenz, damit Kalender den Termin ersetzen statt verdoppeln.
			'sequenz'      => hypetech_buchung_aenderungen( $b['id'] ) + ( $abgesagt ? 1 : 0 ),
		)
	);
}

/**
 * Wurde diese Vorlage für die Buchung schon versendet?
 */
function hypetech_buchung_mail_gesendet( array $b, string $vorlage ): bool {
	return in_array( $vorlage, explode( ',', (string) $b['mails'] ), true );
}

/**
 * Eine Mail versenden (höchstens einmal je Buchung und Vorlage).
 *
 * @param array       $extra Zusätzliche Platzhalter (z. B. text = Nachricht des Betreibers).
 * @param string|null $ics   Kalenderdatei als Anhang.
 */
function hypetech_buchung_mail_senden( array $b, string $vorlage, array $extra = array(), ?string $ics = null ): bool {
	global $wpdb;
	$an_kunde = str_starts_with( $vorlage, 'kunde.' );
	$einmalig = ! in_array( $vorlage, HYPETECH_BUCHUNG_MAILS_WIEDERHOLBAR, true );
	if ( ( $einmalig && hypetech_buchung_mail_gesendet( $b, $vorlage ) ) || ( $an_kunde && ( ! is_email( $b['mail'] ) || $b['anonymisiert'] ) ) ) {
		return false;
	}
	// Backend: „Kunden per Mail informieren“ abgewählt.
	if ( ! apply_filters( 'hypetech_buchung_mail_senden', true, $vorlage, $b ) ) {
		return false;
	}
	$sprache = $an_kunde ? hypetech_buchung_sprache( $b['sprache'] ) : hypetech_buchung_sprache_seite();
	$k       = hypetech_buchung_texte_kontext( $b );
	$an      = $an_kunde ? $b['mail'] : hypetech_buchung_betreiber_mail( $k['standort'] );
	if ( ! $an ) {
		return false;
	}
	list( $betreff, $text ) = hypetech_buchung_mail_vorlage( $vorlage, $sprache );
	$werte   = hypetech_buchung_mail_werte( $b, $sprache, $extra );
	$betreff = str_replace( array( "\r", "\n" ), ' ', hypetech_buchung_platzhalter( $betreff, $werte ) );
	$text    = preg_replace( "/\n{3,}/", "\n\n", hypetech_buchung_platzhalter( $text, $werte ) );

	$antwort = $an_kunde ? hypetech_buchung_betreiber_mail( $k['standort'] ) : ( is_email( $b['mail'] ) ? $b['mail'] : '' );
	$kopf    = array( 'Content-Type: text/plain; charset=UTF-8' );
	if ( $antwort ) {
		$kopf[] = 'Reply-To: ' . str_replace( array( "\r", "\n", '<', '>' ), '', $antwort );
	}

	$anhang = array();
	$ordner = '';
	if ( null !== $ics ) {
		$ordner = trailingslashit( get_temp_dir() ) . 'hypetech-buchung-' . wp_generate_password( 12, false ) . '/';
		if ( wp_mkdir_p( $ordner ) && false !== file_put_contents( $ordner . $b['nummer'] . '.ics', $ics ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			$anhang[] = $ordner . $b['nummer'] . '.ics';
		}
	}
	$ok = wp_mail( $an, $betreff, $text, $kopf, $anhang );
	foreach ( $anhang as $datei ) {
		wp_delete_file( $datei );
	}
	if ( $ordner && is_dir( $ordner ) ) {
		rmdir( $ordner ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	if ( $ok && $einmalig ) {
		$wpdb->query( $wpdb->prepare( 'UPDATE `' . hypetech_buchung_tabelle( 'buchungen' ) . "` SET mails = TRIM(BOTH ',' FROM CONCAT(mails, ',', %s)) WHERE id = %d", $vorlage, $b['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	}
	hypetech_buchung_protokoll( $b['id'], $ok ? 'mail' : 'mail_fehler', 'system', $vorlage );
	return $ok;
}

/**
 * Neue Buchung: Eingangsbestätigung an den Kunden, Anfrage an den Betreiber. Vom Betreiber selbst
 * angelegte Buchungen: keine Betreiber-Mail; sofort bestätigte bekommen gleich die Bestätigung.
 */
function hypetech_buchung_mails_neu( int $id ): void {
	$b = hypetech_buchung_laden( $id );
	if ( ! $b ) {
		return;
	}
	if ( 'bestaetigt' === $b['status'] ) {
		hypetech_buchung_mail_senden( $b, 'kunde.bestaetigt', array(), hypetech_buchung_ics_fuer( $b, false ) );
		return;
	}
	hypetech_buchung_mail_senden( $b, 'kunde.eingang' );
	if ( 'web' === $b['quelle'] ) {
		hypetech_buchung_mail_senden( hypetech_buchung_laden( $id ), 'betreiber.neu' );
	}
}

/**
 * Statuswechsel → Mails.
 */
function hypetech_buchung_mails_status( int $id, string $alt, string $neu, string $durch, string $text ): void {
	$b = hypetech_buchung_laden( $id );
	if ( ! $b ) {
		return;
	}
	$extra = array( 'text' => $text );
	switch ( $neu ) {
		case 'bestaetigt':
			hypetech_buchung_mail_senden( $b, 'kunde.bestaetigt', $extra, hypetech_buchung_ics_fuer( $b, false ) );
			break;
		case 'abgelehnt':
			hypetech_buchung_mail_senden( $b, 'kunde.abgelehnt', $extra );
			break;
		case 'storniert':
		case 'abgesagt':
			$ics = 'bestaetigt' === $alt ? hypetech_buchung_ics_fuer( $b, true ) : null;
			hypetech_buchung_mail_senden( $b, 'kunde.' . $neu, $extra, $ics );
			if ( 'storniert' === $neu && 'kunde' === $durch ) {
				hypetech_buchung_mail_senden( hypetech_buchung_laden( $id ), 'betreiber.storniert' );
			}
			break;
		case 'verfallen':
			hypetech_buchung_mail_senden( $b, 'kunde.verfallen' );
			hypetech_buchung_mail_senden( hypetech_buchung_laden( $id ), 'betreiber.verfallen' );
			break;
	}
}

/**
 * Anzahl Zeitänderungen einer Buchung (Sequenz der Kalenderdatei).
 */
function hypetech_buchung_aenderungen( int $id ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . hypetech_buchung_tabelle( 'protokoll' ) . "` WHERE buchung_id = %d AND aktion = 'verschoben'", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
}

/**
 * Zeitänderung durch den Betreiber → Mail an den Kunden (bestätigte mit neuer Kalenderdatei). Ob der Kunde
 * informiert wird, entscheidet der Betreiber im Backend (über den Filter hypetech_buchung_mail_senden).
 */
function hypetech_buchung_mails_verschoben( int $id, array $alt, string $text = '' ): void {
	$b = hypetech_buchung_laden( $id );
	if ( ! $b ) {
		return;
	}
	hypetech_buchung_mail_senden( $b, 'kunde.geaendert', array( 'text' => $text ), 'bestaetigt' === $b['status'] ? hypetech_buchung_ics_fuer( $b, false ) : null );
}
