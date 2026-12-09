<?php
/**
 * Plugin Name:       ProDefence Consent
 * Description:       Consimțământ pentru cookie-uri (GDPR / ePrivacy) fără servicii terțe: banner RO/EN, Google Consent Mode v2, blocarea scripturilor până la accept, jurnal local verificabil, auditor local pentru cookie-uri și terți nedeclarați, politica de cookie-uri generată din inventar.
 * Version:           0.3.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            ProDefence
 * Author URI:        https://www.prodefence.ro
 * Update URI:        https://github.com/ProDefenceRO/pdx-consent
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PDXC_VERSION', '0.3.2' );
define( 'PDXC_DB_VERSION', '3' );
define( 'PDXC_FILE', __FILE__ );
define( 'PDXC_DIR', plugin_dir_path( __FILE__ ) );
define( 'PDXC_URL', plugin_dir_url( __FILE__ ) );
define( 'PDXC_COOKIE', 'pdx_consent' );

/** Categoriile de consimțământ, în ordinea afișării. „functional" este mereu activă. */
function pdxc_cats() {
	return array( 'functional', 'preferences', 'statistics', 'marketing' );
}

function pdxc_defaults() {
	return array(
		'policy_version'      => '1',
		'cookie_days'         => 180,
		'retention_months'    => 24,
		'blocking'            => 1,
		'floating_button'     => 1,
		'bg'                  => '#0B121B',
		'text'                => '#EEF4FA',
		'accent'              => '#16C1E9',
		'accent2'             => '#1159C3',
		'policy_url'          => array( 'ro' => '', 'en' => '' ),
		'title'               => array( 'ro' => '', 'en' => '' ),
		'message'             => array( 'ro' => '', 'en' => '' ),
		'delete_on_uninstall' => 0,
		'respect_gpc'         => 1,
		'audit_rate'          => 10,
		'audit_alert'         => 1,
		'checkpoint_mail'     => 1,
		'notify_email'        => '',
		'allowed_hosts'       => '',
		'credit'              => 0,
		'patterns'            => implode(
			"\n",
			array(
				'gtag/js?id=AW- | marketing',
				'googletagmanager.com | statistics',
				'google-analytics.com | statistics',
				'clarity.ms | statistics',
				'googleadservices.com | marketing',
				'doubleclick.net | marketing',
				'googlesyndication.com | marketing',
				'connect.facebook.net | marketing',
				'snap.licdn.com | marketing',
				'youtube.com/embed | marketing',
				'youtube-nocookie.com/embed | marketing',
				'player.vimeo.com | marketing',
				'google.com/maps/embed | marketing',
			)
		),
		'cookies'             => implode(
			"\n",
			array(
				'pdx_consent | Site | functional | 6 luni | Păstrează alegerea privind cookie-urile | 6 months | Stores your cookie choice',
				'pll_language | Polylang | functional | 1 an | Reține limba aleasă | 1 year | Remembers the selected language',
				'__cf_bm | Cloudflare | functional | 30 de minute | Protecție împotriva traficului automatizat | 30 minutes | Protection against automated traffic',
				'_ga | Google Analytics | statistics | 2 ani | Distinge vizitatorii, pentru statistici agregate | 2 years | Distinguishes visitors for aggregate statistics',
				'_ga_* | Google Analytics | statistics | 2 ani | Păstrează starea sesiunii | 2 years | Keeps session state',
				'_gcl_au | Google Ads | marketing | 3 luni | Măsoară conversiile campaniilor | 3 months | Measures campaign conversions',
			)
		),
	);
}

function pdxc_settings() {
	static $cache = null;
	if ( null === $cache ) {
		$saved = get_option( 'pdxc_settings', array() );
		$cache = array_merge( pdxc_defaults(), is_array( $saved ) ? $saved : array() );
		foreach ( array( 'policy_url', 'title', 'message' ) as $k ) {
			$cache[ $k ] = array_merge( array( 'ro' => '', 'en' => '' ), is_array( $cache[ $k ] ) ? $cache[ $k ] : array() );
		}
	}
	return $cache;
}

/** Limba paginii curente: Polylang dacă există, altfel limba WordPress. Doar „ro" sau „en". */
function pdxc_lang() {
	$lang = function_exists( 'pll_current_language' ) ? pll_current_language( 'slug' ) : '';
	if ( ! $lang ) {
		$lang = substr( determine_locale(), 0, 2 );
	}
	return 'ro' === $lang ? 'ro' : 'en';
}

function pdxc_texts( $lang ) {
	$t = array(
		'ro' => array(
			'title'       => 'Respectăm confidențialitatea dumneavoastră',
			'message'     => 'Folosim cookie-uri necesare pentru funcționarea site-ului. Doar cu acordul dumneavoastră folosim și cookie-uri de statistică și de marketing. Puteți schimba oricând alegerea.',
			'accept'      => 'Acceptă toate',
			'reject'      => 'Refuză',
			'customize'   => 'Preferințe',
			'save'        => 'Salvează alegerea',
			'policy'      => 'Politica de cookie-uri',
			'reopen'      => 'Setări cookie-uri',
			'always'      => 'mereu active',
			'consent_id'  => 'ID consimțământ',
			'placeholder' => 'Acest conținut vine de la un terț. Pentru a-l vedea, acceptați cookie-urile din categoria',
			'show'        => 'Acceptă și afișează',
			'th'          => array( 'Cookie', 'Serviciu', 'Durată', 'Scop' ),
			'cats'        => array(
				'functional'  => array( 'Strict necesare', 'Asigură funcționarea site-ului și păstrarea alegerii privind cookie-urile. Nu pot fi dezactivate.' ),
				'preferences' => array( 'Preferințe', 'Rețin opțiuni precum limba sau setările de afișare.' ),
				'statistics'  => array( 'Statistică', 'Ne ajută să înțelegem cum este folosit site-ul, prin măsurători agregate.' ),
				'marketing'   => array( 'Marketing', 'Folosite pentru măsurarea campaniilor și pentru conținut încărcat de la terți.' ),
			),
		),
		'en' => array(
			'title'       => 'We respect your privacy',
			'message'     => 'We use cookies that are necessary for the site to work. Only with your consent do we also use statistics and marketing cookies. You can change your choice at any time.',
			'accept'      => 'Accept all',
			'reject'      => 'Reject',
			'customize'   => 'Preferences',
			'save'        => 'Save choice',
			'policy'      => 'Cookie policy',
			'reopen'      => 'Cookie settings',
			'always'      => 'always active',
			'consent_id'  => 'Consent ID',
			'placeholder' => 'This content comes from a third party. To view it, accept cookies in the category',
			'show'        => 'Accept and show',
			'th'          => array( 'Cookie', 'Service', 'Duration', 'Purpose' ),
			'cats'        => array(
				'functional'  => array( 'Strictly necessary', 'Keep the site working and store your cookie choice. They cannot be switched off.' ),
				'preferences' => array( 'Preferences', 'Remember options such as language or display settings.' ),
				'statistics'  => array( 'Statistics', 'Help us understand how the site is used, through aggregate measurements.' ),
				'marketing'   => array( 'Marketing', 'Used to measure campaigns and for content loaded from third parties.' ),
			),
		),
	);
	$out = $t[ $lang ];
	$s   = pdxc_settings();
	foreach ( array( 'title', 'message' ) as $k ) {
		if ( '' !== trim( (string) $s[ $k ][ $lang ] ) ) {
			$out[ $k ] = $s[ $k ][ $lang ];
		}
	}
	return $out;
}

/** Desparte un text „a | b | c" pe rânduri în tablouri de câte $n coloane. Rândurile incomplete sau cu # sunt ignorate. */
function pdxc_parse_lines( $text, $n ) {
	$rows = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
		$line = trim( $line );
		if ( '' === $line || '#' === $line[0] ) {
			continue;
		}
		$cols = array_map( 'trim', explode( '|', $line ) );
		if ( count( $cols ) >= $n ) {
			$rows[] = array_slice( $cols, 0, $n );
		}
	}
	return $rows;
}

/** Șabloanele de blocare: [ [ 'fragment de URL', 'categorie' ], ... ] */
function pdxc_patterns() {
	$out = array();
	foreach ( pdxc_parse_lines( pdxc_settings()['patterns'], 2 ) as $r ) {
		if ( '' !== $r[0] && in_array( $r[1], pdxc_cats(), true ) && 'functional' !== $r[1] ) {
			$out[] = $r;
		}
	}
	return $out;
}

/** Inventarul de cookie-uri, grupat pe categorii. */
/**
 * Cookie-uri lăsate în browser de soluții de consimțământ folosite anterior pe site. Nu mai au niciun rol
 * și sunt șterse la încărcarea paginii. Lista se poate extinde cu filtrul `pdxc_legacy_cookies`.
 */
function pdxc_legacy_cookies() {
	$list = apply_filters( 'pdxc_legacy_cookies', array( 'cmplz_*' ) );
	return array_values( array_filter( array_map( 'strval', is_array( $list ) ? $list : array() ) ) );
}

function pdxc_cookies() {
	$out = array_fill_keys( pdxc_cats(), array() );
	foreach ( pdxc_parse_lines( pdxc_settings()['cookies'], 7 ) as $r ) {
		if ( isset( $out[ $r[2] ] ) ) {
			$out[ $r[2] ][] = array(
				'name'    => $r[0],
				'service' => $r[1],
				'ro'      => array( $r[3], $r[4] ),
				'en'      => array( $r[5], $r[6] ),
			);
		}
	}
	return $out;
}

require_once PDXC_DIR . 'includes/log.php';
require_once PDXC_DIR . 'includes/audit.php';
require_once PDXC_DIR . 'includes/registry.php';
require_once PDXC_DIR . 'includes/blocker.php';
require_once PDXC_DIR . 'includes/frontend.php';
require_once PDXC_DIR . 'includes/updater.php';
if ( is_admin() ) {
	require_once PDXC_DIR . 'includes/admin.php';
}

register_activation_hook( __FILE__, 'pdxc_install' );
register_deactivation_hook( __FILE__, 'pdxc_deactivate' );
add_action( 'plugins_loaded', 'pdxc_maybe_upgrade' );

function pdxc_maybe_upgrade() {
	if ( get_option( 'pdxc_db_version' ) !== PDXC_DB_VERSION ) {
		pdxc_install();
	}
}

function pdxc_deactivate() {
	wp_clear_scheduled_hook( 'pdxc_daily' );
	wp_clear_scheduled_hook( 'pdxc_weekly' );
}

/* Declarație pentru WP Consent API (folosită de Site Kit și de alte pluginuri). */
add_filter( 'wp_consent_api_registered_' . plugin_basename( __FILE__ ), '__return_true' );
add_filter( 'wp_get_consent_type', function () { return 'optin'; } );
