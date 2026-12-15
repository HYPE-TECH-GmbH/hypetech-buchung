<?php
/**
 * Ausgabe des Blocks hypetech/buchung. Nur der Rahmen: view.js lädt Katalog und Verfügbarkeit über REST.
 * Ohne JavaScript steht ein Hinweis da (eine Reservierung ohne Verfügbarkeitsprüfung gibt es nicht).
 *
 * @var array $attributes Block-Attribute.
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'hypetech_buchung_block_sprache' ) ) {
	return; // Kern fehlt: Plugin läuft nur mit Updater und Hinweis.
}

$hypetech_b_sprache = hypetech_buchung_block_sprache();
$hypetech_b_t       = static fn( string $de, string $en ): string => 'en' === $hypetech_b_sprache ? $en : $de;
$hypetech_b_du      = 'du' === hypetech_buchung_einstellungen()['anrede'];

$hypetech_b_priv = (string) ( $attributes['privacyUrl'] ?? '' );
if ( '' === $hypetech_b_priv ) {
	$hypetech_b_priv = get_privacy_policy_url() ? get_privacy_policy_url() : home_url( 'en' === $hypetech_b_sprache ? '/privacy-policy/' : '/datenschutz/' );
} elseif ( ! preg_match( '#^https?://#', $hypetech_b_priv ) ) {
	$hypetech_b_priv = home_url( $hypetech_b_priv );
}

$hypetech_b_daten = array(
	'data-rest'       => esc_url_raw( rest_url( HYPETECH_BUCHUNG_REST_NS . '/' ) ),
	'data-sprache'    => $hypetech_b_sprache,
	'data-standort'   => (string) (int) ( $attributes['standort'] ?? 0 ),
	'data-bootstyp'   => (string) (int) ( $attributes['bootstyp'] ?? 0 ),
	'data-datenschutz' => esc_url_raw( $hypetech_b_priv ),
	'data-loeschen'   => (string) (int) hypetech_buchung_einstellungen()['loeschen_monate'],
);
$hypetech_b_attr = get_block_wrapper_attributes( array( 'class' => 'htb' ) );
foreach ( $hypetech_b_daten as $hypetech_b_k => $hypetech_b_v ) {
	$hypetech_b_attr .= ' ' . $hypetech_b_k . '="' . esc_attr( $hypetech_b_v ) . '"';
}
?>
<div <?php echo $hypetech_b_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- oben escaped. ?>>
	<p class="htb__ohne-js"><?php echo esc_html( $hypetech_b_t( hypetech_buchung_begriff( $hypetech_b_du ? 'Die Online-Reservierung braucht JavaScript. Bitte aktiviere es oder melde dich direkt bei uns.' : 'Die Online-Reservierung braucht JavaScript. Bitte aktivieren Sie es oder nehmen Sie direkt Kontakt mit uns auf.' ), 'Online booking needs JavaScript. Please enable it or contact us directly.' ) ); ?></p>
</div>
