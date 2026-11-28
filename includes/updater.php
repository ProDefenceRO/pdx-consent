<?php
/**
 * Actualizări din depozitul public GitHub al ProDefence (ProDefenceRO/pdx-consent), fără wordpress.org.
 * Nu este nevoie de nicio configurare. Singura cerere externă a pluginului este verificarea versiunii
 * la api.github.com, făcută de server (nu de vizitatori), cel mult o dată la 6 ore.
 *
 * Opțional, în wp-config.php:
 *   define( 'PDXC_GITHUB_REPO', 'cont/alt-depozit' );   // o copie proprie a pluginului
 *   define( 'PDXC_GITHUB_TOKEN', 'github_pat_...' );    // doar pentru un depozit privat (Contents: Read-only)
 *   define( 'PDXC_GITHUB_REPO', '' );                   // oprește complet verificarea de versiuni
 *
 * O versiune nouă = un „Release" pe GitHub cu eticheta vX.Y.Z; arhiva pdx-consent.zip este atașată automat.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'PDXC_GITHUB_REPO' ) ) {
	define( 'PDXC_GITHUB_REPO', 'ProDefenceRO/pdx-consent' );
}

function pdxc_gh_headers( $accept ) {
	$h = array(
		'Accept'               => $accept,
		'User-Agent'           => 'pdx-consent/' . PDXC_VERSION,
		'X-GitHub-Api-Version' => '2022-11-28',
	);
	if ( defined( 'PDXC_GITHUB_TOKEN' ) && PDXC_GITHUB_TOKEN ) {
		$h['Authorization'] = 'Bearer ' . PDXC_GITHUB_TOKEN;
	}
	return $h;
}

function pdxc_gh_asset_prefix() {
	return 'https://api.github.com/repos/' . PDXC_GITHUB_REPO . '/releases/assets/';
}

function pdxc_gh_latest() {
	$cached = get_site_transient( 'pdxc_gh_latest' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$data = array();
	$res  = wp_remote_get( 'https://api.github.com/repos/' . PDXC_GITHUB_REPO . '/releases/latest', array( 'timeout' => 10, 'headers' => pdxc_gh_headers( 'application/vnd.github+json' ) ) );
	if ( ! is_wp_error( $res ) && 200 === wp_remote_retrieve_response_code( $res ) ) {
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! empty( $json['tag_name'] ) && ! empty( $json['assets'] ) ) {
			foreach ( $json['assets'] as $a ) {
				if ( isset( $a['name'], $a['url'] ) && '.zip' === substr( $a['name'], -4 ) && 0 === strpos( $a['url'], pdxc_gh_asset_prefix() ) ) {
					$data = array(
						'version' => ltrim( $json['tag_name'], 'vV' ),
						'package' => $a['url'],
						'url'     => isset( $json['html_url'] ) ? $json['html_url'] : '',
					);
					break;
				}
			}
		}
	}
	// Și un răspuns gol se memorează, ca un GitHub indisponibil să nu încetinească wp-admin.
	set_site_transient( 'pdxc_gh_latest', $data, $data ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
	return $data;
}

/* WordPress cheamă acest filtru pentru pluginurile cu „Update URI" pe github.com și compară singur versiunile. */
add_filter(
	'update_plugins_github.com',
	function ( $update, $plugin_data, $plugin_file ) {
		if ( plugin_basename( PDXC_FILE ) !== $plugin_file || ! PDXC_GITHUB_REPO ) {
			return $update;
		}
		$rel = pdxc_gh_latest();
		if ( ! $rel ) {
			return $update;
		}
		return array(
			'id'      => $plugin_data['UpdateURI'],
			'slug'    => dirname( $plugin_file ),
			'version' => $rel['version'],
			'url'     => $rel['url'],
			'package' => $rel['package'],
		);
	},
	10,
	3
);

/*
 * Descărcarea arhivei: GitHub răspunde cu o redirecționare spre o adresă semnată, valabilă scurt timp.
 * Tokenul se trimite doar către api.github.com, nu și către adresa de redirecționare.
 */
add_filter(
	'upgrader_pre_download',
	function ( $reply, $package ) {
		if ( ! PDXC_GITHUB_REPO || ! is_string( $package ) || 0 !== strpos( $package, pdxc_gh_asset_prefix() ) ) {
			return $reply;
		}
		$res = wp_remote_get( $package, array( 'timeout' => 20, 'redirection' => 0, 'headers' => pdxc_gh_headers( 'application/octet-stream' ) ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = wp_remote_retrieve_response_code( $res );
		$loc  = wp_remote_retrieve_header( $res, 'location' );
		if ( $code >= 300 && $code < 400 && $loc ) {
			return download_url( $loc, 120 );
		}
		if ( 200 === $code ) {
			$tmp = wp_tempnam( 'pdx-consent.zip' );
			if ( $tmp && false !== file_put_contents( $tmp, wp_remote_retrieve_body( $res ) ) ) { // phpcs:ignore
				return $tmp;
			}
		}
		return new WP_Error( 'pdxc_download', 'Arhiva pluginului nu a putut fi descărcată din GitHub (HTTP ' . (int) $code . ').' );
	},
	10,
	2
);

add_action(
	'upgrader_process_complete',
	function () {
		delete_site_transient( 'pdxc_gh_latest' );
	}
);
