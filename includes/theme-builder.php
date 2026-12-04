<?php
/** Elementor Pro Theme Builder documents and display conditions. @package SiteVibe */
namespace SiteVibe;
defined( 'ABSPATH' ) || exit;

function theme_builder_tools( $fields ) {
	$id = array( 'id' => $fields['id'] );
	$element_id = array( 'type' => 'string', 'pattern' => '^[A-Za-z0-9_-]{1,64}$' );
	$root = array( 'parent' => $element_id );
	$cap = 'edit_theme_options';
	return array(
		'elementor_templates_list' => tool( 'Find Elementor Pro Theme Builder templates, IDs, statuses and available document types. Ten per page.', array( 'search' => $fields['text'], 'page' => $fields['id'] ), array(), $cap ),
		'elementor_template_read' => tool( 'Read a Theme Builder layout tree with element IDs, display rules and supported condition names before editing.', $id, array( 'id' ), $cap ),
		'elementor_template_create' => tool( 'Create an empty draft Theme Builder template. Supply a type returned by elementor_templates_list, such as header or footer.', array( 'type' => $fields['text'], 'title' => $fields['text'] ), array( 'type', 'title' ), $cap, true ),
		'elementor_template_append' => tool( 'Append a native container with a heading and body to a template. Parent is root or the ID of an existing container.', $id + $root + array( 'heading' => $fields['text'], 'body' => $fields['long'] ), array( 'id', 'parent', 'heading', 'body' ), $cap, true ),
		'elementor_template_reorder' => tool( 'Reorder siblings in a Theme Builder layout. Supply the parent ID or root, and every existing child ID exactly once in the desired order. Widget settings are preserved.', $id + $root + array( 'order' => array( 'type' => 'array', 'items' => $element_id, 'minItems' => 1, 'maxItems' => 250, 'uniqueItems' => true ) ), array( 'id', 'parent', 'order' ), $cap, true ),
		'elementor_template_widget' => tool( 'Insert a native Elementor theme widget into root or a container using default settings. Select a widget from the template_read response. Use theme-post-content for dynamic post content.', $id + $root + array( 'widget' => $fields['text'] ), array( 'id', 'parent', 'widget' ), $cap, true ),
		'elementor_template_move' => tool( 'Move an existing container or widget, preserving its settings and descendants, to the end of another container or the layout root.', $id + $root + array( 'element' => $element_id ), array( 'id', 'parent', 'element' ), $cap, true ),
		'elementor_template_rules' => tool( 'Replace display conditions for this template. Use include/general, exclude/singular/page/123 or a condition discovered by template_read. An empty list clears all assignments.', $id + array( 'rules' => array( 'type' => 'array', 'maxItems' => 80, 'uniqueItems' => true, 'items' => array( 'type' => 'string', 'maxLength' => 150 ) ) ), array( 'id', 'rules' ), $cap, true ),
		'elementor_template_publish' => tool( 'Publish a draft Theme Builder template using its saved layout and display rules. May change public pages site-wide.', $id + array( 'status' => array( 'type' => 'string', 'enum' => array( 'publish' ) ) ), array( 'id', 'status' ), $cap, true ),
	);
}

function theme_types() {
	$types = \Elementor\Plugin::$instance->documents->get_document_types();
	$supported = array( 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'search-results', 'error-404', 'product', 'product-archive' );
	return array_keys( array_filter( array_intersect_key( $types, array_flip( $supported ) ), static fn( $class ) => is_subclass_of( $class, \ElementorPro\Modules\ThemeBuilder\Documents\Theme_Document::class ) ) );
}

function theme_outline( $nodes ) {
	$result = array();
	foreach ( $nodes as $node ) {
		$item = array( 'id' => $node['id'], 'type' => $node['widgetType'] ?? $node['elType'] );
		if ( isset( $node['elements'] ) && $node['elements'] ) {
			$item['children'] = theme_outline( $node['elements'] );
		}
		$result[] = $item;
	}
	return $result;
}

function theme_edit_children( &$nodes, $parent, $callback ) {
	if ( 'root' === $parent ) {
		$callback( $nodes );
		return true;
	}
	foreach ( $nodes as &$node ) {
		if ( $parent === $node['id'] ) {
			if ( ! is_array( $node['elements'] ?? null ) ) {
				return false;
			}
			$callback( $node['elements'], $node['elType'] );
			return true;
		}
		if ( ! empty( $node['elements'] ) && theme_edit_children( $node['elements'], $parent, $callback ) ) {
			return true;
		}
	}
	return false;
}

function theme_condition_names( $manager, $doc ) {
	$result = array();
	$group_type = $doc::get_property( 'condition_type' ) ?: 'general';
	$groups = 'general' === $group_type ? array( 'general', 'singular', 'archive' ) : array( $group_type );
	foreach ( $groups as $group ) {
		$condition = $manager->get_condition( $group );
		if ( $condition ) {
			$result[ $group ] = 'general' === $group ? array() : array_values( $condition->get_sub_conditions() );
		}
	}
	return $result;
}

function theme_widget_types() {
	$widgets = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
	return array_values( array_intersect( array( 'theme-post-title', 'theme-post-content', 'theme-post-excerpt', 'theme-post-featured-image', 'theme-site-logo', 'theme-site-title', 'theme-archive-title', 'archive-posts', 'woocommerce-product-title', 'woocommerce-product-price', 'woocommerce-product-images', 'woocommerce-product-add-to-cart' ), array_keys( $widgets ) ) );
}

function take_theme_element( &$siblings, $id ) {
	foreach ( $siblings as $i => &$node ) {
		if ( $id === $node['id'] ) {
			return array_splice( $siblings, $i, 1 )[0];
		}
		if ( ! empty( $node['elements'] ) ) {
			$found = take_theme_element( $node['elements'], $id );
			if ( null !== $found ) {
				return $found;
			}
		}
	}
	return null;
}

function theme_rule_rows( $rules, $manager, $doc ) {
	$names = theme_condition_names( $manager, $doc );
	$rows = array();
	foreach ( $rules as $rule ) {
		$parts = explode( '/', $rule );
		list( $type, $name, $sub, $id ) = array_pad( $parts, 4, '' );
		if ( count( $parts ) > 4 || '' === end( $parts ) || ! in_array( $type, array( 'include', 'exclude' ), true ) || ! isset( $names[ $name ] ) || ( '' !== $sub && ! in_array( $sub, $names[ $name ], true ) ) ) {
			throw new \DomainException( 'Invalid display condition. Read the template for available condition names.' );
		}
		if ( '' !== $id && ( ! ctype_digit( $id ) || (int) $id < 1 || 'singular' !== $name || get_post_type( (int) $id ) !== $sub || ! current_user_can( 'read_post', (int) $id ) ) ) {
			throw new \DomainException( 'Individual IDs are supported for singular post types. Verify the target ID and post type.' );
		}
		$rows[] = array( 'type' => $type, 'name' => $name, 'sub_name' => $sub, 'sub_id' => $id );
	}
	return $rows;
}

function theme_check_conflicts( $rules, $manager, $id ) {
	foreach ( $rules as $rule ) {
		if ( ! str_starts_with( $rule, 'include/' ) ) {
			continue;
		}
		$conflicts = $manager->get_conditions_conflicts( $id, $rule );
		if ( $conflicts ) {
			throw new \DomainException( 'Display condition already assigned to template IDs: ' . implode( ', ', array_map( 'absint', array_column( $conflicts, 'template_id' ) ) ) );
		}
	}
}

function theme_builder_action( $name, $args ) {
	$module = \ElementorPro\Modules\ThemeBuilder\Module::instance();
	$types = theme_types();
	if ( 'elementor_templates_list' === $name ) {
		$items = array();
		if ( $types ) {
			$query = new \WP_Query( array( 'post_type' => 'elementor_library', 'post_status' => array( 'draft', 'publish', 'private', 'pending' ), 'posts_per_page' => 10, 'paged' => $args['page'] ?? 1, 's' => $args['search'] ?? '', 'meta_key' => '_elementor_template_type', 'meta_value' => $types, 'meta_compare' => 'IN', 'orderby' => 'ID', 'order' => 'DESC', 'no_found_rows' => true ) );
			foreach ( $query->posts as $post ) {
				if ( current_user_can( 'edit_post', $post->ID ) ) {
					$items[] = array( 'id' => $post->ID, 'title' => $post->post_title, 'type' => get_post_meta( $post->ID, '_elementor_template_type', true ), 'status' => $post->post_status );
				}
			}
		}
		return array( 'types' => $types, 'templates' => $items );
	}
	$caps = get_post_type_object( 'elementor_library' )->cap;
	if ( 'elementor_template_create' === $name ) {
		if ( ! in_array( $args['type'], $types, true ) || ! current_user_can( $caps->create_posts ) ) {
			throw new \DomainException( 'Unsupported template type or missing create permission.' );
		}
		$doc = \Elementor\Plugin::$instance->documents->create( $args['type'], array( 'post_type' => 'elementor_library', 'post_title' => sanitize_text_field( $args['title'] ), 'post_status' => 'draft' ) );
		if ( ! $doc || is_wp_error( $doc ) || ! $doc->get_main_id() ) {
			throw new \DomainException( 'Elementor could not create the draft.' );
		}
		return array( 'id' => $doc->get_main_id() );
	}
	$id = $args['id'];
	$doc = $module->get_document( $id );
	if ( 'elementor_library' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) || ! $doc || ! $doc->is_editable_by_current_user() || ! in_array( get_post_meta( $id, '_elementor_template_type', true ), $types, true ) ) {
		throw new \DomainException( 'Editable Theme Builder template required. Find its ID with elementor_templates_list.' );
	}
	$manager = $module->get_conditions_manager();
	$rules = (array) ( $doc->get_main_meta( '_elementor_conditions' ) ?: array() );
	$nodes = $doc->get_elements_data() ?: array();
	if ( 'elementor_template_read' === $name ) {
		return array( 'id' => $id, 'title' => get_the_title( $id ), 'status' => get_post_status( $id ), 'location' => $doc->get_location(), 'rules' => $rules, 'condition_names' => theme_condition_names( $manager, $doc ), 'widgets' => theme_widget_types(), 'layout' => theme_outline( $nodes ), 'layout_hash' => hash( 'sha256', wp_json_encode( $nodes ) ) );
	}
	if ( 'elementor_template_rules' === $name ) {
		$rows = theme_rule_rows( $args['rules'], $manager, $doc );
		if ( $rules !== $args['rules'] ) {
			theme_check_conflicts( $args['rules'], $manager, $id );
			if ( ! $manager->save_conditions( $id, $rows ) ) {
				throw new \DomainException( 'Elementor could not save the display conditions.' );
			}
		}
	} elseif ( 'elementor_template_publish' === $name ) {
		if ( 'draft' !== get_post_status( $id ) || ! current_user_can( $caps->publish_posts ) || ! $nodes ) {
			throw new \DomainException( 'A nonempty draft and publish permission are required.' );
		}
		theme_check_conflicts( $rules, $manager, $id );
		$result = wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ), true );
		if ( is_wp_error( $result ) || 'publish' !== get_post_status( $id ) ) {
			throw new \DomainException( 'Publication failed. Inspect the template status.' );
		}
		// Saving unchanged native rows also regenerates the location cache after publication.
		$manager->save_conditions( $id, $manager->get_document_conditions( $doc ) );
	} elseif ( in_array( $name, array( 'elementor_template_move', 'elementor_template_widget', 'elementor_template_reorder', 'elementor_template_append' ), true ) ) {
		$moved = null;
		if ( 'elementor_template_move' === $name ) {
			$moved = take_theme_element( $nodes, $args['element'] );
			if ( ! $moved || ! in_array( $moved['elType'], array( 'container', 'widget' ), true ) ) {
				throw new \DomainException( 'Choose an existing container or widget to move.' );
			}
		}
		$changed = theme_edit_children( $nodes, $args['parent'], static function ( &$children, $parent_type = 'root' ) use ( $args, $name, $moved ) {
			if ( $moved || 'elementor_template_widget' === $name ) {
				if ( ! in_array( $parent_type, array( 'root', 'container' ), true ) ) {
					throw new \DomainException( 'Choose the root or a container as the destination.' );
				}
				if ( ! $moved && ! in_array( $args['widget'], theme_widget_types(), true ) ) {
					throw new \DomainException( 'Choose an available widget from template_read.' );
				}
				$node = $moved ?? array( 'id' => \Elementor\Utils::generate_random_string(), 'elType' => 'widget', 'widgetType' => $args['widget'], 'settings' => array(), 'elements' => array() );
				// Modern Elementor layouts keep widgets inside a container at the root.
				if ( 'root' === $parent_type && 'widget' === $node['elType'] ) {
					$node = array( 'id' => \Elementor\Utils::generate_random_string(), 'elType' => 'container', 'settings' => array(), 'elements' => array( $node ) );
				}
				$children[] = $node;
				return;
			}
			if ( 'elementor_template_append' === $name ) {
				if ( ! in_array( $parent_type, array( 'root', 'container' ), true ) ) {
					throw new \DomainException( 'Append to the root or a container.' );
				}
				$children[] = elementor_section( $args );
				return;
			}
			$ids = array_column( $children, 'id' );
			if ( count( $ids ) !== count( $args['order'] ) || array_diff( $ids, $args['order'] ) || count( array_unique( $ids ) ) !== count( $ids ) ) {
				throw new \DomainException( 'Order must contain every existing sibling ID exactly once.' );
			}
			$by_id = array_column( $children, null, 'id' );
			$children = array_map( static fn( $key ) => $by_id[ $key ], $args['order'] );
		} );
		if ( ! $changed || ! $doc->save( array( 'elements' => $nodes ) ) ) {
			throw new \DomainException( 'Parent not found or Elementor layout save failed.' );
		}
	} else {
		throw new \DomainException( 'Unknown Theme Builder operation.' );
	}
	return array( 'id' => $id );
}
