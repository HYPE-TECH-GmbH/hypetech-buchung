<?php
/**
 * Backend: Stammdaten (Standorte, Bootstypen mit Booten, Tarife), Mailtexte und Einstellungen.
 *
 * Formulare zeigen die Kurzform aus site.json (Uhrzeiten „HH:MM“, Euro, Stunden) und speichern über
 * dieselben Normalisierer wie der Import (includes/engine/stammdaten.php). Was die Normalisierer verwerfen
 * oder anmerken, erscheint als Hinweis. Gelöscht wird nichts, nur deaktiviert: Buchungen verweisen auf
 * Standort, Bootstyp, Boot und Tarif.
 *
 * Gespeicherte Buchungen behalten Puffer und Richtpreis; Änderungen gelten für neue Anfragen.
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

/** Bundesländer (Feiertage). */
const HYPETECH_BUCHUNG_LAENDER = array(
	'BW' => 'Baden-Württemberg',
	'BY' => 'Bayern',
	'BE' => 'Berlin',
	'BB' => 'Brandenburg',
	'HB' => 'Bremen',
	'HH' => 'Hamburg',
	'HE' => 'Hessen',
	'MV' => 'Mecklenburg-Vorpommern',
	'NI' => 'Niedersachsen',
	'NW' => 'Nordrhein-Westfalen',
	'RP' => 'Rheinland-Pfalz',
	'SL' => 'Saarland',
	'SN' => 'Sachsen',
	'ST' => 'Sachsen-Anhalt',
	'SH' => 'Schleswig-Holstein',
	'TH' => 'Thüringen',
);

/**
 * Reiter der Stammdaten-Seite.
 */
function hypetech_buchung_stamm_reiter(): array {
	return array(
		'bootstypen'    => __( 'Bootstypen und Boote', 'hypetech-buchung' ),
		'tarife'        => __( 'Tarife und Preise', 'hypetech-buchung' ),
		'standorte'     => __( 'Standorte und Öffnungszeiten', 'hypetech-buchung' ),
		'mails'         => __( 'Mailtexte', 'hypetech-buchung' ),
		'einstellungen' => __( 'Einstellungen', 'hypetech-buchung' ),
	);
}

/**
 * Seite „Boote, Preise, Einstellungen“.
 */
function hypetech_buchung_seite_stammdaten(): void {
	hypetech_buchung_admin_recht( 'hypetech_buchung_stammdaten' );
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$reiter = sanitize_key( (string) ( $_GET['reiter'] ?? 'bootstypen' ) );
	$id     = isset( $_GET['id'] ) ? ( 'neu' === $_GET['id'] ? 'neu' : (int) $_GET['id'] ) : null;
	// phpcs:enable
	$alle   = hypetech_buchung_stamm_reiter();
	$reiter = isset( $alle[ $reiter ] ) ? $reiter : 'bootstypen';
	?>
	<div class="wrap htb-admin">
		<h1><?php esc_html_e( 'Boote, Preise, Einstellungen', 'hypetech-buchung' ); ?></h1>
		<nav class="nav-tab-wrapper">
			<?php foreach ( $alle as $schluessel => $titel ) : ?>
				<a class="nav-tab<?php echo $schluessel === $reiter ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( hypetech_buchung_admin_url( 'hypetech-buchung-stammdaten', array( 'reiter' => $schluessel ) ) ); ?>"<?php echo $schluessel === $reiter ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $titel ); ?></a>
			<?php endforeach; ?>
		</nav>
		<?php
		$alt = hypetech_buchung_admin_meldungen();
		if ( in_array( $reiter, array( 'standorte', 'bootstypen', 'tarife' ), true ) ) {
			if ( null === $id ) {
				hypetech_buchung_stamm_liste( $reiter );
			} else {
				call_user_func( 'hypetech_buchung_stamm_form_' . $reiter, $id, $alt );
			}
		} else {
			call_user_func( 'hypetech_buchung_stamm_' . $reiter, $alt );
		}
		?>
	</div>
	<?php
}

/**
 * Ein Formularfeld mit Beschriftung und optionaler Hilfe.
 */
function hypetech_buchung_feld( string $id, string $label, string $eingabe, string $hilfe = '' ): void {
	echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>' . $eingabe; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $eingabe wird vom Aufrufer escaped.
	if ( $hilfe ) {
		echo '<p class="description">' . esc_html( $hilfe ) . '</p>';
	}
	echo '</td></tr>';
}

/**
 * Eingabefeld (HTML, escaped).
 */
function hypetech_buchung_eingabe( string $name, $wert, string $typ = 'text', array $attr = array() ): string {
	$attr += array( 'class' => 'number' === $typ ? 'small-text' : 'regular-text' );
	$html  = '<input type="' . esc_attr( $typ ) . '" id="htb-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $wert ) . '"';
	foreach ( $attr as $k => $v ) {
		$html .= ' ' . esc_attr( $k ) . '="' . esc_attr( (string) $v ) . '"';
	}
	return $html . '>';
}

/**
 * Textfeld (HTML, escaped).
 */
function hypetech_buchung_textfeld( string $name, string $wert, int $zeilen = 3 ): string {
	return '<textarea id="htb-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" rows="' . $zeilen . '" class="large-text code">' . esc_textarea( $wert ) . '</textarea>';
}

/**
 * Auswahl (HTML, escaped).
 */
function hypetech_buchung_auswahl( string $name, array $optionen, $wert ): string {
	$html = '<select id="htb-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '">';
	foreach ( $optionen as $k => $text ) {
		$html .= '<option value="' . esc_attr( (string) $k ) . '"' . selected( (string) $wert, (string) $k, false ) . '>' . esc_html( $text ) . '</option>';
	}
	return $html . '</select>';
}

/**
 * Checkbox (HTML, escaped).
 */
function hypetech_buchung_haken( string $name, bool $an, string $text ): string {
	return '<label><input type="checkbox" id="htb-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( $an, true, false ) . '> ' . esc_html( $text ) . '</label>';
}

/**
 * Zahl aus einem Formularfeld („1,5“ erlaubt); leer = null.
 */
function hypetech_buchung_zahl( $wert ): ?float {
	$wert = str_replace( ',', '.', trim( (string) $wert ) );
	return '' !== $wert && is_numeric( $wert ) ? (float) $wert : null;
}

/**
 * Freier, eindeutiger Schlüssel in einer Stammdaten-Tabelle.
 */
function hypetech_buchung_admin_schluessel( string $tabelle, string $basis ): string {
	global $wpdb;
	$basis = hypetech_buchung_schluessel( $basis );
	$basis = '' === $basis ? $tabelle : substr( $basis, 0, 56 );
	$t     = hypetech_buchung_tabelle( $tabelle );
	for ( $i = 1; ; $i++ ) {
		$s = 1 === $i ? $basis : $basis . '-' . $i;
		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t}` WHERE schluessel = %s", $s ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			return $s;
		}
	}
}

/**
 * Normalisierte Daten speichern (neu oder vorhanden). Gibt die id zurück.
 */
function hypetech_buchung_stamm_speichern( string $tabelle, $id, array $norm, array $spalten ): int {
	global $wpdb;
	$t     = hypetech_buchung_tabelle( $tabelle );
	$werte = $spalten + array( 'daten' => (string) wp_json_encode( $norm, JSON_UNESCAPED_UNICODE ) );
	if ( 'neu' === $id ) {
		$wpdb->insert( $t, array( 'schluessel' => $norm['schluessel'] ) + $werte ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$id = (int) $wpdb->insert_id;
	} else {
		$wpdb->update( $t, $werte, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	hypetech_buchung_admin_daten( true );
	do_action( 'hypetech_buchung_geaendert', 0 );
	return (int) $id;
}

/**
 * Hinweise der Normalisierer als Meldung.
 */
function hypetech_buchung_hinweise_melden( array $hinweise ): void {
	if ( $hinweise ) {
		hypetech_buchung_admin_meldung( __( 'Bitte prüfen:', 'hypetech-buchung' ) . '<br>' . implode( '<br>', array_map( 'esc_html', $hinweise ) ), 'warning' );
	}
}

// --- Listen --------------------------------------------------------------------------------------

/**
 * Liste eines Stammdaten-Reiters mit „Neu“.
 */
function hypetech_buchung_stamm_liste( string $reiter ): void {
	$daten = hypetech_buchung_admin_daten();
	$neu   = array(
		'standorte'  => __( 'Neuer Standort', 'hypetech-buchung' ),
		'bootstypen' => __( 'Neuer Bootstyp', 'hypetech-buchung' ),
		'tarife'     => __( 'Neuer Tarif', 'hypetech-buchung' ),
	)[ $reiter ];
	$hilfe = array(
		'standorte'  => __( 'Öffnungszeiten, Saison und Schließtage bestimmen, wann gebucht werden kann.', 'hypetech-buchung' ),
		'bootstypen' => __( 'Kunden buchen einen Bootstyp; das System teilt ein freies Boot zu. Ein Bootstyp ist erst buchbar, wenn ein Tarif für ihn gilt.', 'hypetech-buchung' ),
		'tarife'     => __( 'Ein Tarif legt fest, wie lange gebucht werden kann und was es kostet. Ein Tarif gilt für einen Bootstyp oder für alle.', 'hypetech-buchung' ),
	)[ $reiter ];
	?>
	<p class="description"><?php echo esc_html( $hilfe ); ?></p>
	<p><a class="button" href="<?php echo esc_url( hypetech_buchung_admin_url( 'hypetech-buchung-stammdaten', array( 'reiter' => $reiter, 'id' => 'neu' ) ) ); ?>"><?php echo esc_html( $neu ); ?></a></p>
	<table class="widefat striped">
		<thead><tr>
			<th scope="col"><?php esc_html_e( 'Name', 'hypetech-buchung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Angaben', 'hypetech-buchung' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Aktiv', 'hypetech-buchung' ); ?></th>
		</tr></thead>
		<tbody>
		<?php if ( ! $daten[ $reiter ] ) : ?>
			<tr><td colspan="3"><?php esc_html_e( 'Noch nichts angelegt.', 'hypetech-buchung' ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( $daten[ $reiter ] as $id => $z ) : ?>
			<tr>
				<td><a href="<?php echo esc_url( hypetech_buchung_admin_url( 'hypetech-buchung-stammdaten', array( 'reiter' => $reiter, 'id' => $id ) ) ); ?>"><strong><?php echo esc_html( '' !== $z['name'] ? $z['name'] : $z['schluessel'] ); ?></strong></a></td>
				<td><?php echo esc_html( hypetech_buchung_stamm_kurzinfo( $reiter, $z, $daten ) ); ?></td>
				<td><?php echo (int) $z['aktiv'] ? esc_html__( 'ja', 'hypetech-buchung' ) : '<em>' . esc_html__( 'nein', 'hypetech-buchung' ) . '</em>'; ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/**
 * Eine Zeile Zusammenfassung je Stammdatum.
 */
function hypetech_buchung_stamm_kurzinfo( string $reiter, array $z, array $daten ): string {
	$d = $z['d'];
	if ( 'standorte' === $reiter ) {
		$saison = $d['saison'] ? sprintf( /* translators: 1, 2: MM-TT */ __( 'Saison %1$s bis %2$s', 'hypetech-buchung' ), $d['saison'][0], $d['saison'][1] ) : __( 'ganzjährig', 'hypetech-buchung' );
		return implode( ' · ', array_filter( array( $d['adresse'] ?? '', $saison, $d['mail'] ?? '' ) ) );
	}
	if ( 'bootstypen' === $reiter ) {
		$boote = array_filter( $daten['boote'], static fn( $b ) => (int) $b['typ_id'] === (int) $z['id'] );
		$aktiv = array_filter( $boote, static fn( $b ) => (int) $b['aktiv'] );
		$tarif = array_filter( $daten['tarife'], static fn( $t ) => (int) $t['aktiv'] && ( ! (int) $t['typ_id'] || (int) $t['typ_id'] === (int) $z['id'] ) );
		return sprintf( /* translators: 1: Boote aktiv, 2: Boote gesamt, 3: Personen */ __( '%1$d von %2$d Booten aktiv · bis %3$d Personen', 'hypetech-buchung' ), count( $aktiv ), count( $boote ), (int) ( $d['personen_max'] ?? 1 ) ) . ( $tarif ? '' : ' · ' . __( 'kein Tarif – nicht buchbar', 'hypetech-buchung' ) );
	}
	$typ = (int) $z['typ_id'] ? ( $daten['bootstypen'][ (int) $z['typ_id'] ]['name'] ?? '?' ) : __( 'alle Bootstypen', 'hypetech-buchung' );
	$was = hypetech_buchung_art_text( $z['art'] );
	if ( 'slot' === $z['art'] && ! empty( $d['dauern'] ) ) {
		$was .= ' ' . implode( ', ', array_map( 'hypetech_buchung_minuten_stunden', $d['dauern'] ) ) . ' h';
	}
	return $was . ' · ' . $typ;
}

// --- Standorte -----------------------------------------------------------------------------------

/**
 * Formular Standort.
 *
 * @param int|string $id id oder 'neu'.
 */
function hypetech_buchung_stamm_form_standorte( $id, array $alt ): void {
	$z = 'neu' === $id ? null : ( hypetech_buchung_admin_daten()['standorte'][ $id ] ?? null );
	if ( 'neu' !== $id && ! $z ) {
		echo '<p>' . esc_html__( 'Nicht gefunden.', 'hypetech-buchung' ) . '</p>';
		return;
	}
	$k = $z ? hypetech_buchung_standort_kurzform( $z['d'] + (array) hypetech_buchung_standort_normalisieren( array( 'name' => 'x' ) ) ) : hypetech_buchung_standort_kurzform( (array) hypetech_buchung_standort_normalisieren( array( 'name' => 'x', 'oeffnungszeiten' => array( 'mo-so' => '10:00-18:00' ) ) ) );
	$w = static fn( string $feld, $standard ) => $alt[ $feld ] ?? $standard;
	$o = $k['oeffnungszeiten'];
	$sonder = array();
	foreach ( $k['sonderzeiten'] as $datum => $text ) {
		$sonder[] = $datum . ' = ' . $text;
	}
	$tage = array( 'mo' => 'Montag', 'di' => 'Dienstag', 'mi' => 'Mittwoch', 'do' => 'Donnerstag', 'fr' => 'Freitag', 'sa' => 'Samstag', 'so' => 'Sonntag' );
	?>
	<h2><?php echo esc_html( $z ? $z['name'] : __( 'Neuer Standort', 'hypetech-buchung' ) ); ?></h2>
	<?php hypetech_buchung_admin_form( 'hypetech_buchung_stamm' ); ?>
		<input type="hidden" name="reiter" value="standorte">
		<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>">
		<table class="form-table" role="presentation">
			<?php
			hypetech_buchung_feld( 'htb-name', __( 'Name', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'name', $w( 'name', $z ? $z['name'] : '' ), 'text', array( 'required' => 'required' ) ) );
			hypetech_buchung_feld( 'htb-adresse', __( 'Adresse / Treffpunkt', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'adresse', $w( 'adresse', $k['adresse'] ) ), __( 'Steht in den Mails und in der Kalenderdatei.', 'hypetech-buchung' ) );
			hypetech_buchung_feld( 'htb-mail', __( 'Mail für Anfragen', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'mail', $w( 'mail', $k['mail'] ), 'email' ), __( 'Hierhin gehen neue Anfragen mit den Knöpfen Bestätigen/Ablehnen. Leer: Empfänger des Kontaktformulars.', 'hypetech-buchung' ) );
			hypetech_buchung_feld( 'htb-bundesland', __( 'Bundesland', 'hypetech-buchung' ), hypetech_buchung_auswahl( 'bundesland', array( '' => __( '– nur bundesweite Feiertage –', 'hypetech-buchung' ) ) + HYPETECH_BUCHUNG_LAENDER, $w( 'bundesland', $k['bundesland'] ) ), __( 'Für die gesetzlichen Feiertage.', 'hypetech-buchung' ) );
			?>
		</table>
		<h3><?php esc_html_e( 'Öffnungszeiten', 'hypetech-buchung' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Format 10:00-18:00, mehrere Zeiten mit Komma (z. B. 10:00-13:00, 14:00-19:00). Leer oder „zu“ = geschlossen.', 'hypetech-buchung' ); ?></p>
		<table class="form-table" role="presentation">
			<?php
			foreach ( $tage as $tag => $name ) {
				$wert = $o[ $tag ] ?? 'zu';
				hypetech_buchung_feld( 'htb-oeffnung_' . $tag, $name, hypetech_buchung_eingabe( 'oeffnung_' . $tag, $w( 'oeffnung_' . $tag, 'zu' === $wert ? '' : $wert ), 'text', array( 'placeholder' => __( 'geschlossen', 'hypetech-buchung' ) ) ) );
			}
			hypetech_buchung_feld( 'htb-oeffnung_feiertag', __( 'Feiertage', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'oeffnung_feiertag', $w( 'oeffnung_feiertag', $o['feiertag'] ?? '' ), 'text', array( 'placeholder' => __( 'wie Sonntag', 'hypetech-buchung' ) ) ), __( 'Leer: wie Sonntag. „zu“: an Feiertagen geschlossen.', 'hypetech-buchung' ) );
			hypetech_buchung_feld(
				'htb-saison_von',
				__( 'Saison', 'hypetech-buchung' ),
				hypetech_buchung_eingabe( 'saison_von', $w( 'saison_von', $k['saison'][0] ?? '' ), 'text', array( 'class' => 'small-text', 'placeholder' => 'MM-TT', 'pattern' => '\d{2}-\d{2}' ) ) . ' ' . esc_html__( 'bis', 'hypetech-buchung' ) . ' ' . hypetech_buchung_eingabe( 'saison_bis', $w( 'saison_bis', $k['saison'][1] ?? '' ), 'text', array( 'class' => 'small-text', 'placeholder' => 'MM-TT', 'pattern' => '\d{2}-\d{2}', 'aria-label' => __( 'Saison bis', 'hypetech-buchung' ) ) ),
				__( 'Monat-Tag, z. B. 04-01 bis 10-15. Leer: ganzjährig.', 'hypetech-buchung' )
			);
			hypetech_buchung_feld( 'htb-geschlossen', __( 'Schließtage', 'hypetech-buchung' ), hypetech_buchung_textfeld( 'geschlossen', $w( 'geschlossen', implode( "\n", $k['geschlossen'] ) ) ), __( 'Ein Datum oder Zeitraum je Zeile: 2027-07-20 oder 2027-07-20..2027-07-22.', 'hypetech-buchung' ) );
			hypetech_buchung_feld( 'htb-sonderzeiten', __( 'Sonderöffnungszeiten', 'hypetech-buchung' ), hypetech_buchung_textfeld( 'sonderzeiten', $w( 'sonderzeiten', implode( "\n", $sonder ) ) ), __( 'Je Zeile: 2027-08-07 = 10:00-16:00. Gilt auch außerhalb der Saison.', 'hypetech-buchung' ) );
			?>
		</table>
		<h3><?php esc_html_e( 'Buchungsfenster', 'hypetech-buchung' ); ?></h3>
		<table class="form-table" role="presentation">
			<?php
			hypetech_buchung_feld( 'htb-vorlauf_min', __( 'Frühestens', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'vorlauf_min', $w( 'vorlauf_min', hypetech_buchung_minuten_stunden( (int) $k['vorlauf_min'] ) ), 'number', array( 'min' => 0, 'step' => 0.5 ) ) . ' ' . esc_html__( 'Stunden vor Beginn', 'hypetech-buchung' ) );
			hypetech_buchung_feld( 'htb-vorlauf_max', __( 'Höchstens', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'vorlauf_max', $w( 'vorlauf_max', $k['vorlauf_max'] ), 'number', array( 'min' => 1 ) ) . ' ' . esc_html__( 'Tage im Voraus', 'hypetech-buchung' ) );
			hypetech_buchung_feld( 'htb-zeitzone', __( 'Zeitzone', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'zeitzone', $w( 'zeitzone', $k['zeitzone'] ) ) );
			hypetech_buchung_feld( 'htb-aktiv', __( 'Aktiv', 'hypetech-buchung' ), hypetech_buchung_haken( 'aktiv', (bool) $w( 'aktiv', $z ? (int) $z['aktiv'] : 1 ), __( 'Standort ist buchbar', 'hypetech-buchung' ) ) );
			hypetech_buchung_feld( 'htb-sortierung', __( 'Reihenfolge', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'sortierung', $w( 'sortierung', $z ? (int) $z['sortierung'] : 0 ), 'number' ) );
			?>
		</table>
		<?php hypetech_buchung_stamm_knoepfe( 'standorte' ); ?>
	</form>
	<?php
}

/**
 * Speichern / Abbrechen.
 */
function hypetech_buchung_stamm_knoepfe( string $reiter ): void {
	echo '<p class="submit"><button class="button button-primary">' . esc_html__( 'Speichern', 'hypetech-buchung' ) . '</button> <a class="button-link" href="' . esc_url( hypetech_buchung_admin_url( 'hypetech-buchung-stammdaten', array( 'reiter' => $reiter ) ) ) . '">' . esc_html__( 'Zurück zur Übersicht', 'hypetech-buchung' ) . '</a></p>';
}

/**
 * Standort aus dem Formular speichern.
 *
 * @return int|null id oder null bei Fehler.
 */
function hypetech_buchung_stamm_speichern_standorte( $id, array $p ): ?int {
	$hinweise = array();
	$oeffnung = array();
	foreach ( HYPETECH_BUCHUNG_TAGE as $tag ) {
		$text             = trim( (string) ( $p[ 'oeffnung_' . $tag ] ?? '' ) );
		$oeffnung[ $tag ] = '' === $text ? 'zu' : $text;
		if ( '' !== $text && 'zu' !== strtolower( $text ) && ! hypetech_buchung_fenster_liste( $text ) ) {
			/* translators: %s: Wochentag */
			$hinweise[] = sprintf( __( 'Öffnungszeit %s nicht verstanden – gilt als geschlossen.', 'hypetech-buchung' ), strtoupper( $tag ) );
		}
	}
	if ( '' !== trim( (string) ( $p['oeffnung_feiertag'] ?? '' ) ) ) {
		$oeffnung['feiertag'] = trim( (string) $p['oeffnung_feiertag'] );
	}
	$geschlossen = array();
	foreach ( hypetech_buchung_liste_lesen( (string) ( $p['geschlossen'] ?? '' ) ) as $eintrag ) {
		$teile = array_map( 'trim', explode( '..', $eintrag, 2 ) );
		if ( hypetech_buchung_datum_gueltig( $teile[0] ) && hypetech_buchung_datum_gueltig( $teile[1] ?? $teile[0] ) ) {
			$geschlossen[] = implode( '..', $teile );
		} else {
			/* translators: %s: Eingabe */
			$hinweise[] = sprintf( __( 'Schließtag „%s“ ist kein Datum (JJJJ-MM-TT) – ignoriert.', 'hypetech-buchung' ), $eintrag );
		}
	}
	$sonder = hypetech_buchung_zeilen_lesen( (string) ( $p['sonderzeiten'] ?? '' ) );
	foreach ( array_keys( $sonder ) as $datum ) {
		if ( ! hypetech_buchung_datum_gueltig( (string) $datum ) ) {
			/* translators: %s: Eingabe */
			$hinweise[] = sprintf( __( 'Sonderöffnung „%s“ ist kein Datum (JJJJ-MM-TT) – ignoriert.', 'hypetech-buchung' ), $datum );
		}
	}
	$saison = array_filter( array( trim( (string) ( $p['saison_von'] ?? '' ) ), trim( (string) ( $p['saison_bis'] ?? '' ) ) ), 'strlen' );
	$mail   = sanitize_email( (string) ( $p['mail'] ?? '' ) );
	if ( '' !== trim( (string) ( $p['mail'] ?? '' ) ) && ! is_email( $mail ) ) {
		$hinweise[] = __( 'Mailadresse ungültig – nicht gespeichert.', 'hypetech-buchung' );
		$mail       = '';
	}
	$alt  = 'neu' === $id ? null : ( hypetech_buchung_admin_daten()['standorte'][ (int) $id ] ?? null );
	$name = sanitize_text_field( (string) ( $p['name'] ?? '' ) );
	if ( '' === $name ) {
		hypetech_buchung_admin_meldung( __( 'Bitte einen Namen angeben.', 'hypetech-buchung' ), 'error', $p );
		return null;
	}
	$norm = hypetech_buchung_standort_normalisieren(
		array(
			'schluessel'      => $alt ? $alt['schluessel'] : hypetech_buchung_admin_schluessel( 'standorte', $name ),
			'name'            => $name,
			'adresse'         => sanitize_text_field( (string) ( $p['adresse'] ?? '' ) ),
			'zeitzone'        => trim( (string) ( $p['zeitzone'] ?? 'Europe/Berlin' ) ),
			'bundesland'      => isset( HYPETECH_BUCHUNG_LAENDER[ $p['bundesland'] ?? '' ] ) ? $p['bundesland'] : '',
			'oeffnungszeiten' => $oeffnung,
			'saison'          => 2 === count( $saison ) ? array_values( $saison ) : array(),
			'geschlossen'     => $geschlossen,
			'sonderzeiten'    => $sonder,
			'vorlauf_min'     => (int) round( ( hypetech_buchung_zahl( $p['vorlauf_min'] ?? '' ) ?? 2 ) * 60 ),
			'vorlauf_max'     => (int) ( hypetech_buchung_zahl( $p['vorlauf_max'] ?? '' ) ?? 180 ),
			'mail'            => $mail,
		),
		$hinweise
	);
	if ( 1 === count( $saison ) ) {
		$hinweise[] = __( 'Saison braucht Beginn und Ende – gilt jetzt ganzjährig.', 'hypetech-buchung' );
	}
	hypetech_buchung_hinweise_melden( $hinweise );
	return hypetech_buchung_stamm_speichern( 'standorte', $id, $norm, array( 'name' => $name, 'aktiv' => empty( $p['aktiv'] ) ? 0 : 1, 'sortierung' => (int) ( $p['sortierung'] ?? 0 ), 'geaendert' => time() ) );
}

// --- Bootstypen und Boote ------------------------------------------------------------------------

/**
 * Formular Bootstyp mit seinen Booten.
 *
 * @param int|string $id id oder 'neu'.
 */
function hypetech_buchung_stamm_form_bootstypen( $id, array $alt ): void {
	$daten = hypetech_buchung_admin_daten();
	$z     = 'neu' === $id ? null : ( $daten['bootstypen'][ $id ] ?? null );
	if ( 'neu' !== $id && ! $z ) {
		echo '<p>' . esc_html__( 'Nicht gefunden.', 'hypetech-buchung' ) . '</p>';
		return;
	}
	$k     = hypetech_buchung_typ_kurzform( $z ? $z['d'] + (array) hypetech_buchung_typ_normalisieren( array( 'name' => 'x' ) ) : (array) hypetech_buchung_typ_normalisieren( array( 'name' => 'x', 'puffer_nach' => 15 ) ) );
	$w     = static fn( string $feld, $standard ) => $alt[ $feld ] ?? $standard;
	$boote = $z ? array_filter( $daten['boote'], static fn( $b ) => (int) $b['typ_id'] === (int) $id ) : array();
	$bild  = (int) $w( 'bild_id', $z ? (int) $z['bild_id'] : 0 );
	$orte  = array_map( static fn( $s ) => $s['name'], $daten['standorte'] );
	?>
	<h2><?php echo esc_html( $z ? $z['name'] : __( 'Neuer Bootstyp', 'hypetech-buchung' ) ); ?></h2>
	<?php hypetech_buchung_admin_form( 'hypetech_buchung_stamm' ); ?>
		<input type="hidden" name="reiter" value="bootstypen">
		<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>">
		<table class="form-table" role="presentation">
			<?php
			hypetech_buchung_feld( 'htb-name', __( 'Name', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'name', $w( 'name', $z ? $z['name'] : '' ), 'text', array( 'required' => 'required' ) ), __( 'So sieht ihn der Kunde, z. B. „Elektroboot 7 m (bis 10 Personen)“.', 'hypetech-buchung' ) );
			hypetech_buchung_feld( 'htb-beschreibung', __( 'Beschreibung', 'hypetech-buchung' ), hypetech_buchung_textfeld( 'beschreibung', (string) $w( 'beschreibung', $k['beschreibung'] ) ) );
			$bild_html = '<input type="hidden" name="bild_id" value="' . esc_attr( (string) $bild ) . '" data-htb-bild-id>'
				. '<span class="htb-bild" data-htb-bild-vorschau>' . ( $bild ? wp_get_attachment_image( $bild, 'thumbnail' ) : '' ) . '</span> '
				. '<button type="button" class="button" data-htb-bild-waehlen>' . esc_html__( 'Bild wählen', 'hypetech-buchung' ) . '</button> '
				. '<button type="button" class="button-link" data-htb-bild-entfernen' . ( $bild ? '' : ' hidden' ) . '>' . esc_html__( 'entfernen', 'hypetech-buchung' ) . '</button>';
			hypetech_buchung_feld( 'htb-bild', __( 'Bild', 'hypetech-buchung' ), $bild_html );
			if ( count( $orte ) > 1 || ! $orte ) {
				hypetech_buchung_feld( 'htb-standort_id', __( 'Standort', 'hypetech-buchung' ), hypetech_buchung_auswahl( 'standort_id', $orte, $w( 'standort_id', $z ? (int) $z['standort_id'] : (int) array_key_first( $orte ) ) ) );
			} else {
				echo '<input type="hidden" name="standort_id" value="' . esc_attr( (string) array_key_first( $orte ) ) . '">';
			}
			hypetech_buchung_feld( 'htb-personen_max', __( 'Personen höchstens', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'personen_max', $w( 'personen_max', $k['personen_max'] ), 'number', array( 'min' => 1 ) ) );
			hypetech_buchung_feld(
				'htb-fuehrerschein',
				__( 'Führerschein', 'hypetech-buchung' ),
				hypetech_buchung_auswahl(
					'fuehrerschein',
					array(
						'nein'    => __( 'nicht nötig', 'hypetech-buchung' ),
						'ja'      => __( 'nötig', 'hypetech-buchung' ),
						'hinweis' => __( 'Hinweis im Text', 'hypetech-buchung' ),
					),
					$w( 'fuehrerschein', $k['fuehrerschein'] )
				)
			);
			?>
		</table>
		<h3><?php esc_html_e( 'Puffer zwischen zwei Fahrten', 'hypetech-buchung' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Zeit zum Reinigen, Einweisen und Laden. Nach Ladenschluss wird nicht gerechnet (über Nacht wird geladen). Bestehende Buchungen behalten ihren Puffer.', 'hypetech-buchung' ); ?></p>
		<table class="form-table" role="presentation">
			<?php
			hypetech_buchung_feld( 'htb-puffer_vor', __( 'Vor der Fahrt', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'puffer_vor', $w( 'puffer_vor', $k['puffer_vor'] ), 'number', array( 'min' => 0 ) ) . ' min' );
			hypetech_buchung_feld( 'htb-puffer_fix', __( 'Nach der Fahrt', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'puffer_fix', $w( 'puffer_fix', $k['puffer_nach']['fix'] ), 'number', array( 'min' => 0 ) ) . ' min' );
			hypetech_buchung_feld( 'htb-puffer_je_stunde', __( 'plus je Fahrstunde', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'puffer_je_stunde', $w( 'puffer_je_stunde', round( $k['puffer_nach']['faktor'] * 60, 1 ) ), 'number', array( 'min' => 0, 'step' => 'any' ) ) . ' min', __( 'Ladezeit, die mit der Fahrdauer wächst. 0, wenn die Boote den ganzen Tag reichen.', 'hypetech-buchung' ) );
			hypetech_buchung_feld( 'htb-puffer_max', __( 'Nach der Fahrt höchstens', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'puffer_max', $w( 'puffer_max', $k['puffer_nach']['max'] ), 'number', array( 'min' => 0 ) ) . ' min' );
			hypetech_buchung_feld( 'htb-aktiv', __( 'Aktiv', 'hypetech-buchung' ), hypetech_buchung_haken( 'aktiv', (bool) $w( 'aktiv', $z ? (int) $z['aktiv'] : 1 ), __( 'Bootstyp ist buchbar', 'hypetech-buchung' ) ) );
			hypetech_buchung_feld( 'htb-sortierung', __( 'Reihenfolge', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'sortierung', $w( 'sortierung', $z ? (int) $z['sortierung'] : 0 ), 'number' ) );
			?>
		</table>

		<h3><?php esc_html_e( 'Boote', 'hypetech-buchung' ); ?></h3>
		<?php if ( $boote ) : ?>
			<table class="widefat striped htb-boote">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Name', 'hypetech-buchung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Kennzeichen (intern)', 'hypetech-buchung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Reihenfolge', 'hypetech-buchung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Aktiv', 'hypetech-buchung' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $boote as $bid => $b ) : ?>
					<tr>
						<td><input type="text" name="boot[<?php echo esc_attr( (string) $bid ); ?>][name]" value="<?php echo esc_attr( $b['name'] ); ?>" aria-label="<?php esc_attr_e( 'Name', 'hypetech-buchung' ); ?>" required></td>
						<td><input type="text" name="boot[<?php echo esc_attr( (string) $bid ); ?>][kennung]" value="<?php echo esc_attr( $b['kennung'] ); ?>" aria-label="<?php esc_attr_e( 'Kennzeichen', 'hypetech-buchung' ); ?>"></td>
						<td><input type="number" class="small-text" name="boot[<?php echo esc_attr( (string) $bid ); ?>][sortierung]" value="<?php echo esc_attr( (string) $b['sortierung'] ); ?>" aria-label="<?php esc_attr_e( 'Reihenfolge', 'hypetech-buchung' ); ?>"></td>
						<td><label><input type="checkbox" name="boot[<?php echo esc_attr( (string) $bid ); ?>][aktiv]" value="1" <?php checked( (int) $b['aktiv'], 1 ); ?>> <?php esc_html_e( 'aktiv', 'hypetech-buchung' ); ?></label></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'Ein inaktives Boot wird nicht mehr zugeteilt (z. B. in der Werft). Bestehende Buchungen darauf bleiben; bitte umbuchen.', 'hypetech-buchung' ); ?></p>
		<?php endif; ?>
		<table class="form-table" role="presentation">
			<?php hypetech_buchung_feld( 'htb-boote_neu', __( 'Boote hinzufügen', 'hypetech-buchung' ), hypetech_buchung_textfeld( 'boote_neu', (string) $w( 'boote_neu', '' ), 2 ), __( 'Ein Name je Zeile, z. B. „Boot 3“.', 'hypetech-buchung' ) ); ?>
		</table>
		<?php hypetech_buchung_stamm_knoepfe( 'bootstypen' ); ?>
	</form>
	<?php
}

/**
 * Bootstyp und seine Boote aus dem Formular speichern.
 */
function hypetech_buchung_stamm_speichern_bootstypen( $id, array $p ): ?int {
	global $wpdb;
	$daten    = hypetech_buchung_admin_daten();
	$alt      = 'neu' === $id ? null : ( $daten['bootstypen'][ (int) $id ] ?? null );
	$name     = sanitize_text_field( (string) ( $p['name'] ?? '' ) );
	$standort = (int) ( $p['standort_id'] ?? 0 );
	if ( '' === $name || ! isset( $daten['standorte'][ $standort ] ) ) {
		hypetech_buchung_admin_meldung( __( 'Bitte Name und Standort angeben (Standort zuerst anlegen).', 'hypetech-buchung' ), 'error', $p );
		return null;
	}
	$hinweise = array();
	$norm     = hypetech_buchung_typ_normalisieren(
		array(
			'schluessel'    => $alt ? $alt['schluessel'] : hypetech_buchung_admin_schluessel( 'bootstypen', $name ),
			'name'          => $name,
			'beschreibung'  => sanitize_textarea_field( (string) ( $p['beschreibung'] ?? '' ) ),
			'personen_max'  => (int) ( $p['personen_max'] ?? 1 ),
			'fuehrerschein' => (string) ( $p['fuehrerschein'] ?? 'nein' ),
			'puffer_vor'    => (int) ( $p['puffer_vor'] ?? 0 ),
			'puffer_nach'   => array(
				'fix'    => (int) ( $p['puffer_fix'] ?? 0 ),
				'faktor' => ( hypetech_buchung_zahl( $p['puffer_je_stunde'] ?? '' ) ?? 0 ) / 60,
				'max'    => (int) ( hypetech_buchung_zahl( $p['puffer_max'] ?? '' ) ?? 1440 ),
			),
			'standort'      => $daten['standorte'][ $standort ]['schluessel'],
			'boote'         => array( 'x' ),
		),
		$hinweise
	);
	$id = hypetech_buchung_stamm_speichern( 'bootstypen', $id, $norm, array( 'name' => $name, 'standort_id' => $standort, 'bild_id' => max( 0, (int) ( $p['bild_id'] ?? 0 ) ), 'aktiv' => empty( $p['aktiv'] ) ? 0 : 1, 'sortierung' => (int) ( $p['sortierung'] ?? 0 ), 'geaendert' => time() ) );

	// Boote: vorhandene ändern, neue anlegen; Standort folgt dem Bootstyp.
	$tb          = hypetech_buchung_tabelle( 'boote' );
	$deaktiviert = array();
	foreach ( (array) ( $p['boot'] ?? array() ) as $bid => $b ) {
		$bid = (int) $bid;
		if ( ! isset( $daten['boote'][ $bid ] ) || (int) $daten['boote'][ $bid ]['typ_id'] !== $id ) {
			continue;
		}
		$bname = sanitize_text_field( (string) ( $b['name'] ?? '' ) );
		$aktiv = empty( $b['aktiv'] ) ? 0 : 1;
		if ( ! $aktiv && (int) $daten['boote'][ $bid ]['aktiv'] ) {
			$deaktiviert[] = $bid;
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$tb,
			array(
				'name'        => '' !== $bname ? $bname : $daten['boote'][ $bid ]['name'],
				'kennung'     => mb_substr( sanitize_text_field( (string) ( $b['kennung'] ?? '' ) ), 0, 64 ),
				'sortierung'  => (int) ( $b['sortierung'] ?? 0 ),
				'aktiv'       => $aktiv,
				'standort_id' => $standort,
			),
			array( 'id' => $bid )
		);
	}
	$n = count( (array) ( $p['boot'] ?? array() ) );
	foreach ( hypetech_buchung_liste_lesen( str_replace( ',', "\n", (string) ( $p['boote_neu'] ?? '' ) ) ) as $bname ) {
		$wpdb->insert( $tb, array( 'typ_id' => $id, 'standort_id' => $standort, 'name' => sanitize_text_field( $bname ), 'sortierung' => $n++ ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	// Bootsnamen in den Daten aktuell halten (Import erkennt Boote am Namen).
	$namen        = $wpdb->get_col( $wpdb->prepare( "SELECT name FROM `{$tb}` WHERE typ_id = %d ORDER BY sortierung, id", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	$norm['boote'] = $namen;
	$wpdb->update( hypetech_buchung_tabelle( 'bootstypen' ), array( 'daten' => (string) wp_json_encode( $norm, JSON_UNESCAPED_UNICODE ) ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	hypetech_buchung_admin_daten( true );
	do_action( 'hypetech_buchung_geaendert', 0 );

	if ( ! $namen ) {
		$hinweise[] = __( 'Dieser Bootstyp hat noch keine Boote und ist deshalb nicht buchbar.', 'hypetech-buchung' );
	}
	foreach ( $deaktiviert as $bid ) {
		$offen = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . hypetech_buchung_tabelle( 'buchungen' ) . "` WHERE boot_id = %d AND status IN ('angefragt','bestaetigt') AND ende > %d", $bid, time() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
		if ( $offen ) {
			/* translators: 1: Boot, 2: Anzahl */
			$hinweise[] = sprintf( __( '%1$s ist jetzt inaktiv, hat aber noch %2$d kommende Buchungen. Bitte umbuchen (Liste, Filter „angefragt oder bestätigt“).', 'hypetech-buchung' ), $daten['boote'][ $bid ]['name'], $offen );
		}
	}
	hypetech_buchung_hinweise_melden( $hinweise );
	return $id;
}

// --- Tarife --------------------------------------------------------------------------------------

/**
 * Formular Tarif.
 *
 * @param int|string $id id oder 'neu'.
 */
function hypetech_buchung_stamm_form_tarife( $id, array $alt ): void {
	$daten = hypetech_buchung_admin_daten();
	$z     = 'neu' === $id ? null : ( $daten['tarife'][ $id ] ?? null );
	if ( 'neu' !== $id && ! $z ) {
		echo '<p>' . esc_html__( 'Nicht gefunden.', 'hypetech-buchung' ) . '</p>';
		return;
	}
	$k      = $z ? hypetech_buchung_tarif_kurzform( $z['d'] ) : hypetech_buchung_tarif_kurzform( (array) hypetech_buchung_tarif_normalisieren( array( 'art' => 'slot', 'dauern' => array( 1, 2, 3, 4 ) ) ) );
	$w      = static fn( string $feld, $standard ) => $alt[ $feld ] ?? $standard;
	$art    = (string) $w( 'art', $k['art'] );
	$pr     = $k['preise'];
	$typen  = array( '*' => __( 'alle Bootstypen', 'hypetech-buchung' ) );
	foreach ( $daten['bootstypen'] as $t ) {
		$typen[ $t['schluessel'] ] = $t['name'];
	}
	$euro   = static fn( $wert ) => null === $wert ? '' : str_replace( '.', ',', (string) $wert );
	$mehrtag = 'mehrtag' === $art;
	?>
	<h2><?php echo esc_html( $z ? ( $z['name'] ? $z['name'] : hypetech_buchung_art_text( $z['art'] ) ) : __( 'Neuer Tarif', 'hypetech-buchung' ) ); ?></h2>
	<?php hypetech_buchung_admin_form( 'hypetech_buchung_stamm', 'htb-tarif' ); ?>
		<input type="hidden" name="reiter" value="tarife">
		<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>">
		<table class="form-table" role="presentation">
			<?php
			hypetech_buchung_feld( 'htb-name', __( 'Name (optional)', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'name', $w( 'name', $k['name'] ) ), __( 'Nur nötig, wenn es mehrere Tarife gibt, z. B. „Stundenmiete“.', 'hypetech-buchung' ) );
			hypetech_buchung_feld( 'htb-bootstyp', __( 'Gilt für', 'hypetech-buchung' ), hypetech_buchung_auswahl( 'bootstyp', $typen, $w( 'bootstyp', $k['bootstyp'] ) ) );
			hypetech_buchung_feld(
				'htb-art',
				__( 'Art', 'hypetech-buchung' ),
				hypetech_buchung_auswahl(
					'art',
					array(
						'slot'    => __( 'Stunden (Startzeit und Dauer frei wählbar)', 'hypetech-buchung' ),
						'halbtag' => __( 'Halber Tag (feste Blöcke)', 'hypetech-buchung' ),
						'tag'     => __( 'Ganzer Tag', 'hypetech-buchung' ),
						'mehrtag' => __( 'Mehrere Tage', 'hypetech-buchung' ),
					),
					$art
				)
			);
			?>
		</table>
		<table class="form-table htb-art-felder" role="presentation">
			<tbody class="htb-nur-art" data-art="slot">
				<?php
				hypetech_buchung_feld( 'htb-dauern', __( 'Dauern', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'dauern', $w( 'dauern', implode( ', ', (array) ( $k['dauern'] ?? array( 2, 3, 4 ) ) ) ) ) . ' ' . esc_html__( 'Stunden', 'hypetech-buchung' ), __( 'Mit Komma getrennt, z. B. 2, 3, 4, 5, 6, 7, 8 (auch 1,5 als 1.5).', 'hypetech-buchung' ) );
				hypetech_buchung_feld( 'htb-raster', __( 'Startzeiten alle', 'hypetech-buchung' ), hypetech_buchung_auswahl( 'raster', array( 15 => '15 min', 30 => '30 min', 60 => '60 min (volle Stunde)' ), $w( 'raster', $k['raster'] ?? 60 ) ) );
				hypetech_buchung_feld( 'htb-beliebt', __( 'Schild „Beliebt“ bei', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'beliebt', $w( 'beliebt', $k['beliebt'] ?? '' ), 'text', array( 'class' => 'small-text', 'placeholder' => '4' ) ) . ' ' . esc_html__( 'Stunden', 'hypetech-buchung' ), __( 'Optional. Eine der Dauern, die auf der Website als „Beliebt“ markiert wird. „Bestpreis“ setzt das System selbst (günstigster Stundenpreis).', 'hypetech-buchung' ) );
				?>
			</tbody>
			<tbody class="htb-nur-art" data-art="halbtag">
				<?php hypetech_buchung_feld( 'htb-bloecke', __( 'Blöcke', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'bloecke', $w( 'bloecke', $k['bloecke'] ?? '' ) ), __( 'z. B. 09:00-13:30, 14:00-18:30', 'hypetech-buchung' ) ); ?>
			</tbody>
			<tbody class="htb-nur-art" data-art="tag">
				<?php hypetech_buchung_feld( 'htb-zeit', __( 'Uhrzeit', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'zeit', $w( 'zeit', $k['zeit'] ?? '' ) ), __( 'z. B. 09:00-18:30. Leer: ganze Öffnungszeit.', 'hypetech-buchung' ) ); ?>
			</tbody>
			<tbody class="htb-nur-art" data-art="mehrtag">
				<?php
				hypetech_buchung_feld( 'htb-abholung', __( 'Abholung um', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'abholung', $w( 'abholung', $k['abholung'] ?? '09:00' ), 'time' ) );
				hypetech_buchung_feld( 'htb-rueckgabe', __( 'Rückgabe um', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'rueckgabe', $w( 'rueckgabe', $k['rueckgabe'] ?? '18:00' ), 'time' ) );
				hypetech_buchung_feld( 'htb-tage_min', __( 'Tage', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'tage_min', $w( 'tage_min', $k['tage_min'] ?? 2 ), 'number', array( 'min' => 2 ) ) . ' ' . esc_html__( 'bis', 'hypetech-buchung' ) . ' ' . hypetech_buchung_eingabe( 'tage_max', $w( 'tage_max', $k['tage_max'] ?? 14 ), 'number', array( 'min' => 2, 'aria-label' => __( 'Tage höchstens', 'hypetech-buchung' ) ) ) );
				?>
			</tbody>
		</table>
		<h3><?php esc_html_e( 'Preise (Richtpreis, Euro)', 'hypetech-buchung' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Leer lassen, was nicht gilt. Ohne Preis steht „Preis auf Anfrage“.', 'hypetech-buchung' ); ?></p>
		<table class="form-table" role="presentation">
			<tbody class="htb-nur-art" data-art="slot mehrtag">
				<?php
				$staffel = array();
				foreach ( $pr['staffel'] as $menge => $betrag ) {
					$staffel[ $menge ] = $betrag;
				}
				hypetech_buchung_feld( 'htb-staffel', __( 'Staffel', 'hypetech-buchung' ), hypetech_buchung_textfeld( 'staffel', (string) $w( 'staffel', hypetech_buchung_zeilen_text( $staffel ) ), 4 ), $mehrtag ? __( 'Je Zeile „Tage = Euro“, z. B. 3 = 1500.', 'hypetech-buchung' ) : __( 'Je Zeile „Stunden = Euro“, z. B. 2 = 180. Zwischenwerte werden nicht geraten.', 'hypetech-buchung' ) );
				?>
			</tbody>
			<tbody class="htb-nur-art" data-art="slot">
				<?php
				hypetech_buchung_feld( 'htb-weitere_stunde', __( 'Jede weitere Stunde', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'weitere_stunde', $w( 'weitere_stunde', $euro( $pr['weitere_stunde'] ?? null ) ), 'text', array( 'class' => 'small-text', 'inputmode' => 'decimal' ) ) . ' €', __( 'Über die längste Staffel hinaus.', 'hypetech-buchung' ) );
				hypetech_buchung_feld( 'htb-stunde', __( 'Preis je Stunde', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'stunde', $w( 'stunde', $euro( $pr['stunde'] ?? null ) ), 'text', array( 'class' => 'small-text', 'inputmode' => 'decimal' ) ) . ' €', __( 'Statt Staffel: einfacher Stundenpreis.', 'hypetech-buchung' ) );
				?>
			</tbody>
			<tbody class="htb-nur-art" data-art="halbtag tag">
				<?php hypetech_buchung_feld( 'htb-preis', __( 'Preis', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'preis', $w( 'preis', $euro( $pr['preis'] ?? null ) ), 'text', array( 'class' => 'small-text', 'inputmode' => 'decimal' ) ) . ' €' ); ?>
			</tbody>
			<tbody class="htb-nur-art" data-art="mehrtag">
				<?php hypetech_buchung_feld( 'htb-je_tag', __( 'Preis je Tag', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'je_tag', $w( 'je_tag', $euro( $pr['je_tag'] ?? null ) ), 'text', array( 'class' => 'small-text', 'inputmode' => 'decimal' ) ) . ' €' ); ?>
			</tbody>
			<tbody>
				<?php
				hypetech_buchung_feld( 'htb-aufschlaege', __( 'Aufschläge', 'hypetech-buchung' ), hypetech_buchung_textfeld( 'aufschlaege', (string) $w( 'aufschlaege', hypetech_buchung_aufschlaege_text( $z ? $z['d']['preise']['aufschlaege'] : array() ) ), 2 ), __( 'Je Zeile „Prozent | Tage | Zeitraum | Text“, z. B. „10 | sa, so, feiertag | | Wochenende“ oder „15 | | 07-01..08-31 | Hauptsaison“. Negative Prozent = Rabatt.', 'hypetech-buchung' ) );
				hypetech_buchung_feld( 'htb-aktiv', __( 'Aktiv', 'hypetech-buchung' ), hypetech_buchung_haken( 'aktiv', (bool) $w( 'aktiv', $z ? (int) $z['aktiv'] : 1 ), __( 'Tarif wird angeboten', 'hypetech-buchung' ) ) );
				hypetech_buchung_feld( 'htb-sortierung', __( 'Reihenfolge', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'sortierung', $w( 'sortierung', $z ? (int) $z['sortierung'] : 0 ), 'number' ) );
				?>
			</tbody>
		</table>
		<?php hypetech_buchung_stamm_knoepfe( 'tarife' ); ?>
	</form>
	<?php
}

/**
 * Tarif aus dem Formular speichern.
 */
function hypetech_buchung_stamm_speichern_tarife( $id, array $p ): ?int {
	$daten = hypetech_buchung_admin_daten();
	$alt   = 'neu' === $id ? null : ( $daten['tarife'][ (int) $id ] ?? null );
	$art   = in_array( $p['art'] ?? '', HYPETECH_BUCHUNG_ARTEN, true ) ? (string) $p['art'] : 'slot';
	$typ   = (string) ( $p['bootstyp'] ?? '*' );
	$typ_id = 0;
	foreach ( $daten['bootstypen'] as $tid => $t ) {
		if ( $t['schluessel'] === $typ ) {
			$typ_id = $tid;
		}
	}
	$typ    = $typ_id ? $typ : '*';
	$name   = sanitize_text_field( (string) ( $p['name'] ?? '' ) );
	$preise = array(
		'staffel'     => hypetech_buchung_zeilen_lesen( (string) ( $p['staffel'] ?? '' ) ),
		'aufschlaege' => hypetech_buchung_aufschlaege_lesen( (string) ( $p['aufschlaege'] ?? '' ) ),
	);
	foreach ( array( 'weitere_stunde', 'stunde', 'preis', 'je_tag' ) as $feld ) {
		if ( '' !== trim( (string) ( $p[ $feld ] ?? '' ) ) ) {
			$preise[ $feld ] = trim( (string) $p[ $feld ] );
		}
	}
	$e = array(
		'schluessel' => $alt ? $alt['schluessel'] : hypetech_buchung_admin_schluessel( 'tarife', $art . '-' . ( '*' === $typ ? 'alle' : $typ ) . ( $name ? '-' . $name : '' ) ),
		'name'       => $name,
		'art'        => $art,
		'bootstyp'   => $typ,
		'preise'     => $preise,
	);
	switch ( $art ) {
		case 'slot':
			// „2, 3, 4“ – Komma trennt, halbe Stunden als 1.5.
			$e['dauern'] = preg_split( '/[\s,;]+/', trim( (string) ( $p['dauern'] ?? '' ) ), -1, PREG_SPLIT_NO_EMPTY );
			$e['raster'] = (int) ( $p['raster'] ?? 60 );
			$e['beliebt'] = trim( (string) ( $p['beliebt'] ?? '' ) );
			break;
		case 'halbtag':
			$e['bloecke'] = (string) ( $p['bloecke'] ?? '' );
			break;
		case 'tag':
			$e['zeit'] = (string) ( $p['zeit'] ?? '' );
			break;
		case 'mehrtag':
			$e += array(
				'abholung'  => (string) ( $p['abholung'] ?? '' ),
				'rueckgabe' => (string) ( $p['rueckgabe'] ?? '' ),
				'tage_min'  => (int) ( $p['tage_min'] ?? 2 ),
				'tage_max'  => (int) ( $p['tage_max'] ?? 14 ),
			);
			break;
	}
	$hinweise = array();
	$norm     = hypetech_buchung_tarif_normalisieren( $e, $hinweise );
	if ( ! $norm ) {
		hypetech_buchung_admin_meldung( __( 'Nicht gespeichert:', 'hypetech-buchung' ) . '<br>' . implode( '<br>', array_map( 'esc_html', $hinweise ) ), 'error', $p );
		return null;
	}
	hypetech_buchung_hinweise_melden( $hinweise );
	return hypetech_buchung_stamm_speichern( 'tarife', $id, $norm, array( 'typ_id' => $typ_id, 'art' => $art, 'name' => $name, 'aktiv' => empty( $p['aktiv'] ) ? 0 : 1, 'sortierung' => (int) ( $p['sortierung'] ?? 0 ) ) );
}

hypetech_buchung_admin_aktion(
	'hypetech_buchung_stamm',
	'hypetech_buchung_stammdaten',
	static function ( array $p ): string {
		$reiter = sanitize_key( (string) ( $p['reiter'] ?? '' ) );
		$id     = 'neu' === ( $p['id'] ?? '' ) ? 'neu' : (int) ( $p['id'] ?? 0 );
		if ( ! in_array( $reiter, array( 'standorte', 'bootstypen', 'tarife' ), true ) || ( 'neu' !== $id && ! isset( hypetech_buchung_admin_daten()[ $reiter ][ $id ] ) ) ) {
			hypetech_buchung_admin_meldung( __( 'Nicht gefunden.', 'hypetech-buchung' ), 'error' );
			return hypetech_buchung_admin_url( 'hypetech-buchung-stammdaten' );
		}
		$neu = call_user_func( 'hypetech_buchung_stamm_speichern_' . $reiter, $id, $p );
		if ( null === $neu ) {
			return hypetech_buchung_admin_url( 'hypetech-buchung-stammdaten', array( 'reiter' => $reiter, 'id' => $id ) );
		}
		hypetech_buchung_admin_meldung( __( 'Gespeichert. Änderungen gelten für neue Anfragen; bestehende Buchungen bleiben, wie sie sind.', 'hypetech-buchung' ) );
		return hypetech_buchung_admin_url( 'hypetech-buchung-stammdaten', array( 'reiter' => $reiter, 'id' => $neu ) );
	}
);

// --- Mailtexte -----------------------------------------------------------------------------------

/**
 * Beschreibung der Mailvorlagen.
 */
function hypetech_buchung_mail_namen(): array {
	return array(
		'kunde.eingang'       => __( 'An den Kunden: Anfrage eingegangen', 'hypetech-buchung' ),
		'kunde.bestaetigt'    => __( 'An den Kunden: bestätigt (mit Kalenderdatei)', 'hypetech-buchung' ),
		'kunde.abgelehnt'     => __( 'An den Kunden: abgelehnt', 'hypetech-buchung' ),
		'kunde.geaendert'     => __( 'An den Kunden: Termin geändert', 'hypetech-buchung' ),
		'kunde.storniert'     => __( 'An den Kunden: storniert', 'hypetech-buchung' ),
		'kunde.abgesagt'      => __( 'An den Kunden: abgesagt (z. B. Wetter)', 'hypetech-buchung' ),
		'kunde.verfallen'     => __( 'An den Kunden: Anfrage verfallen', 'hypetech-buchung' ),
		'kunde.erinnerung'    => __( 'An den Kunden: Erinnerung vor dem Termin', 'hypetech-buchung' ),
		'betreiber.neu'       => __( 'An Sie: neue Anfrage', 'hypetech-buchung' ),
		'betreiber.offen'     => __( 'An Sie: Anfrage noch offen', 'hypetech-buchung' ),
		'betreiber.storniert' => __( 'An Sie: Kunde hat storniert', 'hypetech-buchung' ),
		'betreiber.verfallen' => __( 'An Sie: Anfrage verfallen', 'hypetech-buchung' ),
	);
}

/**
 * Reiter Mailtexte.
 */
function hypetech_buchung_stamm_mails( array $alt ): void {
	$standard = hypetech_buchung_mail_vorlagen();
	$eigen    = (array) get_option( 'hypetech_buchung_mails', array() );
	?>
	<p class="description"><?php esc_html_e( 'Leere Felder oder unveränderte Texte nutzen den Standardtext. Platzhalter in geschweiften Klammern werden beim Versand ersetzt; Zeilen, die nur aus einem leeren Platzhalter bestehen, fallen weg.', 'hypetech-buchung' ); ?></p>
	<p class="htb-klein"><?php echo esc_html( '{nummer} {name} {bootstyp} {boot} {zeitraum} {ort} {personen} {preis} {storno_bis} {link} {betreiber_link} {backend_link} {kontakt} {anmerkung} {text} {offen_seit} {firma} {website}' ); ?></p>
	<?php hypetech_buchung_admin_form( 'hypetech_buchung_mails' ); ?>
		<?php foreach ( hypetech_buchung_mail_namen() as $vorlage => $titel ) : ?>
			<details class="htb-mail"<?php echo isset( $eigen[ $vorlage ] ) ? ' open' : ''; ?>>
				<summary><?php echo esc_html( $titel ); ?><?php echo isset( $eigen[ $vorlage ] ) ? ' <span class="htb-klein">(' . esc_html__( 'angepasst', 'hypetech-buchung' ) . ')</span>' : ''; ?></summary>
				<?php
				foreach ( array( 'de' => 'Deutsch', 'en' => 'English' ) as $sprache => $sprachname ) :
					if ( str_starts_with( $vorlage, 'betreiber.' ) && 'de' !== $sprache && 'de' === hypetech_buchung_sprache_seite() ) {
						continue;
					}
					list( $betreff, $text ) = hypetech_buchung_mail_vorlage( $vorlage, $sprache );
					$feld                   = $vorlage . '|' . $sprache;
					?>
					<fieldset>
						<legend><?php echo esc_html( $sprachname ); ?></legend>
						<p><label><?php esc_html_e( 'Betreff', 'hypetech-buchung' ); ?><br>
						<input type="text" class="large-text" name="betreff[<?php echo esc_attr( $feld ); ?>]" value="<?php echo esc_attr( (string) ( $alt['betreff'][ $feld ] ?? $betreff ) ); ?>"></label></p>
						<p><label><?php esc_html_e( 'Text', 'hypetech-buchung' ); ?><br>
						<textarea class="large-text code" rows="10" name="text[<?php echo esc_attr( $feld ); ?>]"><?php echo esc_textarea( (string) ( $alt['text'][ $feld ] ?? $text ) ); ?></textarea></label></p>
						<?php if ( isset( $eigen[ $vorlage ][ $sprache ] ) ) : ?>
							<p><label><input type="checkbox" name="standard[<?php echo esc_attr( $feld ); ?>]" value="1"> <?php esc_html_e( 'auf Standardtext zurücksetzen', 'hypetech-buchung' ); ?></label></p>
						<?php endif; ?>
					</fieldset>
				<?php endforeach; ?>
			</details>
		<?php endforeach; ?>
		<?php submit_button( __( 'Mailtexte speichern', 'hypetech-buchung' ) ); ?>
	</form>
	<?php
	unset( $standard );
}

hypetech_buchung_admin_aktion(
	'hypetech_buchung_mails',
	'hypetech_buchung_stammdaten',
	static function ( array $p ): string {
		$standard = hypetech_buchung_mail_vorlagen();
		$eigen    = array();
		$gleich   = static fn( string $a, string $b ): bool => trim( str_replace( "\r\n", "\n", $a ) ) === trim( $b );
		foreach ( (array) ( $p['text'] ?? array() ) as $feld => $text ) {
			list( $vorlage, $sprache ) = array_pad( explode( '|', (string) $feld ), 2, '' );
			if ( ! isset( $standard[ $vorlage ][ $sprache ] ) || ! empty( $p['standard'][ $feld ] ) ) {
				continue;
			}
			$betreff = sanitize_text_field( (string) ( $p['betreff'][ $feld ] ?? '' ) );
			$text    = sanitize_textarea_field( (string) $text );
			list( $std_betreff, $std_text ) = $standard[ $vorlage ][ $sprache ];
			$neu = array( $gleich( $betreff, $std_betreff ) ? '' : $betreff, $gleich( $text, $std_text ) ? '' : $text );
			if ( '' !== $neu[0] || '' !== $neu[1] ) {
				$eigen[ $vorlage ][ $sprache ] = $neu;
			}
		}
		update_option( 'hypetech_buchung_mails', $eigen, false );
		hypetech_buchung_admin_meldung( __( 'Mailtexte gespeichert.', 'hypetech-buchung' ) );
		return hypetech_buchung_admin_url( 'hypetech-buchung-stammdaten', array( 'reiter' => 'mails' ) );
	}
);

// --- Einstellungen -------------------------------------------------------------------------------

/**
 * Reiter Einstellungen (Fristen, Datenschutz, Formular) mit Stand der Installation.
 */
function hypetech_buchung_stamm_einstellungen( array $alt ): void {
	$e      = hypetech_buchung_einstellungen();
	$w      = static fn( string $feld ) => $alt[ $feld ] ?? $e[ $feld ];
	$zahlen = hypetech_buchung_zaehlen();
	$cron   = (int) wp_next_scheduled( 'hypetech_buchung_cron' );
	?>
	<?php hypetech_buchung_admin_form( 'hypetech_buchung_einstellungen' ); ?>
		<h2><?php esc_html_e( 'Fristen', 'hypetech-buchung' ); ?></h2>
		<table class="form-table" role="presentation">
			<?php
			hypetech_buchung_feld( 'htb-bestaetigen_h', __( 'Erinnerung an Sie nach', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'bestaetigen_h', $w( 'bestaetigen_h' ), 'number', array( 'min' => 1 ) ) . ' ' . esc_html__( 'Stunden ohne Entscheidung', 'hypetech-buchung' ) );
			hypetech_buchung_feld( 'htb-verfallen_h', __( 'Anfrage verfällt nach', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'verfallen_h', $w( 'verfallen_h' ), 'number', array( 'min' => 0 ) ) . ' ' . esc_html__( 'Stunden', 'hypetech-buchung' ), __( '0 = nie (spätestens aber, wenn der Termin beginnt). Der Kunde bekommt dann eine Mail, die Zeit wird wieder frei.', 'hypetech-buchung' ) );
			hypetech_buchung_feld( 'htb-storno_h', __( 'Kunde kann stornieren bis', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'storno_h', $w( 'storno_h' ), 'number', array( 'min' => 0 ) ) . ' ' . esc_html__( 'Stunden vor Beginn', 'hypetech-buchung' ), __( 'Gilt für bestätigte Buchungen über den Link in der Mail. Kosten einer Stornierung regeln Ihre AGB.', 'hypetech-buchung' ) );
			hypetech_buchung_feld( 'htb-max_offen', __( 'Offene Anfragen je Mailadresse', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'max_offen', $w( 'max_offen' ), 'number', array( 'min' => 1 ) ), __( 'Schutz vor Missbrauch.', 'hypetech-buchung' ) );
			?>
		</table>
		<h2><?php esc_html_e( 'Formular und Datenschutz', 'hypetech-buchung' ); ?></h2>
		<table class="form-table" role="presentation">
			<?php
			hypetech_buchung_feld( 'htb-anrede', __( 'Anrede auf der Website', 'hypetech-buchung' ), hypetech_buchung_auswahl( 'anrede', array( 'sie' => __( 'Sie', 'hypetech-buchung' ), 'du' => __( 'du', 'hypetech-buchung' ) ), $w( 'anrede' ) ), __( 'Wie Buchungskalender, Kundenmails und Linkseiten die Besucher ansprechen (nur Deutsch). Eigene Mailtexte unter „Mailtexte“ bleiben, wie sie sind.', 'hypetech-buchung' ) );
			hypetech_buchung_feld( 'htb-begriff', __( 'Wortwahl', 'hypetech-buchung' ), hypetech_buchung_auswahl( 'begriff', array( 'reservieren' => __( '„reservieren“ (Jetzt reservieren, Reservierungsanfrage)', 'hypetech-buchung' ), 'buchen' => __( '„buchen“ (Jetzt buchen, Buchungsanfrage)', 'hypetech-buchung' ) ), $w( 'begriff' ) ), __( 'Passend zu den Texten Ihrer Website (nur Deutsch).', 'hypetech-buchung' ) );
			hypetech_buchung_feld( 'htb-telefon_pflicht', __( 'Telefon', 'hypetech-buchung' ), hypetech_buchung_haken( 'telefon_pflicht', (bool) $w( 'telefon_pflicht' ), __( 'Telefonnummer ist im Buchungsformular Pflicht', 'hypetech-buchung' ) ) );
			hypetech_buchung_feld( 'htb-adresse_pflicht', __( 'Anschrift', 'hypetech-buchung' ), hypetech_buchung_haken( 'adresse_pflicht', (bool) $w( 'adresse_pflicht' ), __( 'Straße, PLZ und Ort abfragen (Pflicht)', 'hypetech-buchung' ) ) );
			hypetech_buchung_feld( 'htb-agb_url', __( 'AGB-Seite', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'agb_url', $w( 'agb_url' ), 'text', array( 'placeholder' => '/agb/' ) ), __( 'Adresse Ihrer AGB, z. B. /agb/. Ist sie eingetragen, müssen Kunden die AGB per Häkchen akzeptieren. Leer = kein Häkchen.', 'hypetech-buchung' ) );
			hypetech_buchung_feld( 'htb-loeschen_monate', __( 'Kontaktdaten löschen nach', 'hypetech-buchung' ), hypetech_buchung_eingabe( 'loeschen_monate', $w( 'loeschen_monate' ), 'number', array( 'min' => 1 ) ) . ' ' . esc_html__( 'Monaten nach dem Termin', 'hypetech-buchung' ), __( 'Name, Mail, Telefon, Anschrift und Anmerkung werden entfernt; die Buchung bleibt für die Statistik.', 'hypetech-buchung' ) );
			if ( current_user_can( 'manage_options' ) ) {
				hypetech_buchung_feld( 'htb-kunde_stammdaten', __( 'Zugang Kunde', 'hypetech-buchung' ), hypetech_buchung_haken( 'kunde_stammdaten', (bool) get_option( 'hypetech_buchung_kunde_stammdaten', 1 ), __( 'Der Kundenzugang darf Boote, Preise und Einstellungen ändern', 'hypetech-buchung' ) ) );
			}
			?>
		</table>
		<?php submit_button( __( 'Einstellungen speichern', 'hypetech-buchung' ) ); ?>
	</form>
	<h2><?php esc_html_e( 'Stand', 'hypetech-buchung' ); ?></h2>
	<table class="widefat striped htb-daten">
		<tr><th scope="row"><?php esc_html_e( 'Buchungen gesamt', 'hypetech-buchung' ); ?></th><td><?php echo esc_html( (string) $zahlen['buchungen'] ); ?></td></tr>
		<tr><th scope="row"><?php esc_html_e( 'Boote', 'hypetech-buchung' ); ?></th><td><?php echo esc_html( (string) $zahlen['boote'] ); ?></td></tr>
		<tr><th scope="row"><?php esc_html_e( 'Fehlgeschlagene Mails (7 Tage)', 'hypetech-buchung' ); ?></th><td><?php echo esc_html( (string) hypetech_buchung_mail_fehler() ); ?></td></tr>
		<tr><th scope="row"><?php esc_html_e( 'Nächster automatischer Lauf', 'hypetech-buchung' ); ?></th><td><?php echo esc_html( $cron ? wp_date( 'd.m.Y H:i', $cron ) : __( 'nicht geplant – bitte melden', 'hypetech-buchung' ) ); ?></td></tr>
		<tr><th scope="row"><?php esc_html_e( 'Version', 'hypetech-buchung' ); ?></th><td><?php echo esc_html( HYPETECH_BUCHUNG_VERSION . ' · Schema ' . (int) get_option( 'hypetech_buchung_db_version', 0 ) ); ?></td></tr>
	</table>
	<?php
}

hypetech_buchung_admin_aktion(
	'hypetech_buchung_einstellungen',
	'hypetech_buchung_stammdaten',
	static function ( array $p ): string {
		$e = array(
			'bestaetigen_h'   => max( 1, (int) ( $p['bestaetigen_h'] ?? 24 ) ),
			'verfallen_h'     => max( 0, (int) ( $p['verfallen_h'] ?? 48 ) ),
			'storno_h'        => max( 0, (int) ( $p['storno_h'] ?? 24 ) ),
			'loeschen_monate' => max( 1, (int) ( $p['loeschen_monate'] ?? 12 ) ),
			'max_offen'       => max( 1, (int) ( $p['max_offen'] ?? 3 ) ),
			'telefon_pflicht' => empty( $p['telefon_pflicht'] ) ? 0 : 1,
			'anrede'          => 'du' === ( $p['anrede'] ?? '' ) ? 'du' : 'sie',
			'begriff'         => 'buchen' === ( $p['begriff'] ?? '' ) ? 'buchen' : 'reservieren',
			'adresse_pflicht' => empty( $p['adresse_pflicht'] ) ? 0 : 1,
			'agb_url'         => hypetech_buchung_agb_url( (string) ( $p['agb_url'] ?? '' ) ),
		);
		update_option( 'hypetech_buchung_einstellungen', $e, false );
		if ( current_user_can( 'manage_options' ) ) {
			update_option( 'hypetech_buchung_kunde_stammdaten', empty( $p['kunde_stammdaten'] ) ? 0 : 1 );
		}
		do_action( 'hypetech_buchung_geaendert', 0 );
		hypetech_buchung_admin_meldung( __( 'Einstellungen gespeichert.', 'hypetech-buchung' ) );
		return hypetech_buchung_admin_url( 'hypetech-buchung-stammdaten', array( 'reiter' => 'einstellungen' ) );
	}
);
