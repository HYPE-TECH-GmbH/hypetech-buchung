<?php
/**
 * Rechte (SPEC 9).
 *
 * hypetech_buchungen          – Buchungen sehen, bestätigen, ablehnen, umbuchen, manuell anlegen, Sperrzeiten
 * hypetech_buchung_stammdaten – Standorte, Bootstypen, Boote, Tarife, Extras, Mailtexte, Einstellungen
 *
 * Die Rechte werden zur Laufzeit vergeben (user_has_cap), nicht in der Rolle gespeichert: Der Kern legt die
 * Rolle hypetech_kunde bei jedem Kern-Update neu an, gespeicherte Zusatzrechte gingen dabei verloren.
 * Administratoren haben beide, die Kundenrolle beide (der Betreiber pflegt Boote und Preise selbst);
 * Stammdaten für Kunden lassen sich mit der Option hypetech_buchung_kunde_stammdaten = 0 abschalten.
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

const HYPETECH_BUCHUNG_RECHTE = array( 'hypetech_buchungen', 'hypetech_buchung_stammdaten' );

add_filter(
	'user_has_cap',
	static function ( array $allcaps, array $caps, array $args, WP_User $user ): array {
		if ( ! array_intersect( $caps, HYPETECH_BUCHUNG_RECHTE ) ) {
			return $allcaps;
		}
		if ( ! empty( $allcaps['manage_options'] ) ) {
			$allcaps['hypetech_buchungen']          = true;
			$allcaps['hypetech_buchung_stammdaten'] = true;
		} elseif ( in_array( HYPETECH_ROLE, (array) $user->roles, true ) ) {
			$allcaps['hypetech_buchungen']          = true;
			$allcaps['hypetech_buchung_stammdaten'] = (bool) get_option( 'hypetech_buchung_kunde_stammdaten', 1 );
		}
		return $allcaps;
	},
	20,
	4
);

/*
 * Der Kern blendet für Kunden alle Menüs außer einer festen Liste aus. Ab Kern 1.6.0 lässt sich die Liste
 * über diesen Filter erweitern (Teil 3); vorher sieht der Kunde das Menü nicht, Admins schon.
 */
add_filter(
	'hypetech_kunde_menue',
	static function ( array $erlaubt ): array {
		$erlaubt[] = 'hypetech-buchung';
		return $erlaubt;
	}
);
