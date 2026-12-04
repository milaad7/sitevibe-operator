<?php
/** Native WordPress editorial types without a standard editable REST route. @package SiteVibe */
namespace SiteVibe;
defined( 'ABSPATH' ) || exit;

function native_content_types() {
	$types = array();
	$rest_types = wp_list_pluck( content_controllers(), 'name' );
	foreach ( get_post_types( array( '_builtin' => false, 'show_ui' => true ), 'objects' ) as $type ) {
		if ( in_array( $type->name, $rest_types, true ) || ! current_user_can( $type->cap->edit_posts ) ) {
			continue;
		}
		// Types with a vendor controller can require vendor-specific persistence or permissions.
		$ordinary = ! $type->rest_controller_class || 'WP_REST_Posts_Controller' === $type->rest_controller_class;
		$editorial = ( $type->public || 'sv_project' === $type->name ) && post_type_supports( $type->name, 'title' );
		if ( apply_filters( 'sitevibe_native_editorial_type', $ordinary && $editorial, $type ) ) {
			$types[ $type->name ] = $type;
		}
	}
	return $types;
}

function editorial_post_type( $name ) {
	return in_array( $name, wp_list_pluck( content_controllers(), 'name' ), true ) || isset( native_content_types()[ $name ] );
}

function native_content_tools( $f ) {
	$type = array( 'type' => $f['text'] );
	$item = $type + array( 'id' => $f['id'] );
	$fields = array( 'title' => $f['text'], 'content' => $f['long'], 'excerpt' => $f['long'],
		'status' => array( 'type' => 'string', 'enum' => array( 'draft', 'pending', 'publish' ) ) );
	return array(
		'content_meta_read' => tool( 'Read editable registered scalar custom fields for an editorial item, including project service fields exposed by its provider.', array( 'id' => $f['id'] ), array( 'id' ) ),
		'content_meta_update' => tool( 'Update one registered field returned by content_meta_read.', array( 'id' => $f['id'], 'key' => $f['text'], 'value' => $f['long'] ), array( 'id', 'key', 'value' ), 'manage_options', true ),
		'custom_content_list' => tool( 'Find editable custom records by type, including drafts. Use content_types first.', $type + array( 'search' => $f['text'], 'page' => $f['id'] ), array( 'type' ) ),
		'custom_content_create' => tool( 'Create a custom editorial record such as a portfolio project using the type returned by content_types. Defaults to draft.', $type + $fields, array( 'type', 'title' ), 'manage_options', true ),
		'custom_content_update' => tool( 'Edit named fields of an existing custom editorial record.', $item + $fields, array( 'type', 'id' ), 'manage_options', true ),
		'custom_content_terms' => tool( 'Replace the assigned terms of one taxonomy for a custom editorial record. Supply existing integer term IDs.', $item + array( 'taxonomy' => $f['text'], 'term_ids' => array( 'type' => 'array', 'maxItems' => 80, 'uniqueItems' => true, 'items' => $f['id'] ) ), array( 'type', 'id', 'taxonomy', 'term_ids' ), 'manage_options', true ),
	);
}

function native_content_action( $name, $args ) {
	$type = native_content_types()[ $args['type'] ] ?? null;
	if ( ! $type ) {
		throw new \DomainException( 'Unknown or unsupported native editorial type. Read content_types and use its returned tool.' );
	}
	if ( 'custom_content_list' === $name ) {
		$posts = get_posts( array( 'post_type' => $type->name, 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 's' => $args['search'] ?? '', 'paged' => $args['page'] ?? 1, 'posts_per_page' => 10, 'orderby' => 'ID', 'order' => 'DESC' ) );
		$rows = array();
		foreach ( $posts as $post ) {
			if ( current_user_can( 'edit_post', $post->ID ) ) {
				$rows[] = array( 'id' => $post->ID, 'type' => $type->name, 'title' => $post->post_title, 'status' => $post->post_status );
			}
		}
		return $rows;
	}
	$id = $args['id'] ?? 0;
	if ( $id && ( get_post_type( $id ) !== $type->name || ! current_user_can( 'edit_post', $id ) ) ) {
		throw new \DomainException( 'Record does not belong to this type or is unavailable.' );
	}
	if ( 'custom_content_terms' === $name ) {
		$tax = get_taxonomy( $args['taxonomy'] );
		if ( ! $tax || ! $tax->show_ui || ! is_object_in_taxonomy( $type->name, $tax->name ) || ! current_user_can( $tax->cap->assign_terms ) ) {
			throw new \DomainException( 'Taxonomy unavailable for this record.' );
		}
		foreach ( $args['term_ids'] as $term ) {
			if ( ! is_int( $term ) || ! term_exists( $term, $tax->name ) || ! current_user_can( 'assign_term', $term ) ) {
				throw new \DomainException( 'Invalid or unavailable term ID.' );
			}
		}
		$result = wp_set_object_terms( $id, $args['term_ids'], $tax->name );
	} else {
		if ( ( ! $id && ! current_user_can( $type->cap->create_posts ) ) || ( 'publish' === ( $args['status'] ?? '' ) && ! current_user_can( $type->cap->publish_posts ) ) ) {
			throw new \DomainException( 'Missing creation or publishing capability.' );
		}
		$data = array();
		foreach ( array( 'title', 'content', 'excerpt', 'status' ) as $key ) {
			if ( isset( $args[ $key ] ) ) {
				$data[ 'post_' . $key ] = 'title' === $key ? sanitize_text_field( $args[ $key ] ) : wp_kses_post( $args[ $key ] );
			}
		}
		if ( ! $data || ( isset( $data['post_title'] ) && '' === trim( $data['post_title'] ) ) ) {
			throw new \DomainException( 'Supply editorial fields and a non-empty title when setting the title.' );
		}
		if ( $id ) {
			$result = wp_update_post( wp_slash( $data + array( 'ID' => $id ) ), true );
		} else {
			$result = wp_insert_post( wp_slash( $data + array( 'post_type' => $type->name, 'post_status' => 'draft' ) ), true );
			$id = $result;
		}
	}
	if ( is_wp_error( $result ) ) {
		throw new \DomainException( esc_html( $result->get_error_message() ) );
	}
	return array( 'id' => $id );
}
