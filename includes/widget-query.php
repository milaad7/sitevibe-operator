<?php
/** Edit native Elementor query controls on existing widgets. @package SiteVibe */
namespace SiteVibe;
defined( 'ABSPATH' ) || exit;

function widget_query_tools( $fields ) {
	$id = array( 'id' => $fields['id'] );
	return array(
		'elementor_queries_read' => tool( 'Find existing Posts, Portfolio, Loop Grid and Loop Carousel widgets with supported query controls. Returns widget IDs, settings and allowed changes. For initial HTML use html_audit.', $id, array( 'id' ), 'edit_posts' ),
		'elementor_query_update' => tool( 'Edit one discovered widget query in its existing document. Use include_terms to replace its included term filter with WordPress term IDs (empty to clear). Other include modes are preserved.', $id + array(
			'widget_id' => $fields['text'], 'order' => array( 'type' => 'string', 'enum' => array( 'asc', 'desc' ) ), 'orderby' => $fields['text'],
			'include_terms' => array( 'type' => 'array', 'maxItems' => 50, 'uniqueItems' => true, 'items' => $fields['id'] ),
		), array( 'id', 'widget_id' ), 'edit_posts', true ),
	);
}

function widget_query_action( $name, $args ) {
	$id = $args['id'];
	$type = get_post_type( $id );
	if ( ! in_array( $type, array( 'post', 'page', 'elementor_library' ), true ) || ! current_user_can( 'edit_post', $id ) || ( 'elementor_library' === $type && ! current_user_can( 'edit_theme_options' ) ) ) {
		throw new \DomainException( 'An editable Elementor post, page or template is required.' );
	}
	$doc = \Elementor\Plugin::$instance->documents->get( $id );
	if ( ! $doc || ! $doc->is_built_with_elementor() || ! $doc->is_editable_by_current_user() ) {
		throw new \DomainException( 'Elementor cannot edit this document.' );
	}
	$nodes = $doc->get_elements_data() ?: array();
	$result = array();
	$matches = 0;
	walk_query_widgets( $nodes, $args, $result, $matches );
	if ( 'elementor_queries_read' === $name ) {
		return array( 'id' => $id, 'widgets' => $result, 'layout_hash' => hash( 'sha256', wp_json_encode( $nodes ) ) );
	}
	if ( 1 !== $matches || ! $doc->save( array( 'elements' => $nodes ) ) ) {
		throw new \DomainException( 'Choose one existing query widget returned by elementor_queries_read. Elementor could not save the change.' );
	}
	return array( 'id' => $id, 'updated_widget' => $args['widget_id'] );
}

function walk_query_widgets( &$nodes, $args, &$result, &$matches ) {
	foreach ( $nodes as &$node ) {
		if ( ! empty( $node['elements'] ) ) {
			walk_query_widgets( $node['elements'], $args, $result, $matches );
		}
		if ( ! in_array( $node['widgetType'] ?? '', array( 'posts', 'portfolio', 'loop-grid', 'loop-carousel' ), true ) ) {
			continue;
		}
		$widget = \Elementor\Plugin::$instance->elements_manager->create_element_instance( $node );
		if ( ! $widget ) {
			continue;
		}
		$prefix = 'portfolio' === $node['widgetType'] ? 'posts_' : $widget->get_query_name() . '_';
		$controls = $widget->get_controls();
		$allowed = array();
		$current = array();
		$source = $widget->get_settings( $prefix . 'post_type' );
		if ( ! is_string( $source ) || ! in_array( $source, get_post_types( array( 'public' => true ) ), true ) ) {
			continue;
		}
		// Front-end and REST requests often receive trimmed control definitions without editor labels/options.
		$native = array( 'order' => array( 'asc', 'desc' ), 'orderby' => array( 'post_date', 'post_title', 'menu_order', 'modified', 'comment_count', 'rand' ) );
		foreach ( $native as $field => $choices ) {
			$control = $controls[ $prefix . $field ] ?? array();
			if ( 'select' === ( $control['type'] ?? '' ) ) {
				$allowed[ $field ] = isset( $control['options'] ) ? array_values( array_intersect( $choices, array_keys( $control['options'] ) ) ) : $choices;
				$current[ $field ] = $widget->get_settings( $prefix . $field );
			}
		}
		if ( isset( $controls[ $prefix . 'include_term_ids' ], $controls[ $prefix . 'include' ] ) ) {
			$allowed['include_terms'] = get_object_taxonomies( $source );
			$current['include_terms'] = array();
			if ( in_array( 'terms', (array) $widget->get_settings( $prefix . 'include' ), true ) ) {
				foreach ( (array) $widget->get_settings( $prefix . 'include_term_ids' ) as $tt_id ) {
					$term = get_term_by( 'term_taxonomy_id', $tt_id );
					if ( $term ) {
						$current['include_terms'][] = $term->term_id;
					}
				}
			}
		}
		$result[] = array( 'widget_id' => $node['id'], 'widget' => $node['widgetType'], 'post_type' => $source, 'current' => $current, 'allowed' => $allowed );
		if ( ( $args['widget_id'] ?? null ) !== $node['id'] ) {
			continue;
		}
		++$matches;
		$changes = array_diff_key( $args, array( 'id' => true, 'widget_id' => true ) );
		if ( ! $changes || array_diff_key( $changes, $allowed ) ) {
			throw new \DomainException( 'Choose a supported query field for the selected widget.' );
		}
		foreach ( $changes as $field => $value ) {
			if ( 'include_terms' !== $field ) {
				if ( ! in_array( $value, $allowed[ $field ], true ) ) {
					throw new \DomainException( 'Unsupported order or orderby option.' );
				}
				$node['settings'][ $prefix . $field ] = $value;
				continue;
			}
			$tt_ids = array();
			foreach ( $value as $term_id ) {
				$term = get_term( $term_id );
				if ( ! $term instanceof \WP_Term || ! in_array( $term->taxonomy, $allowed['include_terms'], true ) ) {
					throw new \DomainException( 'Term not found in a taxonomy for the query source.' );
				}
				$tt_ids[] = (string) $term->term_taxonomy_id;
			}
			$modes = array_diff( (array) $widget->get_settings( $prefix . 'include' ), array( '', 'terms' ) );
			if ( $tt_ids ) {
				$modes[] = 'terms';
			}
			$node['settings'][ $prefix . 'include' ] = array_values( $modes );
			$node['settings'][ $prefix . 'include_term_ids' ] = $tt_ids;
		}
	}
}
