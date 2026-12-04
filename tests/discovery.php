<?php
/** A provider unknown to SiteVibe participates through normal WordPress registration hooks. */
if ( ! defined( 'SITEVIBE_TEST' ) ) { exit; }
$GLOBALS['wp_filter']['init'][10][] = array( 'accepted_args' => 0, 'function' => static function () {
	register_post_type( 'sv_project', array( 'public' => true, 'show_in_rest' => false, 'supports' => array( 'title', 'custom-fields' ) ) );
	register_taxonomy( 'qa_service', 'sv_project', array( 'public' => true ) );
	register_post_meta( 'sv_project', 'project_service', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true ) );
	register_post_type( 'qa_book', array( 'public' => true, 'show_in_rest' => true, 'rest_base' => 'qa-books', 'supports' => array( 'title', 'editor' ), 'label' => 'QA books' ) );
} );
$GLOBALS['wp_filter']['wp_abilities_api_init'][10][] = array( 'accepted_args' => 0, 'function' => static function () {
	foreach ( array( 'read', 'change', 'hidden', 'denied', 'ambiguous' ) as $action ) {
		wp_register_ability( 'qa-library/' . $action, array(
			'label' => 'QA ' . $action, 'description' => 'Disposable provider fixture', 'category' => 'site',
			'input_schema' => array( 'type' => 'object', 'properties' => array( 'value' => array( 'type' => 'string' ) ), 'required' => array( 'value' ), 'additionalProperties' => false ),
			'permission_callback' => static fn( $input ) => current_user_can( 'manage_options' ) && 'denied' !== $action,
			'execute_callback' => static function ( $input ) use ( $action ) {
				if ( 'change' === $action ) { update_option( 'sv_discovery_fixture', $input['value'] ); }
				return array( 'value' => $input['value'] );
			},
			'meta' => array( 'show_in_rest' => 'hidden' !== $action, 'annotations' => array( 'readonly' => 'change' !== $action, 'destructive' => 'ambiguous' === $action ) ),
		) );
	}
} );
require __DIR__ . '/smoke.php';
wp_set_current_user( 1 );
$cfg['primary_scope'] = 'direct';
update_option( 'sitevibe_access', $cfg );
$call = static function ( $name, $args ) use ( $key ) {
	$response = sv_rpc( 'tools/call', array( 'name' => SiteVibe\qualified_tool( SiteVibe\site_tool_prefix(), $name ), 'arguments' => $args ), $key )->get_data();
	sv_check( ! isset( $response['error'] ), wp_json_encode( $response ) );
	return $response['result'];
};
$value = static function ( $response ) {
	sv_check( empty( $response['isError'] ), wp_json_encode( $response ) );
	return json_decode( $response['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR );
};
$write = static fn() => array( 'target_site' => home_url(), 'request_key' => wp_generate_uuid4() );
$types = $value( $call( 'content_types', array() ) );
sv_check( in_array( 'qa_book', array_column( $types, 'type' ), true ), 'External CPT discovered' );
$job = $value( $call( 'cpt_qa_book_create', $write() + array( 'title' => 'A book', 'content' => 'Draft manuscript' ) ) );
sv_check( 'applied' === $job['state'], wp_json_encode( $job ) );
$target = $job['outcome']['readback']['arguments'];
sv_check( 'Draft manuscript' === $value( $call( 'content_read', $target ) )['content'], 'Independent CPT read' );
$job = $value( $call( 'cpt_qa_book_update', $write() + $target + array( 'content' => 'Edited' ) ) );
sv_check( 'applied' === $job['state'] && 'Edited' === $value( $call( 'cpt_qa_book_read', $target ) )['content']['raw'], 'CPT update passed through native controller' );
$native = array_column( $types, null, 'type' )['sv_project'];
sv_check( $native['create_tool'] === SiteVibe\qualified_tool( SiteVibe\site_tool_prefix(), 'custom_content_create' ), 'No-REST type is actionable' );
$project = array( 'type' => 'sv_project' );
$created = array();
for ( $i = 1; $i <= 9; $i++ ) {
	$args = $project + $write() + array( 'title' => 'QA project ' . $i, 'content' => 'Original body' );
	$job = $value( $call( 'custom_content_create', $args ) );
	sv_check( 'applied' === $job['state'], wp_json_encode( $job ) );
	$target = $job['outcome']['readback']['arguments'];
	$saved = $value( $call( 'content_read', $target ) );
	sv_check( 'sv_project' === $saved['type'] && 'draft' === $saved['status'] && 'Original body' === $saved['content'], 'Independent project readback' );
	sv_check( $job['job'] === $value( $call( 'custom_content_create', $args ) )['job'], 'Duplicate request reuses job' );
	$created[] = $target['id'];
}
sv_check( 9 === count( array_unique( $created ) ), 'Nine separate projects' );
$term = wp_insert_term( wp_generate_uuid4(), 'qa_service' );
$save = $value( $call( 'custom_content_terms', $write() + $project + $target + array( 'taxonomy' => 'qa_service', 'term_ids' => array( (int) $term['term_id'] ) ) ) );
sv_check( 'applied' === $save['state'] && in_array( (int) $term['term_id'], $value( $call( 'content_read', $target ) )['terms']['qa_service'], true ), 'Project taxonomy persisted' );
$save = $value( $call( 'custom_content_update', $write() + $project + $target + array( 'excerpt' => 'Updated summary' ) ) );
sv_check( 'applied' === $save['state'] && 'Updated summary' === $value( $call( 'content_read', $target ) )['excerpt'], 'Project update persisted' );
$save = $value( $call( 'content_meta_update', $write() + $target + array( 'key' => 'project_service', 'value' => 'Design' ) ) );
sv_check( 'applied' === $save['state'] && 'Design' === $value( $call( 'content_meta_read', $target ) )['fields']['project_service']['value'], 'Registered project field persisted' );
sv_check( ! empty( $call( 'custom_content_update', $write() + $target + array( 'type' => 'page', 'title' => 'Wrong type' ) )['isError'] ), 'Wrong type rejected' );
$list = $value( $call( 'abilities_list', array( 'search' => 'qa-library/' ) ) );
sv_check( 4 === $list['total'] && ! in_array( 'qa-library/hidden', array_column( $list['abilities'], 'ability' ), true ), 'Only external abilities discovered' );
$describe = $value( $call( 'ability_describe', array( 'ability' => 'qa-library/change' ) ) );
sv_check( 'write' === $describe['mode'] && array( 'value' ) === $describe['input_schema']['required'], 'Schema discovery' );
$input = array( 'input_json' => '{"value":"independent-provider"}' );
sv_check( 'independent-provider' === $value( $call( 'ability_read', $input + array( 'ability' => 'qa-library/read' ) ) )['result']['value'], 'External provider read' );
foreach ( array( 'change', 'ambiguous', 'denied', 'hidden' ) as $action ) {
	sv_check( ! empty( $call( 'ability_read', $input + array( 'ability' => 'qa-library/' . $action ) )['isError'] ), 'Read permission boundary ' . $action );
}
sv_check( ! empty( $call( 'ability_read', array( 'input_json' => '{}', 'ability' => 'qa-library/read' ) )['isError'] ), 'Provider schema validated' );
$cfg['primary_scope'] = 'operate';
update_option( 'sitevibe_access', $cfg );
delete_option( 'sv_discovery_fixture' );
$job = $value( $call( 'ability_run', $write() + $input + array( 'ability' => 'qa-library/change' ) ) );
sv_check( 'pending' === $job['state'] && false === get_option( 'sv_discovery_fixture' ), 'Change waits for approval' );
SiteVibe\decide( $job['job'], true );
sv_check( 'applied' === SiteVibe\job_status( $job['job'] )['state'] && 'independent-provider' === get_option( 'sv_discovery_fixture' ), 'Independent provider write' );
delete_option( 'sv_discovery_fixture' );
delete_option( 'sitevibe_access' );
echo " Dynamic provider discovery, permissions, native input validation, review and custom post type round trips passed.\n";
