<?php
/**
 * Engine: Verfügbarkeit (SPEC 2–4).
 *
 * Grundidee: Jede Buchungsart erzeugt nur Kandidaten-Intervalle [start, ende). Ein Boot ist frei,
 * wenn das Intervall samt eigenem Puffer kein belegtes Intervall (Buchung samt ihrem Puffer,
 * Sperrzeit, Google-Termin) schneidet. Belegungen werden als Liste je Boot übergeben:
 * $boote = [ boot_id => [ [von, bis], … ], … ] – schon inklusive der gespeicherten Puffer.
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

const HYPETECH_BUCHUNG_TAG_S = 86400;

/**
 * Kandidaten eines Tages für einen Tarif (nicht mehrtag). Ergebnis: [['start','ende','dauer'], …], nach Start sortiert.
 * Jeder Kandidat liegt vollständig in einem Öffnungsfenster (Ausnahme „tag“: von erstem Öffnen bis letztem Schließen).
 */
function hypetech_buchung_kandidaten( array $standort, array $tarif, string $datum ): array {
	$fenster = hypetech_buchung_tag_fenster( $standort, $datum );
	if ( ! $fenster || 'mehrtag' === $tarif['art'] ) {
		return array();
	}
	$tz    = $standort['zeitzone'];
	$liste = array();
	$passt = static function ( int $s, int $e ) use ( $fenster ): bool {
		foreach ( $fenster as list( $a, $b ) ) {
			if ( $s >= $a && $e <= $b ) {
				return true;
			}
		}
		return false;
	};
	switch ( $tarif['art'] ) {
		case 'slot':
			foreach ( $fenster as list( $a, $b ) ) {
				// Startzeiten im Raster ab Mitternacht (Ortszeit), nicht ab Öffnung.
				$minute = (int) ceil( hypetech_buchung_lokale_minute( $a, $datum, $tz ) / $tarif['raster'] ) * $tarif['raster'];
				for ( ; ; $minute += $tarif['raster'] ) {
					$s = hypetech_buchung_ts( $datum, $minute, $tz );
					if ( $s >= $b ) {
						break;
					}
					foreach ( $tarif['dauern'] as $dauer ) {
						$e = $s + $dauer * 60;
						if ( $e <= $b ) {
							$liste[] = array( 'start' => $s, 'ende' => $e, 'dauer' => $dauer );
						}
					}
				}
			}
			break;
		case 'halbtag':
			foreach ( $tarif['bloecke'] as list( $von, $bis ) ) {
				$s = hypetech_buchung_ts( $datum, $von, $tz );
				$e = hypetech_buchung_ts( $datum, $bis, $tz );
				if ( $passt( $s, $e ) ) {
					$liste[] = array( 'start' => $s, 'ende' => $e, 'dauer' => (int) ( ( $e - $s ) / 60 ) );
				}
			}
			break;
		case 'tag':
			$s = $tarif['zeit'] ? hypetech_buchung_ts( $datum, $tarif['zeit'][0], $tz ) : $fenster[0][0];
			$e = $tarif['zeit'] ? hypetech_buchung_ts( $datum, $tarif['zeit'][1], $tz ) : $fenster[ count( $fenster ) - 1 ][1];
			if ( $s >= $fenster[0][0] && $e <= $fenster[ count( $fenster ) - 1 ][1] && $e > $s ) {
				$liste[] = array( 'start' => $s, 'ende' => $e, 'dauer' => (int) ( ( $e - $s ) / 60 ) );
			}
			break;
	}
	return $liste;
}

/**
 * Minute seit Ortsmitternacht eines Zeitstempels (für Raster).
 */
function hypetech_buchung_lokale_minute( int $ts, string $datum, string $tz ): int {
	$d = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( new DateTimeZone( $tz ) );
	$m = (int) $d->format( 'G' ) * 60 + (int) $d->format( 'i' );
	return $d->format( 'Y-m-d' ) === $datum ? $m : 1440;
}

/**
 * Mehrtages-Kandidat von Abholtag bis Rückgabetag (beide inklusive). Ergebnis: Kandidat oder Fehlercode.
 *
 * @return array{start:int,ende:int,dauer:int,tage:int}|string
 */
function hypetech_buchung_kandidat_mehrtag( array $standort, array $tarif, string $von, string $bis ) {
	if ( 'mehrtag' !== $tarif['art'] || ! hypetech_buchung_datum_gueltig( $von ) || ! hypetech_buchung_datum_gueltig( $bis ) ) {
		return 'ungueltig';
	}
	$tage = (int) ( new DateTimeImmutable( $von ) )->diff( new DateTimeImmutable( $bis ) )->format( '%r%a' ) + 1;
	if ( $tage < $tarif['tage_min'] || $tage > $tarif['tage_max'] ) {
		return 'dauer';
	}
	$s = hypetech_buchung_ts( $von, $tarif['abholung'], $standort['zeitzone'] );
	$e = hypetech_buchung_ts( $bis, $tarif['rueckgabe'], $standort['zeitzone'] );
	if ( ! hypetech_buchung_in_fenster( $s, hypetech_buchung_tag_fenster( $standort, $von ), true )
		|| ! hypetech_buchung_in_fenster( $e, hypetech_buchung_tag_fenster( $standort, $bis ), false ) ) {
		return 'geschlossen';
	}
	return array( 'start' => $s, 'ende' => $e, 'dauer' => (int) ( ( $e - $s ) / 60 ), 'tage' => $tage );
}

/**
 * Liegt ein Zeitpunkt in einem der Fenster? Start: [a, b), Ende: (a, b].
 */
function hypetech_buchung_in_fenster( int $ts, array $fenster, bool $ist_start ): bool {
	foreach ( $fenster as list( $a, $b ) ) {
		if ( $ist_start ? ( $ts >= $a && $ts < $b ) : ( $ts > $a && $ts <= $b ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Puffer vor/nach einer Fahrt in Sekunden. Nach-Puffer (Laden, Reinigen) wächst mit der Fahrdauer
 * und wird am Tagesende abgeschnitten (über Nacht wird geladen); Vor-Puffer endet am Tagesbeginn.
 *
 * @return array{0:int,1:int} [vor, nach]
 */
function hypetech_buchung_puffer( array $typ, array $standort, int $start, int $ende ): array {
	$dauer_min = ( $ende - $start ) / 60;
	$p         = $typ['puffer_nach'];
	$nach      = (int) round( min( $p['max'], $p['fix'] + $p['faktor'] * $dauer_min ) ) * 60;
	$vor       = $typ['puffer_vor'] * 60;

	$tag_ende = hypetech_buchung_tag_fenster( $standort, hypetech_buchung_datum_von( $ende - 1, $standort['zeitzone'] ) );
	if ( $tag_ende ) {
		$schluss = $tag_ende[ count( $tag_ende ) - 1 ][1];
		$nach    = max( 0, min( $nach, $schluss - $ende ) );
	}
	$tag_start = hypetech_buchung_tag_fenster( $standort, hypetech_buchung_datum_von( $start, $standort['zeitzone'] ) );
	if ( $tag_start ) {
		$vor = max( 0, min( $vor, $start - $tag_start[0][0] ) );
	}
	return array( $vor, $nach );
}

/**
 * Schneidet [von, bis) eine der Belegungen?
 */
function hypetech_buchung_kollidiert( int $von, int $bis, array $belegungen ): bool {
	foreach ( $belegungen as list( $a, $b ) ) {
		if ( $von < $b && $bis > $a ) {
			return true;
		}
	}
	return false;
}

/**
 * Freie Boote für [von, bis) (schon inklusive Puffer), nach Eignung sortiert (beste zuerst).
 *
 * Beste Eignung = kleinste Restlücken vor und nach der Buchung (innerhalb von [grenze_links, grenze_rechts]).
 * So werden angebrochene Boote zuerst gefüllt und ganz freie bleiben für Tages-/Mehrtagesbuchungen frei.
 * Gleichstand: kleinere Boot-ID.
 *
 * @return int[] Boot-IDs
 */
function hypetech_buchung_freie_boote( array $boote, int $von, int $bis, int $grenze_links, int $grenze_rechts ): array {
	$wertung = array();
	foreach ( $boote as $id => $belegungen ) {
		if ( hypetech_buchung_kollidiert( $von, $bis, $belegungen ) ) {
			continue;
		}
		$links  = $grenze_links;
		$rechts = $grenze_rechts;
		foreach ( $belegungen as list( $a, $b ) ) {
			if ( $b <= $von ) {
				$links = max( $links, $b );
			}
			if ( $a >= $bis ) {
				$rechts = min( $rechts, $a );
			}
		}
		$wertung[ $id ] = max( 0, $von - $links ) + max( 0, $rechts - $bis );
	}
	uksort(
		$wertung,
		static fn( $x, $y ) => $wertung[ $x ] <=> $wertung[ $y ] ?: $x <=> $y
	);
	return array_keys( $wertung );
}

/**
 * Prüft einen Kandidaten vollständig (Vorlauf, Puffer, Kollision) und wählt ein Boot.
 *
 * @param array $kandidat ['start','ende'].
 * @param int   $jetzt    Aktuelle Zeit (für Vorlauf).
 * @return array{boot:int,frei:int,puffer:array}|string Ergebnis oder Fehlercode (vorlauf, voll).
 */
function hypetech_buchung_pruefen( array $standort, array $typ, array $boote, array $kandidat, int $jetzt ) {
	$s = $kandidat['start'];
	$e = $kandidat['ende'];
	if ( $s < $jetzt + $standort['vorlauf_min'] * 60 || $s > $jetzt + $standort['vorlauf_max'] * HYPETECH_BUCHUNG_TAG_S ) {
		return 'vorlauf';
	}
	list( $vor, $nach ) = hypetech_buchung_puffer( $typ, $standort, $s, $e );
	$tz                 = $standort['zeitzone'];
	$links              = hypetech_buchung_tag_fenster( $standort, hypetech_buchung_datum_von( $s, $tz ) );
	$rechts             = hypetech_buchung_tag_fenster( $standort, hypetech_buchung_datum_von( $e - 1, $tz ) );
	$frei               = hypetech_buchung_freie_boote(
		$boote,
		$s - $vor,
		$e + $nach,
		$links ? $links[0][0] : $s - $vor,
		$rechts ? $rechts[ count( $rechts ) - 1 ][1] : $e + $nach
	);
	if ( ! $frei ) {
		return 'voll';
	}
	return array( 'boot' => $frei[0], 'frei' => count( $frei ), 'puffer' => array( $vor, $nach ) );
}

/**
 * Angebote eines Tages: alle Kandidaten mit Anzahl freier Boote (0 = belegt). Vergangene/zu kurzfristige
 * Starts fallen weg.
 *
 * @return array [['start','ende','dauer','frei','boot'], …]
 */
function hypetech_buchung_tag_angebote( array $standort, array $typ, array $tarif, array $boote, string $datum, int $jetzt ): array {
	$angebote = array();
	foreach ( hypetech_buchung_kandidaten( $standort, $tarif, $datum ) as $k ) {
		$r = hypetech_buchung_pruefen( $standort, $typ, $boote, $k, $jetzt );
		if ( 'vorlauf' === $r ) {
			continue;
		}
		$angebote[] = $k + array(
			'frei' => is_array( $r ) ? $r['frei'] : 0,
			'boot' => is_array( $r ) ? $r['boot'] : null,
		);
	}
	return $angebote;
}

/**
 * Belegung eines Tages als eine Leiste für den Bootstyp, ohne Bootsanzahl (Entscheidung Teil 5: die
 * Flottengröße bleibt intern). Abschnitte von der ersten Öffnung bis zum letzten Schluss mit Stufe
 * frei, knapp (nur noch ein Boot oder weniger als ein Drittel frei), voll, zu (Pause zwischen
 * Öffnungsfenstern) oder vorbei (vor jetzt + Vorlauf). Belegungen enthalten ihren Puffer.
 *
 * @param array $boote Boot-ID => [[von, bis], …] (Zeitstempel).
 * @return array{von:int,bis:int,abschnitte:array} Minuten ab Ortsmitternacht; abschnitte [['von','bis','stufe'], …]
 */
function hypetech_buchung_tag_belegung( array $standort, array $boote, string $datum, int $jetzt ): array {
	$fenster = hypetech_buchung_tag_fenster( $standort, $datum );
	if ( ! $fenster ) {
		return array( 'von' => 0, 'bis' => 0, 'abschnitte' => array() );
	}
	$tag_von = $fenster[0][0];
	$tag_bis = $fenster[ count( $fenster ) - 1 ][1];
	$grenze  = $jetzt + $standort['vorlauf_min'] * 60;
	$punkte  = array( $tag_von, $tag_bis, $grenze );
	foreach ( $fenster as list( $a, $b ) ) {
		$punkte[] = $a;
		$punkte[] = $b;
	}
	foreach ( $boote as $belegungen ) {
		foreach ( $belegungen as list( $a, $b ) ) {
			$punkte[] = $a;
			$punkte[] = $b;
		}
	}
	$punkte = array_values( array_unique( array_filter( $punkte, static fn( $p ) => $p >= $tag_von && $p <= $tag_bis ) ) );
	sort( $punkte );

	$n          = count( $boote );
	$tz         = $standort['zeitzone'];
	$minute     = static fn( int $ts ): int => (int) round( ( $ts - hypetech_buchung_ts( $datum, 0, $tz ) ) / 60 );
	$abschnitte = array();
	for ( $i = 0; $i < count( $punkte ) - 1; $i++ ) {
		$p    = $punkte[ $i ];
		$q    = $punkte[ $i + 1 ];
		$offen = false;
		foreach ( $fenster as list( $a, $b ) ) {
			$offen = $offen || ( $p >= $a && $q <= $b );
		}
		if ( ! $offen ) {
			$stufe = 'zu';
		} elseif ( $q <= $grenze ) {
			$stufe = 'vorbei';
		} else {
			$frei = 0;
			foreach ( $boote as $belegungen ) {
				$frei += hypetech_buchung_kollidiert( $p, $q, $belegungen ) ? 0 : 1;
			}
			if ( 0 === $frei ) {
				$stufe = 'voll';
			} elseif ( $frei * 3 < $n || ( 1 === $frei && $n > 1 ) ) {
				$stufe = 'knapp';
			} else {
				$stufe = 'frei';
			}
		}
		$letzter = count( $abschnitte ) - 1;
		if ( $letzter >= 0 && $abschnitte[ $letzter ]['stufe'] === $stufe ) {
			$abschnitte[ $letzter ]['bis'] = $minute( $q );
		} else {
			$abschnitte[] = array( 'von' => $minute( $p ), 'bis' => $minute( $q ), 'stufe' => $stufe );
		}
	}
	return array( 'von' => $minute( $tag_von ), 'bis' => $minute( $tag_bis ), 'abschnitte' => $abschnitte );
}

/**
 * Status jedes Tages eines Monats („Y-m“): zu (geschlossen), vorbei (Vergangenheit/außerhalb Vorlauf),
 * voll, knapp (< 1/3 der Start-Boot-Kombinationen frei) oder frei. Bei Slots zählt die kürzeste Dauer.
 *
 * @return array Datum => Status
 */
function hypetech_buchung_monat_status( array $standort, array $typ, array $tarif, array $boote, string $monat, int $jetzt ): array {
	$status = array();
	$tage   = (int) ( new DateTimeImmutable( $monat . '-01' ) )->format( 't' );
	if ( 'slot' === $tarif['art'] ) {
		$tarif['dauern'] = array( $tarif['dauern'][0] );
	}
	$heute = hypetech_buchung_datum_von( $jetzt, $standort['zeitzone'] );
	$grenze = hypetech_buchung_datum_von( $jetzt + $standort['vorlauf_max'] * HYPETECH_BUCHUNG_TAG_S, $standort['zeitzone'] );
	for ( $t = 1; $t <= $tage; $t++ ) {
		$datum = sprintf( '%s-%02d', $monat, $t );
		if ( 'mehrtag' === $tarif['art'] ) {
			// Mehrtag: Tag zählt als frei, wenn an ihm abgeholt werden kann (Detailprüfung bei der Auswahl).
			$tarif_tag = array( 'art' => 'tag', 'zeit' => array() );
			$kand      = hypetech_buchung_kandidaten( $standort, $tarif_tag, $datum );
		} else {
			$kand = hypetech_buchung_kandidaten( $standort, $tarif, $datum );
		}
		if ( ! $kand ) {
			$status[ $datum ] = 'zu';
			continue;
		}
		if ( $datum < $heute || $datum > $grenze ) {
			$status[ $datum ] = 'vorbei';
			continue;
		}
		$moeglich = 0;
		$frei     = 0;
		foreach ( $kand as $k ) {
			$r = hypetech_buchung_pruefen( $standort, $typ, $boote, $k, $jetzt );
			if ( 'vorlauf' === $r ) {
				continue;
			}
			$moeglich += count( $boote );
			$frei     += is_array( $r ) ? $r['frei'] : 0;
		}
		if ( 0 === $moeglich ) {
			$status[ $datum ] = 'vorbei';
		} elseif ( 0 === $frei ) {
			$status[ $datum ] = 'voll';
		} elseif ( $frei * 3 < $moeglich ) {
			$status[ $datum ] = 'knapp';
		} else {
			$status[ $datum ] = 'frei';
		}
	}
	return $status;
}
