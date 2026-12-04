<?php
/** Executed only inside a disposable WordPress Playground instance. */
if ( ! defined( 'SITEVIBE_TEST' ) ) { exit; }
require_once ( getenv( 'SITEVIBE_TEST_WP' ) ?: '/wordpress' ) . '/wp-load.php';
function sv_check( $ok, $label ) {
	if ( ! $ok ) { throw new RuntimeException( $label ); }
}
$_SERVER['HTTPS'] = 'on';
wp_set_current_user( 1 );
$key = bin2hex( random_bytes( 32 ) );
$cfg = array( 'owner' => 1, 'key_hash' => hash( 'sha256', $key ), 'client_id' => 'test', 'secret_hash' => hash( 'sha256', 'local-secret' ), 'redirect' => 'https://client.example/callback' );
update_option( 'sitevibe_access', $cfg );
$legacy_callback = 'https://chatgpt.com/connector/oauth/qa-legacy';
$label = 'none.' . str_repeat( 'a', 32 );
$legacy_client = $label . '.' . SiteVibe\registration_mac( $label, $legacy_callback, $cfg );
sv_check( 'none' === SiteVibe\client_method( $cfg, $legacy_client, $legacy_callback ), 'Pre-upgrade DCR registration retained' );
foreach ( array( '', '-sandbox', '-test' ) as $host_suffix ) {
	foreach ( array( 'a', 'r' ) as $path ) {
		sv_check( SiteVibe\google_callback( 'https://oauth-redirect' . $host_suffix . '.googleusercontent.com/' . $path . '/qa-site' ), 'Documented Google redirect family' );
	}
}
wp_set_current_user( 0 );
function sv_rpc( $method, $params, $token ) {
	$r = new WP_REST_Request( 'POST', '/sitevibe/v1/mcp' );
	$r->set_header( 'Content-Type', 'application/json' );
	$r->set_header( 'Authorization', 'Bearer ' . $token );
	$r->set_body( wp_json_encode( array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params ) ) );
	return rest_do_request( $r );
}
sv_check( 401 === sv_rpc( 'ping', array(), 'invalid' )->get_status(), 'Unauthorized' );
sv_check( '2025-06-18' === sv_rpc( 'initialize', array( 'protocolVersion' => '2025-06-18' ), $key )->get_data()['result']['protocolVersion'], 'Negotiation' );
$list = sv_rpc( 'tools/list', array(), $key )->get_data()['result']['tools'];
sv_check( in_array( SiteVibe\qualified_tool( SiteVibe\site_tool_prefix(), 'pages_create' ), array_column( $list, 'name' ), true ), 'Discovery' );
$reader = 'svc.' . bin2hex( random_bytes( 32 ) );
$client = array( 'generation' => 'test', 'hash' => hash( 'sha256', $reader ), 'scope' => 'read' );
add_user_meta( 1, SiteVibe\client_meta_key(), $client );
$read_tools = sv_rpc( 'tools/list', array(), $reader )->get_data()['result']['tools'];
sv_check( in_array( SiteVibe\qualified_tool( SiteVibe\site_tool_prefix(), 'pages_read' ), array_column( $read_tools, 'name' ), true ) && ! in_array( SiteVibe\qualified_tool( SiteVibe\site_tool_prefix(), 'pages_create' ), array_column( $read_tools, 'name' ), true ), 'Read-only discovery' );
sv_check( -32602 === sv_rpc( 'tools/call', array( 'name' => 'pages_create' ), $reader )->get_data()['error']['code'], 'Read-only call restriction' );
delete_user_meta( 1, SiteVibe\client_meta_key(), $client );
$client['resource'] = 'https://another.example/mcp';
add_user_meta( 1, SiteVibe\client_meta_key(), $client );
sv_check( 401 === sv_rpc( 'ping', array(), $reader )->get_status(), 'Named key is bound to endpoint' );
delete_user_meta( 1, SiteVibe\client_meta_key(), $client );
sv_check( 401 === sv_rpc( 'ping', array(), $reader )->get_status() && 200 === sv_rpc( 'ping', array(), $key )->get_status(), 'Independent revocation' );
$throw = static function () { throw new RuntimeException( 'private fixture message' ); };
add_filter( 'sitevibe_tools', $throw );
$failure = sv_rpc( 'tools/list', array(), $key )->get_data();
remove_filter( 'sitevibe_tools', $throw );
$incident = get_option( 'sitevibe_last_incident' );
sv_check( str_contains( wp_json_encode( $failure ), $incident['reference'] ) && ! str_contains( wp_json_encode( array( $failure, $incident ) ), 'private fixture message' ), 'Redacted incident reference' );
$run = wp_generate_uuid4();
$args = array( 'name' => 'pages_create', 'arguments' => array( 'request_key' => 'first-' . $run, 'title' => 'نمونه' ) );
sv_check( -32602 === sv_rpc( 'tools/call', $args, $key )->get_data()['error']['code'], 'Legacy writes require a target site' );
$args['arguments']['target_site'] = home_url();
$reply = sv_rpc( 'tools/call', $args, $key )->get_data();
$job = json_decode( $reply['result']['content'][0]['text'], true );
sv_check( 'pending' === $job['state'], 'Create proposal' );
sv_check( 0 === get_current_user_id(), 'User restoration' );
sv_check( $reply === sv_rpc( 'tools/call', $args, $key )->get_data() || $job['job'] === json_decode( sv_rpc( 'tools/call', $args, $key )->get_data()['result']['content'][0]['text'], true )['job'], 'Idempotency' );
wp_set_current_user( 1 );
SiteVibe\decide( $job['job'], true );
$status = SiteVibe\job_status( $job['job'] );
sv_check( 'applied' === $status['state'], wp_json_encode( $status ) );
$id = $status['outcome']['result']['id'];
sv_check( 'draft' === get_post_status( $id ), 'Draft default' );
$j = SiteVibe\enqueue( 'pages_update', array( 'id' => $id, 'title' => 'AI edit' ), 'page-edit-' . $run );
wp_update_post( array( 'ID' => $id, 'post_title' => 'Human edit' ) );
SiteVibe\decide( $j['job'], true );
sv_check( 'failed' === SiteVibe\job_status( $j['job'] )['state'] && 'Human edit' === get_the_title( $id ), 'Conflict detection' );
$rejected = SiteVibe\enqueue( 'pages_update', array( 'id' => $id, 'title' => 'Rejected edit' ), 'reject-' . $run );
SiteVibe\decide( $rejected['job'], false );
sv_check( 'rejected' === SiteVibe\job_status( $rejected['job'] )['state'] && 'Human edit' === get_the_title( $id ), 'Reject without applying' );
$revisions = SiteVibe\perform( 'pages_revisions', array( 'id' => $id ) );
sv_check( ! empty( $revisions ), 'Revision discovery' );
$revision_id = (int) end( $revisions )['id'];
$restore = SiteVibe\enqueue( 'pages_restore_revision', array( 'id' => $id, 'revision' => $revision_id ), 'restore-' . $run );
SiteVibe\decide( $restore['job'], true );
sv_check( 'applied' === SiteVibe\job_status( $restore['job'] )['state'] && get_post( $id )->post_title === get_post( $revision_id )->post_title, 'Revision restoration' );
$verifier = str_repeat( 'a', 45 );
$code = 'test-code';
set_transient( 'sitevibe_code_' . hash( 'sha256', $code ), array( 'client' => 'test', 'exp' => time()+60, 'challenge' => rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ) ), 60 );
$request = new WP_REST_Request( 'POST', '/sitevibe/v1/token' );
$request->set_body_params( array( 'code' => $code, 'code_verifier' => $verifier, 'client_id' => 'test', 'client_secret' => 'local-secret', 'resource' => SiteVibe\endpoint(), 'redirect_uri' => $cfg['redirect'], 'grant_type' => 'authorization_code' ) );
$token = rest_do_request( $request )->get_data()['access_token'];
sv_check( 200 === sv_rpc( 'ping', array(), $token )->get_status(), 'OAuth token' );
sv_check( 400 === rest_do_request( $request )->get_status(), 'One-time code' );
delete_option( 'sitevibe_access' );
sv_check( 401 === sv_rpc( 'ping', array(), $token )->get_status(), 'Revocation' );
echo 'SiteVibe smoke passed.';

