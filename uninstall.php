<?php
/** Remove SiteVibe-owned data when the administrator deletes the plugin. @package SiteVibe */
namespace SiteVibe;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

function uninstall_site() {
	global $wpdb;
	delete_metadata( 'user', 0, $wpdb->prefix . 'sitevibe_clients', '', true );
	delete_option( 'sitevibe_access' );
	delete_option( 'sitevibe_taxonomies' );
	delete_option( 'sitevibe_verified_client' );
	delete_option( 'sitevibe_last_incident' );
	delete_option( 'sitevibe_identity_read' );
	delete_metadata( 'user', 0, $wpdb->prefix . 'sitevibe_peers', '', true );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'sitevibe_jobs' ) );
	do {
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_type=%s LIMIT 100', $wpdb->posts, 'sitevibe_note' ) );
		foreach ( $ids as $id ) {
			if ( ! wp_delete_post( $id, true ) ) {
				return;
			}
		}
	} while ( count( $ids ) === 100 );
}

function uninstall_network() {
	$offset = 0;
	do {
		$sites = get_sites( array( 'fields' => 'ids', 'number' => 100, 'offset' => $offset ) );
		foreach ( $sites as $site_id ) {
			switch_to_blog( $site_id );
			uninstall_site();
			restore_current_blog();
		}
		$offset += count( $sites );
	} while ( count( $sites ) === 100 );
}
if ( is_multisite() ) {
	uninstall_network();
} else {
	uninstall_site();
}

