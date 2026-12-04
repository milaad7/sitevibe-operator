<?php
/** Persistent, site-owned taxonomy definitions. @package SiteVibe */
namespace SiteVibe;
defined( 'ABSPATH' ) || exit;

function load_managed_taxonomies() {
	foreach ( get_option( 'sitevibe_taxonomies', array() ) as $slug => $definition ) {
		if ( ! taxonomy_exists( $slug ) ) {
			register_managed_taxonomy( $slug, $definition );
		}
	}
}

function register_managed_taxonomy( $slug, $definition ) {
	return register_taxonomy( $slug, $definition['post_types'], array(
		'label' => $definition['label'], 'hierarchical' => $definition['hierarchical'],
		'public' => true, 'show_in_rest' => true, 'rewrite' => false,
	) );
}

function taxonomy_definition( $name, $args ) {
	$registry = get_option( 'sitevibe_taxonomies', array() );
	if ( 'taxonomies_list' === $name ) {
		$result = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
			$result[] = array( 'taxonomy' => $tax->name, 'label' => $tax->label, 'hierarchical' => $tax->hierarchical, 'post_types' => $tax->object_type, 'managed' => isset( $registry[ $tax->name ] ) );
		}
		return $result;
	}
	$slug = $args['taxonomy'];
	$create = 'taxonomy_create' === $name;
	if ( $create ? ( taxonomy_exists( $slug ) || isset( $registry[ $slug ] ) ) : ! isset( $registry[ $slug ] ) ) {
		throw new \DomainException( 'Use a new sv_ name for creation or a SiteVibe-managed definition for updates.' );
	}
	unset( $args['taxonomy'] );
	if ( ! $args ) {
		throw new \DomainException( 'Supply a changed definition field.' );
	}
	$definition = $args + ( $registry[ $slug ] ?? array( 'hierarchical' => false ) );
	$definition['label'] = sanitize_text_field( $definition['label'] );
	if ( '' === $definition['label'] || array_diff( $definition['post_types'], get_post_types( array( 'public' => true ) ) ) ) {
		throw new \DomainException( 'Supply a label and installed public object types.' );
	}
	// Compare the old registry in the write itself so two approvals cannot discard each other's changes.
	$next = $registry;
	$next[ $slug ] = $definition;
	if ( $next !== $registry ) {
		if ( ! $registry && add_option( 'sitevibe_taxonomies', $next, '', false ) ) {
			// First definition.
		} else {
			global $wpdb;
			$saved = $wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $next ) ), array( 'option_name' => 'sitevibe_taxonomies', 'option_value' => maybe_serialize( $registry ) ) );
			if ( 1 !== $saved ) {
				throw new \DomainException( 'Taxonomy registry changed or could not be saved. Read it and retry.' );
			}
			wp_cache_delete( 'sitevibe_taxonomies', 'options' );
		}
	}
	register_managed_taxonomy( $slug, $definition );
	return array( 'taxonomy' => $slug );
}
