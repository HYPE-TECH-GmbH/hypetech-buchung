<?php
/**
 * Backend: Anfragen und Buchungen (Liste, Einzelansicht, Entscheidungen, Umbuchen, Zeit ändern, CSV)
 * und „Neue Buchung“ (Telefon, vor Ort).
 *
 * Personendaten erscheinen nur hier (für den Betreiber) und im CSV-Export; nie im Protokoll.
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

/** Einträge je Seite in der Liste. */
const HYPETECH_BUCHUNG_ADMIN_SEITE = 50;

/**
 * Filter der Liste aus der Anfrage (GET).
 */
function hypetech_buchung_admin_filter( array $q ): array {
	$status = sanitize_key( (string) ( $q['status'] ?? '' ) );
	$zeit   = sanitize_key( (string) ( $q['zeit'] ?? 'kommend' ) );
	return array(
		'status'   => in_array( $status, array_merge( array( 'offen', 'aktiv' ), HYPETECH_BUCHUNG_STATUS ), true ) ? $status : '',
		'standort' => (int) ( $q['standort'] ?? 0 ),
		'zeit'     => in_array( $zeit, array( 'kommend', 'vergangen', 'alle' ), true ) ? $zeit : 'kommend',
		'von'      => hypetech_buchung_datum_gueltig( (string) ( $q['von'] ?? '' ) ) ? (string) $q['von'] : '',
		'bis'      => hypetech_buchung_datum_gueltig( (string) ( $q['bis'] ?? '' ) ) ? (string) $q['bis'] : '',
		's'        => mb_substr( sanitize_text_field( (string) ( $q['s'] ?? '' ) ), 0, 100 ),
	);
}

/**
 * Buchungen nach Filter: offene Anfragen zuerst, dann nach Beginn (Vergangenes: neueste zuerst).
 *
 * @return array{0:array,1:int} [Zeilen, Gesamtzahl]
 */
function hypetech_buchung_admin_abfrage( array $f, int $limit = 0, int $offset = 0 ): array {
	global $wpdb;
	$wo = array( '1=1' );
	if ( 'offen' === $f['status'] ) {
		$wo[] = "status = 'angefragt'";
	} elseif ( 'aktiv' === $f['status'] ) {
		$wo[] = "status IN ('angefragt','bestaetigt')";
	} elseif ( '' !== $f['status'] ) {
		$wo[] = $wpdb->prepare( 'status = %s', $f['status'] );
	}
	if ( $f['standort'] ) {
		$wo[] = $wpdb->prepare( 'standort_id = %d', $f['standort'] );
	}
	$tz = wp_timezone_string();
	if ( $f['von'] || $f['bis'] ) {
		if ( $f['von'] ) {
			$wo[] = $wpdb->prepare( 'ende > %d', hypetech_buchung_ts( $f['von'], 0, $tz ) );
		}
		if ( $f['bis'] ) {
			$wo[] = $wpdb->prepare( 'start < %d', hypetech_buchung_ts( hypetech_buchung_datum_plus( $f['bis'], 1 ), 0, $tz ) );
		}
	} elseif ( 'kommend' === $f['zeit'] ) {
		$wo[] = $wpdb->prepare( 'ende >= %d', time() );
	} elseif ( 'vergangen' === $f['zeit'] ) {
		$wo[] = $wpdb->prepare( 'ende < %d', time() );
	}
	if ( '' !== $f['s'] ) {
		$like = '%' . $wpdb->esc_like( $f['s'] ) . '%';
		$wo[] = $wpdb->prepare( '(nummer LIKE %s OR name LIKE %s OR mail LIKE %s OR telefon LIKE %s)', $like, $like, $like, $like );
	}
	$t        = hypetech_buchung_tabelle( 'buchungen' );
	$wo       = implode( ' AND ', $wo );
	$richtung = 'vergangen' === $f['zeit'] && ! $f['von'] && ! $f['bis'] ? 'DESC' : 'ASC';
	$grenze   = $limit ? $wpdb->prepare( 'LIMIT %d OFFSET %d', $limit, $offset ) : '';
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	$zeilen = $wpdb->get_results( "SELECT * FROM `{$t}` WHERE {$wo} ORDER BY (status = 'angefragt') DESC, start {$richtung}, id {$richtung} {$grenze}", ARRAY_A );
	$anzahl = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$t}` WHERE {$wo}" );
	// phpcs:enable
	return array( array_map( static fn( $z ) => hypetech_buchung_laden( (int) $z['id'] ), $zeilen ), $anzahl );
}

/**
 * Termin einer Buchung in der Zeitzone ihres Standorts, kurz.
 */
function hypetech_buchung_admin_termin( array $b ): string {
	$tz = hypetech_buchung_admin_tz( $b['standort_id'] );
	$a  = ( new DateTimeImmutable( '@' . $b['start'] ) )->setTimezone( new DateTimeZone( $tz ) );
	$e  = ( new DateTimeImmutable( '@' . $b['ende'] ) )->setTimezone( new DateTimeZone( $tz ) );
	$tage = array( 'So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa' );
	$text = $tage[ (int) $a->format( 'w' ) ] . ' ' . $a->format( 'd.m.Y, H:i' ) . '–';
	return $text . ( $a->format( 'Y-m-d' ) === $e->format( 'Y-m-d' ) ? $e->format( 'H:i' ) : $tage[ (int) $e->format( 'w' ) ] . ' ' . $e->format( 'd.m.Y, H:i' ) );
}

/**
 * Name von Bootstyp und Boot einer Buchung.
 */
function hypetech_buchung_admin_boot_text( array $b ): array {
	$d = hypetech_buchung_admin_daten();
	return array( (string) ( $d['bootstypen'][ $b['typ_id'] ]['name'] ?? '#' . $b['typ_id'] ), (string) ( $d['boote'][ $b['boot_id'] ]['name'] ?? '#' . $b['boot_id'] ) );
}

/**
 * Liste (Startseite des Menüs) oder Einzelansicht mit &buchung=ID.
 */
function hypetech_buchung_seite_liste(): void {
	hypetech_buchung_admin_recht( 'hypetech_buchungen' );
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- nur lesende Filter.
	if ( ! empty( $_GET['buchung'] ) ) {
		hypetech_buchung_seite_detail( (int) $_GET['buchung'] );
		return;
	}
	$f     = hypetech_buchung_admin_filter( wp_unslash( $_GET ) );
	$seite = max( 1, (int) ( $_GET['seite'] ?? 1 ) );
	// phpcs:enable
	list( $zeilen, $anzahl ) = hypetech_buchung_admin_abfrage( $f, HYPETECH_BUCHUNG_ADMIN_SEITE, ( $seite - 1 ) * HYPETECH_BUCHUNG_ADMIN_SEITE );
	$daten  = hypetech_buchung_admin_daten();
	$offen  = hypetech_buchung_offen_anzahl();
	$filter = array_filter( $f );
	?>
	<div class="wrap htb-admin">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Anfragen und Buchungen', 'hypetech-buchung' ); ?></h1>
		<a class="page-title-action" href="<?php echo esc_url( hypetech_buchung_admin_url( 'hypetech-buchung-neu' ) ); ?>"><?php esc_html_e( 'Neue Buchung', 'hypetech-buchung' ); ?></a>
		<hr class="wp-header-end">
		<?php hypetech_buchung_admin_meldungen(); ?>
		<?php if ( $offen ) : ?>
			<p class="htb-hinweis-offen">
				<?php
				/* translators: %d: Anzahl offener Anfragen */
				echo esc_html( sprintf( _n( '%d Anfrage wartet auf Ihre Entscheidung.', '%d Anfragen warten auf Ihre Entscheidung.', $offen, 'hypetech-buchung' ), $offen ) );
				?>
				<?php if ( 'offen' !== $f['status'] ) : ?>
					<a href="<?php echo esc_url( hypetech_buchung_admin_url( 'hypetech-buchung', array( 'status' => 'offen', 'zeit' => 'alle' ) ) ); ?>"><?php esc_html_e( 'Nur offene zeigen', 'hypetech-buchung' ); ?></a>
				<?php endif; ?>
			</p>
		<?php endif; ?>

		<form method="get" class="htb-filter">
			<input type="hidden" name="page" value="hypetech-buchung">
			<label><span><?php esc_html_e( 'Status', 'hypetech-buchung' ); ?></span>
				<select name="status">
					<option value=""><?php esc_html_e( 'alle', 'hypetech-buchung' ); ?></option>
					<option value="offen" <?php selected( $f['status'], 'offen' ); ?>><?php esc_html_e( 'offen (angefragt)', 'hypetech-buchung' ); ?></option>
					<option value="aktiv" <?php selected( $f['status'], 'aktiv' ); ?>><?php esc_html_e( 'angefragt oder bestätigt', 'hypetech-buchung' ); ?></option>
					<?php foreach ( hypetech_buchung_status_namen() as $wert => $name ) : ?>
						<option value="<?php echo esc_attr( $wert ); ?>" <?php selected( $f['status'], $wert ); ?>><?php echo esc_html( $name ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<?php if ( count( $daten['standorte'] ) > 1 ) : ?>
				<label><span><?php esc_html_e( 'Standort', 'hypetech-buchung' ); ?></span>
					<select name="standort">
						<option value="0"><?php esc_html_e( 'alle', 'hypetech-buchung' ); ?></option>
						<?php foreach ( $daten['standorte'] as $id => $s ) : ?>
							<option value="<?php echo esc_attr( (string) $id ); ?>" <?php selected( $f['standort'], $id ); ?>><?php echo esc_html( $s['name'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php endif; ?>
			<label><span><?php esc_html_e( 'Zeitraum', 'hypetech-buchung' ); ?></span>
				<select name="zeit">
					<option value="kommend" <?php selected( $f['zeit'], 'kommend' ); ?>><?php esc_html_e( 'ab heute', 'hypetech-buchung' ); ?></option>
					<option value="vergangen" <?php selected( $f['zeit'], 'vergangen' ); ?>><?php esc_html_e( 'vergangen', 'hypetech-buchung' ); ?></option>
					<option value="alle" <?php selected( $f['zeit'], 'alle' ); ?>><?php esc_html_e( 'alle', 'hypetech-buchung' ); ?></option>
				</select>
			</label>
			<label><span><?php esc_html_e( 'von', 'hypetech-buchung' ); ?></span><input type="date" name="von" value="<?php echo esc_attr( $f['von'] ); ?>"></label>
			<label><span><?php esc_html_e( 'bis', 'hypetech-buchung' ); ?></span><input type="date" name="bis" value="<?php echo esc_attr( $f['bis'] ); ?>"></label>
			<label><span><?php esc_html_e( 'Suche', 'hypetech-buchung' ); ?></span><input type="search" name="s" value="<?php echo esc_attr( $f['s'] ); ?>" placeholder="<?php esc_attr_e( 'Nummer, Name, Mail, Telefon', 'hypetech-buchung' ); ?>"></label>
			<button class="button"><?php esc_html_e( 'Filtern', 'hypetech-buchung' ); ?></button>
			<a class="button-link" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'hypetech_buchung_csv' ) + $filter, admin_url( 'admin-post.php' ) ), 'hypetech_buchung_csv' ) ); ?>"><?php esc_html_e( 'Als CSV herunterladen', 'hypetech-buchung' ); ?></a>
		</form>

		<table class="widefat striped htb-liste">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Nummer', 'hypetech-buchung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'hypetech-buchung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Termin', 'hypetech-buchung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Boot', 'hypetech-buchung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Pers.', 'hypetech-buchung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Kunde', 'hypetech-buchung' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Richtpreis', 'hypetech-buchung' ); ?></th>
					<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Aktionen', 'hypetech-buchung' ); ?></span></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( ! $zeilen ) : ?>
				<tr><td colspan="8"><?php esc_html_e( 'Keine Buchungen für diese Auswahl.', 'hypetech-buchung' ); ?></td></tr>
			<?php endif; ?>
			<?php
			foreach ( $zeilen as $b ) :
				list( $typ, $boot ) = hypetech_buchung_admin_boot_text( $b );
				$detail             = hypetech_buchung_admin_url( 'hypetech-buchung', array( 'buchung' => $b['id'] ) );
				?>
				<tr class="<?php echo 'angefragt' === $b['status'] ? 'htb-offen' : ''; ?>">
					<td><a href="<?php echo esc_url( $detail ); ?>"><strong><?php echo esc_html( $b['nummer'] ); ?></strong></a><?php echo 'backend' === $b['quelle'] ? ' <span class="htb-klein">' . esc_html__( '(von Hand)', 'hypetech-buchung' ) . '</span>' : ''; ?></td>
					<td><?php echo hypetech_buchung_status_marke( $b['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in der Funktion. ?></td>
					<td><?php echo esc_html( hypetech_buchung_admin_termin( $b ) ); ?></td>
					<td><?php echo esc_html( $typ ); ?><br><span class="htb-klein"><?php echo esc_html( $boot ); ?></span></td>
					<td><?php echo esc_html( (string) $b['personen'] ); ?></td>
					<td>
						<?php if ( $b['anonymisiert'] ) : ?>
							<em><?php esc_html_e( 'anonymisiert', 'hypetech-buchung' ); ?></em>
						<?php else : ?>
							<?php echo esc_html( $b['name'] ); ?><br>
							<span class="htb-klein"><?php echo esc_html( implode( ' · ', array_filter( array( $b['mail'], $b['telefon'] ) ) ) ); ?></span>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( null === $b['preis'] ? __( 'auf Anfrage', 'hypetech-buchung' ) : hypetech_buchung_euro( $b['preis'] ) ); ?></td>
					<td class="htb-aktionen">
						<?php if ( 'angefragt' === $b['status'] && $b['start'] > time() ) : ?>
							<?php hypetech_buchung_admin_form( 'hypetech_buchung_status', 'htb-inline' ); ?>
								<input type="hidden" name="id" value="<?php echo esc_attr( (string) $b['id'] ); ?>">
								<input type="hidden" name="neu" value="bestaetigt">
								<input type="hidden" name="mail" value="1">
								<input type="hidden" name="zurueck" value="<?php echo esc_attr( (string) remove_query_arg( 'x' ) ); ?>">
								<button class="button button-primary button-small"><?php esc_html_e( 'Bestätigen', 'hypetech-buchung' ); ?></button>
							</form>
						<?php endif; ?>
						<a class="button button-small" href="<?php echo esc_url( $detail ); ?>"><?php echo esc_html( 'angefragt' === $b['status'] ? __( 'Ablehnen …', 'hypetech-buchung' ) : __( 'Öffnen', 'hypetech-buchung' ) ); ?></a>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		$seiten = (int) ceil( $anzahl / HYPETECH_BUCHUNG_ADMIN_SEITE );
		if ( $seiten > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
				(string) paginate_links(
					array(
						'base'    => add_query_arg( 'seite', '%#%' ),
						'format'  => '',
						'current' => $seite,
						'total'   => $seiten,
					)
				)
			) . '</div></div>';
		}
		?>
		<p class="description">
			<?php
			/* translators: %d: Anzahl */
			echo esc_html( sprintf( _n( '%d Eintrag', '%d Einträge', $anzahl, 'hypetech-buchung' ), $anzahl ) );
			?>
		</p>
	</div>
	<?php
}

/**
 * Einzelansicht einer Buchung mit allen Aktionen.
 */
function hypetech_buchung_seite_detail( int $id ): void {
	global $wpdb;
	$b = hypetech_buchung_laden( $id );
	if ( ! $b ) {
		echo '<div class="wrap"><h1>' . esc_html__( 'Buchung nicht gefunden', 'hypetech-buchung' ) . '</h1><p><a href="' . esc_url( hypetech_buchung_admin_url( 'hypetech-buchung' ) ) . '">' . esc_html__( 'Zurück zur Liste', 'hypetech-buchung' ) . '</a></p></div>';
		return;
	}
	$daten              = hypetech_buchung_admin_daten();
	list( $typ, $boot ) = hypetech_buchung_admin_boot_text( $b );
	$tz                 = hypetech_buchung_admin_tz( $b['standort_id'] );
	$tarif              = $daten['tarife'][ $b['tarif_id'] ]['d'] ?? array();
	$durch              = hypetech_buchung_durch();
	$jetzt              = time();
	$moeglich           = static fn( string $neu ): bool => true === hypetech_buchung_uebergang( $b, $neu, $durch, $jetzt, 0 );
	$belegt             = in_array( $b['status'], HYPETECH_BUCHUNG_STATUS_BELEGT, true );
	$hier               = hypetech_buchung_admin_url( 'hypetech-buchung', array( 'buchung' => $id ) );
	$protokoll          = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM `' . hypetech_buchung_tabelle( 'protokoll' ) . '` WHERE buchung_id = %d ORDER BY zeit, id', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	$alt                = array();
	$start              = hypetech_buchung_ortszeit( $b['start'], $tz );
	$ende               = hypetech_buchung_ortszeit( $b['ende'], $tz );
	$kalender           = hypetech_buchung_admin_url( 'hypetech-buchung-kalender', array( 'datum' => $start['datum'] ) );
	?>
	<div class="wrap htb-admin">
		<p><a href="<?php echo esc_url( hypetech_buchung_admin_url( 'hypetech-buchung' ) ); ?>">← <?php esc_html_e( 'Alle Anfragen und Buchungen', 'hypetech-buchung' ); ?></a></p>
		<h1><?php echo esc_html( $b['nummer'] ); ?> <?php echo hypetech_buchung_status_marke( $b['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></h1>
		<?php $alt = hypetech_buchung_admin_meldungen(); ?>

		<div class="htb-spalten">
			<div>
				<h2><?php esc_html_e( 'Buchung', 'hypetech-buchung' ); ?></h2>
				<table class="widefat htb-daten">
					<tr><th scope="row"><?php esc_html_e( 'Termin', 'hypetech-buchung' ); ?></th><td><?php echo esc_html( hypetech_buchung_admin_termin( $b ) ); ?> · <a href="<?php echo esc_url( $kalender ); ?>"><?php esc_html_e( 'im Kalender', 'hypetech-buchung' ); ?></a></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Boot', 'hypetech-buchung' ); ?></th><td><?php echo esc_html( $typ . ' – ' . $boot ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Personen', 'hypetech-buchung' ); ?></th><td><?php echo esc_html( (string) $b['personen'] ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Richtpreis', 'hypetech-buchung' ); ?></th><td>
						<?php echo esc_html( null === $b['preis'] ? __( 'auf Anfrage', 'hypetech-buchung' ) : hypetech_buchung_euro( $b['preis'] ) ); ?>
						<?php foreach ( $b['preis_posten'] as $p ) : ?>
							<br><span class="htb-klein"><?php echo esc_html( $p['text'] . ( null === $p['betrag'] ? '' : ': ' . hypetech_buchung_euro( (int) $p['betrag'] ) ) ); ?></span>
						<?php endforeach; ?>
					</td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Puffer', 'hypetech-buchung' ); ?></th><td>
						<?php
						/* translators: 1: Minuten davor, 2: Minuten danach */
						echo esc_html( sprintf( __( '%1$d min davor, %2$d min danach (Laden, Reinigen)', 'hypetech-buchung' ), intdiv( $b['puffer_vor'], 60 ), intdiv( $b['puffer_nach'], 60 ) ) );
						?>
					</td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Eingang', 'hypetech-buchung' ); ?></th><td><?php echo esc_html( hypetech_buchung_kurzzeit( $b['angefragt'], $tz ) . ' · ' . ( 'web' === $b['quelle'] ? __( 'Website', 'hypetech-buchung' ) : __( 'von Hand', 'hypetech-buchung' ) ) ); ?></td></tr>
				</table>

				<h2><?php esc_html_e( 'Kunde', 'hypetech-buchung' ); ?></h2>
				<?php if ( $b['anonymisiert'] ) : ?>
					<p><em><?php esc_html_e( 'Die Kontaktdaten wurden nach Ablauf der Löschfrist entfernt.', 'hypetech-buchung' ); ?></em></p>
				<?php else : ?>
					<table class="widefat htb-daten">
						<tr><th scope="row"><?php esc_html_e( 'Name', 'hypetech-buchung' ); ?></th><td><?php echo esc_html( $b['name'] ); ?></td></tr>
						<tr><th scope="row"><?php esc_html_e( 'Mail', 'hypetech-buchung' ); ?></th><td><?php echo $b['mail'] ? '<a href="mailto:' . esc_attr( $b['mail'] ) . '?subject=' . rawurlencode( $b['nummer'] ) . '">' . esc_html( $b['mail'] ) . '</a>' : '–'; ?></td></tr>
						<tr><th scope="row"><?php esc_html_e( 'Telefon', 'hypetech-buchung' ); ?></th><td><?php echo $b['telefon'] ? '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $b['telefon'] ) ) . '">' . esc_html( $b['telefon'] ) . '</a>' : '–'; ?></td></tr>
						<tr><th scope="row"><?php esc_html_e( 'Anschrift', 'hypetech-buchung' ); ?></th><td><?php echo esc_html( hypetech_buchung_adresse_text( $b ) ? hypetech_buchung_adresse_text( $b ) : '–' ); ?></td></tr>
						<?php if ( (int) $b['agb'] ) : ?>
							<tr><th scope="row"><?php esc_html_e( 'AGB', 'hypetech-buchung' ); ?></th><td><?php echo esc_html( sprintf( /* translators: %s: Zeitpunkt */ __( 'akzeptiert am %s', 'hypetech-buchung' ), hypetech_buchung_kurzzeit( (int) $b['agb'], hypetech_buchung_admin_tz( $b['standort_id'] ) ) ) ); ?></td></tr>
						<?php endif; ?>
						<tr><th scope="row"><?php esc_html_e( 'Sprache', 'hypetech-buchung' ); ?></th><td><?php echo esc_html( 'en' === hypetech_buchung_sprache( $b['sprache'] ) ? 'English' : 'Deutsch' ); ?></td></tr>
						<tr><th scope="row"><?php esc_html_e( 'Anmerkung', 'hypetech-buchung' ); ?></th><td><?php echo $b['anmerkung'] ? nl2br( esc_html( $b['anmerkung'] ) ) : '–'; ?></td></tr>
					</table>
				<?php endif; ?>

				<h2><?php esc_html_e( 'Verlauf', 'hypetech-buchung' ); ?></h2>
				<table class="widefat striped htb-protokoll">
					<?php foreach ( $protokoll as $p ) : ?>
						<tr>
							<td><?php echo esc_html( hypetech_buchung_kurzzeit( (int) $p['zeit'], $tz ) ); ?></td>
							<td><?php echo esc_html( hypetech_buchung_status_namen()[ $p['aktion'] ] ?? hypetech_buchung_aktion_text( $p['aktion'] ) ); ?></td>
							<td><?php echo esc_html( hypetech_buchung_durch_text( $p['durch'] ) ); ?></td>
							<td class="htb-klein"><?php echo esc_html( $p['info'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</table>
			</div>

			<div class="htb-aktionsspalte">
				<?php if ( $moeglich( 'bestaetigt' ) || $moeglich( 'abgelehnt' ) ) : ?>
					<div class="htb-kasten">
						<h2><?php esc_html_e( 'Entscheiden', 'hypetech-buchung' ); ?></h2>
						<?php hypetech_buchung_admin_form( 'hypetech_buchung_status' ); ?>
							<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>">
							<input type="hidden" name="zurueck" value="<?php echo esc_attr( $hier ); ?>">
							<p><label for="htb-text-entscheiden"><?php esc_html_e( 'Nachricht an den Kunden (optional, steht in der Mail)', 'hypetech-buchung' ); ?></label>
							<textarea id="htb-text-entscheiden" name="text" rows="3" class="large-text" placeholder="<?php esc_attr_e( 'z. B. Treffpunkt, Alternativvorschlag', 'hypetech-buchung' ); ?>"></textarea></p>
							<p><label><input type="checkbox" name="mail" value="1" checked> <?php esc_html_e( 'Kunden per Mail informieren', 'hypetech-buchung' ); ?></label></p>
							<p class="htb-knoepfe">
								<button class="button button-primary" name="neu" value="bestaetigt"><?php esc_html_e( 'Bestätigen', 'hypetech-buchung' ); ?></button>
								<button class="button" name="neu" value="abgelehnt"><?php esc_html_e( 'Ablehnen', 'hypetech-buchung' ); ?></button>
							</p>
						</form>
					</div>
				<?php endif; ?>

				<?php if ( $belegt ) : ?>
					<div class="htb-kasten">
						<h2><?php esc_html_e( 'Anderes Boot', 'hypetech-buchung' ); ?></h2>
						<?php hypetech_buchung_admin_form( 'hypetech_buchung_umbuchen' ); ?>
							<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>">
							<p><label for="htb-boot"><?php esc_html_e( 'Boot (gleicher Bootstyp, Zeit bleibt)', 'hypetech-buchung' ); ?></label><br>
							<select id="htb-boot" name="boot">
								<?php foreach ( $daten['boote'] as $bid => $bo ) : ?>
									<?php if ( (int) $bo['typ_id'] === $b['typ_id'] && ( (int) $bo['aktiv'] || $bid === $b['boot_id'] ) ) : ?>
										<option value="<?php echo esc_attr( (string) $bid ); ?>" <?php selected( $bid, $b['boot_id'] ); ?>><?php echo esc_html( $bo['name'] ); ?></option>
									<?php endif; ?>
								<?php endforeach; ?>
							</select>
							<button class="button"><?php esc_html_e( 'Umbuchen', 'hypetech-buchung' ); ?></button></p>
							<p class="description"><?php esc_html_e( 'Der Kunde bekommt keine Mail, er sieht nur den Bootstyp.', 'hypetech-buchung' ); ?></p>
						</form>
					</div>

					<div class="htb-kasten">
						<h2><?php esc_html_e( 'Zeit ändern', 'hypetech-buchung' ); ?></h2>
						<?php hypetech_buchung_admin_form( 'hypetech_buchung_verschieben' ); ?>
							<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>">
							<?php
							hypetech_buchung_admin_zeitfelder(
								(string) ( $tarif['art'] ?? 'slot' ),
								$tarif,
								array(
									'datum' => $alt['datum'] ?? $start['datum'],
									'zeit'  => $alt['zeit'] ?? $start['zeit'],
									'dauer' => $alt['dauer'] ?? hypetech_buchung_minuten_stunden( intdiv( $b['ende'] - $b['start'], 60 ) ),
									'bis'   => $alt['bis'] ?? $ende['datum'],
								)
							);
							?>
							<p><label for="htb-text-verschieben"><?php esc_html_e( 'Nachricht an den Kunden (optional)', 'hypetech-buchung' ); ?></label>
							<textarea id="htb-text-verschieben" name="text" rows="2" class="large-text"><?php echo esc_textarea( (string) ( $alt['text'] ?? '' ) ); ?></textarea></p>
							<p><label><input type="checkbox" name="mail" value="1" checked> <?php esc_html_e( 'Kunden per Mail informieren', 'hypetech-buchung' ); ?></label></p>
							<p><button class="button"><?php esc_html_e( 'Zeit ändern', 'hypetech-buchung' ); ?></button></p>
							<p class="description"><?php esc_html_e( 'Geprüft wird wie bei einer Anfrage (Öffnungszeiten, Startzeiten, Puffer), aber ohne Vorlauf. Das Boot bleibt, wenn es frei ist; Richtpreis wird neu berechnet.', 'hypetech-buchung' ); ?></p>
						</form>
					</div>
				<?php endif; ?>

				<?php if ( $moeglich( 'storniert' ) || $moeglich( 'abgesagt' ) ) : ?>
					<div class="htb-kasten htb-kasten--gefahr">
						<h2><?php esc_html_e( 'Stornieren oder absagen', 'hypetech-buchung' ); ?></h2>
						<?php hypetech_buchung_admin_form( 'hypetech_buchung_status' ); ?>
							<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>">
							<input type="hidden" name="zurueck" value="<?php echo esc_attr( $hier ); ?>">
							<p class="description"><?php esc_html_e( '„Storniert“: auf Wunsch des Kunden. „Abgesagt“: der Verleih sagt ab (z. B. Wetter), mit Nachricht.', 'hypetech-buchung' ); ?></p>
							<p><label for="htb-text-absagen"><?php esc_html_e( 'Nachricht bei Absage (optional)', 'hypetech-buchung' ); ?></label>
							<textarea id="htb-text-absagen" name="text" rows="2" class="large-text"></textarea></p>
							<p><label><input type="checkbox" name="mail" value="1" checked> <?php esc_html_e( 'Kunden per Mail informieren', 'hypetech-buchung' ); ?></label></p>
							<p class="htb-knoepfe">
								<?php if ( $moeglich( 'storniert' ) ) : ?>
									<button class="button" name="neu" value="storniert" data-htb-frage="<?php esc_attr_e( 'Buchung wirklich stornieren? Der Termin wird wieder frei.', 'hypetech-buchung' ); ?>"><?php esc_html_e( 'Stornieren', 'hypetech-buchung' ); ?></button>
								<?php endif; ?>
								<?php if ( $moeglich( 'abgesagt' ) ) : ?>
									<button class="button" name="neu" value="abgesagt" data-htb-frage="<?php esc_attr_e( 'Buchung wirklich absagen? Der Termin wird wieder frei.', 'hypetech-buchung' ); ?>"><?php esc_html_e( 'Absagen', 'hypetech-buchung' ); ?></button>
								<?php endif; ?>
							</p>
						</form>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php
}

/**
 * Protokoll-Aktionen außer Status, lesbar.
 */
function hypetech_buchung_aktion_text( string $aktion ): string {
	return array(
		'umgebucht'    => __( 'Boot gewechselt', 'hypetech-buchung' ),
		'verschoben'   => __( 'Zeit geändert', 'hypetech-buchung' ),
		'mail'         => __( 'Mail gesendet', 'hypetech-buchung' ),
		'mail_fehler'  => __( 'Mail fehlgeschlagen', 'hypetech-buchung' ),
		'anonymisiert' => __( 'Anonymisiert', 'hypetech-buchung' ),
	)[ $aktion ] ?? $aktion;
}

/**
 * Felder für Datum/Zeit/Dauer je nach Tarifart (Neue Buchung, Zeit ändern).
 *
 * @param array $tarif Normalisierter Tarif (für Hinweise zu Dauern und Raster).
 * @param array $w     Werte datum, zeit, dauer, bis.
 */
function hypetech_buchung_admin_zeitfelder( string $art, array $tarif, array $w ): void {
	$raster = (int) ( $tarif['raster'] ?? 60 );
	?>
	<div class="htb-zeitfelder" data-art="<?php echo esc_attr( $art ); ?>">
		<p class="htb-feld"><label for="htb-datum"><?php esc_html_e( 'Datum (bei mehreren Tagen: Abholung)', 'hypetech-buchung' ); ?></label>
		<input id="htb-datum" type="date" name="datum" required value="<?php echo esc_attr( (string) $w['datum'] ); ?>"></p>
		<p class="htb-feld htb-nur-zeit"><label for="htb-zeit"><?php esc_html_e( 'Startzeit', 'hypetech-buchung' ); ?></label>
		<input id="htb-zeit" type="time" name="zeit" step="<?php echo esc_attr( (string) ( $raster * 60 ) ); ?>" value="<?php echo esc_attr( (string) $w['zeit'] ); ?>"></p>
		<p class="htb-feld htb-nur-slot"><label for="htb-dauer"><?php esc_html_e( 'Dauer in Stunden', 'hypetech-buchung' ); ?></label>
		<input id="htb-dauer" type="number" name="dauer" min="0.5" step="0.5" value="<?php echo esc_attr( (string) $w['dauer'] ); ?>">
		<span class="description htb-dauern"><?php echo ! empty( $tarif['dauern'] ) ? esc_html( sprintf( /* translators: %s: Dauern */ __( 'angeboten: %s h', 'hypetech-buchung' ), implode( ', ', array_map( 'hypetech_buchung_minuten_stunden', $tarif['dauern'] ) ) ) ) : ''; ?></span></p>
		<p class="htb-feld htb-nur-mehrtag"><label for="htb-bis"><?php esc_html_e( 'Rückgabe am', 'hypetech-buchung' ); ?></label>
		<input id="htb-bis" type="date" name="bis" value="<?php echo esc_attr( (string) $w['bis'] ); ?>"></p>
	</div>
	<?php
}

// --- Aktionen ------------------------------------------------------------------------------------

/**
 * Mails an den Kunden für die Dauer eines Aufrufs unterdrücken (Checkbox „Kunden informieren“ abgewählt).
 */
function hypetech_buchung_admin_mail_aus( bool $aus ): void {
	if ( $aus ) {
		add_filter( 'hypetech_buchung_mail_senden', static fn( $ok, $vorlage ) => str_starts_with( $vorlage, 'kunde.' ) ? false : $ok, 10, 2 );
	}
}

hypetech_buchung_admin_aktion(
	'hypetech_buchung_status',
	'hypetech_buchungen',
	static function ( array $p ): string {
		$id      = (int) ( $p['id'] ?? 0 );
		$neu     = sanitize_key( (string) ( $p['neu'] ?? '' ) );
		$zurueck = (string) ( $p['zurueck'] ?? '' );
		$zurueck = $zurueck ? $zurueck : hypetech_buchung_admin_url( 'hypetech-buchung', array( 'buchung' => $id ) );
		if ( ! in_array( $neu, array( 'bestaetigt', 'abgelehnt', 'storniert', 'abgesagt' ), true ) ) {
			hypetech_buchung_admin_meldung( __( 'Unbekannte Aktion.', 'hypetech-buchung' ), 'error' );
			return $zurueck;
		}
		hypetech_buchung_admin_mail_aus( empty( $p['mail'] ) );
		$ok = hypetech_buchung_status_setzen( $id, $neu, hypetech_buchung_durch(), mb_substr( (string) ( $p['text'] ?? '' ), 0, 2000 ) );
		$b  = hypetech_buchung_laden( $id );
		if ( is_wp_error( $ok ) ) {
			hypetech_buchung_admin_meldung( hypetech_buchung_fehler_text( $ok ), 'error' );
		} else {
			/* translators: 1: Buchungsnummer, 2: neuer Status */
			hypetech_buchung_admin_meldung( sprintf( __( '%1$s ist jetzt „%2$s“.', 'hypetech-buchung' ), $b['nummer'] ?? '', hypetech_buchung_status_namen()[ $neu ] ) );
		}
		return $zurueck;
	}
);

hypetech_buchung_admin_aktion(
	'hypetech_buchung_umbuchen',
	'hypetech_buchungen',
	static function ( array $p ): string {
		$id = (int) ( $p['id'] ?? 0 );
		$ok = hypetech_buchung_umbuchen( $id, (int) ( $p['boot'] ?? 0 ), hypetech_buchung_durch() );
		if ( is_wp_error( $ok ) ) {
			hypetech_buchung_admin_meldung( hypetech_buchung_fehler_text( $ok ), 'error' );
		} else {
			hypetech_buchung_admin_meldung( __( 'Boot gewechselt.', 'hypetech-buchung' ) );
		}
		return hypetech_buchung_admin_url( 'hypetech-buchung', array( 'buchung' => $id ) );
	}
);

hypetech_buchung_admin_aktion(
	'hypetech_buchung_verschieben',
	'hypetech_buchungen',
	static function ( array $p ): string {
		$id = (int) ( $p['id'] ?? 0 );
		$b  = hypetech_buchung_laden( $id );
		if ( $b ) {
			$art = (string) ( hypetech_buchung_admin_daten()['tarife'][ $b['tarif_id'] ]['art'] ?? 'slot' );
			hypetech_buchung_admin_mail_aus( empty( $p['mail'] ) );
			$ok = hypetech_buchung_verschieben( $id, hypetech_buchung_admin_wahl( $p, $art, hypetech_buchung_admin_tz( $b['standort_id'] ) ), hypetech_buchung_durch(), mb_substr( (string) ( $p['text'] ?? '' ), 0, 2000 ) );
		} else {
			$ok = hypetech_buchung_fehler( 'unbekannt' );
		}
		if ( is_wp_error( $ok ) ) {
			hypetech_buchung_admin_meldung( hypetech_buchung_fehler_text( $ok ), 'error', array_intersect_key( $p, array_flip( array( 'datum', 'zeit', 'dauer', 'bis', 'text' ) ) ) );
		} else {
			$b = hypetech_buchung_laden( $id );
			/* translators: %s: neuer Termin */
			hypetech_buchung_admin_meldung( sprintf( __( 'Zeit geändert: %s.', 'hypetech-buchung' ), hypetech_buchung_admin_termin( $b ) ) );
		}
		return hypetech_buchung_admin_url( 'hypetech-buchung', array( 'buchung' => $id ) );
	}
);

hypetech_buchung_admin_aktion(
	'hypetech_buchung_neu',
	'hypetech_buchungen',
	static function ( array $p ): string {
		list( $typ_id, $tarif_id ) = array_map( 'intval', explode( ':', (string) ( $p['angebot'] ?? '0:0' ) . ':0' ) );
		$daten                     = hypetech_buchung_admin_daten();
		$typ                       = $daten['bootstypen'][ $typ_id ] ?? null;
		$art                       = (string) ( $daten['tarife'][ $tarif_id ]['art'] ?? 'slot' );
		$tz                        = hypetech_buchung_admin_tz( (int) ( $typ['standort_id'] ?? 0 ) );
		hypetech_buchung_admin_mail_aus( empty( $p['mail_kunde'] ) );
		$r = hypetech_buchung_anlegen(
			hypetech_buchung_admin_wahl( $p, $art, $tz ) + array(
				'typ'       => $typ_id,
				'tarif'     => $tarif_id,
				'boot'      => (int) ( $p['boot'] ?? 0 ),
				'status'    => 'angefragt' === ( $p['status'] ?? '' ) ? 'angefragt' : 'bestaetigt',
				'vorlauf'   => empty( $p['ohne_vorlauf'] ),
				'personen'  => (int) ( $p['personen'] ?? 1 ),
				'name'      => (string) ( $p['name'] ?? '' ),
				'mail'      => (string) ( $p['mail'] ?? '' ),
				'telefon'   => (string) ( $p['telefon'] ?? '' ),
				'anmerkung' => (string) ( $p['anmerkung'] ?? '' ),
				'sprache'   => 'en' === ( $p['sprache'] ?? '' ) ? 'en' : 'de',
				'durch'     => hypetech_buchung_durch(),
			)
		);
		if ( is_wp_error( $r ) ) {
			hypetech_buchung_admin_meldung( hypetech_buchung_fehler_text( $r ), 'error', $p );
			return hypetech_buchung_admin_url( 'hypetech-buchung-neu' );
		}
		/* translators: 1: Buchungsnummer, 2: Bootsname */
		hypetech_buchung_admin_meldung( sprintf( __( 'Buchung %1$s angelegt (%2$s).', 'hypetech-buchung' ), $r['nummer'], $daten['boote'][ $r['boot'] ]['name'] ?? '' ) );
		return hypetech_buchung_admin_url( 'hypetech-buchung', array( 'buchung' => $r['id'] ) );
	}
);

/*
 * CSV-Export der Liste (gleiche Filter). Semikolon und BOM, damit Excel in Deutschland es direkt öffnet;
 * Zellen, die mit = + - @ beginnen, bekommen ein Hochkomma (keine Formeln aus Kundeneingaben).
 */
add_action(
	'admin_post_hypetech_buchung_csv',
	static function (): void {
		if ( ! current_user_can( 'hypetech_buchungen' ) ) {
			wp_die( esc_html__( 'Dieser Bereich ist für Ihren Zugang nicht freigeschaltet.', 'hypetech-buchung' ), 403 );
		}
		check_admin_referer( 'hypetech_buchung_csv' );
		list( $zeilen ) = hypetech_buchung_admin_abfrage( hypetech_buchung_admin_filter( wp_unslash( $_GET ) ) );
		$daten          = hypetech_buchung_admin_daten();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="buchungen-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$aus = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fwrite( $aus, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fputcsv( $aus, array( 'Nummer', 'Status', 'Beginn', 'Ende', 'Standort', 'Bootstyp', 'Boot', 'Personen', 'Name', 'Mail', 'Telefon', 'Straße', 'PLZ', 'Ort', 'Anmerkung', 'Richtpreis', 'Quelle', 'Eingang' ), ';' );
		foreach ( $zeilen as $b ) {
			$tz = hypetech_buchung_admin_tz( $b['standort_id'] );
			list( $typ, $boot ) = hypetech_buchung_admin_boot_text( $b );
			fputcsv(
				$aus,
				array_map(
					'hypetech_buchung_csv_zelle',
					array(
						$b['nummer'],
						hypetech_buchung_status_namen()[ $b['status'] ] ?? $b['status'],
						hypetech_buchung_kurzzeit( $b['start'], $tz ),
						hypetech_buchung_kurzzeit( $b['ende'], $tz ),
						$daten['standorte'][ $b['standort_id'] ]['name'] ?? '',
						$typ,
						$boot,
						$b['personen'],
						$b['name'],
						$b['mail'],
						$b['telefon'],
						$b['strasse'],
						$b['plz'],
						$b['ort'],
						(string) $b['anmerkung'],
						null === $b['preis'] ? '' : number_format( $b['preis'] / 100, 2, ',', '' ),
						'web' === $b['quelle'] ? 'Website' : 'von Hand',
						hypetech_buchung_kurzzeit( $b['angefragt'], $tz ),
					)
				),
				';'
			);
		}
		fclose( $aus ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
);

/**
 * CSV-Zelle ohne Formel: Werte, die mit = + - @ oder Tab beginnen, bekommen ein Hochkomma.
 */
function hypetech_buchung_csv_zelle( $wert ): string {
	$wert = (string) $wert;
	return preg_match( '/^[=+\-@\t\r]/', $wert ) ? "'" . $wert : $wert;
}

// --- Neue Buchung --------------------------------------------------------------------------------

/**
 * Formular „Neue Buchung“ (Telefon, vor Ort). Gleiche Prüfung wie eine Anfrage, zusätzlich festes Boot,
 * sofort bestätigt und ohne Vorlauf möglich; Mail an den Kunden nur, wenn eine Adresse angegeben ist.
 */
function hypetech_buchung_seite_neu(): void {
	hypetech_buchung_admin_recht( 'hypetech_buchungen' );
	$daten    = hypetech_buchung_admin_daten();
	$angebote = array();
	foreach ( $daten['bootstypen'] as $tid => $t ) {
		if ( ! (int) $t['aktiv'] ) {
			continue;
		}
		foreach ( $daten['tarife'] as $rid => $r ) {
			if ( (int) $r['aktiv'] && ( ! (int) $r['typ_id'] || (int) $r['typ_id'] === $tid ) ) {
				$angebote[ $tid . ':' . $rid ] = array( 'typ' => $t, 'tarif' => $r );
			}
		}
	}
	?>
	<div class="wrap htb-admin">
		<h1><?php esc_html_e( 'Neue Buchung', 'hypetech-buchung' ); ?></h1>
		<?php $alt = hypetech_buchung_admin_meldungen(); ?>
		<?php if ( ! $angebote ) : ?>
			<p><?php esc_html_e( 'Es gibt noch keinen aktiven Bootstyp mit Tarif. Bitte zuerst unter „Boote, Preise, Einstellungen“ anlegen.', 'hypetech-buchung' ); ?></p>
		</div>
			<?php
			return;
		endif;
		$wahl  = (string) ( $alt['angebot'] ?? array_key_first( $angebote ) );
		$tarif = $angebote[ $wahl ]['tarif']['d'] ?? reset( $angebote )['tarif']['d'];
		?>
		<p class="description"><?php esc_html_e( 'Für telefonische Buchungen oder Kunden vor Ort. Geprüft wird wie bei einer Anfrage über die Website (Öffnungszeiten, Startzeiten, freie Boote).', 'hypetech-buchung' ); ?></p>
		<?php hypetech_buchung_admin_form( 'hypetech_buchung_neu', 'htb-formular' ); ?>
			<h2><?php esc_html_e( 'Termin', 'hypetech-buchung' ); ?></h2>
			<p class="htb-feld"><label for="htb-angebot"><?php esc_html_e( 'Boot und Tarif', 'hypetech-buchung' ); ?></label>
			<select id="htb-angebot" name="angebot" data-htb-angebot>
				<?php foreach ( $angebote as $wert => $a ) : ?>
					<?php
					$r = $a['tarif']['d'];
					$t = $a['typ'];
					?>
					<option value="<?php echo esc_attr( $wert ); ?>" <?php selected( $wahl, $wert ); ?>
						data-art="<?php echo esc_attr( $r['art'] ); ?>"
						data-typ="<?php echo esc_attr( (string) $t['id'] ); ?>"
						data-raster="<?php echo esc_attr( (string) ( (int) ( $r['raster'] ?? 60 ) * 60 ) ); ?>"
						data-personen="<?php echo esc_attr( (string) ( $t['d']['personen_max'] ?? 1 ) ); ?>"
						data-dauern="<?php echo esc_attr( isset( $r['dauern'] ) ? implode( ', ', array_map( 'hypetech_buchung_minuten_stunden', $r['dauern'] ) ) : '' ); ?>">
						<?php echo esc_html( $t['name'] . ' – ' . ( $a['tarif']['name'] ? $a['tarif']['name'] : hypetech_buchung_art_text( $r['art'] ) ) ); ?>
					</option>
				<?php endforeach; ?>
			</select></p>
			<?php
			hypetech_buchung_admin_zeitfelder(
				$tarif['art'],
				$tarif,
				array(
					'datum' => $alt['datum'] ?? wp_date( 'Y-m-d' ),
					'zeit'  => $alt['zeit'] ?? '',
					'dauer' => $alt['dauer'] ?? ( isset( $tarif['dauern'][0] ) ? hypetech_buchung_minuten_stunden( $tarif['dauern'][0] ) : '' ),
					'bis'   => $alt['bis'] ?? '',
				)
			);
			?>
			<p class="htb-feld"><label for="htb-boot-neu"><?php esc_html_e( 'Boot', 'hypetech-buchung' ); ?></label>
			<select id="htb-boot-neu" name="boot" data-htb-boote>
				<option value="0"><?php esc_html_e( 'automatisch (bestes freies Boot)', 'hypetech-buchung' ); ?></option>
				<?php foreach ( $daten['boote'] as $bid => $bo ) : ?>
					<?php if ( (int) $bo['aktiv'] ) : ?>
						<option value="<?php echo esc_attr( (string) $bid ); ?>" data-typ="<?php echo esc_attr( (string) $bo['typ_id'] ); ?>" <?php selected( (int) ( $alt['boot'] ?? 0 ), $bid ); ?>><?php echo esc_html( $bo['name'] ); ?></option>
					<?php endif; ?>
				<?php endforeach; ?>
			</select></p>
			<fieldset class="htb-feld"><legend><?php esc_html_e( 'Status', 'hypetech-buchung' ); ?></legend>
				<label><input type="radio" name="status" value="bestaetigt" <?php checked( 'angefragt' !== ( $alt['status'] ?? '' ) ); ?>> <?php esc_html_e( 'gleich bestätigt', 'hypetech-buchung' ); ?></label>
				<label><input type="radio" name="status" value="angefragt" <?php checked( 'angefragt' === ( $alt['status'] ?? '' ) ); ?>> <?php esc_html_e( 'als Anfrage vormerken', 'hypetech-buchung' ); ?></label>
			</fieldset>
			<p class="htb-feld"><label><input type="checkbox" name="ohne_vorlauf" value="1" <?php checked( ! $alt || ! empty( $alt['ohne_vorlauf'] ) ); ?>> <?php esc_html_e( 'auch kurzfristig oder weit im Voraus (Vorlauf gilt nicht)', 'hypetech-buchung' ); ?></label></p>

			<h2><?php esc_html_e( 'Kunde', 'hypetech-buchung' ); ?></h2>
			<p class="htb-feld"><label for="htb-name"><?php esc_html_e( 'Name', 'hypetech-buchung' ); ?> *</label>
			<input id="htb-name" type="text" name="name" required maxlength="190" class="regular-text" value="<?php echo esc_attr( (string) ( $alt['name'] ?? '' ) ); ?>"></p>
			<p class="htb-feld"><label for="htb-personen"><?php esc_html_e( 'Personen', 'hypetech-buchung' ); ?> *</label>
			<input id="htb-personen" type="number" name="personen" min="1" required value="<?php echo esc_attr( (string) ( $alt['personen'] ?? 1 ) ); ?>" data-htb-personen></p>
			<p class="htb-feld"><label for="htb-telefon"><?php esc_html_e( 'Telefon', 'hypetech-buchung' ); ?></label>
			<input id="htb-telefon" type="tel" name="telefon" maxlength="64" class="regular-text" value="<?php echo esc_attr( (string) ( $alt['telefon'] ?? '' ) ); ?>"></p>
			<p class="htb-feld"><label for="htb-mail"><?php esc_html_e( 'Mail (optional)', 'hypetech-buchung' ); ?></label>
			<input id="htb-mail" type="email" name="mail" maxlength="190" class="regular-text" value="<?php echo esc_attr( (string) ( $alt['mail'] ?? '' ) ); ?>"></p>
			<p class="htb-feld"><label for="htb-sprache"><?php esc_html_e( 'Sprache der Mails', 'hypetech-buchung' ); ?></label>
			<select id="htb-sprache" name="sprache"><option value="de">Deutsch</option><option value="en" <?php selected( $alt['sprache'] ?? '', 'en' ); ?>>English</option></select></p>
			<p class="htb-feld"><label><input type="checkbox" name="mail_kunde" value="1" <?php checked( ! $alt || ! empty( $alt['mail_kunde'] ) ); ?>> <?php esc_html_e( 'Kunden per Mail informieren (Bestätigung mit Kalenderdatei), wenn eine Mail angegeben ist', 'hypetech-buchung' ); ?></label></p>
			<p class="htb-feld"><label for="htb-anmerkung"><?php esc_html_e( 'Anmerkung', 'hypetech-buchung' ); ?></label>
			<textarea id="htb-anmerkung" name="anmerkung" rows="3" class="large-text"><?php echo esc_textarea( (string) ( $alt['anmerkung'] ?? '' ) ); ?></textarea></p>
			<?php submit_button( __( 'Buchung anlegen', 'hypetech-buchung' ) ); ?>
		</form>
	</div>
	<?php
}

/**
 * Tarifart lesbar.
 */
function hypetech_buchung_art_text( string $art ): string {
	return array(
		'slot'    => __( 'Stunden', 'hypetech-buchung' ),
		'halbtag' => __( 'Halber Tag', 'hypetech-buchung' ),
		'tag'     => __( 'Ganzer Tag', 'hypetech-buchung' ),
		'mehrtag' => __( 'Mehrere Tage', 'hypetech-buchung' ),
	)[ $art ] ?? $art;
}
