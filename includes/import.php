<?php
/**
 * Import von site.json → buchung (SPEC 10) über den Kern-Filter hypetech_import_site (Kern ≥ 1.6.0).
 *
 * Modi wie beim Kern-Import:
 * - neu / alle: nur fehlende Stammdaten anlegen (Schlüssel `schluessel`, Boote je Typ über den Namen).
 *   Was der Kunde im Backend gepflegt hat, bleibt unverändert.
 * - erzwingen: vorhandene Stammdaten mit dem Stand aus site.json überschreiben (lokal: Repo ist die Wahrheit).
 * Nie gelöscht wird: Stammdaten, die in site.json fehlen, Boote, Buchungen, Sperrzeiten.
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'hypetech_import_site', 'hypetech_buchung_import', 10, 4 );

/**
 * Filter-Callback: eigenen Teil von site.json importieren und Protokollzeilen anhängen.
 */
function hypetech_buchung_import( array $log, array $site, string $root, string $modus ): array {
	if ( empty( $site['buchung'] ) || ! is_array( $site['buchung'] ) ) {
		return $log;
	}
	hypetech_buchung_schema_aktualisieren();
	$ergebnis = hypetech_buchung_import_daten( $site['buchung'], 'erzwingen' === $modus );
	foreach ( $ergebnis['hinweise'] as $hinweis ) {
		$log[] = 'WARNUNG: Buchung: ' . $hinweis;
	}
	$log[] = 'Buchung: ' . implode( ', ', $ergebnis['zeilen'] ) . '.';
	return $log;
}

/**
 * Datensatz anlegen oder (nur wenn $ueberschreiben) aktualisieren. Gibt [id, 'neu'|'aktualisiert'|'unveraendert'] zurück.
 */
function hypetech_buchung_upsert( string $tabelle, string $schluessel, array $werte, bool $ueberschreiben ): array {
	global $wpdb;
	$t  = hypetech_buchung_tabelle( $tabelle );
	$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t}` WHERE schluessel = %s", $schluessel ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	if ( ! $id ) {
		$wpdb->insert( $t, array( 'schluessel' => $schluessel ) + $werte ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array( (int) $wpdb->insert_id, 'neu' );
	}
	if ( $ueberschreiben ) {
		$wpdb->update( $t, $werte, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array( $id, 'aktualisiert' );
	}
	return array( $id, 'unveraendert' );
}

/**
 * Zusatzoptionen normalisieren (Stufe 1: nur Stammdaten, Auswahl im Buchungsablauf folgt in Stufe 2).
 */
function hypetech_buchung_extra_normalisieren( array $e, array &$hinweise ): ?array {
	$schluessel = hypetech_buchung_schluessel( $e['schluessel'] ?? ( $e['name'] ?? '' ) );
	if ( '' === $schluessel ) {
		$hinweise[] = 'Zusatzoption ohne Namen verworfen.';
		return null;
	}
	$je = (string) ( $e['je'] ?? 'buchung' );
	return array(
		'schluessel' => $schluessel,
		'name'       => sanitize_text_field( (string) ( $e['name'] ?? $schluessel ) ),
		'preis'      => hypetech_buchung_cent( $e['preis'] ?? 0 ) ?? 0,
		'je'         => in_array( $je, array( 'buchung', 'stunde', 'tag', 'person' ), true ) ? $je : 'buchung',
		'menge_max'  => max( 1, (int) ( $e['menge_max'] ?? 1 ) ),
		'bestand'    => isset( $e['bestand'] ) ? max( 0, (int) $e['bestand'] ) : null,
	);
}

/**
 * Eigentlicher Import (auch für Tests/WP-CLI nutzbar).
 *
 * @return array{zeilen:string[],hinweise:string[]}
 */
function hypetech_buchung_import_daten( array $b, bool $ueberschreiben ): array {
	global $wpdb;
	$hinweise = array();
	$zaehler  = array();
	$zaehle   = static function ( string $was, string $status ) use ( &$zaehler ): void {
		$zaehler[ $was ][ $status ] = ( $zaehler[ $was ][ $status ] ?? 0 ) + 1;
	};
	$json     = static fn( array $d ): string => (string) wp_json_encode( $d, JSON_UNESCAPED_UNICODE );
	$jetzt    = time();

	// Standorte.
	$standort_ids = array();
	foreach ( (array) ( $b['standorte'] ?? array() ) as $i => $e ) {
		$s = is_array( $e ) ? hypetech_buchung_standort_normalisieren( $e, $hinweise ) : null;
		if ( ! $s ) {
			continue;
		}
		if ( '' !== $s['mail'] && ! is_email( $s['mail'] ) ) {
			$hinweise[] = "Standort {$s['schluessel']}: Mailadresse ungültig, ignoriert.";
			$s['mail']  = '';
		}
		list( $id, $status ) = hypetech_buchung_upsert(
			'standorte',
			$s['schluessel'],
			array( 'name' => sanitize_text_field( $s['name'] ), 'daten' => $json( $s ), 'sortierung' => (int) $i, 'geaendert' => $jetzt ),
			$ueberschreiben
		);
		$standort_ids[ $s['schluessel'] ] = $id;
		$zaehle( 'Standort', $status );
	}
	if ( ! $standort_ids ) {
		$hinweise[] = 'keine gültigen Standorte – Bootstypen ohne Standort.';
	}

	// Bootstypen und Boote.
	$typ_ids = array();
	foreach ( (array) ( $b['bootstypen'] ?? array() ) as $i => $e ) {
		$typ = is_array( $e ) ? hypetech_buchung_typ_normalisieren( $e, $hinweise ) : null;
		if ( ! $typ ) {
			continue;
		}
		if ( '' === $typ['standort'] && 1 === count( $standort_ids ) ) {
			$typ['standort'] = (string) array_key_first( $standort_ids );
		}
		$standort_id = $standort_ids[ $typ['standort'] ] ?? 0;
		if ( ! $standort_id ) {
			$hinweise[] = "Bootstyp {$typ['schluessel']}: Standort „{$typ['standort']}“ unbekannt.";
		}
		list( $id, $status ) = hypetech_buchung_upsert(
			'bootstypen',
			$typ['schluessel'],
			array( 'name' => sanitize_text_field( $typ['name'] ), 'standort_id' => $standort_id, 'daten' => $json( $typ ), 'sortierung' => (int) $i, 'geaendert' => $jetzt ),
			$ueberschreiben
		);
		$typ_ids[ $typ['schluessel'] ] = $id;
		$zaehle( 'Bootstyp', $status );

		$tb        = hypetech_buchung_tabelle( 'boote' );
		$vorhanden = $wpdb->get_col( $wpdb->prepare( "SELECT name FROM `{$tb}` WHERE typ_id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		foreach ( $typ['boote'] as $n => $name ) {
			$name = sanitize_text_field( $name );
			if ( in_array( $name, $vorhanden, true ) ) {
				continue;
			}
			$wpdb->insert( $tb, array( 'typ_id' => $id, 'standort_id' => $standort_id, 'name' => $name, 'sortierung' => (int) $n ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$zaehle( 'Boot', 'neu' );
		}
	}

	// Tarife.
	foreach ( (array) ( $b['tarife'] ?? array() ) as $i => $e ) {
		$tarif = is_array( $e ) ? hypetech_buchung_tarif_normalisieren( $e, $hinweise ) : null;
		if ( ! $tarif ) {
			continue;
		}
		$typ_id = 0;
		if ( '*' !== $tarif['bootstyp'] ) {
			$typ_id = $typ_ids[ $tarif['bootstyp'] ] ?? 0;
			if ( ! $typ_id ) {
				$hinweise[] = "Tarif {$tarif['schluessel']}: Bootstyp „{$tarif['bootstyp']}“ unbekannt – gilt für alle Bootstypen.";
			}
		}
		// Schlüssel eindeutig über Tarife hinweg: Art + Bootstyp, wenn keiner angegeben war.
		$schluessel = ! empty( $e['schluessel'] ) ? $tarif['schluessel'] : hypetech_buchung_schluessel( $tarif['art'] . '-' . ( '*' === $tarif['bootstyp'] ? 'alle' : $tarif['bootstyp'] ) );
		$tarif['schluessel'] = $schluessel;
		list( , $status )    = hypetech_buchung_upsert(
			'tarife',
			$schluessel,
			array( 'typ_id' => $typ_id, 'art' => $tarif['art'], 'name' => sanitize_text_field( $tarif['name'] ), 'daten' => $json( $tarif ), 'sortierung' => (int) $i ),
			$ueberschreiben
		);
		$zaehle( 'Tarif', $status );
	}

	// Zusatzoptionen.
	foreach ( (array) ( $b['extras'] ?? array() ) as $i => $e ) {
		$extra = is_array( $e ) ? hypetech_buchung_extra_normalisieren( $e, $hinweise ) : null;
		if ( ! $extra ) {
			continue;
		}
		list( , $status ) = hypetech_buchung_upsert( 'extras', $extra['schluessel'], array( 'name' => $extra['name'], 'daten' => $json( $extra ), 'sortierung' => (int) $i ), $ueberschreiben );
		$zaehle( 'Zusatzoption', $status );
	}

	// Einstellungen (Fristen, Löschfrist).
	$f            = (array) ( $b['fristen'] ?? array() );
	$einstellung  = array(
		'bestaetigen_h'   => max( 1, (int) ( $f['bestaetigen_h'] ?? 24 ) ),
		'verfallen_h'     => max( 0, (int) ( $f['verfallen_h'] ?? 48 ) ),
		'storno_h'        => max( 0, (int) ( $f['storno_h'] ?? 24 ) ),
		'loeschen_monate' => max( 1, (int) ( $b['loeschen_monate'] ?? 12 ) ),
		'max_offen'       => max( 1, (int) ( $f['max_offen'] ?? 3 ) ),
		'telefon_pflicht' => empty( $b['formular']['telefon'] ) ? 0 : 1,
		'anrede'          => 'du' === ( $b['anrede'] ?? '' ) ? 'du' : 'sie',
		'begriff'         => 'buchen' === ( $b['begriff'] ?? '' ) ? 'buchen' : 'reservieren',
		'adresse_pflicht' => empty( $b['formular']['adresse'] ) ? 0 : 1,
		'agb_url'         => hypetech_buchung_agb_url( (string) ( $b['formular']['agb'] ?? '' ) ),
	);
	$gespeichert = get_option( 'hypetech_buchung_einstellungen' );
	if ( $ueberschreiben || ! is_array( $gespeichert ) ) {
		update_option( 'hypetech_buchung_einstellungen', $einstellung, false );
		$zaehle( 'Einstellungen', false === $gespeichert ? 'neu' : 'aktualisiert' );
	} else {
		// Bestehende Werte (ggf. im Backend geändert) bleiben; nur Einstellungen, die eine neuere Version
		// hinzugefügt hat und die noch nie gespeichert wurden, kommen aus site.json dazu.
		$fehlend = array_diff_key( $einstellung, $gespeichert );
		if ( $fehlend ) {
			update_option( 'hypetech_buchung_einstellungen', $gespeichert + $fehlend, false );
			$hinweise[] = 'Einstellungen ergänzt: ' . implode( ', ', array_keys( $fehlend ) ) . '.';
		}
		$zaehle( 'Einstellungen', $fehlend ? 'aktualisiert' : 'unveraendert' );
	}

	$zeilen = array();
	foreach ( $zaehler as $was => $s ) {
		$teile = array();
		foreach ( array( 'neu' => 'neu', 'aktualisiert' => 'aktualisiert', 'unveraendert' => 'unverändert' ) as $k => $text ) {
			if ( ! empty( $s[ $k ] ) ) {
				$teile[] = "{$s[$k]} {$text}";
			}
		}
		$zeilen[] = "{$was} " . implode( '/', $teile );
	}
	return array(
		'zeilen'   => $zeilen ? $zeilen : array( 'nichts zu importieren' ),
		'hinweise' => $hinweise,
	);
}
