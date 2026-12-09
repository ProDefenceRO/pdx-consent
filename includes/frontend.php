<?php
/** Partea publică: starea implicită Consent Mode v2, configurarea bannerului, shortcoduri. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Primul lucru din <head>: starea implicită „refuzat" pentru Consent Mode v2 și, dacă există
 * deja o alegere salvată, actualizarea ei, sincron, înaintea oricărei etichete Google.
 */
add_action( 'wp_head', 'pdxc_head', -9999 );

function pdxc_head() {
	if ( is_customize_preview() ) {
		return;
	}
	$s       = pdxc_settings();
	$lang    = pdxc_lang();
	$cookies = array();
	foreach ( pdxc_cookies() as $cat => $rows ) {
		$cookies[ $cat ] = wp_list_pluck( $rows, 'name' );
	}
	$policy = $s['policy_url'][ $lang ];
	$cfg    = array(
		'name'     => PDXC_COOKIE,
		'v'        => (string) $s['policy_version'],
		'days'     => max( 1, (int) $s['cookie_days'] ),
		'lang'     => $lang,
		'rest'     => esc_url_raw( rest_url( 'pdxc/v1/consent' ) ),
		'policy'   => $policy ? esc_url_raw( $policy ) : '',
		'floating' => (bool) $s['floating_button'],
		'gpc'      => (bool) $s['respect_gpc'],
		'credit'   => (bool) $s['credit'],
		// Auditul rulează doar pentru vizitatori neautentificați, pe un eșantion de afișări.
		'audit'    => is_user_logged_in() ? 0 : (int) $s['audit_rate'],
		'auditUrl' => esc_url_raw( rest_url( 'pdxc/v1/audit' ) ),
		'colors'   => array( $s['bg'], $s['text'], $s['accent'], $s['accent2'] ),
		'cats'     => array_slice( pdxc_cats(), 1 ),
		'cookies'  => $cookies,
		'legacy'   => pdxc_legacy_cookies(),
		't'        => pdxc_texts( $lang ),
	);
	echo "\n<script data-pdxc-skip data-cfasync=\"false\">window.pdxcConfig=" . wp_json_encode( $cfg ) . ';' . file_get_contents( PDXC_DIR . 'assets/boot.js' ) . "</script>\n"; // phpcs:ignore
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( is_customize_preview() ) {
			return;
		}
		wp_enqueue_style( 'pdxc', PDXC_URL . 'assets/pdx-consent.css', array(), PDXC_VERSION );
		wp_enqueue_script( 'pdxc', PDXC_URL . 'assets/pdx-consent.js', array(), PDXC_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
	}
);

/** [pdx_cookie_table]: tabelele de cookie-uri pe categorii, din inventarul din setări. */
add_shortcode(
	'pdx_cookie_table',
	function () {
		$lang = pdxc_lang();
		$t    = pdxc_texts( $lang );
		$html = '<div class="pdxc-policy">';
		foreach ( pdxc_cookies() as $cat => $rows ) {
			if ( ! $rows ) {
				continue;
			}
			$html .= '<h3>' . esc_html( $t['cats'][ $cat ][0] ) . '</h3><p>' . esc_html( $t['cats'][ $cat ][1] ) . '</p>';
			$html .= '<table class="pdxc-table"><thead><tr>';
			foreach ( $t['th'] as $th ) {
				$html .= '<th scope="col">' . esc_html( $th ) . '</th>';
			}
			$html .= '</tr></thead><tbody>';
			foreach ( $rows as $r ) {
				$cells = array( $r['name'], $r['service'], $r[ $lang ][0], $r[ $lang ][1] );
				$html .= '<tr>';
				foreach ( $cells as $i => $c ) {
					$html .= '<td data-label="' . esc_attr( $t['th'][ $i ] ) . '">' . ( 0 === $i ? '<code>' . esc_html( $c ) . '</code>' : esc_html( $c ) ) . '</td>';
				}
				$html .= '</tr>';
			}
			$html .= '</tbody></table>';
		}
		return $html . '</div>';
	}
);

/** [pdx_consent_button]: buton care redeschide preferințele (retragerea consimțământului). */
add_shortcode(
	'pdx_consent_button',
	function ( $atts ) {
		$atts = shortcode_atts( array( 'label' => '' ), $atts );
		$t    = pdxc_texts( pdxc_lang() );
		return '<button type="button" class="pdxc-open pdxc-inline-btn">' . esc_html( $atts['label'] ? $atts['label'] : $t['reopen'] ) . '</button>';
	}
);

/** Text sugerat pentru politica de confidențialitate (Setări > Confidențialitate > Ghid). */
add_action(
	'admin_init',
	function () {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				'ProDefence Consent',
				'<p>Alegerea privind cookie-urile este păstrată în browser, în cookie-ul <code>pdx_consent</code>, și într-un jurnal local al site-ului, ca dovadă a consimțământului: identificator aleatoriu, data, versiunea politicii, categoriile alese, limba și o amprentă criptografică a adresei IP trunchiate. Adresa IP nu este păstrată în clar, iar datele nu sunt transmise către terți. Pentru verificarea conformității, o parte dintre afișările de pagină raportează către acest site numele domeniilor externe contactate; se păstrează doar constatări agregate, fără date despre vizitator.</p>'
			);
		}
	}
);
