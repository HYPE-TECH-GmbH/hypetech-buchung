<?php
/**
 * Backend: Tageszeitleiste je Boot (SPEC 9 „Kalender“) und Sperrzeiten.
 *
 * Zeitleiste: Boote als Zeilen, Buchungen als Balken (angefragt gestrichelt, bestätigt voll), Puffer
 * schraffiert, Sperrzeiten grau, geschlossene Zeiten hinterlegt. Darunter dieselben Termine als Liste
 * (Tastatur, Screenreader, schmale Bildschirme).
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

/**
 * Seite „Kalender“.
 */
function hypetech_buchung_seite_kalender(): void {
	global $wpdb;
	hypetech_buchung_admin_recht( 'hypetech_buchungen' );
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- nur lesend.
	$datum = isset( $_GET['datum'] ) && hypetech_buchung_datum_gueltig( sanitize_text_field( wp_unslash( $_GET['datum'] ) ) ) ? sanitize_text_field( wp_unslash( $_GET['datum'] ) ) : wp_date( 'Y-m-d' );
	$nur   = (int) ( $_GET['standort'] ?? 0 );
	// phpcs:enable
	$daten = hypetech_buchung_admin_daten();
	$namen = hypetech_buchung_status_namen();
	$tage  = array( 'Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag' );
	$url   = static fn( string $d ) => hypetech_buchung_admin_url( 'hypetech-buchung-kalender', array_filter( array( 'datum' => $d, 'standort' => $nur ) ) );
	?>
	<div class="wrap htb-admin">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Kalender', 'hypetech-buchung' ); ?></h1>
		<a class="page-title-action" href="<?php echo esc_url( hypetech_buchung_admin_url( 'hypetech-buchung-neu' ) ); ?>"><?php esc_html_e( 'Neue Buchung', 'hypetech-buchung' ); ?></a>
		<a class="page-title-action" href="<?php echo esc_url( hypetech_buchung_admin_url( 'hypetech-buchung-sperrzeiten' ) ); ?>"><?php esc_html_e( 'Sperrzeit eintragen', 'hypetech-buchung' ); ?></a>
		<hr class="wp-header-end">
		<?php hypetech_buchung_admin_meldungen(); ?>
		<form method="get" class="htb-filter htb-tagwahl">
			<input type="hidden" name="page" value="hypetech-buchung-kalender">
			<a class="button" href="<?php echo esc_url( $url( hypetech_buchung_datum_plus( $datum, -1 ) ) ); ?>" aria-label="<?php esc_attr_e( 'Vorheriger Tag', 'hypetech-buchung' ); ?>">‹</a>
			<label><span class="screen-reader-text"><?php esc_html_e( 'Datum', 'hypetech-buchung' ); ?></span><input type="date" name="datum" value="<?php echo esc_attr( $datum ); ?>" data-htb-absenden></label>
			<a class="button" href="<?php echo esc_url( $url( hypetech_buchung_datum_plus( $datum, 1 ) ) ); ?>" aria-label="<?php esc_attr_e( 'Nächster Tag', 'hypetech-buchung' ); ?>">›</a>
			<a class="button" href="<?php echo esc_url( $url( wp_date( 'Y-m-d' ) ) ); ?>"><?php esc_html_e( 'Heute', 'hypetech-buchung' ); ?></a>
			<?php if ( count( $daten['standorte'] ) > 1 ) : ?>
				<select name="standort" data-htb-absenden>
					<option value="0"><?php esc_html_e( 'alle Standorte', 'hypetech-buchung' ); ?></option>
					<?php foreach ( $daten['standorte'] as $sid => $s ) : ?>
						<option value="<?php echo esc_attr( (string) $sid ); ?>" <?php selected( $nur, $sid ); ?>><?php echo esc_html( $s['name'] ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php endif; ?>
			<noscript><button class="button"><?php esc_html_e( 'Anzeigen', 'hypetech-buchung' ); ?></button></noscript>
		</form>
		<h2 class="htb-tagtitel"><?php echo esc_html( $tage[ (int) gmdate( 'w', strtotime( $datum . ' 12:00 UTC' ) ) ] . ', ' . gmdate( 'd.m.Y', strtotime( $datum . ' 12:00 UTC' ) ) ); ?></h2>

		<?php
		foreach ( $daten['standorte'] as $sid => $s ) :
			if ( ( $nur && $nur !== $sid ) || ( ! (int) $s['aktiv'] && ! $nur ) ) {
				continue;
			}
			$standort = $s['d'];
			$tz       = $standort['zeitzone'] ?? wp_timezone_string();
			list( $von, $bis ) = hypetech_buchung_zeitleiste_spanne( $standort, $datum );
			$fenster  = hypetech_buchung_tag_fenster( $standort, $datum );
			$boote    = array_filter( $daten['boote'], static fn( $b ) => (int) $b['standort_id'] === $sid && (int) $b['aktiv'] );
			if ( ! $boote ) {
				continue;
			}
			// Nach Bootstyp gruppiert (Reihenfolge der Typen), darin nach Reihenfolge der Boote.
			$typ_rang = array_flip( array_keys( $daten['bootstypen'] ) );
			uasort( $boote, static fn( $x, $y ) => array( $typ_rang[ (int) $x['typ_id'] ] ?? PHP_INT_MAX, (int) $x['sortierung'], (int) $x['id'] ) <=> array( $typ_rang[ (int) $y['typ_id'] ] ?? PHP_INT_MAX, (int) $y['sortierung'], (int) $y['id'] ) );
			$ids    = implode( ',', array_map( 'intval', array_keys( $boote ) ) );
			$status = "'" . implode( "','", HYPETECH_BUCHUNG_STATUS_BELEGT ) . "'";
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
			$buchungen = $wpdb->get_results( $wpdb->prepare( 'SELECT id FROM `' . hypetech_buchung_tabelle( 'buchungen' ) . "` WHERE boot_id IN ($ids) AND status IN ($status) AND start - puffer_vor < %d AND ende + puffer_nach > %d ORDER BY start", $bis, $von ), ARRAY_A );
			$sperren   = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM `' . hypetech_buchung_tabelle( 'sperrzeiten' ) . "` WHERE ( boot_id IN ($ids) OR ( boot_id = 0 AND standort_id = %d ) ) AND start < %d AND ende > %d ORDER BY start", $sid, $bis, $von ), ARRAY_A );
			// phpcs:enable
			$buchungen = array_map( static fn( $z ) => hypetech_buchung_laden( (int) $z['id'] ), $buchungen );

			// Geschlossene Abschnitte der Spanne (vor, zwischen und nach den Öffnungsfenstern).
			$zu    = array();
			$zeit  = $von;
			foreach ( $fenster as list( $a, $b ) ) {
				if ( $a > $zeit ) {
					$zu[] = array( 'start' => $zeit, 'ende' => $a );
				}
				$zeit = max( $zeit, $b );
			}
			if ( $zeit < $bis ) {
				$zu[] = array( 'start' => $zeit, 'ende' => $bis );
			}
			$stunden = array();
			for ( $h = $von; $h < $bis; $h += HOUR_IN_SECONDS ) {
				$stunden[] = array( 'start' => $h, 'ende' => $h + 1 );
			}
			?>
			<section class="htb-standort">
				<?php if ( count( $daten['standorte'] ) > 1 ) : ?>
					<h3><?php echo esc_html( $s['name'] ); ?></h3>
				<?php endif; ?>
				<?php if ( ! $fenster ) : ?>
					<p class="htb-klein"><?php esc_html_e( 'An diesem Tag geschlossen (Öffnungszeiten, Saison oder Schließtag).', 'hypetech-buchung' ); ?></p>
				<?php endif; ?>
				<div class="htb-zeitleiste" aria-hidden="true">
					<div class="htb-zeile htb-zeile--skala">
						<div class="htb-zeile__name"></div>
						<div class="htb-zeile__spur">
							<?php foreach ( hypetech_buchung_zeitleiste( $von, $bis + 1, $stunden ) as $st ) : ?>
								<span class="htb-stunde" style="left:<?php echo esc_attr( (string) $st['links'] ); ?>%"><?php echo esc_html( ( new DateTimeImmutable( '@' . $st['start'] ) )->setTimezone( new DateTimeZone( $tz ) )->format( 'H' ) ); ?></span>
							<?php endforeach; ?>
						</div>
					</div>
					<?php
					$typ_davor = 0;
					foreach ( $boote as $bid => $boot ) :
						$eintraege = array();
						foreach ( $zu as $z ) {
							$eintraege[] = $z + array( 'art' => 'zu' );
						}
						foreach ( $sperren as $sp ) {
							if ( ! (int) $sp['boot_id'] || (int) $sp['boot_id'] === $bid ) {
								$eintraege[] = array( 'start' => (int) $sp['start'], 'ende' => (int) $sp['ende'], 'art' => 'sperre', 'text' => $sp['grund'] ? $sp['grund'] : __( 'gesperrt', 'hypetech-buchung' ) );
							}
						}
						foreach ( $buchungen as $b ) {
							if ( $b['boot_id'] !== $bid ) {
								continue;
							}
							$titel = hypetech_buchung_kurzzeit( $b['start'], $tz ) . '–' . substr( hypetech_buchung_kurzzeit( $b['ende'], $tz ), -5 ) . ' · ' . $b['nummer'] . ' · ' . ( $namen[ $b['status'] ] ?? '' );
							if ( $b['puffer_vor'] ) {
								$eintraege[] = array( 'start' => $b['start'] - $b['puffer_vor'], 'ende' => $b['start'], 'art' => 'puffer' );
							}
							$eintraege[] = array( 'start' => $b['start'], 'ende' => $b['ende'], 'art' => $b['status'], 'id' => $b['id'], 'titel' => $titel, 'text' => substr( hypetech_buchung_kurzzeit( $b['start'], $tz ), -5 ) . ' ' . ( $b['anonymisiert'] ? $b['nummer'] : $b['name'] ) );
							if ( $b['puffer_nach'] ) {
								$eintraege[] = array( 'start' => $b['ende'], 'ende' => $b['ende'] + $b['puffer_nach'], 'art' => 'puffer' );
							}
						}
						$neuer_typ = (int) $boot['typ_id'] !== $typ_davor;
						$typ_davor = (int) $boot['typ_id'];
						?>
						<div class="htb-zeile<?php echo $neuer_typ ? ' htb-zeile--typ' : ''; ?>">
							<div class="htb-zeile__name">
								<?php echo esc_html( $boot['name'] ); ?>
								<?php if ( $neuer_typ && count( array_unique( array_column( $boote, 'typ_id' ) ) ) > 1 ) : ?>
									<span class="htb-klein"><?php echo esc_html( $daten['bootstypen'][ (int) $boot['typ_id'] ]['name'] ?? '' ); ?></span>
								<?php endif; ?>
							</div>
							<div class="htb-zeile__spur">
								<?php foreach ( hypetech_buchung_zeitleiste( $von, $bis, $eintraege ) as $e ) : ?>
									<?php $stil = 'left:' . $e['links'] . '%;width:' . $e['breite'] . '%'; ?>
									<?php if ( isset( $e['id'] ) ) : ?>
										<a class="htb-balken htb-balken--<?php echo esc_attr( $e['art'] ); ?>" style="<?php echo esc_attr( $stil ); ?>" href="<?php echo esc_url( hypetech_buchung_admin_url( 'hypetech-buchung', array( 'buchung' => $e['id'] ) ) ); ?>" title="<?php echo esc_attr( $e['titel'] ); ?>" tabindex="-1"><?php echo esc_html( $e['text'] ); ?></a>
									<?php else : ?>
										<span class="htb-balken htb-balken--<?php echo esc_attr( $e['art'] ); ?>" style="<?php echo esc_attr( $stil ); ?>"<?php echo isset( $e['text'] ) ? ' title="' . esc_attr( $e['text'] ) . '"' : ''; ?>><?php echo isset( $e['text'] ) ? esc_html( $e['text'] ) : ''; ?></span>
									<?php endif; ?>
								<?php endforeach; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
				<p class="htb-legende htb-klein" aria-hidden="true">
					<span><i class="htb-balken--bestaetigt"></i> <?php esc_html_e( 'bestätigt', 'hypetech-buchung' ); ?></span>
					<span><i class="htb-balken--angefragt"></i> <?php esc_html_e( 'angefragt', 'hypetech-buchung' ); ?></span>
					<span><i class="htb-balken--puffer"></i> <?php esc_html_e( 'Puffer (Laden, Reinigen)', 'hypetech-buchung' ); ?></span>
					<span><i class="htb-balken--sperre"></i> <?php esc_html_e( 'gesperrt', 'hypetech-buchung' ); ?></span>
					<span><i class="htb-balken--zu"></i> <?php esc_html_e( 'geschlossen', 'hypetech-buchung' ); ?></span>
				</p>

				<h3 class="htb-listentitel"><?php esc_html_e( 'Termine an diesem Tag', 'hypetech-buchung' ); ?></h3>
				<?php if ( ! $buchungen && ! $sperren ) : ?>
					<p><?php esc_html_e( 'Keine Buchungen und keine Sperrzeiten.', 'hypetech-buchung' ); ?></p>
				<?php else : ?>
					<ul class="htb-tagesliste">
						<?php foreach ( $buchungen as $b ) : ?>
							<li>
								<a href="<?php echo esc_url( hypetech_buchung_admin_url( 'hypetech-buchung', array( 'buchung' => $b['id'] ) ) ); ?>"><?php echo esc_html( substr( hypetech_buchung_kurzzeit( $b['start'], $tz ), -5 ) . '–' . substr( hypetech_buchung_kurzzeit( $b['ende'], $tz ), -5 ) ); ?></a>
								<?php echo esc_html( ( $daten['boote'][ $b['boot_id'] ]['name'] ?? '' ) . ' · ' . $b['nummer'] . ' · ' . ( $b['anonymisiert'] ? '' : $b['name'] . ' · ' ) . $b['personen'] . ' P.' ); ?>
								<?php echo hypetech_buchung_status_marke( $b['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</li>
						<?php endforeach; ?>
						<?php foreach ( $sperren as $sp ) : ?>
							<li><?php echo esc_html( substr( hypetech_buchung_kurzzeit( (int) $sp['start'], $tz ), 0, 16 ) . ' – ' . hypetech_buchung_kurzzeit( (int) $sp['ende'], $tz ) . ' · ' . __( 'Sperrzeit', 'hypetech-buchung' ) . ' · ' . ( (int) $sp['boot_id'] ? ( $daten['boote'][ (int) $sp['boot_id'] ]['name'] ?? '' ) : __( 'alle Boote', 'hypetech-buchung' ) ) . ( $sp['grund'] ? ' · ' . $sp['grund'] : '' ) ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
	</div>
	<?php
}

// --- Sperrzeiten ---------------------------------------------------------------------------------

/**
 * Seite „Sperrzeiten“: eintragen und anstehende auflisten.
 */
function hypetech_buchung_seite_sperrzeiten(): void {
	global $wpdb;
	hypetech_buchung_admin_recht( 'hypetech_buchungen' );
	$daten = hypetech_buchung_admin_daten();
	$alle  = ! empty( $_GET['alle'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$liste = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM `' . hypetech_buchung_tabelle( 'sperrzeiten' ) . '` WHERE ende > %d ORDER BY start LIMIT 500', $alle ? 0 : time() ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	?>
	<div class="wrap htb-admin">
		<h1><?php esc_html_e( 'Sperrzeiten', 'hypetech-buchung' ); ?></h1>
		<?php $alt = hypetech_buchung_admin_meldungen(); ?>
		<p class="description"><?php esc_html_e( 'In einer Sperrzeit kann niemand über die Website anfragen, z. B. Wartung, Sturmwarnung oder eine Veranstaltung. Bestehende Buchungen bleiben bestehen; welche betroffen sind, steht nach dem Speichern hier.', 'hypetech-buchung' ); ?></p>

		<?php hypetech_buchung_admin_form( 'hypetech_buchung_sperrzeit', 'htb-formular' ); ?>
			<h2><?php esc_html_e( 'Neue Sperrzeit', 'hypetech-buchung' ); ?></h2>
			<p class="htb-feld"><label for="htb-ziel"><?php esc_html_e( 'Was ist gesperrt?', 'hypetech-buchung' ); ?></label>
			<select id="htb-ziel" name="ziel">
				<?php foreach ( $daten['standorte'] as $sid => $s ) : ?>
					<option value="s:<?php echo esc_attr( (string) $sid ); ?>" <?php selected( $alt['ziel'] ?? '', 's:' . $sid ); ?>>
						<?php
						/* translators: %s: Standort */
						echo esc_html( sprintf( __( 'Alle Boote – %s', 'hypetech-buchung' ), $s['name'] ) );
						?>
					</option>
				<?php endforeach; ?>
				<?php foreach ( $daten['boote'] as $bid => $b ) : ?>
					<?php if ( (int) $b['aktiv'] ) : ?>
						<option value="b:<?php echo esc_attr( (string) $bid ); ?>" <?php selected( $alt['ziel'] ?? '', 'b:' . $bid ); ?>><?php echo esc_html( $b['name'] . ' (' . ( $daten['bootstypen'][ (int) $b['typ_id'] ]['name'] ?? '' ) . ')' ); ?></option>
					<?php endif; ?>
				<?php endforeach; ?>
			</select></p>
			<div class="htb-reihe">
				<p class="htb-feld"><label for="htb-von-datum"><?php esc_html_e( 'Von (Datum)', 'hypetech-buchung' ); ?></label><input id="htb-von-datum" type="date" name="von_datum" required value="<?php echo esc_attr( (string) ( $alt['von_datum'] ?? wp_date( 'Y-m-d' ) ) ); ?>"></p>
				<p class="htb-feld"><label for="htb-von-zeit"><?php esc_html_e( 'Uhrzeit', 'hypetech-buchung' ); ?></label><input id="htb-von-zeit" type="time" name="von_zeit" value="<?php echo esc_attr( (string) ( $alt['von_zeit'] ?? '' ) ); ?>"></p>
				<p class="htb-feld"><label for="htb-bis-datum"><?php esc_html_e( 'Bis (Datum)', 'hypetech-buchung' ); ?></label><input id="htb-bis-datum" type="date" name="bis_datum" required value="<?php echo esc_attr( (string) ( $alt['bis_datum'] ?? wp_date( 'Y-m-d' ) ) ); ?>"></p>
				<p class="htb-feld"><label for="htb-bis-zeit"><?php esc_html_e( 'Uhrzeit', 'hypetech-buchung' ); ?></label><input id="htb-bis-zeit" type="time" name="bis_zeit" value="<?php echo esc_attr( (string) ( $alt['bis_zeit'] ?? '' ) ); ?>"></p>
			</div>
			<p class="description"><?php esc_html_e( 'Ohne Uhrzeit gilt der ganze Tag.', 'hypetech-buchung' ); ?></p>
			<p class="htb-feld"><label for="htb-grund"><?php esc_html_e( 'Grund (nur intern)', 'hypetech-buchung' ); ?></label>
			<input id="htb-grund" type="text" name="grund" maxlength="190" class="regular-text" value="<?php echo esc_attr( (string) ( $alt['grund'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'z. B. Wartung, Sturmwarnung, Seenachtfest', 'hypetech-buchung' ); ?>"></p>
			<?php submit_button( __( 'Sperrzeit speichern', 'hypetech-buchung' ) ); ?>
		</form>

		<h2><?php echo esc_html( $alle ? __( 'Alle Sperrzeiten', 'hypetech-buchung' ) : __( 'Aktuelle und kommende Sperrzeiten', 'hypetech-buchung' ) ); ?></h2>
		<p><a href="<?php echo esc_url( hypetech_buchung_admin_url( 'hypetech-buchung-sperrzeiten', $alle ? array() : array( 'alle' => 1 ) ) ); ?>"><?php echo esc_html( $alle ? __( 'Nur kommende zeigen', 'hypetech-buchung' ) : __( 'Auch vergangene zeigen', 'hypetech-buchung' ) ); ?></a></p>
		<table class="widefat striped">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Zeitraum', 'hypetech-buchung' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Gesperrt', 'hypetech-buchung' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Grund', 'hypetech-buchung' ); ?></th>
				<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Aktionen', 'hypetech-buchung' ); ?></span></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $liste ) : ?>
				<tr><td colspan="4"><?php esc_html_e( 'Keine Sperrzeiten.', 'hypetech-buchung' ); ?></td></tr>
			<?php endif; ?>
			<?php
			foreach ( $liste as $sp ) :
				$tz = hypetech_buchung_admin_tz( (int) $sp['standort_id'] );
				?>
				<tr>
					<td><?php echo esc_html( hypetech_buchung_kurzzeit( (int) $sp['start'], $tz ) . ' – ' . hypetech_buchung_kurzzeit( (int) $sp['ende'], $tz ) ); ?></td>
					<td><?php echo esc_html( (int) $sp['boot_id'] ? ( $daten['boote'][ (int) $sp['boot_id'] ]['name'] ?? '#' . $sp['boot_id'] ) : sprintf( /* translators: %s: Standort */ __( 'Alle Boote – %s', 'hypetech-buchung' ), $daten['standorte'][ (int) $sp['standort_id'] ]['name'] ?? '' ) ); ?></td>
					<td><?php echo esc_html( $sp['grund'] . ( 'manuell' !== $sp['quelle'] ? ' (' . $sp['quelle'] . ')' : '' ) ); ?></td>
					<td>
						<?php if ( 'manuell' === $sp['quelle'] ) : ?>
							<?php hypetech_buchung_admin_form( 'hypetech_buchung_sperrzeit_loeschen', 'htb-inline' ); ?>
								<input type="hidden" name="id" value="<?php echo esc_attr( (string) $sp['id'] ); ?>">
								<button class="button-link button-link-delete" data-htb-frage="<?php esc_attr_e( 'Sperrzeit löschen? Die Zeit wird wieder buchbar.', 'hypetech-buchung' ); ?>"><?php esc_html_e( 'Löschen', 'hypetech-buchung' ); ?></button>
							</form>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}

hypetech_buchung_admin_aktion(
	'hypetech_buchung_sperrzeit',
	'hypetech_buchungen',
	static function ( array $p ): string {
		$zurueck = hypetech_buchung_admin_url( 'hypetech-buchung-sperrzeiten' );
		$daten   = hypetech_buchung_admin_daten();
		list( $art, $id ) = array_pad( explode( ':', (string) ( $p['ziel'] ?? '' ) ), 2, '0' );
		$id               = (int) $id;
		$boot_id          = 'b' === $art && isset( $daten['boote'][ $id ] ) ? $id : 0;
		$standort_id      = $boot_id ? (int) $daten['boote'][ $id ]['standort_id'] : ( 's' === $art && isset( $daten['standorte'][ $id ] ) ? $id : 0 );
		$tz               = hypetech_buchung_admin_tz( $standort_id );
		$von_datum        = (string) ( $p['von_datum'] ?? '' );
		$bis_datum        = (string) ( $p['bis_datum'] ?? '' );
		$von              = hypetech_buchung_admin_zeit( $von_datum, '' !== trim( (string) ( $p['von_zeit'] ?? '' ) ) ? (string) $p['von_zeit'] : '00:00', $tz );
		$bis              = '' !== trim( (string) ( $p['bis_zeit'] ?? '' ) )
			? hypetech_buchung_admin_zeit( $bis_datum, (string) $p['bis_zeit'], $tz )
			: ( hypetech_buchung_datum_gueltig( $bis_datum ) ? hypetech_buchung_ts( hypetech_buchung_datum_plus( $bis_datum, 1 ), 0, $tz ) : null );
		$r = null === $von || null === $bis ? hypetech_buchung_fehler( 'zeit' ) : hypetech_buchung_sperrzeit_anlegen( $boot_id, $standort_id, $von, $bis, (string) ( $p['grund'] ?? '' ) );
		if ( is_wp_error( $r ) ) {
			hypetech_buchung_admin_meldung( hypetech_buchung_fehler_text( $r ), 'error', $p );
			return $zurueck;
		}
		hypetech_buchung_admin_meldung( __( 'Sperrzeit gespeichert. In dieser Zeit sind keine Anfragen mehr möglich.', 'hypetech-buchung' ) );
		if ( $r['betroffen'] ) {
			$links = array();
			foreach ( $r['betroffen'] as $bid ) {
				$b       = hypetech_buchung_laden( $bid );
				$links[] = '<a href="' . esc_url( hypetech_buchung_admin_url( 'hypetech-buchung', array( 'buchung' => $bid ) ) ) . '">' . esc_html( $b['nummer'] . ' (' . hypetech_buchung_admin_termin( $b ) . ')' ) . '</a>';
			}
			/* translators: %s: Liste der Buchungen */
			hypetech_buchung_admin_meldung( sprintf( __( 'Achtung, in dieser Zeit liegen bestehende Buchungen. Bitte absagen oder umbuchen: %s', 'hypetech-buchung' ), implode( ', ', $links ) ), 'warning' );
		}
		return $zurueck;
	}
);

hypetech_buchung_admin_aktion(
	'hypetech_buchung_sperrzeit_loeschen',
	'hypetech_buchungen',
	static function ( array $p ): string {
		if ( hypetech_buchung_sperrzeit_loeschen( (int) ( $p['id'] ?? 0 ) ) ) {
			hypetech_buchung_admin_meldung( __( 'Sperrzeit gelöscht.', 'hypetech-buchung' ) );
		} else {
			hypetech_buchung_admin_meldung( __( 'Sperrzeit nicht gefunden.', 'hypetech-buchung' ), 'error' );
		}
		return hypetech_buchung_admin_url( 'hypetech-buchung-sperrzeiten' );
	}
);
