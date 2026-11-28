<?php
/**
 * Înregistrarea opțională a instalării.
 *
 * Nimic nu se trimite până când administratorul apasă „Înregistrează instalarea". Atunci serverul
 * site-ului trimite către ProDefence adresa site-ului, versiunea pluginului și, doar dacă a fost
 * completată, o adresă de e-mail pentru alerte de securitate. Înregistrarea se retrage din același loc
 * și este ștearsă imediat. Cât timp există, la fiecare actualizare a pluginului se retrimite versiunea.
 *
 * Același fișier conține și punctul de primire, activ numai pe site-ul ProDefence (PDXC_HUB_URL).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'PDXC_HUB_URL' ) ) {
	define( 'PDXC_HUB_URL', 'https://www.prodefence.ro' );
}

function pdxc_is_hub() {
	return wp_parse_url( PDXC_HUB_URL, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST );
}

/* ------------------------------------------------------------------ Partea de site înregistrat */

function pdxc_reg_state() {
	$s = get_option( 'pdxc_registration', array() );
	return is_array( $s ) ? $s : array();
}

/** Trimite înregistrarea. $email poate fi gol. Întoarce true sau WP_Error. */
function pdxc_reg_send( $email ) {
	$state = pdxc_reg_state();
	$proof = wp_generate_password( 40, false );
	// Dovada rămâne disponibilă câteva minute la /wp-json/pdxc/v1/ping, ca ProDefence să verifice că cererea vine chiar de la acest site.
	set_transient( 'pdxc_reg_proof', $proof, 5 * MINUTE_IN_SECONDS );
	$res = wp_remote_post(
		trailingslashit( PDXC_HUB_URL ) . 'wp-json/pdxc-hub/v1/register',
		array(
			'timeout' => 20,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode(
				array(
					'site'    => home_url(),
					'version' => PDXC_VERSION,
					'email'   => $email,
					'proof'   => $proof,
					'token'   => isset( $state['token'] ) ? $state['token'] : '',
				)
			),
		)
	);
	delete_transient( 'pdxc_reg_proof' );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = wp_remote_retrieve_response_code( $res );
	$body = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( 200 !== $code || empty( $body['token'] ) ) {
		return new WP_Error( 'pdxc_reg', isset( $body['message'] ) ? (string) $body['message'] : 'HTTP ' . (int) $code );
	}
	update_option(
		'pdxc_registration',
		array(
			'token'   => (string) $body['token'],
			'email'   => $email,
			'version' => PDXC_VERSION,
			'time'    => time(),
		),
		false
	);
	return true;
}

function pdxc_reg_withdraw() {
	$state = pdxc_reg_state();
	if ( empty( $state['token'] ) ) {
		return true;
	}
	$res = wp_remote_post(
		trailingslashit( PDXC_HUB_URL ) . 'wp-json/pdxc-hub/v1/unregister',
		array(
			'timeout' => 20,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( array( 'site' => home_url(), 'token' => $state['token'] ) ),
		)
	);
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = wp_remote_retrieve_response_code( $res );
	if ( 200 !== $code && 404 !== $code ) {
		return new WP_Error( 'pdxc_reg', 'HTTP ' . (int) $code );
	}
	delete_option( 'pdxc_registration' );
	return true;
}

/** Răspunde verificării de domeniu: există doar în cele câteva minute ale unei înregistrări în curs. */
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'pdxc/v1',
			'/ping',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => function () {
					$proof = get_transient( 'pdxc_reg_proof' );
					if ( ! $proof ) {
						return new WP_Error( 'pdxc_ping', 'No registration in progress', array( 'status' => 404 ) );
					}
					return rest_ensure_response( array( 'proof' => hash( 'sha256', $proof ) ) );
				},
			)
		);
	}
);

/** După o actualizare a pluginului, un site înregistrat își retrimite versiunea. */
add_action(
	'admin_init',
	function () {
		$state = pdxc_reg_state();
		if ( ! empty( $state['token'] ) && isset( $state['version'] ) && PDXC_VERSION !== $state['version'] && ! get_transient( 'pdxc_reg_retry' ) ) {
			set_transient( 'pdxc_reg_retry', 1, DAY_IN_SECONDS );
			pdxc_reg_send( isset( $state['email'] ) ? $state['email'] : '' );
		}
	}
);

add_action(
	'admin_post_pdxc_register',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Acces interzis.' );
		}
		check_admin_referer( 'pdxc_register' );
		if ( isset( $_POST['withdraw'] ) ) {
			$r   = pdxc_reg_withdraw();
			$msg = is_wp_error( $r ) ? 'err:' . $r->get_error_message() : 'withdrawn';
		} else {
			$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
			$r     = pdxc_reg_send( $email );
			$msg   = is_wp_error( $r ) ? 'err:' . $r->get_error_message() : 'registered';
		}
		wp_safe_redirect( add_query_arg( 'pdxc_msg', rawurlencode( $msg ), admin_url( 'options-general.php?page=pdxc&tab=reg' ) ) );
		exit;
	}
);

function pdxc_admin_reg() {
	$state = pdxc_reg_state();
	$host  = wp_parse_url( PDXC_HUB_URL, PHP_URL_HOST );
	if ( isset( $_GET['pdxc_msg'] ) ) { // phpcs:ignore
		$m = (string) wp_unslash( $_GET['pdxc_msg'] ); // phpcs:ignore
		if ( 0 === strpos( $m, 'err:' ) ) {
			printf( '<div class="notice notice-error inline"><p>Operațiunea nu a reușit: %s</p></div>', esc_html( substr( $m, 4 ) ) );
		} else {
			printf( '<div class="notice notice-success inline"><p>%s</p></div>', 'withdrawn' === $m ? 'Înregistrarea a fost retrasă și ștearsă.' : 'Instalarea a fost înregistrată. Vă mulțumim.' );
		}
	}
	echo '<h2>Înregistrarea instalării (opțional)</h2>';
	echo '<p>Pluginul funcționează complet și fără înregistrare. Dacă doriți, puteți anunța ProDefence că îl folosiți: ne ajută să știm unde este utilizat și, dacă lăsați o adresă de e-mail, vă putem anunța când apare o problemă de securitate în plugin.</p>';
	printf( '<p><strong>Ce se trimite, o singură dată, către %s:</strong> adresa acestui site (<code>%s</code>), versiunea pluginului (<code>%s</code>) și adresa de e-mail, doar dacă o completați. Nu se trimit date despre vizitatori, setări sau conținutul jurnalului. Cât timp înregistrarea există, după fiecare actualizare a pluginului se retrimite versiunea. Înregistrarea se poate retrage oricând de aici și este ștearsă imediat.</p>', esc_html( $host ), esc_html( home_url() ), esc_html( PDXC_VERSION ) );
	printf( '<p>Operator: ProDefence. Detalii: <a href="%s" target="_blank" rel="noopener">politica de confidențialitate</a>.</p>', esc_url( trailingslashit( PDXC_HUB_URL ) . 'politica-de-confidentialitate/' ) );

	printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
	echo '<input type="hidden" name="action" value="pdxc_register">';
	wp_nonce_field( 'pdxc_register' );
	if ( ! empty( $state['token'] ) ) {
		printf( '<p><strong>Stare:</strong> instalare înregistrată la %s (UTC), versiunea %s, e-mail: %s.</p>', esc_html( gmdate( 'Y-m-d H:i', (int) $state['time'] ) ), esc_html( $state['version'] ), $state['email'] ? esc_html( $state['email'] ) : 'necompletat' );
		submit_button( 'Retrage înregistrarea', 'secondary', 'withdraw', false );
	} else {
		echo '<p><strong>Stare:</strong> neînregistrat. Nu s-a trimis nimic.</p>';
		printf( '<p><label for="pdxc_reg_email">E-mail pentru alerte de securitate (opțional)</label><br><input id="pdxc_reg_email" type="email" name="email" class="regular-text" value="" placeholder="%s"></p>', esc_attr( 'nume@domeniu.ro' ) );
		submit_button( 'Înregistrează instalarea', 'primary', 'register', false );
	}
	echo '</form>';
}

/* ------------------------------------------------------------------ Punctul de primire (doar pe site-ul ProDefence) */

function pdxc_hub_table() {
	global $wpdb;
	return $wpdb->prefix . 'pdxc_hub';
}

function pdxc_hub_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = pdxc_hub_table();
	$charset = $wpdb->get_charset_collate();
	dbDelta(
		"CREATE TABLE $table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			domain varchar(191) NOT NULL,
			version varchar(20) NOT NULL,
			email varchar(191) NOT NULL DEFAULT '',
			token_hash char(64) NOT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY domain (domain)
		) $charset;"
	);
}

function pdxc_hub_rate( $max ) {
	$key = 'pdxc_hub_rl_' . substr( pdxc_ip_hash(), 0, 24 );
	$n   = (int) get_transient( $key );
	if ( $n >= $max ) {
		return false;
	}
	set_transient( $key, $n + 1, HOUR_IN_SECONDS );
	return true;
}

/**
 * Adresa site-ului -> [ adresa de bază pentru verificare, numele sub care se păstrează ] sau null.
 * Doar https pe portul implicit; http și porturi doar când și punctul de primire e pe http (la teste).
 */
function pdxc_hub_parse_site( $site ) {
	$strict = 'https' === wp_parse_url( PDXC_HUB_URL, PHP_URL_SCHEME );
	$u      = wp_parse_url( (string) $site );
	if ( empty( $u['host'] ) || empty( $u['scheme'] ) || ! empty( $u['user'] ) || ! in_array( $u['scheme'], array( 'http', 'https' ), true ) ) {
		return null;
	}
	$host = strtolower( $u['host'] );
	$path = isset( $u['path'] ) ? rtrim( $u['path'], '/' ) : '';
	if ( ! preg_match( '/^[a-z0-9.\-]{1,150}$/', $host ) || ! preg_match( '#^[\w\-./~]{0,40}$#', $path ) || false !== strpos( $path, '..' ) ) {
		return null;
	}
	if ( $strict && ( 'https' !== $u['scheme'] || ! empty( $u['port'] ) || false === strpos( $host, '.' ) ) ) {
		return null;
	}
	$name = $host . ( ! empty( $u['port'] ) ? ':' . (int) $u['port'] : '' ) . $path;
	return array( $u['scheme'] . '://' . $name, $name );
}

if ( pdxc_is_hub() ) {
	add_action(
		'rest_api_init',
		function () {
			register_rest_route( 'pdxc-hub/v1', '/register', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => 'pdxc_hub_register' ) );
			register_rest_route( 'pdxc-hub/v1', '/unregister', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => 'pdxc_hub_unregister' ) );
		}
	);
}

function pdxc_hub_register( WP_REST_Request $req ) {
	global $wpdb;
	if ( ! pdxc_hub_rate( 20 ) ) {
		return new WP_Error( 'pdxc_rate', 'Prea multe cereri. Încercați mai târziu.', array( 'status' => 429 ) );
	}
	$p       = (array) $req->get_json_params();
	$site    = pdxc_hub_parse_site( isset( $p['site'] ) ? $p['site'] : '' );
	$version = isset( $p['version'] ) ? (string) $p['version'] : '';
	$email   = isset( $p['email'] ) ? (string) $p['email'] : '';
	$proof   = isset( $p['proof'] ) ? (string) $p['proof'] : '';
	$token   = isset( $p['token'] ) ? (string) $p['token'] : '';
	if ( ! $site || ! preg_match( '/^[0-9A-Za-z.\-]{1,20}$/', $version ) || ! preg_match( '/^[0-9A-Za-z]{40}$/', $proof ) || ( '' !== $email && ! is_email( $email ) ) || strlen( $email ) > 191 ) {
		return new WP_Error( 'pdxc_invalid', 'Date invalide.', array( 'status' => 400 ) );
	}

	// Verificarea domeniului: site-ul care se înregistrează trebuie să răspundă cu dovada trimisă.
	// wp_safe_remote_get refuză adresele private și locale; fără redirecționări.
	$res  = wp_safe_remote_get( $site[0] . '/wp-json/pdxc/v1/ping', array( 'timeout' => 8, 'redirection' => 0 ) );
	$body = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
	if ( ! is_array( $body ) || empty( $body['proof'] ) || ! hash_equals( hash( 'sha256', $proof ), (string) $body['proof'] ) ) {
		return new WP_Error( 'pdxc_verify', 'Site-ul nu a putut fi verificat (adresa trebuie să fie publică și să răspundă la /wp-json/).', array( 'status' => 422 ) );
	}

	$table = pdxc_hub_table();
	$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE domain = %s", $site[1] ) ); // phpcs:ignore
	$now   = gmdate( 'Y-m-d H:i:s' );
	if ( $row && $token && hash_equals( $row->token_hash, hash( 'sha256', $token ) ) ) {
		$new = $token;
	} else {
		$new = wp_generate_password( 48, false );
	}
	$data = array( 'domain' => $site[1], 'version' => $version, 'email' => $email, 'token_hash' => hash( 'sha256', $new ), 'updated_at' => $now );
	if ( $row ) {
		$wpdb->update( $table, $data, array( 'id' => $row->id ) );
	} else {
		$data['created_at'] = $now;
		$wpdb->insert( $table, $data );
	}
	return rest_ensure_response( array( 'ok' => true, 'token' => $new ) );
}

function pdxc_hub_unregister( WP_REST_Request $req ) {
	global $wpdb;
	if ( ! pdxc_hub_rate( 20 ) ) {
		return new WP_Error( 'pdxc_rate', 'Prea multe cereri.', array( 'status' => 429 ) );
	}
	$p     = (array) $req->get_json_params();
	$site  = pdxc_hub_parse_site( isset( $p['site'] ) ? $p['site'] : '' );
	$token = isset( $p['token'] ) ? (string) $p['token'] : '';
	$table = pdxc_hub_table();
	$row   = $site ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE domain = %s", $site[1] ) ) : null; // phpcs:ignore
	if ( ! $row || ! $token || ! hash_equals( $row->token_hash, hash( 'sha256', $token ) ) ) {
		return new WP_Error( 'pdxc_notfound', 'Înregistrare inexistentă.', array( 'status' => 404 ) );
	}
	$wpdb->delete( $table, array( 'id' => $row->id ) );
	return rest_ensure_response( array( 'ok' => true ) );
}

function pdxc_admin_hub() {
	global $wpdb;
	$table = pdxc_hub_table();
	$rows  = $wpdb->get_results( "SELECT * FROM $table ORDER BY created_at DESC LIMIT 500" ); // phpcs:ignore
	$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" ); // phpcs:ignore
	printf( '<p>%d instalări înregistrate voluntar (cele mai recente 500 sunt afișate). Domeniile sunt verificate la înregistrare. Adresele de e-mail se folosesc doar pentru alerte de securitate ale pluginului. <a class="button" href="%s">Export CSV</a></p>', (int) $total, esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=pdxc_hub_export' ), 'pdxc_hub_export' ) ) );
	echo '<table class="widefat striped"><thead><tr><th>Domeniu</th><th>Versiune</th><th>E-mail</th><th>Înregistrat (UTC)</th><th>Actualizat (UTC)</th></tr></thead><tbody>';
	if ( ! $rows ) {
		echo '<tr><td colspan="5">Nicio înregistrare.</td></tr>';
	}
	foreach ( (array) $rows as $r ) {
		printf( '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>', esc_html( $r->domain ), esc_html( $r->version ), esc_html( $r->email ), esc_html( $r->created_at ), esc_html( $r->updated_at ) );
	}
	echo '</tbody></table>';
}

add_action(
	'admin_post_pdxc_hub_export',
	function () {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) || ! pdxc_is_hub() ) {
			wp_die( 'Acces interzis.' );
		}
		check_admin_referer( 'pdxc_hub_export' );
		$table = pdxc_hub_table();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="instalari-pdx-consent-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'domain', 'version', 'email', 'created_at_utc', 'updated_at_utc' ) );
		foreach ( (array) $wpdb->get_results( "SELECT * FROM $table ORDER BY id ASC", ARRAY_A ) as $r ) { // phpcs:ignore
			fputcsv( $out, array( $r['domain'], $r['version'], $r['email'], $r['created_at'], $r['updated_at'] ) );
		}
		fclose( $out );
		exit;
	}
);
