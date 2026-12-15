<?php
/**
 * Seiten hinter den Mail-Links (SPEC 6): ?buchung=<kundentoken> und ?buchung-betreiber=<betreibertoken>.
 *
 * GET zeigt nur an (Linkscanner, Mail-Vorschauen lösen nichts aus), erst das Absenden des Formulars
 * ändert den Status; danach Weiterleitung (POST → Redirect → GET). Eigene, schlichte Seite ohne Theme,
 * nie im Cache, nicht indexiert, ohne Referrer (der Token steht in der URL).
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

add_action( 'template_redirect', 'hypetech_buchung_link_seite', 0 );

function hypetech_buchung_link_seite(): void {
	// phpcs:disable WordPress.Security.NonceVerification -- Der signierte Token in der URL ist die Berechtigung.
	$kunde     = isset( $_GET['buchung'] ) ? sanitize_text_field( wp_unslash( $_GET['buchung'] ) ) : '';
	$betreiber = isset( $_GET['buchung-betreiber'] ) ? sanitize_text_field( wp_unslash( $_GET['buchung-betreiber'] ) ) : '';
	if ( '' === $kunde && '' === $betreiber ) {
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'Referrer-Policy: no-referrer' );
	header( 'X-LiteSpeed-Cache-Control: no-cache' );

	$ist_betreiber = '' !== $betreiber;
	$b             = null;
	if ( ! hypetech_buchung_limit( 'link', 30, 10 * MINUTE_IN_SECONDS ) ) {
		$b = $ist_betreiber ? hypetech_buchung_per_betreibertoken( $betreiber ) : hypetech_buchung_per_kundentoken( $kunde );
	}
	$sprache = $ist_betreiber || ! $b ? hypetech_buchung_sprache_seite() : hypetech_buchung_sprache( $b['sprache'] );
	$t       = static fn( string $de, string $en ) => 'en' === $sprache ? $en : $de;
	$du      = ! $ist_betreiber && 'du' === hypetech_buchung_einstellungen()['anrede'];
	$hier    = $ist_betreiber ? hypetech_buchung_link( 'betreiber', $betreiber ) : hypetech_buchung_link( 'kunde', $kunde );

	if ( ! $b ) {
		status_header( 404 );
		hypetech_buchung_link_ausgeben( $t( 'Link ungültig', 'Invalid link' ), '<p>' . esc_html( $ist_betreiber ? $t( 'Dieser Link ist ungültig oder abgelaufen (gültig bis Buchungsbeginn). Bitte im Backend entscheiden.', 'This link is invalid or has expired (valid until the booking starts). Please decide in the backend.' ) : $t( $du ? 'Dieser Link ist ungültig oder nicht mehr verfügbar. Bitte melde dich direkt bei uns.' : 'Dieser Link ist ungültig oder nicht mehr verfügbar. Bitte wenden Sie sich direkt an uns.', 'This link is invalid or no longer available. Please contact us directly.' ) ) . '</p>', $sprache );
	}

	$meldung = '';
	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		$aktion = isset( $_POST['aktion'] ) ? sanitize_key( wp_unslash( $_POST['aktion'] ) ) : '';
		$ziel   = array( 'bestaetigen' => 'bestaetigt', 'ablehnen' => 'abgelehnt', 'stornieren' => 'storniert' )[ $aktion ] ?? '';
		$darf   = $ist_betreiber ? in_array( $aktion, array( 'bestaetigen', 'ablehnen' ), true ) : 'stornieren' === $aktion;
		$text   = isset( $_POST['text'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['text'] ) ), 0, 2000 ) : '';
		$ok     = $darf ? hypetech_buchung_status_setzen( $b['id'], $ziel, $ist_betreiber ? 'betreiber-link' : 'kunde', $text ) : hypetech_buchung_fehler( 'rolle' );
		if ( true === $ok ) {
			wp_safe_redirect( add_query_arg( 'erledigt', $aktion, $hier ), 303 );
			exit;
		}
		$meldung = $ok->get_error_message();
	}
	// phpcs:enable

	$v       = hypetech_buchung_ansicht( $b, $ist_betreiber );
	$tz      = hypetech_buchung_texte_kontext( $b )['standort']['zeitzone'] ?? wp_timezone_string();
	$labels  = array(
		'angefragt'  => $t( 'Angefragt – wartet auf Bestätigung', 'Requested – awaiting confirmation' ),
		'bestaetigt' => $t( 'Bestätigt', 'Confirmed' ),
		'abgelehnt'  => $t( 'Abgelehnt', 'Declined' ),
		'verfallen'  => $t( 'Verfallen', 'Expired' ),
		'storniert'  => $t( 'Storniert', 'Cancelled' ),
		'abgesagt'   => $t( 'Abgesagt', 'Cancelled by us' ),
		'erledigt'   => $t( 'Erledigt', 'Completed' ),
	);
	$zeilen = array(
		$t( 'Status', 'Status' )      => $labels[ $v['status'] ] ?? $v['status'],
		$t( 'Boot', 'Boat' )          => $v['bootstyp'] . ( $ist_betreiber && $v['boot'] ? ' – ' . $v['boot'] : '' ),
		$t( 'Termin', 'Date' )        => hypetech_buchung_zeitraum_text( $v['start'], $v['ende'], $tz, $sprache ),
		$t( 'Ort', 'Location' )       => implode( ', ', array_filter( array( $v['standort']['name'], $v['standort']['adresse'] ) ) ),
		$t( 'Personen', 'Persons' )   => (string) $v['personen'],
		$t( 'Richtpreis', 'Price (guide)' ) => null === $v['preis']['summe'] ? $t( 'auf Anfrage', 'on request' ) : $v['preis']['text'],
	);
	if ( $ist_betreiber ) {
		$zeilen += array(
			$t( 'Name', 'Name' )          => $v['name'],
			$t( 'Mail', 'Email' )         => $v['mail'],
			$t( 'Telefon', 'Phone' )      => $v['telefon'],
			$t( 'Anschrift', 'Address' )  => $v['adresse'] ?? '',
			$t( 'Anmerkung', 'Note' )     => $v['anmerkung'],
		);
	}

	$html = '';
	$fertig = isset( $_GET['erledigt'] ) ? sanitize_key( wp_unslash( $_GET['erledigt'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$texte  = array(
		'bestaetigen' => $t( 'Die Buchung ist bestätigt. Der Kunde bekommt eine Mail mit Kalenderdatei.', 'The booking is confirmed. The customer receives an email with a calendar file.' ),
		'ablehnen'    => $t( 'Die Anfrage ist abgelehnt. Der Kunde wurde informiert, der Termin ist wieder frei.', 'The request has been declined. The customer has been informed and the date is free again.' ),
		'stornieren'  => $t( $du ? 'Deine Buchung ist storniert. Du bekommst eine Bestätigung per Mail.' : 'Ihre Buchung ist storniert. Sie bekommen eine Bestätigung per Mail.', 'Your booking has been cancelled. You will receive a confirmation by email.' ),
	);
	if ( isset( $texte[ $fertig ] ) ) {
		$html .= '<p class="ok" role="status">' . esc_html( $texte[ $fertig ] ) . '</p>';
	}
	if ( $meldung ) {
		$html .= '<p class="fehler" role="alert">' . esc_html( $meldung ) . '</p>';
	}
	$html .= '<dl>';
	foreach ( $zeilen as $k => $wert ) {
		if ( '' !== trim( (string) $wert ) ) {
			$html .= '<dt>' . esc_html( $k ) . '</dt><dd>' . nl2br( esc_html( (string) $wert ) ) . '</dd>';
		}
	}
	$html .= '</dl>';

	$form = static fn( string $inhalt ) => '<form method="post" action="' . esc_url( $hier ) . '">' . $inhalt . '</form>';
	if ( $ist_betreiber ) {
		if ( in_array( 'bestaetigen', $v['aktionen'], true ) ) {
			$html .= $form( '<input type="hidden" name="aktion" value="bestaetigen"><label for="text-ja">' . esc_html( $t( 'Nachricht an den Kunden (optional)', 'Message to the customer (optional)' ) ) . '</label><textarea id="text-ja" name="text" rows="2"></textarea><button type="submit">' . esc_html( $t( 'Bestätigen', 'Confirm' ) ) . '</button>' );
		}
		if ( in_array( 'ablehnen', $v['aktionen'], true ) ) {
			$html .= $form( '<input type="hidden" name="aktion" value="ablehnen"><label for="text-nein">' . esc_html( $t( 'Grund oder Alternativvorschlag (optional, geht an den Kunden)', 'Reason or alternative (optional, sent to the customer)' ) ) . '</label><textarea id="text-nein" name="text" rows="2"></textarea><button type="submit" class="zweit">' . esc_html( $t( 'Ablehnen', 'Decline' ) ) . '</button>' );
		}
		if ( ! $v['aktionen'] && ! $fertig ) {
			$html .= '<p>' . esc_html( $t( 'Hier ist nichts mehr zu entscheiden.', 'There is nothing left to decide here.' ) ) . '</p>';
		}
		$html .= '<p><a href="' . esc_url( admin_url( 'admin.php?page=hypetech-buchung' ) ) . '">' . esc_html( $t( 'Zum Backend', 'Go to the backend' ) ) . '</a></p>';
	} elseif ( $v['stornierbar'] ) {
		$bis   = hypetech_buchung_zeitpunkt_text( $v['storno_bis'], $tz, $sprache );
		$html .= $form( '<input type="hidden" name="aktion" value="stornieren"><p>' . esc_html( sprintf( $t( 'Stornieren ist über dieses Formular bis %s möglich.', 'You can cancel using this form until %s.' ), $bis ) ) . '</p><button type="submit" class="zweit">' . esc_html( 'angefragt' === $v['status'] ? $t( 'Anfrage zurückziehen', 'Withdraw request' ) : $t( 'Buchung stornieren', 'Cancel booking' ) ) . '</button>' );
	} elseif ( in_array( $v['status'], HYPETECH_BUCHUNG_STATUS_BELEGT, true ) ) {
		$html .= '<p>' . esc_html( $t( $du ? 'Eine Stornierung über diesen Link ist nicht mehr möglich. Bitte melde dich direkt bei uns.' : 'Eine Stornierung über diesen Link ist nicht mehr möglich. Bitte wenden Sie sich direkt an uns.', 'Cancelling via this link is no longer possible. Please contact us directly.' ) ) . '</p>';
	}

	hypetech_buchung_link_ausgeben( ( $ist_betreiber ? $t( 'Anfrage', 'Request' ) : $t( $du ? 'Deine Buchung' : 'Ihre Buchung', 'Your booking' ) ) . ' ' . $v['nummer'], $html, $sprache );
}

/**
 * Schlichte, eigenständige Seite (ohne Theme, ohne externe Ressourcen).
 */
function hypetech_buchung_link_ausgeben( string $titel, string $inhalt, string $sprache ): void {
	$firma = get_bloginfo( 'name' );
	header( 'Content-Type: text/html; charset=utf-8' );
	echo '<!DOCTYPE html><html lang="' . esc_attr( $sprache ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>' . esc_html( $titel . ' – ' . $firma ) . '</title>'
		. '<style>body{font:16px/1.5 system-ui,sans-serif;margin:0;background:#f4f5f7;color:#1d2327}main{max-width:36rem;margin:2rem auto;background:#fff;padding:1.5rem 1.5rem 1rem;border-radius:8px}h1{font-size:1.4rem;margin:0 0 1rem}dl{display:grid;grid-template-columns:auto 1fr;gap:.35rem 1rem;margin:0 0 1.5rem}dt{font-weight:600}dd{margin:0}form{margin:0 0 1.25rem}label{display:block;font-size:.9rem;margin-bottom:.25rem}textarea{width:100%;box-sizing:border-box;font:inherit;margin-bottom:.5rem}button{font:inherit;padding:.6rem 1.2rem;border:0;border-radius:6px;background:#1d4ed8;color:#fff;cursor:pointer}button.zweit{background:#4b5563}button:focus-visible,a:focus-visible{outline:3px solid #f59e0b;outline-offset:2px}.ok{background:#e7f6ec;padding:.75rem;border-radius:6px}.fehler{background:#fde8e8;padding:.75rem;border-radius:6px}footer{font-size:.85rem;color:#50575e;margin-top:1rem}</style></head>'
		. '<body><main><h1>' . esc_html( $titel ) . '</h1>' . $inhalt // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- oben escaped zusammengesetzt.
		. '<footer><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( $firma ) . '</a></footer></main></body></html>';
	exit;
}
