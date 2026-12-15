<?php
/**
 * Datenbank: Tabellen anlegen und aktualisieren (SPEC 3).
 *
 * Zeiten als Unix-Zeitstempel (UTC, BIGINT), Geld in Cent, Regeln als JSON in der normalisierten
 * Form der Engine (Spalte `daten`). Puffer einer Buchung in Sekunden. Schema-Änderungen nur additiv;
 * Spalten nie umbenennen.
 *
 * Version 2: Index token_hash (Kundenlinks).
 *
 * @package HypetechBuchung
 */

defined( 'ABSPATH' ) || exit;

/** Schema-Version. Erhöhen, wenn sich hypetech_buchung_schema() ändert. */
const HYPETECH_BUCHUNG_DB_VERSION = 3;

/** Statuswerte einer Buchung. „angefragt“ und „bestaetigt“ belegen das Boot. */
const HYPETECH_BUCHUNG_STATUS         = array( 'angefragt', 'bestaetigt', 'abgelehnt', 'verfallen', 'storniert', 'abgesagt', 'erledigt' );
const HYPETECH_BUCHUNG_STATUS_BELEGT  = array( 'angefragt', 'bestaetigt' );

/**
 * Tabellenname mit WordPress-Präfix, z. B. hypetech_buchung_tabelle( 'buchungen' ) → wp_hypetech_b_buchungen.
 */
function hypetech_buchung_tabelle( string $name ): string {
	global $wpdb;
	return $wpdb->prefix . 'hypetech_b_' . $name;
}

/**
 * CREATE-TABLE-Anweisungen im dbDelta-Format (zwei Leerzeichen nach PRIMARY KEY, eine Spalte je Zeile).
 */
function hypetech_buchung_schema(): array {
	global $wpdb;
	$c = $wpdb->get_charset_collate();
	$t = 'hypetech_buchung_tabelle';
	return array(
		"CREATE TABLE {$t( 'standorte' )} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  schluessel varchar(64) NOT NULL,
  name varchar(190) NOT NULL DEFAULT '',
  daten longtext NOT NULL,
  aktiv tinyint(1) NOT NULL DEFAULT 1,
  sortierung int(11) NOT NULL DEFAULT 0,
  geaendert bigint(20) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY schluessel (schluessel)
) $c;",
		"CREATE TABLE {$t( 'bootstypen' )} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  schluessel varchar(64) NOT NULL,
  standort_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(190) NOT NULL DEFAULT '',
  bild_id bigint(20) unsigned NOT NULL DEFAULT 0,
  daten longtext NOT NULL,
  aktiv tinyint(1) NOT NULL DEFAULT 1,
  sortierung int(11) NOT NULL DEFAULT 0,
  geaendert bigint(20) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY schluessel (schluessel),
  KEY standort_id (standort_id)
) $c;",
		"CREATE TABLE {$t( 'boote' )} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  typ_id bigint(20) unsigned NOT NULL,
  standort_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(190) NOT NULL DEFAULT '',
  kennung varchar(64) NOT NULL DEFAULT '',
  google_kalender varchar(255) NOT NULL DEFAULT '',
  aktiv tinyint(1) NOT NULL DEFAULT 1,
  sortierung int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY typ_id (typ_id)
) $c;",
		"CREATE TABLE {$t( 'tarife' )} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  schluessel varchar(64) NOT NULL,
  typ_id bigint(20) unsigned NOT NULL DEFAULT 0,
  art varchar(16) NOT NULL,
  name varchar(190) NOT NULL DEFAULT '',
  daten longtext NOT NULL,
  aktiv tinyint(1) NOT NULL DEFAULT 1,
  sortierung int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY schluessel (schluessel),
  KEY typ_id (typ_id)
) $c;",
		"CREATE TABLE {$t( 'extras' )} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  schluessel varchar(64) NOT NULL,
  name varchar(190) NOT NULL DEFAULT '',
  daten longtext NOT NULL,
  aktiv tinyint(1) NOT NULL DEFAULT 1,
  sortierung int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY schluessel (schluessel)
) $c;",
		"CREATE TABLE {$t( 'sperrzeiten' )} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  boot_id bigint(20) unsigned NOT NULL DEFAULT 0,
  standort_id bigint(20) unsigned NOT NULL DEFAULT 0,
  start bigint(20) NOT NULL,
  ende bigint(20) NOT NULL,
  grund varchar(190) NOT NULL DEFAULT '',
  quelle varchar(32) NOT NULL DEFAULT 'manuell',
  extern_id varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY boot_zeit (boot_id,start,ende),
  KEY standort_zeit (standort_id,start,ende)
) $c;",
		"CREATE TABLE {$t( 'buchungen' )} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  nummer varchar(20) NOT NULL,
  standort_id bigint(20) unsigned NOT NULL,
  typ_id bigint(20) unsigned NOT NULL,
  boot_id bigint(20) unsigned NOT NULL,
  tarif_id bigint(20) unsigned NOT NULL DEFAULT 0,
  start bigint(20) NOT NULL,
  ende bigint(20) NOT NULL,
  puffer_vor int(11) NOT NULL DEFAULT 0,
  puffer_nach int(11) NOT NULL DEFAULT 0,
  status varchar(16) NOT NULL DEFAULT 'angefragt',
  personen smallint(5) unsigned NOT NULL DEFAULT 1,
  extras longtext NULL,
  preis int(11) NULL,
  preis_posten longtext NULL,
  name varchar(190) NOT NULL DEFAULT '',
  mail varchar(190) NOT NULL DEFAULT '',
  telefon varchar(64) NOT NULL DEFAULT '',
  strasse varchar(190) NOT NULL DEFAULT '',
  plz varchar(16) NOT NULL DEFAULT '',
  ort varchar(190) NOT NULL DEFAULT '',
  agb bigint(20) NOT NULL DEFAULT 0,
  anmerkung text NULL,
  sprache varchar(10) NOT NULL DEFAULT '',
  token_hash char(64) NOT NULL DEFAULT '',
  quelle varchar(16) NOT NULL DEFAULT 'web',
  google_event varchar(255) NOT NULL DEFAULT '',
  mails varchar(255) NOT NULL DEFAULT '',
  angefragt bigint(20) NOT NULL DEFAULT 0,
  entschieden bigint(20) NOT NULL DEFAULT 0,
  anonymisiert bigint(20) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY nummer (nummer),
  KEY boot_zeit (boot_id,start,ende),
  KEY status_start (status,start),
  KEY mail (mail(100))
) $c;",
		"CREATE TABLE {$t( 'protokoll' )} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  buchung_id bigint(20) unsigned NOT NULL,
  zeit bigint(20) NOT NULL,
  aktion varchar(32) NOT NULL,
  durch varchar(64) NOT NULL DEFAULT '',
  info varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY buchung_id (buchung_id)
) $c;",
	);
}

/**
 * Tabellen anlegen/aktualisieren (Aktivierung und bei neuer Schema-Version).
 */
function hypetech_buchung_installieren(): void {
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( hypetech_buchung_schema() );
	update_option( 'hypetech_buchung_db_version', HYPETECH_BUCHUNG_DB_VERSION, true );
}

/**
 * Billig bei jedem Request: nur wenn die gespeicherte Schema-Version abweicht (z. B. nach Auto-Update,
 * bei dem kein Aktivierungs-Haken läuft).
 */
function hypetech_buchung_schema_aktualisieren(): void {
	if ( (int) get_option( 'hypetech_buchung_db_version', 0 ) !== HYPETECH_BUCHUNG_DB_VERSION ) {
		hypetech_buchung_installieren();
	}
}
