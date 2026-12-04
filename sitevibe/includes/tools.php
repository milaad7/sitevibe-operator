<?php
/** Tool registry and integration adapters. @package SiteVibe */
namespace SiteVibe;
defined( 'ABSPATH' ) || exit;

function fields() {
	$text = array( 'type' => 'string', 'maxLength' => 500 );
	$long = array( 'type' => 'string', 'maxLength' => 60000 );
	$id   = array( 'type' => 'integer', 'minimum' => 1 );
	return compact( 'text', 'long', 'id' );
}

function tool( $description, $props = array(), $required = array(), $cap = 'manage_options', $write = false, $route = '', $projection = array() ) {
	return compact( 'description', 'props', 'required', 'cap', 'write', 'route', 'projection' );
}

function content_controllers() {
	$result = array();
	foreach ( get_post_types( array( 'public' => true, 'show_in_rest' => true ), 'objects' ) as $type ) {
		if ( ! in_array( $type->name, array( 'post', 'page' ), true ) && ( $type->_builtin || ! post_type_supports( $type->name, 'editor' ) ) ) {
			continue;
		}
		// Vendor-specific controllers may define different data and update semantics.
		if ( ! empty( $type->rest_controller_class ) && 'WP_REST_Posts_Controller' !== $type->rest_controller_class ) {
			continue;
		}
		if ( current_user_can( $type->cap->edit_posts ) ) {
			$prefix = array( 'post' => 'posts', 'page' => 'pages' )[ $type->name ] ?? 'cpt_' . $type->name;
			$result[ $prefix ] = $type;
		}
	}
	return $result;
}

function catalog() {
	$f = fields();
	$id = $f['id'];
	$text = $f['text'];
	$long = $f['long'];
	$page = array( 'page' => $id, 'search' => $text );
	$req = array( 'id' );
	$t = array( 'site_info' => tool( 'Read site identity, active theme and integration availability.' ),
		'inventory' => tool( 'List installed plugins and themes with versions and activation state.' ) );
	require_once __DIR__ . '/editorial.php';
	$t += editorial_tools( $f );
	require_once __DIR__ . '/native-content.php';
	$t += native_content_tools( $f );
	if ( function_exists( 'wp_get_abilities' ) ) {
		require_once __DIR__ . '/abilities.php';
		$t += ability_tools( $f );
	}
	if ( wp_is_block_theme() ) {
		foreach ( array( 'templates', 'template-parts' ) as $kind ) {
			$prefix = str_replace( '-', '_', $kind );
			$slug = array( 'type' => 'string', 'pattern' => '^[a-zA-Z0-9_-]+//[a-zA-Z0-9_-]+$' );
			$cols = array( 'id', 'title', 'theme', 'slug', 'source' );
			$route = '/wp/v2/' . $kind;
			$t[ $prefix . '_list' ] = tool( 'List block theme designs.', array(), array(), 'edit_theme_options', false, $route, $cols );
			$t[ $prefix . '_read' ] = tool( 'Read a block template by its theme//slug ID.', array( 'id' => $slug ), array( 'id' ), 'edit_theme_options', false, $route . '/{id}', array_merge( $cols, array( 'content' ) ) );
			$t[ $prefix . '_update' ] = tool( 'Customize this block template using the Site Editor API. Changes can affect many public pages.', array( 'id' => $slug, 'content' => $long ), array( 'id', 'content' ), 'edit_theme_options', true, $route . '/{id}', $cols );
		}
	}
	$t['content_types'] = tool( 'Discover registered editorial types, including project portfolios with no REST route. Choose the returned create tool for the exact type.' );
	foreach ( content_controllers() as $type => $object ) {
		$cap = $object->cap->edit_posts;
		$route = rest_get_route_for_post_type_items( $object->name );
		$summary = array( 'id', 'title', 'status', 'modified_gmt', 'link' );
		$t[ $type . '_list' ] = tool( 'Find ' . $type . ' including drafts. Ten per page.', $page, array(), $cap, false, $route, $summary );
		$details = array_merge( $summary, array( 'content', 'excerpt', 'slug', 'featured_media' ) );
		$t[ $type . '_read' ] = tool( 'Read editable fields and modification time.', array( 'id' => $id ), $req, $cap, false, $route . '/{id}', $details );
		$data = array( 'title' => $text, 'content' => $long, 'excerpt' => $long, 'slug' => $text, 'featured_media' => array( 'type' => 'integer', 'minimum' => 0 ),
			'status' => array( 'type' => 'string', 'enum' => array( 'draft', 'pending', 'publish', 'private' ) ) );
		foreach ( get_object_taxonomies( $object->name, 'objects' ) as $taxonomy ) {
			if ( $taxonomy->show_in_rest && $taxonomy->public ) {
				$field = $taxonomy->rest_base ?: $taxonomy->name;
				$data[ $field ] = array( 'type' => 'array', 'items' => $id, 'maxItems' => 50 );
				$t[ $type . '_read' ]['projection'][] = $field;
			}
		}
		$t[ $type . '_create' ] = tool( 'Propose new content. Defaults to draft. Gutenberg block markup is supported.', $data, array( 'title' ), $cap, true, $route, $summary );
		$t[ $type . '_update' ] = tool( 'Propose specific fields for an existing item.', array( 'id' => $id ) + $data, $req, $cap, true, $route . '/{id}', $summary );
		if ( in_array( $type, array( 'posts', 'pages' ), true ) ) {
			$t[ $type . '_revisions' ] = tool( 'List recent saved revisions for this item.', array( 'id' => $id, 'page' => $id ), $req, $cap, false, $route . '/{id}/revisions', array( 'id', 'parent', 'date_gmt', 'title' ) );
			$t[ $type . '_restore_revision' ] = tool( 'Restore a saved revision of the specified item after review.', array( 'id' => $id, 'revision' => $id ), array( 'id', 'revision' ), $cap, true );
		}
		foreach ( array( '_list', '_read', '_create', '_update' ) as $operation ) {
			$t[ $type . $operation ]['post_type'] = $object->name;
		}
	}
	foreach ( array( 'tags', 'categories' ) as $type ) {
		$route = '/wp/v2/' . $type;
		$t[ $type . '_list' ] = tool( 'Search taxonomy terms.', $page, array(), 'edit_posts', false, $route, array( 'id', 'name', 'count' ) );
		$t[ $type . '_create' ] = tool( 'Propose a taxonomy term.', array( 'name' => $text, 'description' => $long ), array( 'name' ), 'manage_categories', true, $route, array( 'id', 'name' ) );
	}
	$t['media_list'] = tool( 'Search the media library.', $page, array(), 'upload_files', false, '/wp/v2/media', array( 'id', 'title', 'source_url', 'alt_text' ) );
	$t['media_update'] = tool( 'Edit image alternative text or caption.', array( 'id' => $id, 'alt_text' => $text, 'caption' => $text ), $req, 'upload_files', true, '/wp/v2/media/{id}', array( 'id', 'alt_text', 'caption' ) );
	$t['media_upload'] = tool( 'Import a PNG, JPEG or WebP image supplied as base64, up to 512 KiB.', array( 'filename' => $text, 'base64' => array( 'type' => 'string', 'maxLength' => 699052 ) ), array( 'filename', 'base64' ), 'upload_files', true );
	// Trusted site code may explicitly expose additional non-secret scalar REST settings.
	$settings = apply_filters( 'sitevibe_setting_fields', array( 'title' => $text, 'description' => $text, 'posts_per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100 ) ) );
	$t['settings_read'] = tool( 'Read the site-approved settings.', array(), array(), 'manage_options', false, '/wp/v2/settings', array_keys( $settings ) );
	$t['settings_update'] = tool( 'Propose changes to the listed settings.', $settings, array(), 'manage_options', true, '/wp/v2/settings', array_keys( $settings ) );
	$t['snippet_draft'] = tool( 'Save a code snippet for manual review as inert private text.', array( 'title' => $text, 'code' => $long ), array( 'title', 'code' ), 'manage_options', true );
	if ( function_exists( 'wpcode_get_snippet' ) ) {
		$t['wpcode_draft'] = tool( 'Save an inactive snippet in WPCode for review in its native editor.', array( 'title' => $text, 'code' => $long, 'code_type' => array( 'type' => 'string', 'enum' => array( 'html', 'css', 'php', 'js' ) ) ), array( 'title', 'code', 'code_type' ), 'wpcode_edit_snippets', true );
	}
	if ( class_exists( '\RankMath\Helper' ) && \RankMath\Helper::has_cap( 'onpage_general' ) ) {
		$t['rank_math_read'] = tool( 'Read Rank Math SEO title, description and focus keyword for an editable content record.', array( 'id' => $id ), $req, 'edit_posts' );
		$t['rank_math_update'] = tool( 'Update one Rank Math metadata field.', array( 'id' => $id, 'field' => array( 'type' => 'string', 'enum' => array( 'title', 'description', 'focus_keyword' ) ), 'value' => $text ), array( 'id', 'field', 'value' ), 'edit_posts', true );
	}
	$t['theme_css_read'] = tool( 'Read the active theme’s Additional CSS.', array(), array(), 'edit_css' );
	$t['theme_css_set'] = tool( 'Replace the specified active theme’s Additional CSS.', array( 'stylesheet' => $text, 'css' => $long ), array( 'stylesheet', 'css' ), 'edit_css', true );
	if ( class_exists( 'WooCommerce' ) ) {
		$products = '/wc/v3/products';
		$cols = array( 'id', 'name', 'type', 'sku', 'regular_price', 'stock_status', 'status' );
		$t['products_list'] = tool( 'Find products by SKU using sku, or by name using search. Check the returned SKU before applying a document row.', $page + array( 'sku' => $text ), array(), 'edit_products', false, $products, $cols );
		$t['products_read'] = tool( 'Read a product.', array( 'id' => $id ), $req, 'edit_products', false, $products . '/{id}', array_merge( $cols, array( 'description', 'stock_quantity', 'manage_stock', 'sale_price' ) ) );
		$product = array( 'name' => $text, 'description' => $long, 'regular_price' => array( 'type' => 'string', 'pattern' => '^[0-9]+([.][0-9]+)?$' ), 'sku' => $text, 'manage_stock' => array( 'type' => 'boolean' ), 'stock_quantity' => array( 'type' => 'integer', 'minimum' => 0 ), 'status' => array( 'type' => 'string', 'enum' => array( 'draft', 'publish', 'private' ) ) );
		$t['products_create'] = tool( 'Propose a simple product. Defaults to draft.', $product, array( 'name' ), 'edit_products', true, $products, $cols );
		$t['products_update'] = tool( 'Propose a catalog, price or stock update.', array( 'id' => $id ) + $product, $req, 'edit_products', true, $products . '/{id}', $cols );
		$t['orders_list'] = tool( 'List order IDs, totals and states without customer contact details.', array( 'page' => $id ), array(), 'manage_woocommerce', false, '/wc/v3/orders', array( 'id', 'status', 'total', 'currency', 'date_created' ) );
		$t['orders_read'] = tool( 'Read order state and total.', array( 'id' => $id ), $req, 'manage_woocommerce', false, '/wc/v3/orders/{id}', array( 'id', 'status', 'total', 'currency', 'date_modified_gmt' ) );
		$t['orders_set_status'] = tool( 'Propose an order workflow transition. WooCommerce hooks and notifications may run upon approval.', array( 'id' => $id, 'status' => array( 'type' => 'string', 'enum' => array( 'on-hold', 'processing', 'completed' ) ) ), array( 'id', 'status' ), 'manage_woocommerce', true, '/wc/v3/orders/{id}', array( 'id', 'status' ) );
		foreach ( array( 'woocommerce_weight_unit' => array( 'kg', 'g', 'lbs', 'oz' ), 'woocommerce_dimension_unit' => array( 'm', 'cm', 'mm', 'in', 'yd' ) ) as $setting => $choices ) {
			$path = '/wc/v3/settings/products/' . $setting;
			$t[ $setting . '_read' ] = tool( 'Read product measurement unit.', array(), array(), 'manage_woocommerce', false, $path, array( 'id', 'value' ) );
			$t[ $setting . '_set' ] = tool( 'Change store display units. Existing product measurements are not converted.', array( 'value' => array( 'type' => 'string', 'enum' => $choices ) ), array( 'value' ), 'manage_woocommerce', true, $path, array( 'id', 'value' ) );
		}
	}
	if ( did_action( 'elementor/loaded' ) ) {
		require_once __DIR__ . '/widget-query.php';
		$t += widget_query_tools( $f );
		$t['elementor_page_create'] = tool( 'Build a new draft Elementor page with native editable containers, headings and text widgets.', array(
			'title' => $text,
			'sections' => array( 'type' => 'array', 'minItems' => 1, 'maxItems' => 30, 'items' => array( 'type' => 'object', 'properties' => array( 'heading' => $text, 'body' => $long ), 'required' => array( 'heading', 'body' ), 'additionalProperties' => false ) ),
		), array( 'title', 'sections' ), 'edit_pages', true );
		$t['elementor_outline'] = tool( 'Read heading and text widgets on an Elementor post, page or Theme Builder template.', array( 'id' => $id ), $req, 'edit_posts' );
		$t['elementor_text'] = tool( 'Update one existing heading or text-editor widget by ID.', array( 'id' => $id, 'widget_id' => $text, 'text' => $long ), array( 'id', 'widget_id', 'text' ), 'edit_pages', true );
	}
	if ( class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) && did_action( 'elementor/loaded' ) ) {
		require_once __DIR__ . '/theme-builder.php';
		$t += theme_builder_tools( $f );
	}
	// Only installed, trusted PHP adapters can register further fixed REST routes.
	$t = apply_filters( 'sitevibe_tools', $t );
	return array_filter( $t, static fn( $def ) => current_user_can( $def['cap'] ) );
}

function schema( $def ) {
	return array( 'type' => 'object', 'properties' => (object) $def['props'], 'required' => $def['required'], 'additionalProperties' => false );
}

function validate_args( $def, $args ) {
	if ( ! is_array( $args ) || array_diff_key( $args, $def['props'] ) || array_diff( $def['required'], array_keys( $args ) ) ) {
		throw new \DomainException( 'Missing or unknown arguments.' );
	}
	foreach ( $args as $key => $value ) {
		$spec = $def['props'][ $key ];
		$types = array( 'integer' => 'integer', 'string' => 'string', 'boolean' => 'boolean', 'array' => 'array', 'number' => 'double' );
		if ( gettype( $value ) !== ( $types[ $spec['type'] ] ?? '' ) || is_wp_error( rest_validate_value_from_schema( $value, $spec, $key ) ) ) {
			throw new \DomainException( 'Invalid value for ' . esc_html( $key ) );
		}
	}
	if ( $def['write'] && ! array_diff_key( $args, array( 'id' => true ) ) ) {
		throw new \DomainException( 'Supply at least one change.' );
	}
}

function perform( $name, $args ) {
	$def = catalog()[ $name ] ?? null;
	if ( ! $def ) {
		throw new \DomainException( 'Tool unavailable or permission revoked.' );
	}
	validate_args( $def, $args );
	if ( in_array( $name, array( 'content_meta_read', 'content_meta_update' ), true ) ) {
		$id = $args['id'];
		$type = get_post_type( $id );
		if ( ! editorial_post_type( $type ) || ! current_user_can( 'edit_post', $id ) ) {
			throw new \DomainException( 'An editable content record is required.' );
		}
		return editorial_meta_action( $name, 'post', $type, $id, $args );
	}
	if ( str_starts_with( $name, 'custom_content_' ) ) {
		return native_content_action( $name, $args );
	}
	if ( in_array( $name, array( 'abilities_list', 'ability_describe', 'ability_read', 'ability_run' ), true ) ) {
		return ability_action( $name, $args );
	}
	if ( in_array( $name, array( 'elementor_queries_read', 'elementor_query_update' ), true ) ) {
		return widget_query_action( $name, $args );
	}
	if ( ! empty( $def['editorial'] ) ) {
		return editorial_action( $name, $args );
	}
	if ( in_array( $name, array( 'posts_restore_revision', 'pages_restore_revision' ), true ) ) {
		$revision = wp_get_post_revision( $args['revision'] );
		$type = 'posts_restore_revision' === $name ? 'post' : 'page';
		if ( ! $revision || (int) $revision->post_parent !== $args['id'] || get_post_type( $args['id'] ) !== $type || ! current_user_can( 'edit_post', $args['id'] ) || ! wp_restore_post_revision( $revision->ID ) ) {
			throw new \DomainException( 'Could not restore this revision for this item.' );
		}
		return array( 'id' => $args['id'] );
	}
	if ( ! $def['route'] && str_starts_with( $name, 'elementor_template' ) && function_exists( __NAMESPACE__ . '\\theme_builder_action' ) ) {
		return theme_builder_action( $name, $args );
	}
	if ( $def['route'] ) {
		$route = str_replace( '{id}', (string) ( $args['id'] ?? '' ), $def['route'] );
		$request = new \WP_REST_Request( $def['write'] ? 'POST' : 'GET', $route );
		unset( $args['id'] );
		if ( 'products_create' === $name || ( isset( $def['post_type'] ) && str_ends_with( $name, '_create' ) ) ) {
			$args += array( 'status' => 'draft' );
		}
		if ( isset( $def['post_type'] ) && str_ends_with( $name, '_list' ) ) {
			$args['status'] = array( 'publish', 'draft', 'pending', 'private', 'future' );
		}
		$args['_fields'] = implode( ',', $def['projection'] );
		if ( ! $def['write'] ) {
			$args['context'] = 'edit';
		}
		$request->set_query_params( $args );
		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			throw new \DomainException( esc_html( wp_strip_all_tags( $response->as_error()->get_error_message() ) ) );
		}
		$data = $response->get_data();
		$project = static fn( $row ) => array_intersect_key( (array) $row, array_flip( $def['projection'] ) );
		if ( ! is_array( $data ) ) {
			throw new \DomainException( 'Unexpected response from the WordPress REST controller for ' . esc_html( $name ) . '.' );
		}
		return array_is_list( $data ) ? array_map( $project, $data ) : $project( $data );
	}
	switch ( $name ) {
		case 'content_types':
			$result = array();
			foreach ( content_controllers() as $prefix => $type ) {
				$result[] = array( 'type' => $type->name, 'label' => $type->label, 'tool_prefix' => $prefix, 'create_tool' => qualified_tool( site_tool_prefix(), $prefix . '_create' ), 'read_tool' => qualified_tool( site_tool_prefix(), $prefix . '_read' ) );
			}
			foreach ( native_content_types() as $type ) {
				$result[] = array( 'type' => $type->name, 'label' => $type->label, 'arguments' => array( 'type' => $type->name ),
					'list_tool' => qualified_tool( site_tool_prefix(), 'custom_content_list' ), 'create_tool' => qualified_tool( site_tool_prefix(), 'custom_content_create' ),
					'update_tool' => qualified_tool( site_tool_prefix(), 'custom_content_update' ), 'read_tool' => qualified_tool( site_tool_prefix(), 'content_read' ),
					'taxonomies' => array_values( wp_list_pluck( wp_filter_object_list( get_object_taxonomies( $type->name, 'objects' ), array( 'show_ui' => true ) ), 'name' ) ) );
			}
			return $result;
		case 'site_info':
			return array( 'name' => get_bloginfo( 'name' ), 'url' => home_url(), 'sitevibe' => VERSION, 'theme_builder' => class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ), 'wordpress' => get_bloginfo( 'version' ), 'stylesheet' => get_stylesheet(), 'woocommerce' => class_exists( 'WooCommerce' ), 'elementor' => did_action( 'elementor/loaded' ) > 0 );
		case 'inventory':
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			$result = array();
			foreach ( get_plugins() as $file => $item ) {
				$result['plugins'][] = array( 'name' => $item['Name'], 'version' => $item['Version'], 'active' => is_plugin_active( $file ) );
			}
			foreach ( wp_get_themes() as $slug => $theme ) {
				$result['themes'][] = array( 'name' => $theme->get( 'Name' ), 'version' => $theme->get( 'Version' ), 'active' => get_stylesheet() === $slug );
			}
			return $result;
		case 'snippet_draft':
			// Store source as escaped text in a private, non-queryable record.
			$result = wp_insert_post( wp_slash( array( 'post_type' => 'sitevibe_note', 'post_status' => 'private', 'post_title' => sanitize_text_field( $args['title'] ), 'post_content' => '<pre>' . esc_html( $args['code'] ) . '</pre>' ) ), true );
			break;
		case 'wpcode_draft':
			$snippet = wpcode_get_snippet( array( 'title' => sanitize_text_field( $args['title'] ), 'code' => wp_slash( $args['code'] ), 'code_type' => $args['code_type'], 'active' => false, 'auto_insert' => false ) );
			$result = $snippet->save();
			break;
		case 'rank_math_read':
		case 'rank_math_update':
			$id = $args['id'];
			if ( ! editorial_post_type( get_post_type( $id ) ) || ! current_user_can( 'edit_post', $id ) ) {
				throw new \DomainException( 'Editable post or page required.' );
			}
			if ( 'rank_math_update' === $name ) {
				$key = 'rank_math_' . $args['field'];
				$value = sanitize_text_field( $args['value'] );
				if ( get_post_meta( $id, $key, true ) !== $value && ! update_post_meta( $id, $key, wp_slash( $value ) ) ) {
					throw new \DomainException( 'Could not save SEO metadata.' );
				}
				return array( 'id' => $id );
			}
			$result = array();
			foreach ( array( 'title', 'description', 'focus_keyword' ) as $field ) {
				$result[ $field ] = get_post_meta( $id, 'rank_math_' . $field, true );
			}
			return $result;
		case 'theme_css_read':
			return array( 'stylesheet' => get_stylesheet(), 'css' => wp_get_custom_css() );
		case 'theme_css_set':
			if ( get_stylesheet() !== $args['stylesheet'] || preg_match( '/[<>]/', $args['css'] ) ) {
				throw new \DomainException( 'Theme changed or CSS contains markup.' );
			}
			$result = wp_update_custom_css_post( $args['css'] );
			break;
		case 'media_upload':
			return import_image( $args );
		case 'elementor_page_create':
			return build_elementor_page( $args );
		case 'elementor_outline':
		case 'elementor_text':
			return elementor_widget( $args );
		default:
			throw new \DomainException( 'No local handler registered for this tool.' );
	}
	if ( is_wp_error( $result ) || ! $result ) {
		throw new \DomainException( 'WordPress could not save the change.' );
	}
	return array( 'id' => is_object( $result ) ? $result->ID : $result );
}

function build_elementor_page( $args ) {
	$doc = \Elementor\Plugin::$instance->documents->create( 'wp-page', array( 'post_type' => 'page', 'post_title' => sanitize_text_field( $args['title'] ), 'post_status' => 'draft' ) );
	if ( is_wp_error( $doc ) || ! $doc || ! $doc->get_main_id() ) {
		throw new \DomainException( 'Elementor could not create the page.' );
	}
	$id = $doc->get_main_id();
	$nodes = array();
	foreach ( $args['sections'] as $section ) {
		$nodes[] = elementor_section( $section );
	}
	if ( ! $doc->save( array( 'elements' => $nodes ) ) ) {
		throw new \DomainException( 'Draft #' . absint( $id ) . ' exists but layout save failed. Inspect the draft.' );
	}
	return array( 'id' => $id );
}

function elementor_section( $section ) {
	$widgets = array();
	foreach ( array( 'heading' => array( 'title' => sanitize_text_field( $section['heading'] ) ), 'text-editor' => array( 'editor' => wp_kses_post( $section['body'] ) ) ) as $type => $settings ) {
		$widgets[] = array( 'id' => \Elementor\Utils::generate_random_string(), 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => array() );
	}
	return array( 'id' => \Elementor\Utils::generate_random_string(), 'elType' => 'container', 'settings' => array(), 'elements' => $widgets );
}

function import_image( $args ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	$bytes = base64_decode( $args['base64'], true );
	$info = $bytes ? @getimagesizefromstring( $bytes ) : false;
	$allowed = array( 'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp' );
	if ( ! $info || ! isset( $allowed[ $info['mime'] ] ) || strlen( $bytes ) > 524288 || $info[0] * $info[1] > 16000000 ) {
		throw new \DomainException( 'Invalid image, dimensions or size.' );
	}
	$tmp = wp_tempnam();
	try {
		if ( ! $tmp || strlen( $bytes ) !== file_put_contents( $tmp, $bytes ) ) {
			throw new \DomainException( 'Temporary upload failed.' );
		}
		$name = sanitize_file_name( pathinfo( $args['filename'], PATHINFO_FILENAME ) ) . '.' . $allowed[ $info['mime'] ];
		$id = media_handle_sideload( array( 'name' => $name, 'tmp_name' => $tmp ), 0 );
		if ( is_wp_error( $id ) ) {
			throw new \DomainException( 'WordPress rejected this upload.' );
		}
		return array( 'id' => $id );
	} finally {
		if ( $tmp && file_exists( $tmp ) ) {
			wp_delete_file( $tmp );
		}
	}
}

function elementor_widget( $args ) {
	$id = $args['id'];
	$template = 'elementor_library' === get_post_type( $id ) && current_user_can( 'edit_theme_options' ) && class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) && \ElementorPro\Modules\ThemeBuilder\Module::instance()->get_document( $id );
	if ( ( ! in_array( get_post_type( $id ), array( 'page', 'post' ), true ) && ! $template ) || ! current_user_can( 'edit_post', $id ) ) {
		throw new \DomainException( 'Editable Elementor post, page or theme template required.' );
	}
	$doc = \Elementor\Plugin::$instance->documents->get( $id );
	if ( ! $doc || ! $doc->is_built_with_elementor() || ! $doc->is_editable_by_current_user() ) {
		throw new \DomainException( 'Editable Elementor document required.' );
	}
	$nodes = $doc->get_elements_data();
	$outline = array();
	$matched = false;
	$walk = static function ( &$items ) use ( &$walk, &$outline, &$matched, $args ) {
		foreach ( $items as &$item ) {
			$key = array( 'heading' => 'title', 'text-editor' => 'editor' )[ $item['widgetType'] ?? '' ] ?? '';
			if ( $key ) {
				$outline[] = array( 'id' => $item['id'], 'type' => $item['widgetType'], 'text' => $item['settings'][ $key ] ?? '' );
				if ( isset( $args['widget_id'] ) && $args['widget_id'] === $item['id'] ) {
					$item['settings'][ $key ] = 'title' === $key ? sanitize_text_field( $args['text'] ) : wp_kses_post( $args['text'] );
					$matched = true;
				}
			}
			if ( ! empty( $item['elements'] ) ) {
				$walk( $item['elements'] );
			}
		}
	};
	$walk( $nodes );
	if ( ! isset( $args['widget_id'] ) ) {
		return $outline;
	}
	if ( ! $matched || ! $doc->save( array( 'elements' => $nodes ) ) ) {
		throw new \DomainException( 'Widget missing or Elementor save failed.' );
	}
	return array( 'updated_widget' => $args['widget_id'] );
}

