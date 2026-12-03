<?php
/**
 * Runs when the plugin is deleted: remove everything it stored.
 *
 * Blocks and shortcodes already in posts are left alone; they are the site's
 * content, and they work again if the plugin is reinstalled.
 *
 * @package InstantQuoteCalculator
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove the plugin's options and transients from the current site.
 */
function iqcquote_uninstall_site() {
	delete_option( 'iqcquote_api_key' );
	delete_option( 'iqcquote_account' );

	delete_transient( 'iqcquote_calculators' );
	delete_transient( 'iqcquote_latest_leads' );

	// Per-user messages live for a minute at most, but one may be waiting for somebody right now.
	$user_ids = get_users(
		array(
			'capability' => 'edit_posts',
			'fields'     => 'ID',
		)
	);

	foreach ( $user_ids as $user_id ) {
		delete_transient( 'iqcquote_notice_' . (int) $user_id );
	}
}

if ( is_multisite() ) {
	$iqcquote_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $iqcquote_site_ids as $iqcquote_site_id ) {
		switch_to_blog( (int) $iqcquote_site_id );
		iqcquote_uninstall_site();
		restore_current_blog();
	}
} else {
	iqcquote_uninstall_site();
}
