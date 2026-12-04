<?php
/** Editorial tools for posts, taxonomy terms and SEO fields. @package SiteVibe */
namespace SiteVibe;
defined( 'ABSPATH' ) || exit;

function editorial_tools( $f ) {
	$id = array( 'id' => $f['id'] );
	$tax = array( 'taxonomy' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,32}$' ) );
	$page = array( 'page' => $f['id'], 'search' => $f['text'] );
	$fields = array( 'name' => $f['text'], 'slug' => $f['text'], 'description' => $f['long'], 'parent' => array( 'type' => 'integer', 'minimum' => 0 ) );
	$managed = array( 'taxonomy' => array( 'type' => 'string', 'pattern' => '^sv_[a-z0-9_]{1,29}$' ), 'label' => $f['text'],
		'hierarchical' => array( 'type' => 'boolean' ), 'post_types' => array( 'type' => 'array', 'minItems' => 1, 'maxItems' => 16, 'uniqueItems' => true, 'items' => $tax['taxonomy'] ) );
	$tools = array(
		'taxonomies_list' => tool( 'Discover public taxonomy definitions, attached post types and SiteVibe ownership.' ),
		'taxonomy_create' => tool( 'Register a new persistent public taxonomy with a unique sv_ name.', $managed, array( 'taxonomy', 'label', 'post_types' ), 'manage_options', true ),
		'taxonomy_update' => tool( 'Change the label, hierarchy or object types of a SiteVibe-owned taxonomy. The taxonomy key is stable.', $managed, array( 'taxonomy' ), 'manage_options', true ),
		'terms_list' => tool( 'List or find terms in a public taxonomy. Ten per page, including empty terms.', $tax + $page, array( 'taxonomy' ) ),
		'terms_read' => tool( 'Read the saved term description including HTML, parent and archive link.', $tax + $id, array( 'taxonomy', 'id' ) ),
		'terms_create' => tool( 'Create a term in an existing public taxonomy.', $tax + $fields, array( 'taxonomy', 'name' ), 'manage_options', true ),
		'terms_update' => tool( 'Edit selected term fields, including the category description.', $tax + $id + $fields, array( 'taxonomy', 'id' ), 'manage_options', true ),
		'term_meta_read' => tool( 'Discover editable REST-registered scalar term fields with types and current values.', $tax + $id, array( 'taxonomy', 'id' ) ),
		'term_meta_update' => tool( 'Update one field returned by term_meta_read. Supply its value as text, including for numeric and boolean fields.', $tax + $id + array( 'key' => $f['text'], 'value' => $f['long'] ), array( 'taxonomy', 'id', 'key', 'value' ), 'manage_options', true ),
		'content_read' => tool( 'Read saved post/page body independently by POST ID, including drafts. Use outcome.result.id after applied, never the job ID. Continue with next_offset. Elementor layout and public page HTML are separate sources.', $id + array( 'offset' => array( 'type' => 'integer', 'minimum' => 0 ), 'length' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 12000 ) ), array( 'id' ), 'edit_posts' ),
		'html_audit' => tool( 'Inspect initial public HTML of a published post/page before JavaScript or clicks. Compare expected text and href destinations. Reports markup presence, not CSS visibility or indexing.', $id + array(
			'scope' => array( 'type' => 'string', 'enum' => array( 'document', 'main', 'article' ) ),
			'texts' => array( 'type' => 'array', 'maxItems' => 25, 'items' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 500 ) ),
			'links' => array( 'type' => 'array', 'maxItems' => 25, 'items' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 2000 ) ),
		), array( 'id' ), 'edit_posts' ),
	);
	if ( taxonomy_exists( 'product_cat' ) ) {
		$tools['product_categories_list'] = tool( 'List or search WooCommerce product categories, including empty ones. Ten per page.', $page, array(), 'manage_product_terms' );
		$tools['product_categories_read'] = tool( 'Read the WooCommerce category body, name, parent and archive URL by term ID.', $id, array( 'id' ), 'manage_product_terms' );
		$tools['product_categories_update'] = tool( 'Change selected WooCommerce category fields. Supply description for the category body.', $id + $fields, array( 'id' ), 'manage_product_terms', true );
	}
	if ( class_exists( 'WPSEO_Meta' ) && class_exists( 'WPSEO_Taxonomy_Meta' ) ) {
		$target = $id + array( 'target' => array( 'type' => 'string', 'enum' => array( 'post', 'term' ) ) ) + $tax;
		$tools['yoast_seo_read'] = tool( 'Read stored Yoast title, meta description and focus keyphrase overrides. For terms include taxonomy.', $target, array( 'id', 'target' ) );
		$tools['yoast_seo_update'] = tool( 'Update one Yoast override. An empty value clears it. For terms include taxonomy.', $target + array( 'field' => array( 'type' => 'string', 'enum' => array( 'title', 'description', 'focus_keyphrase' ) ), 'value' => $f['text'] ), array( 'id', 'target', 'field', 'value' ), 'manage_options', true );
	}
	foreach ( $tools as &$definition ) {
		$definition['editorial'] = true;
	}
	return $tools;
}

function editorial_term( $args ) {
	$tax = get_taxonomy( $args['taxonomy'] ?? '' );
	$term = $tax ? get_term( $args['id'], $tax->name ) : null;
	if ( ! $tax || ! $tax->public || ! $term instanceof \WP_Term || ! current_user_can( 'edit_term', $term->term_id ) ) {
		throw new \DomainException( 'An editable term in the specified public taxonomy is required.' );
	}
	return $term;
}

function term_details( $term ) {
	$url = get_term_link( $term );
	return array( 'id' => $term->term_id, 'taxonomy' => $term->taxonomy, 'term_taxonomy_id' => $term->term_taxonomy_id, 'name' => $term->name,
		'slug' => $term->slug, 'parent' => $term->parent, 'count' => $term->count, 'description' => $term->description, 'link' => is_wp_error( $url ) ? null : $url );
}

function term_action( $name, $args ) {
	$taxonomy = $args['taxonomy'];
	$tax = get_taxonomy( $taxonomy );
	if ( ! $tax || ! $tax->public || ! current_user_can( $tax->cap->edit_terms ) ) {
		throw new \DomainException( 'Public taxonomy and permission to edit terms required.' );
	}
	if ( 'terms_list' === $name ) {
		$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false, 'number' => 10, 'offset' => 10 * ( ( $args['page'] ?? 1 ) - 1 ), 'search' => $args['search'] ?? '', 'orderby' => 'term_id' ) );
		if ( is_wp_error( $terms ) ) {
			throw new \DomainException( 'WordPress could not list terms.' );
		}
		return array_map( static fn( $t ) => array( 'id' => $t->term_id, 'name' => $t->name, 'slug' => $t->slug, 'parent' => $t->parent ), $terms );
	}
	$term = 'terms_create' === $name ? null : editorial_term( $args );
	if ( 'terms_read' === $name ) {
		return term_details( $term );
	}
	unset( $args['taxonomy'], $args['id'] );
	$parent = $args['parent'] ?? 0;
	$cycle = $parent && $term && ( $term->term_id === $parent || term_is_ancestor_of( $term, $parent, $taxonomy ) );
	if ( ! $args || $cycle || ( $parent && ( ! $tax->hierarchical || ! term_exists( $parent, $taxonomy ) ) ) ) {
		throw new \DomainException( 'Supply changed fields and a valid parent outside the term subtree.' );
	}
	if ( isset( $args['description'] ) ) {
		$args['description'] = wp_kses_post( $args['description'] );
	}
	$args = wp_slash( $args );
	$result = $term ? wp_update_term( $term->term_id, $taxonomy, $args ) : wp_insert_term( $args['name'], $taxonomy, $args );
	if ( is_wp_error( $result ) ) {
		throw new \DomainException( wp_strip_all_tags( $result->get_error_message() ) );
	}
	return array( 'id' => (int) $result['term_id'] );
}

function term_meta_action( $name, $args ) {
	$term = editorial_term( $args );
	return editorial_meta_action( $name, 'term', $term->taxonomy, $term->term_id, $args );
}

function editorial_meta_action( $name, $kind, $subtype, $id, $args ) {
	$api = 'post' === $kind ? new \WP_REST_Post_Meta_Fields( $subtype ) : new \WP_REST_Term_Meta_Fields( $subtype );
	$fields = array();
	foreach ( $api->get_field_schema()['properties'] as $key => $schema ) {
		if ( in_array( $schema['type'], array( 'boolean', 'integer', 'number', 'string' ), true ) && ! is_protected_meta( $key, $kind ) && current_user_can( 'edit_' . $kind . '_meta', $id, $key ) ) {
			$fields[ $key ] = $schema;
		}
	}
	if ( str_ends_with( $name, '_read' ) ) {
		$values = $api->get_value( $id, new \WP_REST_Request() );
		$result = array();
		foreach ( $fields as $key => $schema ) {
			$result[ $key ] = array( 'type' => $schema['type'], 'value' => $values[ $key ] ?? null );
		}
		return array( 'id' => $id, 'fields' => (object) $result );
	}
	$key = $args['key'];
	if ( ! isset( $fields[ $key ] ) || true !== rest_validate_value_from_schema( $args['value'], $fields[ $key ], $key ) ) {
		throw new \DomainException( 'Unknown field, missing permission or invalid value. Read the available metadata fields first.' );
	}
	$value = rest_sanitize_value_from_schema( $args['value'], $fields[ $key ], $key );
	if ( is_wp_error( $value ) || is_wp_error( $api->update_value( array( $key => $value ), $id ) ) ) {
		throw new \DomainException( 'WordPress rejected the metadata update.' );
	}
	return array( 'id' => $id );
}

function yoast_action( $name, $args ) {
	$id = $args['id'];
	$is_term = 'term' === $args['target'];
	if ( $is_term ) {
		$term = editorial_term( $args );
	} elseif ( isset( $args['taxonomy'] ) || ( 'product' !== get_post_type( $id ) && ! editorial_post_type( get_post_type( $id ) ) ) || ! current_user_can( 'edit_post', $id ) ) {
		throw new \DomainException( 'Choose an editable post, page, product or a term with its taxonomy.' );
	}
	$map = array( 'title' => 'title', 'description' => $is_term ? 'desc' : 'metadesc', 'focus_keyphrase' => 'focuskw' );
	$get = static fn( $key ) => $is_term ? \WPSEO_Taxonomy_Meta::get_term_meta( $id, $args['taxonomy'], $key ) : \WPSEO_Meta::get_value( $key, $id );
	if ( 'yoast_seo_read' === $name ) {
		return array( 'id' => $id ) + array_map( $get, $map );
	}
	$key = $map[ $args['field'] ];
	$value = sanitize_text_field( $args['value'] );
	if ( $is_term ) {
		$meta = \WPSEO_Taxonomy_Meta::get_term_meta( $id, $term->taxonomy );
		$meta[ 'wpseo_' . $key ] = $value;
		\WPSEO_Taxonomy_Meta::set_values( $id, $term->taxonomy, $meta );
		$watcher = \Yoast\WP\SEO\Integrations\Watchers\Indexable_Term_Watcher::class;
		if ( function_exists( 'YoastSEO' ) && class_exists( $watcher ) ) {
			YoastSEO()->classes->get( $watcher )->build_indexable( $id );
		}
	} else {
		\WPSEO_Meta::set_value( $key, $value, $id );
	}
	if ( (string) $get( $key ) !== $value ) {
		throw new \DomainException( 'Yoast did not retain the supplied value. Read the field again.' );
	}
	return array( 'id' => $id );
}

function editorial_action( $name, $args ) {
	if ( str_starts_with( $name, 'product_categories_' ) ) {
		$name = str_replace( 'product_categories_', 'terms_', $name );
		$args['taxonomy'] = 'product_cat';
	}
	if ( str_starts_with( $name, 'terms_' ) ) {
		return term_action( $name, $args );
	}
	if ( str_starts_with( $name, 'taxonom' ) ) {
		return taxonomy_definition( $name, $args );
	}
	if ( str_starts_with( $name, 'term_meta_' ) ) {
		return term_meta_action( $name, $args );
	}
	if ( str_starts_with( $name, 'yoast_seo_' ) ) {
		return yoast_action( $name, $args );
	}
	$post = get_post( $args['id'] );
	if ( ! $post || ! editorial_post_type( $post->post_type ) || ! current_user_can( 'edit_post', $post->ID ) ) {
		throw new \DomainException( 'An editable post or page ID is required. Use outcome.result.id from the applied job.' );
	}
	if ( 'html_audit' === $name ) {
		require_once __DIR__ . '/html-audit.php';
		return audit_public_post( $post, $args );
	}
	$assigned = array();
	foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $tax ) {
		if ( $tax->show_ui && current_user_can( $tax->cap->assign_terms ) ) {
			$ids = wp_get_object_terms( $post->ID, $tax->name, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $ids ) ) {
				$assigned[ $tax->name ] = $ids;
			}
		}
	}
	$offset = $args['offset'] ?? 0;
	$length = $args['length'] ?? 6000;
	$total = mb_strlen( $post->post_content, 'UTF-8' );
	return array( 'id' => $post->ID, 'type' => $post->post_type, 'title' => $post->post_title, 'status' => $post->post_status, 'modified_gmt' => $post->post_modified_gmt,
		'offset' => $offset, 'total_characters' => $total, 'excerpt' => $post->post_excerpt, 'terms' => $assigned, 'next_offset' => $offset < $total - $length ? $offset + $length : null,
		'content' => mb_substr( $post->post_content, $offset, $length, 'UTF-8' ) );
}
