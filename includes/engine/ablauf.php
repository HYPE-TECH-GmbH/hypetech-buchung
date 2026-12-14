<?php
/**
 * Engine: Ablauf einer Buchung (SPEC 5) – Status-Übergänge, Buchungsnummern, Tokens.
 * Ohne WordPress-Aufrufe; Geheimnisse und Zeit werden übergeben, damit alles testbar bleibt.
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Erlaubte Übergänge: alt => [ neu => [Rollen] ]. Rollen: kunde, betreiber, system.
 * Alles andere ist endgültig (abgelehnt, verfallen, storniert, abgesagt, erledigt).
 */
const HYPETECH_BUCHUNG_UEBERGAENGE = array(
	'angefragt'  => array(
		'bestaetigt' => array( 'betreiber' ),
		'abgelehnt'  => array( 'betreiber' ),
		'abgesagt'   => array( 'betreiber' ),
		'storniert'  => array( 'kunde', 'betreiber' ),
		'verfallen'  => array( 'system' ),
	),
	'bestaetigt' => array(
		'storniert' => array( 'kunde', 'betreiber' ),
		'abgesagt'  => array( 'betreiber' ),
		'erledigt'  => array( 'system' ),
	),
);

/**
 * Rolle aus dem Protokoll-Wert „durch“: kunde, system, betreiber-link oder nutzer:<ID>.
 */
function hypetech_buchung_rolle( string $durch ): string {
	if ( 'kunde' === $durch || 'system' === $durch ) {
		return $durch;
	}
	return 'betreiber';
}

/**
 * Darf $durch eine Buchung von $alt nach $neu setzen?
 *
 * Kunde storniert eine angefragte Buchung bis zum Beginn, eine bestätigte nur bis storno_h vor Beginn.
 * „erledigt“ erst nach dem Ende. Ergebnis: true oder Fehlercode (status, rolle, frist, zu_frueh).
 *
 * @param array $buchung ['status','start','ende'].
 * @return true|string
 */
function hypetech_buchung_uebergang( array $buchung, string $neu, string $durch, int $jetzt, int $storno_h ) {
	$alt = $buchung['status'];
	if ( ! isset( HYPETECH_BUCHUNG_UEBERGAENGE[ $alt ][ $neu ] ) ) {
		return 'status';
	}
	$rolle = hypetech_buchung_rolle( $durch );
	if ( ! in_array( $rolle, HYPETECH_BUCHUNG_UEBERGAENGE[ $alt ][ $neu ], true ) ) {
		return 'rolle';
	}
	if ( 'kunde' === $rolle && 'storniert' === $neu ) {
		$grenze = (int) $buchung['start'] - ( 'bestaetigt' === $alt ? $storno_h * 3600 : 0 );
		if ( $jetzt >= $grenze ) {
			return 'frist';
		}
	}
	if ( 'erledigt' === $neu && $jetzt < (int) $buchung['ende'] ) {
		return 'zu_frueh';
	}
	return true;
}

/**
 * Lesbare Buchungsnummer, z. B. B-2026-0142 (vierstellig, danach wächst sie einfach weiter).
 */
function hypetech_buchung_nummer( int $jahr, int $laufend ): string {
	return sprintf( 'B-%d-%04d', $jahr, $laufend );
}

/**
 * Laufende Nummer aus einer Buchungsnummer (0, wenn das Format nicht passt).
 */
function hypetech_buchung_nummer_laufend( string $nummer ): int {
	return preg_match( '/^B-\d{4}-(\d+)$/', $nummer, $m ) ? (int) $m[1] : 0;
}

/**
 * Zufälliges Geheimnis je Buchung (64 Hex-Zeichen, Spalte token_hash). Daraus und aus dem Geheimnis der
 * Website (Salts in wp-config.php) werden Kunden- und Betreiber-Links signiert. Die Datenbank allein reicht
 * also nicht, um gültige Links zu bauen; Leeren des Feldes (Anonymisierung) macht alle Links ungültig.
 */
function hypetech_buchung_geheimnis_neu(): string {
	return bin2hex( random_bytes( 32 ) );
}

/**
 * Kundentoken „<id>-<signatur>“ – jederzeit neu erzeugbar (für jede Mail), unbefristet gültig bis zur Anonymisierung.
 */
function hypetech_buchung_kunden_token( int $id, string $token_hash, string $geheim ): string {
	return $id . '-' . substr( hash_hmac( 'sha256', "kunde|{$id}|{$token_hash}", $geheim ), 0, 32 );
}

/**
 * Buchungs-ID aus einem Kundentoken (0 bei falschem Format).
 */
function hypetech_buchung_kunden_token_id( string $token ): int {
	return preg_match( '/^(\d{1,19})-[0-9a-f]{32}$/', $token, $m ) ? (int) $m[1] : 0;
}

/**
 * Ist ein Kundentoken für diese Buchung gültig?
 */
function hypetech_buchung_kunden_token_pruefen( string $token, int $id, string $token_hash, string $geheim ): bool {
	return '' !== $token_hash && hypetech_buchung_kunden_token_id( $token ) === $id
		&& hash_equals( hypetech_buchung_kunden_token( $id, $token_hash, $geheim ), $token );
}

/**
 * Signierter Betreiber-Token „<id>.<ablauf>.<signatur>“ (Bestätigen/Ablehnen per Mail-Link).
 *
 * Die Signatur bindet das Geheimnis der Buchung ein: Nach der Anonymisierung sind alte Links
 * ungültig. Gültig bis $ablauf (Standard: Buchungsbeginn).
 */
function hypetech_buchung_betreiber_token( int $id, int $ablauf, string $token_hash, string $geheim ): string {
	return $id . '.' . $ablauf . '.' . hypetech_buchung_betreiber_signatur( $id, $ablauf, $token_hash, $geheim );
}

function hypetech_buchung_betreiber_signatur( int $id, int $ablauf, string $token_hash, string $geheim ): string {
	return substr( hash_hmac( 'sha256', "betreiber|{$id}|{$ablauf}|{$token_hash}", $geheim ), 0, 32 );
}

/**
 * Zerlegt einen Betreiber-Token. Ergebnis: ['id','ablauf','signatur'] oder null bei falschem Format.
 */
function hypetech_buchung_betreiber_token_lesen( string $token ): ?array {
	if ( ! preg_match( '/^(\d{1,19})\.(\d{1,19})\.([0-9a-f]{32})$/', $token, $m ) ) {
		return null;
	}
	return array( 'id' => (int) $m[1], 'ablauf' => (int) $m[2], 'signatur' => $m[3] );
}

/**
 * Ist ein Betreiber-Token für diese Buchung gültig? Ergebnis: true oder Fehlercode (format, signatur, abgelaufen).
 *
 * @return true|string
 */
function hypetech_buchung_betreiber_token_pruefen( string $token, int $id, string $token_hash, string $geheim, int $jetzt ) {
	$t = hypetech_buchung_betreiber_token_lesen( $token );
	if ( ! $t || $t['id'] !== $id || '' === $token_hash ) {
		return 'format';
	}
	if ( ! hash_equals( hypetech_buchung_betreiber_signatur( $id, $t['ablauf'], $token_hash, $geheim ), $t['signatur'] ) ) {
		return 'signatur';
	}
	return $jetzt < $t['ablauf'] ? true : 'abgelaufen';
}
