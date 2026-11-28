<?php
/**
 * Jurnalul local de consimțăminte.
 *
 * Fiecare înregistrare conține amprenta înregistrării anterioare (lanț de hash-uri), deci orice
 * modificare, inserare sau ștergere din interiorul jurnalului devine detectabilă la verificare.
 * Cu PDXC_LOG_KEY definit în wp-config.php, amprentele sunt HMAC cu acea cheie: cine are acces
 * doar la baza de date nu poate reface lanțul. Punctul de control trimis pe e-mail păstrează
 * capătul lanțului în afara site-ului.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function pdxc_table() {
	global $wpdb;
	return $wpdb->prefix . 'pdxc_log';
}

function pdxc_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = pdxc_table();
	$charset = $wpdb->get_charset_collate();
	dbDelta(
		"CREATE TABLE $table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			consent_id char(36) NOT NULL,
			created_at datetime NOT NULL,
			policy_version varchar(20) NOT NULL,
			action varchar(20) NOT NULL,
			choices varchar(120) NOT NULL,
			lang varchar(5) NOT NULL,
			ip_hash char(64) NOT NULL,
			prev_hash char(64) NOT NULL DEFAULT '',
			row_hash char(64) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY consent_id (consent_id),
			KEY created_at (created_at)
		) $charset;"
	);
	pdxc_log_backfill();
	if ( pdxc_is_hub() ) {
		pdxc_hub_install();
	}
	update_option( 'pdxc_db_version', PDXC_DB_VERSION, false );
	if ( ! wp_next_scheduled( 'pdxc_daily' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'pdxc_daily' );
	}
	if ( ! wp_next_scheduled( 'pdxc_weekly' ) ) {
		wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', 'pdxc_weekly' );
	}
}

function pdxc_log_genesis() {
	return str_repeat( '0', 64 );
}

function pdxc_log_keyed() {
	return defined( 'PDXC_LOG_KEY' ) && is_string( PDXC_LOG_KEY ) && strlen( PDXC_LOG_KEY ) >= 32;
}

function pdxc_log_hash( $prev, $r ) {
	$data = implode( "\n", array( $prev, $r['consent_id'], $r['created_at'], $r['policy_version'], $r['action'], $r['choices'], $r['lang'], $r['ip_hash'] ) );
	return pdxc_log_keyed() ? hash_hmac( 'sha256', $data, PDXC_LOG_KEY ) : hash( 'sha256', $data );
}

/** Zăvor scurt, ca două consimțăminte simultane să nu primească aceeași amprentă anterioară. */
function pdxc_log_lock() {
	global $wpdb;
	for ( $i = 0; $i < 30; $i++ ) {
		// phpcs:ignore WordPress.DB
		if ( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $wpdb->options (option_name, option_value, autoload) VALUES ('pdxc_log_lock', %s, 'no')", (string) time() ) ) ) {
			return true;
		}
		$t = (int) $wpdb->get_var( "SELECT option_value FROM $wpdb->options WHERE option_name = 'pdxc_log_lock'" ); // phpcs:ignore
		if ( $t && $t < time() - 10 ) {
			pdxc_log_unlock();
		}
		usleep( 100000 );
	}
	return false;
}

function pdxc_log_unlock() {
	global $wpdb;
	$wpdb->query( "DELETE FROM $wpdb->options WHERE option_name = 'pdxc_log_lock'" ); // phpcs:ignore
}

function pdxc_log_head() {
	global $wpdb;
	$table = pdxc_table();
	$h     = $wpdb->get_var( "SELECT row_hash FROM $table ORDER BY id DESC LIMIT 1" ); // phpcs:ignore
	return $h ? $h : pdxc_log_genesis();
}

function pdxc_log_insert( $row ) {
	global $wpdb;
	$locked           = pdxc_log_lock();
	$row['prev_hash'] = pdxc_log_head();
	$row['row_hash']  = pdxc_log_hash( $row['prev_hash'], $row );
	$ok               = $wpdb->insert( pdxc_table(), $row, array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ) );
	if ( $locked ) {
		pdxc_log_unlock();
	}
	return (bool) $ok;
}

/** La actualizarea de la o versiune fără lanț: înregistrările existente primesc amprente, în ordine. */
function pdxc_log_backfill() {
	global $wpdb;
	$table = pdxc_table();
	// phpcs:disable WordPress.DB
	if ( ! $wpdb->get_var( "SELECT id FROM $table WHERE row_hash = '' LIMIT 1" ) ) {
		return;
	}
	$prev = pdxc_log_genesis();
	$last = 0;
	do {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE id > %d ORDER BY id ASC LIMIT 1000", $last ), ARRAY_A );
		foreach ( $rows as $r ) {
			$hash = pdxc_log_hash( $prev, $r );
			$wpdb->update( $table, array( 'prev_hash' => $prev, 'row_hash' => $hash ), array( 'id' => $r['id'] ) );
			$prev = $hash;
			$last = (int) $r['id'];
		}
	} while ( $rows );
	// phpcs:enable
}

/**
 * Verifică lanțul de la cea mai veche înregistrare păstrată până la ultima.
 * Prima înregistrare este punctul de pornire (cele mai vechi pot fi șterse la termenul de păstrare).
 */
function pdxc_log_verify() {
	global $wpdb;
	$table = pdxc_table();
	$out   = array( 'ok' => true, 'count' => 0, 'first_id' => 0, 'last_id' => 0, 'bad_id' => 0, 'head' => pdxc_log_genesis(), 'keyed' => pdxc_log_keyed() );
	$prev  = null;
	$last  = 0;
	do {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE id > %d ORDER BY id ASC LIMIT 2000", $last ), ARRAY_A ); // phpcs:ignore
		foreach ( $rows as $r ) {
			$last = (int) $r['id'];
			if ( null === $prev ) {
				$prev            = $r['prev_hash'];
				$out['first_id'] = $last;
			}
			if ( $r['prev_hash'] !== $prev || ! hash_equals( pdxc_log_hash( $prev, $r ), $r['row_hash'] ) ) {
				$out['ok']     = false;
				$out['bad_id'] = $last;
				return $out;
			}
			$prev = $r['row_hash'];
			$out['count']++;
			$out['last_id'] = $last;
			$out['head']    = $prev;
		}
	} while ( $rows );
	return $out;
}

/**
 * Amprenta adresei IP: adresa este mai întâi trunchiată (ultimul octet la IPv4),
 * apoi trecută prin HMAC cu cheia secretă a site-ului. Adresa în clar nu se păstrează.
 */
function pdxc_ip_hash() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
	if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && filter_var( $_SERVER['HTTP_CF_CONNECTING_IP'], FILTER_VALIDATE_IP ) ) {
		$ip = (string) $_SERVER['HTTP_CF_CONNECTING_IP'];
	}
	return hash_hmac( 'sha256', wp_privacy_anonymize_ip( $ip ), wp_salt( 'auth' ) );
}

/** Acceptă doar cereri venite de pe acest site. */
function pdxc_same_origin( WP_REST_Request $req ) {
	$origin = $req->get_header( 'origin' );
	return ! $origin || wp_parse_url( $origin, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST );
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'pdxc/v1',
			'/consent',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => 'pdxc_rest_log',
			)
		);
	}
);

function pdxc_rest_log( WP_REST_Request $req ) {
	if ( ! pdxc_same_origin( $req ) ) {
		return new WP_Error( 'pdxc_origin', 'Origin not allowed', array( 'status' => 403 ) );
	}

	$p      = $req->get_json_params();
	$id     = isset( $p['id'] ) ? strtolower( (string) $p['id'] ) : '';
	$action = isset( $p['action'] ) ? (string) $p['action'] : '';
	$lang   = isset( $p['lang'] ) ? (string) $p['lang'] : '';
	$ver    = isset( $p['v'] ) ? (string) $p['v'] : '';
	if (
		! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id )
		|| ! in_array( $action, array( 'accept_all', 'reject_all', 'custom', 'gpc' ), true )
		|| ! preg_match( '/^[a-z]{2}$/', $lang )
		|| $ver !== (string) pdxc_settings()['policy_version']
		|| ! isset( $p['c'] ) || ! is_array( $p['c'] )
	) {
		return new WP_Error( 'pdxc_invalid', 'Invalid payload', array( 'status' => 400 ) );
	}

	$choices = array();
	foreach ( pdxc_cats() as $cat ) {
		$choices[ $cat ] = ( 'functional' === $cat || ( 'gpc' !== $action && ! empty( $p['c'][ $cat ] ) ) ) ? 1 : 0;
	}

	// Limită simplă împotriva abuzului: 30 de înregistrări pe oră de la aceeași amprentă.
	$hash = pdxc_ip_hash();
	$key  = 'pdxc_rl_' . substr( $hash, 0, 24 );
	$n    = (int) get_transient( $key );
	if ( $n >= 30 ) {
		return new WP_Error( 'pdxc_rate', 'Too many requests', array( 'status' => 429 ) );
	}
	set_transient( $key, $n + 1, HOUR_IN_SECONDS );

	$ok = pdxc_log_insert(
		array(
			'consent_id'     => $id,
			'created_at'     => gmdate( 'Y-m-d H:i:s' ),
			'policy_version' => $ver,
			'action'         => $action,
			'choices'        => wp_json_encode( $choices ),
			'lang'           => $lang,
			'ip_hash'        => $hash,
		)
	);
	if ( ! $ok ) {
		return new WP_Error( 'pdxc_db', 'Could not store consent', array( 'status' => 500 ) );
	}
	return rest_ensure_response( array( 'ok' => true ) );
}

add_action( 'pdxc_daily', 'pdxc_purge' );

function pdxc_purge() {
	global $wpdb;
	$months = max( 1, (int) pdxc_settings()['retention_months'] );
	$limit  = gmdate( 'Y-m-d H:i:s', strtotime( "-$months months" ) );
	$table  = pdxc_table();
	$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE created_at < %s", $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

function pdxc_notify_email() {
	$e = pdxc_settings()['notify_email'];
	return is_email( $e ) ? $e : get_option( 'admin_email' );
}

/** Punct de control săptămânal: capătul lanțului pleacă pe e-mail, deci există și în afara site-ului. */
add_action( 'pdxc_weekly', 'pdxc_checkpoint_mail' );

function pdxc_checkpoint_mail() {
	if ( ! pdxc_settings()['checkpoint_mail'] ) {
		return;
	}
	$v    = pdxc_log_verify();
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	$body = "Punct de control al jurnalului de consimțăminte\n\n"
		. 'Site: ' . home_url() . "\n"
		. 'Data (UTC): ' . gmdate( 'Y-m-d H:i:s' ) . "\n"
		. 'Integritate: ' . ( $v['ok'] ? 'lanț valid' : 'LANȚ RUPT la înregistrarea ' . $v['bad_id'] ) . "\n"
		. 'Înregistrări: ' . $v['count'] . ' (ID ' . $v['first_id'] . ' - ' . $v['last_id'] . ")\n"
		. 'Capătul lanțului: ' . $v['head'] . "\n"
		. 'Amprente cu cheie (PDXC_LOG_KEY): ' . ( $v['keyed'] ? 'da' : 'nu' ) . "\n\n"
		. "Păstrați acest mesaj. La o verificare ulterioară, înregistrarea cu ID-ul de mai sus trebuie să aibă exact această amprentă.\n";
	wp_mail( pdxc_notify_email(), '[' . $host . '] Jurnal de consimțăminte: punct de control' . ( $v['ok'] ? '' : ' (LANȚ RUPT)' ), $body );
}
