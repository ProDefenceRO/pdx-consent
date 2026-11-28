<?php
/**
 * Blocarea scripturilor și a cadrelor terțe până la consimțământ.
 *
 * Pagina HTML este rescrisă la fel pentru toți vizitatorii (deci rămâne compatibilă cu orice cache):
 * scripturile care se potrivesc cu un șablon devin type="text/plain", iar pdx-consent.js le
 * repornește în browser doar pentru categoriile acceptate.
 *
 * Marcare manuală, fără șabloane:
 *   <script type="text/plain" data-pdxc-cat="statistics" data-pdxc-src="https://..."></script>
 *   <iframe data-pdxc-cat="marketing" data-pdxc-src="https://..."></iframe>
 * Un script care nu trebuie atins niciodată primește atributul data-pdxc-skip.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'template_redirect',
	function () {
		if ( ! pdxc_settings()['blocking'] || is_feed() || is_robots() || is_customize_preview() || wp_doing_ajax() ) {
			return;
		}
		ob_start( 'pdxc_buffer' );
	},
	0
);

function pdxc_buffer( $html ) {
	if ( strlen( $html ) < 200 || false === stripos( $html, '<html' ) || ! pdxc_patterns() ) {
		return $html;
	}
	$out = preg_replace_callback( '#<script\b([^>]*)>(.*?)</script>#is', 'pdxc_rewrite_script', $html );
	if ( null === $out ) {
		return $html;
	}
	$out2 = preg_replace_callback( '#<iframe\b([^>]*)>#i', 'pdxc_rewrite_iframe', $out );
	return null === $out2 ? $out : $out2;
}

function pdxc_match( $haystack ) {
	foreach ( pdxc_patterns() as $p ) {
		if ( false !== stripos( $haystack, $p[0] ) ) {
			return $p[1];
		}
	}
	return '';
}

function pdxc_attr( $attrs, $name ) {
	if ( preg_match( '/(?<![\w-])' . preg_quote( $name, '/' ) . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $attrs, $m ) ) {
		return html_entity_decode( end( $m ), ENT_QUOTES );
	}
	return null;
}

function pdxc_rewrite_script( $m ) {
	$attrs = $m[1];
	$body  = $m[2];
	if ( false !== stripos( $attrs, 'data-pdxc-' ) ) {
		return $m[0];
	}
	$type = pdxc_attr( $attrs, 'type' );
	if ( null !== $type && ! in_array( strtolower( trim( $type ) ), array( '', 'text/javascript', 'application/javascript', 'module' ), true ) ) {
		return $m[0];
	}
	$src = pdxc_attr( $attrs, 'src' );
	$cat = pdxc_match( null !== $src ? $src : $body );
	if ( ! $cat ) {
		return $m[0];
	}
	$attrs = preg_replace( '/(?<![\w-])type\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $attrs );
	$attrs = preg_replace( '/(?<![\w-])src(\s*=)/i', 'data-pdxc-src$1', $attrs );
	$extra = ' type="text/plain" data-pdxc-cat="' . esc_attr( $cat ) . '"';
	if ( null !== $type && 'module' === strtolower( trim( $type ) ) ) {
		$extra .= ' data-pdxc-type="module"';
	}
	return '<script' . $extra . rtrim( $attrs ) . '>' . $body . '</script>';
}

function pdxc_rewrite_iframe( $m ) {
	$attrs = $m[1];
	if ( false !== stripos( $attrs, 'data-pdxc-' ) ) {
		return $m[0];
	}
	$src = pdxc_attr( $attrs, 'src' );
	$cat = null !== $src ? pdxc_match( $src ) : '';
	if ( ! $cat ) {
		return $m[0];
	}
	$attrs = preg_replace( '/(?<![\w-])src(\s*=)/i', 'data-pdxc-src$1', $attrs );
	return '<iframe data-pdxc-cat="' . esc_attr( $cat ) . '"' . $attrs . '>';
}
