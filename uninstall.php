<?php
/** Dezinstalare: datele se șterg doar dacă s-a cerut explicit din setări (jurnalul este o dovadă). */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$pdxc = get_option( 'pdxc_settings', array() );
if ( ! empty( $pdxc['delete_on_uninstall'] ) ) {
	global $wpdb;
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}pdxc_log" ); // phpcs:ignore
	delete_option( 'pdxc_settings' );
	delete_option( 'pdxc_db_version' );
	delete_option( 'pdxc_audit' );
	delete_option( 'pdxc_registration' );
	delete_option( 'pdxc_audit_seen' );
	delete_site_transient( 'pdxc_gh_latest' );
}
