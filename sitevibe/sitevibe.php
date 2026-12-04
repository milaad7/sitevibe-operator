<?php
/**
 * Plugin Name: SiteVibe Operator
 * Description: A self-hosted MCP endpoint for reviewed WordPress site operations.
 * Version: 0.6.1
 * Requires at least: 6.6
 * Requires PHP: 8.1
 * License: GPL-2.0-or-later
 * Domain Path: /languages
 * Text Domain: sitevibe
 * @package SiteVibe
 */

namespace SiteVibe;

defined( 'ABSPATH' ) || exit;

const VERSION = '0.6.1';

require_once __DIR__ . '/includes/taxonomies.php';
add_action( 'init', __NAMESPACE__ . '\\load_managed_taxonomies', 25 );

require_once __DIR__ . '/includes/tools.php';
require_once __DIR__ . '/includes/queue.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/server.php';
if ( is_admin() ) {
	require_once __DIR__ . '/includes/admin.php';
}

function record_incident( $operation, $error ) {
	$ref = wp_generate_uuid4();
	// Never store request bodies, provider exception messages, stack traces or tokens.
	update_option( 'sitevibe_last_incident', array( 'reference' => $ref, 'time_utc' => gmdate( 'c' ), 'operation' => sanitize_key( $operation ), 'exception' => get_class( $error ), 'file' => wp_basename( $error->getFile() ), 'line' => $error->getLine() ), false );
	return 'Integration error. Reference ' . $ref . '. Check SiteVibe in WordPress before retrying.';
}

register_activation_hook( __FILE__, __NAMESPACE__ . '\\install' );
add_action( 'rest_api_init', __NAMESPACE__ . '\\routes' );
add_action( 'admin_menu', __NAMESPACE__ . '\\menu' );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), static function ( $links ) {
	if ( current_user_can( 'manage_options' ) ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=sitevibe' ) ) . '">' . esc_html__( 'SiteVibe settings', 'sitevibe' ) . '</a>' );
	}
	return $links;
} );
add_action( 'admin_menu', static function () {
	if ( 'tools.php' === ( $GLOBALS['pagenow'] ?? '' ) && 'sitevibe' === sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ) && current_user_can( 'manage_options' ) ) {
		wp_safe_redirect( add_query_arg( 'svjob', absint( $_GET['svjob'] ?? 0 ), admin_url( 'admin.php?page=sitevibe' ) ) );
		exit;
	}
} );
add_action( 'admin_post_sitevibe_control', __NAMESPACE__ . '\\control' );
add_action( 'admin_post_sitevibe_authorize', __NAMESPACE__ . '\\authorize' );
add_action( 'admin_post_nopriv_sitevibe_authorize', 'auth_redirect' );
add_action( 'init', static function () {
	load_plugin_textdomain( 'sitevibe', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	register_post_type( 'sitevibe_note', array(
		'label' => __( 'Snippet drafts', 'sitevibe' ), 'public' => false, 'show_ui' => true,
		'show_in_menu' => false, 'map_meta_cap' => false,
		'capabilities' => array_fill_keys( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts', 'read' ), 'manage_options' ),
		'supports' => array( 'title', 'editor', 'revisions' ),
	) );
} );

