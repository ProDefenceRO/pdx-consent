<?php
/**
 * Auditor local.
 *
 * O parte dintre afișările de pagină (procent configurabil, doar vizitatori neautentificați)
 * raportează către propriul site ce terți au fost contactați. Serverul vede singur numele
 * cookie-urilor trimise cu cererea, inclusiv pe cele HttpOnly, și starea consimțământului.
 * Se păstrează doar constatări agregate (tip, nume, număr de apariții, o pagină de exemplu),
 * fără nicio dată despre vizitator. Nimic nu pleacă în afara site-ului.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'pdxc/v1',
			'/audit',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => 'pdxc_rest_audit',
			)
		);
	}
);

function pdxc_wild( $pattern, $name ) {
	return '*' === substr( $pattern, -1 ) ? 0 === strpos( $name, substr( $pattern, 0, -1 ) ) : $pattern === $name;
}

/** Categoria unui cookie după inventar; null dacă nu este declarat. */
function pdxc_cookie_category( $name ) {
	// Cookie-uri proprii WordPress, strict necesare, prezente doar la autentificare, comentarii sau pagini cu parolă.
	foreach ( array( PDXC_COOKIE, 'wordpress_*', 'wp-settings-*', 'wp_lang', 'wp-postpass_*', 'comment_author_*', 'wp_consent_*' ) as $p ) {
		if ( pdxc_wild( $p, $name ) ) {
			return 'functional';
		}
	}
	foreach ( pdxc_cookies() as $cat => $rows ) {
		foreach ( $rows as $r ) {
			if ( pdxc_wild( $r['name'], $name ) ) {
				return $cat;
			}
		}
	}
	return null;
}

function pdxc_host_in( $host, $domain ) {
	return $host === $domain || substr( $host, -strlen( $domain ) - 1 ) === '.' . $domain;
}

/** Categoria unui domeniu terț după șabloanele de blocare; 'allowed' dacă este permis explicit; null dacă este necunoscut. */
function pdxc_host_category( $host ) {
	foreach ( pdxc_patterns() as $p ) {
		$d = strtolower( strtok( $p[0], '/' ) );
		if ( false !== strpos( $d, '.' ) && pdxc_host_in( $host, $d ) ) {
			return $p[1];
		}
	}
	foreach ( preg_split( '/\s+/', strtolower( (string) pdxc_settings()['allowed_hosts'] ), -1, PREG_SPLIT_NO_EMPTY ) as $d ) {
		if ( pdxc_host_in( $host, $d ) ) {
			return 'allowed';
		}
	}
	return null;
}

function pdxc_rest_audit( WP_REST_Request $req ) {
	$s = pdxc_settings();
	if ( ! (int) $s['audit_rate'] ) {
		return new WP_REST_Response( null, 204 );
	}
	if ( ! pdxc_same_origin( $req ) ) {
		return new WP_Error( 'pdxc_origin', 'Origin not allowed', array( 'status' => 403 ) );
	}
	$day = 'pdxc_audit_n_' . gmdate( 'Ymd' );
	$n   = (int) get_transient( $day );
	if ( $n >= 3000 ) {
		return new WP_REST_Response( null, 204 );
	}
	set_transient( $day, $n + 1, DAY_IN_SECONDS );

	$p    = $req->get_json_params();
	$path = isset( $p['p'] ) ? substr( (string) wp_parse_url( 'http://x' . (string) $p['p'], PHP_URL_PATH ), 0, 200 ) : '/';
	$path = preg_match( '#^/[\w\-./%~]*$#', (string) $path ) ? $path : '/';

	// Starea consimțământului, citită din cookie-ul trimis cu cererea.
	$granted = array();
	if ( isset( $_COOKIE[ PDXC_COOKIE ] ) ) {
		$c = json_decode( wp_unslash( $_COOKIE[ PDXC_COOKIE ] ), true ); // phpcs:ignore
		if ( is_array( $c ) && isset( $c['v'], $c['c'] ) && (string) $c['v'] === (string) $s['policy_version'] && is_array( $c['c'] ) ) {
			foreach ( pdxc_cats() as $cat ) {
				if ( ! empty( $c['c'][ $cat ] ) ) {
					$granted[ $cat ] = 1;
				}
			}
		}
	}
	$granted['functional'] = 1;
	$none                  = 1 === count( $granted );

	$found = array();
	foreach ( array_slice( array_keys( $_COOKIE ), 0, 80 ) as $name ) {
		$name = (string) $name;
		if ( ! preg_match( '/^[\w.\-]{1,120}$/', $name ) ) {
			continue;
		}
		$cat = pdxc_cookie_category( $name );
		if ( null === $cat ) {
			// Șirurile lungi hexazecimale sunt identificatori, nu fac parte din numele cookie-ului.
			$found[ 'cookie_undeclared|' . preg_replace( '/[0-9a-fA-F]{12,}/', '*', $name ) ] = $none ? 'high' : 'medium';
		} elseif ( empty( $granted[ $cat ] ) ) {
			$found[ 'cookie_no_consent|' . $name ] = 'high';
		}
	}

	// Cookie-uri găsite în browser fără acord și șterse la încărcarea paginii: informativ, nu este o scurgere.
	$left = isset( $p['l'] ) && is_array( $p['l'] ) ? array_slice( $p['l'], 0, 20 ) : array();
	foreach ( $left as $name ) {
		$name = (string) $name;
		if ( preg_match( '/^[\w.\-]{1,120}$/', $name ) && ! isset( $found[ 'cookie_no_consent|' . $name ] ) ) {
			$found[ 'cookie_leftover|' . preg_replace( '/[0-9a-fA-F]{12,}/', '*', $name ) ] = 'low';
		}
	}

	$site  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$site  = 0 === strpos( $site, 'www.' ) ? substr( $site, 4 ) : $site;
	$hosts = isset( $p['h'] ) && is_array( $p['h'] ) ? array_slice( $p['h'], 0, 40 ) : array();
	foreach ( $hosts as $h ) {
		$h = strtolower( (string) $h );
		if ( ! preg_match( '/^[a-z0-9.\-]{3,100}$/', $h ) || pdxc_host_in( $h, $site ) ) {
			continue;
		}
		$cat = pdxc_host_category( $h );
		if ( null === $cat ) {
			if ( $none ) {
				$found[ 'host_undeclared|' . $h ] = 'high';
			}
		} elseif ( 'allowed' !== $cat && empty( $granted[ $cat ] ) ) {
			$found[ 'host_no_consent|' . $h ] = 'high';
		}
	}

	if ( $found ) {
		pdxc_audit_store( $found, $path );
	}
	return new WP_REST_Response( null, 204 );
}

function pdxc_audit_findings() {
	$f = get_option( 'pdxc_audit', array() );
	return is_array( $f ) ? $f : array();
}

function pdxc_audit_store( $found, $path ) {
	$all = pdxc_audit_findings();
	$now = time();
	$new = array();
	foreach ( $found as $key => $sev ) {
		if ( isset( $all[ $key ] ) ) {
			$all[ $key ]['n']++;
			$all[ $key ]['last'] = $now;
			if ( 'high' === $sev ) {
				$all[ $key ]['sev'] = 'high';
			}
		} elseif ( count( $all ) < 200 ) {
			$all[ $key ] = array( 'n' => 1, 'first' => $now, 'last' => $now, 'path' => $path, 'sev' => $sev );
			if ( 'high' === $sev ) {
				$new[] = $key;
			}
		}
	}
	update_option( 'pdxc_audit', $all, false );

	if ( $new && pdxc_settings()['audit_alert'] && ! get_transient( 'pdxc_alert_sent' ) ) {
		set_transient( 'pdxc_alert_sent', 1, DAY_IN_SECONDS );
		$labels = pdxc_audit_labels();
		$lines  = array();
		foreach ( $new as $key ) {
			list( $type, $name ) = explode( '|', $key, 2 );
			$lines[]             = '- ' . $labels[ $type ][0] . ': ' . $name . ' (pagina ' . $path . ')';
		}
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		wp_mail(
			pdxc_notify_email(),
			'[' . $host . '] Audit cookie-uri: constatare nouă',
			"Auditorul local a găsit pe site ceva ce nu corespunde inventarului sau consimțământului:\n\n" . implode( "\n", $lines )
			. "\n\nDetalii și pași de remediere: " . admin_url( 'options-general.php?page=pdxc&tab=audit' )
			. "\n\nRapoartele vin din browserele vizitatorilor și pot fi falsificate; verificați constatarea înainte de a acționa. Se trimite cel mult un astfel de mesaj pe zi.\n"
		);
	}
}

/** Tipurile de constatări: [ denumire, ce înseamnă și ce este de făcut ]. */
function pdxc_audit_labels() {
	return array(
		'cookie_no_consent' => array( 'Cookie prezent fără consimțământ', 'Cookie-ul este declarat într-o categorie pe care vizitatorul nu a acceptat-o și era în browser la câteva secunde după încărcare, deși cele rămase din vizite anterioare sunt șterse la încărcare. Fie scriptul care îl setează nu este blocat (adăugați un șablon de blocare), fie cookie-ul nu poate fi șters din pagină (HttpOnly sau setat pe altă cale). Dacă pe aceeași pagină apare și „Terț contactat fără consimțământ", este o scurgere reală.' ),
		'cookie_leftover'   => array( 'Cookie rămas dintr-o vizită anterioară, șters', 'Cookie-ul era în browser fără un acord valabil (acord expirat, versiune nouă a politicii sau o soluție de consimțământ folosită anterior) și a fost șters la încărcarea paginii, înainte de afișarea bannerului. Nu este nevoie de nicio acțiune.' ),
		'cookie_undeclared' => array( 'Cookie nedeclarat', 'Cookie-ul nu apare în inventar. Identificați cine îl setează, apoi adăugați-l în inventar la categoria potrivită și, dacă nu este strict necesar, blocați sursa lui.' ),
		'host_no_consent'   => array( 'Terț contactat fără consimțământ', 'Domeniul aparține unei categorii pe care vizitatorul nu a acceptat-o, dar browserul l-a contactat. De regulă resursa este încărcată altfel decât printr-un script sau cadru din pagină (imagine, font, script injectat).' ),
		'host_undeclared'   => array( 'Terț nedeclarat, contactat fără consimțământ', 'Browserul a contactat un domeniu extern care nu apare nici în șabloanele de blocare, nici în lista terților permiși. Fie îl blocați (șablon nou), fie îl găzduiți local, fie îl treceți la terți permiși dacă este strict necesar.' ),
	);
}

/** Anunț în administrare cât timp există constatări nevăzute. */
add_action(
	'admin_notices',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ( isset( $_GET['page'], $_GET['tab'] ) && 'pdxc' === $_GET['page'] && 'audit' === $_GET['tab'] ) ) { // phpcs:ignore
			return;
		}
		$seen = (int) get_option( 'pdxc_audit_seen', 0 );
		$n    = 0;
		foreach ( pdxc_audit_findings() as $f ) {
			if ( 'high' === $f['sev'] && $f['first'] > $seen ) {
				$n++;
			}
		}
		if ( $n ) {
			printf( '<div class="notice notice-warning"><p><strong>ProDefence Consent:</strong> %d constatări noi la auditul de cookie-uri. <a href="%s">Vezi constatările</a></p></div>', (int) $n, esc_url( admin_url( 'options-general.php?page=pdxc&tab=audit' ) ) );
		}
	}
);
