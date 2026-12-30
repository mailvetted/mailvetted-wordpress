<?php
/**
 * Removes the plugin's options and cached results.
 *
 * @package Mailvetted
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'mailvetted_settings' );
delete_option( 'mailvetted_stats' );
delete_transient( 'mailvetted_account' );

global $wpdb;
// Cached results are transients named mailvetted_<hash>; remove them in one query.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_mailvetted_' ) . '%', $wpdb->esc_like( '_transient_timeout_mailvetted_' ) . '%' ) );
