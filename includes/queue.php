<?php
/** Persistent proposals and compact audit history. @package SiteVibe */
namespace SiteVibe;
defined( 'ABSPATH' ) || exit;

function table() {
	global $wpdb;
	return $wpdb->prefix . 'sitevibe_jobs';
}

function install( $network_wide ) {
	if ( $network_wide ) {
		wp_die( esc_html__( 'Activate SiteVibe separately on each site.', 'sitevibe' ) );
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$name = table();
	$charset = $wpdb->get_charset_collate();
	dbDelta( "CREATE TABLE $name (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		owner bigint(20) unsigned NOT NULL,
		request_key varchar(80) NOT NULL,
		tool varchar(64) NOT NULL,
		payload longtext NOT NULL,
		baseline varchar(64) NOT NULL,
		state varchar(20) NOT NULL,
		outcome text NOT NULL,
		created datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY owner_request (owner,request_key),
		KEY state_created (state,created)
	) $charset;" );
}

function baseline( $name, $args ) {
	if ( in_array( $name, array( 'custom_content_terms', 'custom_content_update' ), true ) ) {
		$post = get_post( $args['id'] );
		if ( ! $post || $args['type'] !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
			throw new \DomainException( 'Invalid target for this editorial type.' );
		}
		$current = perform( 'content_read', array( 'id' => $post->ID ) );
		return hash( 'sha256', wp_json_encode( array( $current, $post->post_content ) ) );
	}
	if ( 'ability_run' === $name ) {
		return hash( 'sha256', wp_json_encode( perform( 'ability_describe', array( 'ability' => $args['ability'] ) ) ) );
	}
	if ( 'taxonomy_update' === $name || 'taxonomy_create' === $name ) {
		return hash( 'sha256', wp_json_encode( get_option( 'sitevibe_taxonomies', array() )[ $args['taxonomy'] ] ?? null ) );
	}
	$read = array( 'posts_update' => 'posts_read', 'pages_update' => 'pages_read', 'products_update' => 'products_read', 'theme_css_set' => 'theme_css_read', 'settings_update' => 'settings_read', 'elementor_text' => 'elementor_outline' );
	$read += array( 'product_categories_update' => 'product_categories_read', 'terms_update' => 'terms_read', 'yoast_seo_update' => 'yoast_seo_read', 'term_meta_update' => 'term_meta_read', 'elementor_query_update' => 'elementor_queries_read' );
	foreach ( array( 'elementor_template_append', 'elementor_template_reorder', 'elementor_template_move', 'elementor_template_widget', 'elementor_template_rules', 'elementor_template_publish' ) as $operation ) {
		$read[ $operation ] = 'elementor_template_read';
	}
	$read['orders_set_status'] = 'orders_read';
	$read['content_meta_update'] = 'content_meta_read';
	$read['rank_math_update'] = 'rank_math_read';
	$read['posts_restore_revision'] = 'posts_read';
	$read['pages_restore_revision'] = 'pages_read';
	$read['templates_update'] = 'templates_read';
	$read['template_parts_update'] = 'template_parts_read';
	if ( str_starts_with( $name, 'cpt_' ) && str_ends_with( $name, '_update' ) ) {
		$read[ $name ] = substr( $name, 0, -7 ) . '_read';
	}
	foreach ( array( 'woocommerce_weight_unit', 'woocommerce_dimension_unit' ) as $unit ) {
		$read[ $unit . '_set' ] = $unit . '_read';
	}
	if ( 'media_update' === $name ) {
		$post = get_post( $args['id'] );
		if ( ! $post || 'attachment' !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
			throw new \DomainException( 'Attachment unavailable.' );
		}
		return hash( 'sha256', wp_json_encode( array( $post->post_excerpt, get_post_meta( $post->ID, '_wp_attachment_image_alt', true ) ) ) );
	}
	$read = apply_filters( 'sitevibe_baseline_tools', $read );
	return isset( $read[ $name ] ) ? hash( 'sha256', wp_json_encode( perform( $read[ $name ], array_intersect_key( $args, array( 'id' => true, 'target' => true, 'taxonomy' => true ) ) ) ) ) : '';
}

function enqueue( $name, $args, $key, $direct = false ) {
	global $wpdb;
	if ( ! is_string( $key ) || ! preg_match( '/^[a-zA-Z0-9_-]{8,80}$/D', $key ) ) {
		throw new \DomainException( 'Supply a stable request_key of 8–80 letters, digits, underscores or hyphens.' );
	}
	ksort( $args );
	$payload = wp_json_encode( $args );
	$fingerprint = hash( 'sha256', $name . $payload );
	$name_table = table();
	$owner = get_current_user_id();
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE owner=%d AND request_key=%s', $name_table, $owner, $key ) );
	if ( $row ) {
		if ( $row->tool !== $name || ( $row->payload && $row->payload !== $payload ) || ( ! $row->payload && ( json_decode( $row->outcome, true )['fingerprint'] ?? '' ) !== $fingerprint ) ) {
			throw new \DomainException( 'This request_key belongs to another operation.' );
		}
		$status = job_status( (int) $row->id );
		return array( 'job' => (int) $row->id, 'state' => $row->state, 'outcome' => $status['outcome'] );
	}
	$ok = $wpdb->insert( $name_table, array( 'owner' => $owner, 'request_key' => $key, 'tool' => $name, 'payload' => $payload, 'baseline' => baseline( $name, $args ), 'created' => current_time( 'mysql', true ), 'state' => 'pending', 'outcome' => '' ) );
	if ( ! $ok ) {
		throw new \DomainException( 'Could not enqueue. Retry using the same request_key.' );
	}
	$id = (int) $wpdb->insert_id;
	if ( $direct ) {
		decide( $id, true );
		$status = job_status( $id );
		return array( 'job' => $id, 'state' => $status['state'], 'outcome' => $status['outcome'] );
	}
	return array( 'job' => $id, 'state' => 'pending', 'review' => admin_url( 'admin.php?page=sitevibe' ) );
}

function decide( $id, $approve ) {
	global $wpdb;
	$table = table();
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d AND owner=%d', $table, $id, get_current_user_id() ) );
	if ( ! $row || 'pending' !== $row->state || 1 !== $wpdb->update( $table, array( 'state' => 'processing' ), array( 'id' => $id, 'state' => 'pending' ) ) ) {
		throw new \DomainException( 'Request already handled or unavailable.' );
	}
	$outcome = array( 'fingerprint' => hash( 'sha256', $row->tool . $row->payload ) );
	$state = 'rejected';
	if ( $approve ) {
		try {
			$args = json_decode( $row->payload, true );
			if ( $row->baseline !== baseline( $row->tool, $args ) ) {
				throw new \DomainException( 'Target changed since proposal. Submit a fresh proposal.' );
			}
			$result = perform( $row->tool, $args );
			$outcome['result'] = array_intersect_key( $result, array_flip( array( 'id', 'updated_widget', 'taxonomy' ) ) );
			$post_type = catalog()[ $row->tool ]['post_type'] ?? null;
			if ( str_starts_with( $row->tool, 'custom_content_' ) ) {
				$post_type = $args['type'];
			}
			if ( $post_type ) {
				$post = ! empty( $result['id'] ) ? get_post( $result['id'] ) : null;
				if ( ! $post || $post->post_type !== $post_type ) {
					throw new \DomainException( 'WordPress did not return a verifiable post ID. Inspect the target before retrying.' );
				}
				$outcome['readback'] = array( 'tool' => qualified_tool( site_tool_prefix(), 'content_read' ), 'arguments' => array( 'id' => $post->ID ), 'status' => $post->post_status );
			}
			$state = 'applied';
		} catch ( \Throwable $error ) {
			$state = 'failed';
			$outcome['message'] = $error instanceof \DomainException ? $error->getMessage() : record_incident( $row->tool, $error );
		}
	}
	if ( 1 !== $wpdb->update( $table, array( 'state' => $state, 'outcome' => wp_json_encode( $outcome ), 'payload' => '' ), array( 'id' => $id ) ) ) {
		throw new \DomainException( 'Could not finalize the audit record. Inspect the target before retrying.' );
	}
}

function job_status( $id ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id,tool,state,outcome FROM %i WHERE id=%d AND owner=%d', table(), $id, get_current_user_id() ), ARRAY_A );
	if ( ! $row ) {
		throw new \DomainException( 'Unknown job.' );
	}
	$row['outcome'] = json_decode( $row['outcome'], true );
	unset( $row['outcome']['fingerprint'] );
	return $row;
}

