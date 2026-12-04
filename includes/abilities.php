<?php
/** Discover external-facing operations from installed WordPress providers. @package SiteVibe */
namespace SiteVibe;
defined( 'ABSPATH' ) || exit;

function ability_tools( $f ) {
	$name = array( 'ability' => array( 'type' => 'string', 'pattern' => '^[a-z0-9-]+/[a-z0-9-]+$' ) );
	$call = $name + array( 'input_json' => $f['long'] );
	return array(
		'abilities_list' => tool( 'Discover actions provided by installed plugins and WordPress. Search by namespace, name or label before concluding a task is unavailable. Returns 25 per page.', array( 'search' => $f['text'], 'page' => $f['id'] ) ),
		'ability_describe' => tool( 'Read an installed ability’s current input and output schemas and whether it uses review.', $name, array( 'ability' ) ),
		'ability_read' => tool( 'Execute a provider-declared read-only ability. Supply input_json matching ability_describe, omit for no input.', $call, array( 'ability' ) ),
		'ability_run' => tool( 'Run a provider write through the site change policy. Inspect its contract with ability_describe first. Supply input_json matching its schema.', $call, array( 'ability' ), 'manage_options', true ),
	);
}

function external_ability( $ability ) {
	if ( ! $ability ) {
		return false;
	}
	$mcp = $ability->get_meta_item( 'mcp', array() );
	if ( is_array( $mcp ) && array_key_exists( 'public', $mcp ) ) {
		return true === $mcp['public'];
	}
	return true === $ability->get_meta_item( 'show_in_rest', false );
}

function ability_mode( $ability ) {
	$annotations = $ability->get_meta_item( 'annotations', array() );
	return true === ( $annotations['readonly'] ?? false ) && true !== ( $annotations['destructive'] ?? null ) ? 'read' : 'write';
}

function ability_action( $name, $args ) {
	if ( 'abilities_list' === $name ) {
		$found = array();
		$search = trim( $args['search'] ?? '' );
		foreach ( wp_get_abilities() as $ability ) {
			if ( ! external_ability( $ability ) ) {
				continue;
			}
			$label = $ability->get_label();
			if ( '' !== $search && false === stripos( $ability->get_name() . ' ' . $label, $search ) ) {
				continue;
			}
			$found[] = array( 'ability' => $ability->get_name(), 'label' => $label, 'mode' => ability_mode( $ability ) );
		}
		return array( 'total' => count( $found ), 'abilities' => array_slice( $found, ( ( $args['page'] ?? 1 ) - 1 ) * 25, 25 ) );
	}
	$ability = wp_get_abilities()[ $args['ability'] ] ?? null;
	if ( ! external_ability( $ability ) ) {
		throw new \DomainException( 'Ability unavailable for external use. Refresh abilities_list.' );
	}
	$mode = ability_mode( $ability );
	if ( 'ability_describe' === $name ) {
		return array( 'ability' => $ability->get_name(), 'description' => $ability->get_description(), 'mode' => $mode, 'input_schema' => $ability->get_input_schema(), 'output_schema' => $ability->get_output_schema() );
	}
	if ( ( 'ability_read' === $name ) !== ( 'read' === $mode ) ) {
		throw new \DomainException( 'Use the tool for the current ability mode.' );
	}
	try {
		$input = isset( $args['input_json'] ) ? json_decode( $args['input_json'], true, 64, JSON_THROW_ON_ERROR ) : null;
	} catch ( \JsonException $error ) {
		throw new \DomainException( 'Invalid input_json. Supply JSON matching the provider schema.' );
	}
	// Match core's REST permission boundary even when a provider serves cached execution results.
	if ( true !== $ability->check_permissions( $input ) ) {
		throw new \DomainException( 'The provider denied permission for this ability and input.' );
	}
	$result = $ability->execute( $input );
	if ( is_wp_error( $result ) ) {
		throw new \DomainException( 'Ability ' . $ability->get_name() . ' returned ' . sanitize_key( $result->get_error_code() ) . ': ' . wp_strip_all_tags( $result->get_error_message() ) );
	}
	if ( 'read' === $mode ) {
		return array( 'ability' => $ability->get_name(), 'result' => $result );
	}
	// Job history keeps references, never a copy of arbitrary provider output.
	return is_array( $result ) && isset( $result['id'] ) && is_scalar( $result['id'] ) ? array( 'id' => $result['id'] ) : array();
}
