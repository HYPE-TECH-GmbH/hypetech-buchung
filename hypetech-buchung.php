<?php
/**
 * Plugin Name:       HYPE:TECH Buchung
 * Description:       Reservierungssystem für Verleih-Betriebe: Standorte, Boote, Tarife, Anfragen mit Bestätigung, Mails und Google-Kalender.
 * Version:           0.1.2
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Requires Plugins:  hypetech-core
 * Author:            HYPE:TECH
 * License:           GPL-2.0-or-later
 * Text Domain:       hypetech-buchung
 * Update URI:        hypetech-buchung
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

const HYPETECH_BUCHUNG_VERSION = '0.1.2';
define( 'HYPETECH_BUCHUNG_FILE', __FILE__ );
define( 'HYPETECH_BUCHUNG_DIR', __DIR__ );

/*
 * Update-Quelle: JSON-Manifest des neuesten Releases (siehe bin/release.mjs). Öffentliches Repo
 * wie der Kern (Entscheidung #27/#31). In wp-config.php überschreibbar, leer = Updater aus.
 */
if ( ! defined( 'HYPETECH_BUCHUNG_UPDATE_JSON' ) ) {
	define( 'HYPETECH_BUCHUNG_UPDATE_JSON', 'https://github.com/HYPE-TECH-GmbH/hypetech-buchung/releases/latest/download/update.json' );
}

// Engine (ohne WordPress-Aufrufe) und alles, was auch ohne Kern laufen muss.
require_once __DIR__ . '/includes/engine/zeit.php';
require_once __DIR__ . '/includes/engine/stammdaten.php';
require_once __DIR__ . '/includes/engine/verfuegbarkeit.php';
require_once __DIR__ . '/includes/engine/preis.php';
require_once __DIR__ . '/includes/engine/ablauf.php';
require_once __DIR__ . '/includes/engine/texte.php';
require_once __DIR__ . '/includes/engine/formular.php';
require_once __DIR__ . '/includes/installer.php';
require_once __DIR__ . '/includes/updater.php';

register_activation_hook( __FILE__, 'hypetech_buchung_installieren' );
register_deactivation_hook(
	__FILE__,
	static function (): void {
		wp_clear_scheduled_hook( 'hypetech_buchung_cron' );
	}
);

/*
 * Der Kern wird alphabetisch nach diesem Plugin geladen, deshalb erst bei plugins_loaded prüfen.
 * Ohne Kern (z. B. versehentlich deaktiviert) bleibt alles außer Updater und Hinweis aus.
 */
add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! defined( 'HYPETECH_CORE_VERSION' ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					if ( current_user_can( 'activate_plugins' ) ) {
						echo '<div class="notice notice-error"><p>' . esc_html__( 'HYPE:TECH Buchung braucht das Plugin „HYPE:TECH Core“. Buchungen sind ausgeschaltet, bis es aktiv ist.', 'hypetech-buchung' ) . '</p></div>';
					}
				}
			);
			return;
		}
		hypetech_buchung_schema_aktualisieren();
		require_once __DIR__ . '/includes/rechte.php';
		require_once __DIR__ . '/includes/buchungen.php';
		require_once __DIR__ . '/includes/rest.php';
		require_once __DIR__ . '/includes/mails.php';
		require_once __DIR__ . '/includes/links.php';
		require_once __DIR__ . '/includes/cron.php';
		require_once __DIR__ . '/includes/block.php';
		require_once __DIR__ . '/includes/admin.php';
		require_once __DIR__ . '/includes/import.php';
	},
	20
);
