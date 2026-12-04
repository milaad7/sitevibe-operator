<?php
/** Site-local credentials and a pre-registered OAuth authorization-code client. @package SiteVibe */
namespace SiteVibe;
defined( 'ABSPATH' ) || exit;

function endpoint() {
	return rest_url( 'sitevibe/v1/mcp' );
}

function google_callback( $uri ) {
	// Compare the concrete URI again at authorization and exchange.
	return is_string( $uri ) && preg_match( '~^https://oauth-redirect(?:-sandbox|-test)?\.googleusercontent\.com/[ra]/[A-Za-z0-9_-][A-Za-z0-9._-]{0,255}$~D', $uri );
}

function supported_callback( $uri ) {
	return is_string( $uri ) && ( google_callback( $uri ) || 'https://claude.ai/api/mcp/auth_callback' === $uri || preg_match( '~^https://chatgpt\.com/(?:connector_platform_oauth_redirect|connector/oauth/[A-Za-z0-9_-]{1,200})$~D', $uri ) );
}

function registration_mac( $label, $uri, $cfg ) {
	return hash_hmac( 'sha256', wp_json_encode( array( $label, $uri, endpoint(), $cfg['client_id'] ) ), wp_salt( 'auth' ) );
}

function register_chat_client( $request ) {
	$p = $request->get_json_params();
	$c = credential();
	$uris = $p['redirect_uris'] ?? null;
	$method = $p['token_endpoint_auth_method'] ?? 'client_secret_basic';
	if ( ! is_ssl() || ! $c || ! is_array( $uris ) || ! array_is_list( $uris ) || ! $uris || count( $uris ) > 6 || ! in_array( $method, array( 'none', 'client_secret_post', 'client_secret_basic' ), true ) ) {
		return new \WP_REST_Response( array( 'error' => 'invalid_client_metadata' ), 400 );
	}
	foreach ( $uris as $uri ) {
		if ( ! supported_callback( $uri ) ) {
			return new \WP_REST_Response( array( 'error' => 'invalid_redirect_uri' ), 400 );
		}
	}
	$data = issue_oauth_client( $c, $uris, $method );
	$data['token_endpoint_auth_method'] = $method;
	$data['redirect_uris'] = $uris;
	$data['grant_types'] = array( 'authorization_code', 'refresh_token' );
	$data['response_types'] = array( 'code' );
	return new \WP_REST_Response( $data, 201, array( 'Cache-Control' => 'no-store' ) );
}

// Each tag authenticates one exact callback for this site, access generation and nonce.
function issue_oauth_client( $cfg, $uris, $method ) {
	$label = 'svd.' . $method . '.' . bin2hex( random_bytes( 16 ) );
	$tags = array_map( static fn( $uri ) => registration_mac( $label, $uri, $cfg ), $uris );
	$id = $label . '.' . implode( '.', $tags );
	$data = array( 'client_id' => $id );
	if ( 'none' !== $method ) {
		$data['client_secret'] = registration_mac( 'secret.' . $id, '', $cfg );
		$data['client_secret_expires_at'] = 0;
	}
	return $data;
}

function client_method( $cfg, $id, $uri ) {
	if ( ! $cfg || ! is_string( $id ) || ! is_string( $uri ) || '' === $uri ) {
		return '';
	}
	if ( str_starts_with( $id, 'svd.' ) && supported_callback( $uri ) && preg_match( '/^(svd\.(none|client_secret_post|client_secret_basic|manual)\.[a-f0-9]{32})((?:\.[a-f0-9]{64}){1,6})$/D', $id, $parts ) ) {
		$tag = registration_mac( $parts[1], $uri, $cfg );
		return in_array( $tag, explode( '.', $parts[3] ), true ) ? $parts[2] : '';
	}
	if ( $id === $cfg['client_id'] && $uri === $cfg['redirect'] ) {
		return 'legacy';
	}
	if ( supported_callback( $uri ) && preg_match( '/^(none|client_secret_post)\.([a-f0-9]{32})\.([a-f0-9]{64})$/D', $id, $m ) && hash_equals( registration_mac( $m[1] . '.' . $m[2], $uri, $cfg ), $m[3] ) ) {
		return $m[1];
	}
	return '';
}

function issuer() {
	return untrailingslashit( home_url( '/sitevibe-auth' ) );
}

function credential() {
	return get_option( 'sitevibe_access', array() );
}

function client_meta_key() {
	global $wpdb;
	return $wpdb->prefix . 'sitevibe_clients';
}

function access_scope( $cfg, $key ) {
	if ( empty( $cfg ) ) {
		return '';
	}
	if ( str_starts_with( $key, 'svc.' ) ) {
		$digest = hash( 'sha256', $key );
		$resource = endpoint();
		foreach ( get_user_meta( $cfg['owner'], client_meta_key() ) as $client ) {
			if ( $cfg['client_id'] === $client['generation'] && ( $client['resource'] ?? $resource ) === $resource && hash_equals( $client['hash'], $digest ) ) {
				return $client['scope'];
			}
		}
		return '';
	}
	if ( hash_equals( $cfg['key_hash'], hash( 'sha256', $key ) ) ) {
		return $cfg['primary_scope'] ?? 'operate';
	}
	if ( preg_match( '/^(?:sv1|svg)\.([0-9]{10})\.([a-f0-9]{64})$/D', $key, $parts ) && (int) $parts[1] > time() && hash_equals( token_signature( $cfg, $parts[1], str_starts_with( $key, 'svg.' ) ), $parts[2] ) ) {
		return $cfg['primary_scope'] ?? 'operate';
	}
	return '';
}

function challenge( $request ) {
	$scope = authenticated_scope( $request, credential() );
	return is_wp_error( $scope ) ? $scope : true;
}

function authenticated_scope( $request, $cfg ) {
	if ( ! is_ssl() ) {
		return new \WP_Error( 'https_required', 'HTTPS required.', array( 'status' => 403 ) );
	}
	$origin = $request->get_header( 'origin' );
	$home = wp_parse_url( home_url() );
	$expected = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
	if ( null !== $origin && $expected !== $origin ) {
		return new \WP_Error( 'origin_denied', 'Origin denied.', array( 'status' => 403 ) );
	}
	$header = $request->get_header( 'authorization' );
	if ( ! empty( $cfg ) && preg_match( '/^Bearer ([A-Za-z0-9._-]+)$/Di', (string) $header, $m ) ) {
		$scope = access_scope( $cfg, $m[1] );
		if ( in_array( $scope, array( 'read', 'operate', 'direct' ), true ) && user_can( $cfg['owner'], 'manage_options' ) ) {
			return $scope;
		}
	}
	return new \WP_Error( 'sitevibe_unauthorized', 'Valid SiteVibe credential required.', array( 'status' => 401 ) );
}

function token_signature( $cfg, $expiry, $chat = false ) {
	return hash_hmac( 'sha256', implode( '|', array( endpoint(), $cfg['client_id'], $cfg['owner'], $chat ? 'chat.' . $expiry : $expiry ) ), wp_salt( 'auth' ) . $cfg['key_hash'] );
}

function oauth_boot() {
	add_action( 'parse_request', static function () {
		$path = wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), PHP_URL_PATH );
		if ( ! is_string( $path ) || ! str_contains( $path, '/.well-known/' ) ) {
			return;
		}
		$issuer_path = wp_parse_url( issuer(), PHP_URL_PATH );
		if ( '/.well-known/oauth-authorization-server' . $issuer_path === $path || $issuer_path . '/.well-known/oauth-authorization-server' === $path ) {
			wp_send_json( array(
				'issuer' => issuer(), 'authorization_endpoint' => admin_url( 'admin-post.php?action=sitevibe_authorize' ),
				'token_endpoint' => rest_url( 'sitevibe/v1/token' ), 'response_types_supported' => array( 'code' ),
				'grant_types_supported' => array( 'authorization_code', 'refresh_token' ), 'code_challenge_methods_supported' => array( 'S256' ),
				'registration_endpoint' => rest_url( 'sitevibe/v1/register' ),
				'token_endpoint_auth_methods_supported' => array( 'none', 'client_secret_post', 'client_secret_basic' ), 'scopes_supported' => array( 'site:operate', 'offline_access' ),
			) );
		}
		if ( '/.well-known/oauth-protected-resource' . wp_parse_url( endpoint(), PHP_URL_PATH ) === $path ) {
			wp_send_json( resource_metadata() );
		}
	}, 0 );
}
oauth_boot();

function resource_metadata() {
	return array( 'resource' => endpoint(), 'authorization_servers' => array( issuer() ), 'scopes_supported' => array( 'site:operate', 'offline_access' ), 'bearer_methods_supported' => array( 'header' ) );
}

function authorize() {
	$cfg = credential();
	$post = 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );
	$data = wp_unslash( $post ? $_POST : $_GET );
	$fields = array( 'client_id', 'redirect_uri', 'state', 'resource', 'code_challenge', 'code_challenge_method', 'response_type', 'scope' );
	$p = array();
	foreach ( $fields as $field ) {
		$p[ $field ] = isset( $data[ $field ] ) && is_string( $data[ $field ] ) ? $data[ $field ] : '';
	}
	if ( ! isset( $data['resource'] ) && google_callback( $p['redirect_uri'] ) ) {
		$p['resource'] = endpoint();
	}
	if ( ! is_ssl() || ! current_user_can( 'manage_options' ) || get_current_user_id() !== ( $cfg['owner'] ?? 0 ) || ! client_method( $cfg, $p['client_id'], $p['redirect_uri'] ) || $p['resource'] !== endpoint() || 'code' !== $p['response_type'] || 'S256' !== $p['code_challenge_method'] || ! preg_match( '/^[A-Za-z0-9_-]{43}$/D', $p['code_challenge'] ) || array_diff( array_filter( explode( ' ', $p['scope'] ) ), array( 'site:operate', 'offline_access' ) ) || strlen( $p['state'] ) > 2048 ) {
		wp_die( esc_html__( 'Invalid SiteVibe authorization request.', 'sitevibe' ), '', array( 'response' => 403 ) );
	}
	$action = 'sitevibe_consent_' . hash( 'sha256', wp_json_encode( $p ) );
	nocache_headers();
	send_frame_options_header();
	if ( ! $post ) {
		$policy = array( 'read' => __( 'Read only', 'sitevibe' ), 'operate' => __( 'Review changes in WordPress', 'sitevibe' ), 'direct' => __( 'Apply permitted changes directly', 'sitevibe' ) );
		$html = '<h1>SiteVibe</h1><p>' . esc_html__( 'Authorize this assistant with the permissions configured for this site.', 'sitevibe' ) . '</p><p>' . esc_html( $policy[ $cfg['primary_scope'] ?? 'operate' ] ) . '</p><p><code>' . esc_html( $p['redirect_uri'] ) . '</code></p>';
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sitevibe_authorize">';
		foreach ( $p as $k => $v ) {
			$html .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		$html .= wp_nonce_field( $action, '_wpnonce', false, false ) . '<button>' . esc_html__( 'Approve connection', 'sitevibe' ) . '</button></form>';
		$tags = array( 'h1' => array(), 'p' => array(), 'code' => array(), 'form' => array( 'method' => true, 'action' => true ), 'input' => array( 'type' => true, 'name' => true, 'value' => true ), 'button' => array() );
		wp_die( wp_kses( $html, $tags ), 'SiteVibe', array( 'response' => 200 ) );
	}
	check_admin_referer( $action );
	$code = bin2hex( random_bytes( 32 ) );
	if ( ! set_transient( 'sitevibe_code_' . hash( 'sha256', $code ), array( 'client' => $p['client_id'], 'uri' => $p['redirect_uri'], 'resource' => $p['resource'], 'offline' => in_array( 'offline_access', explode( ' ', $p['scope'] ), true ), 'challenge' => $p['code_challenge'], 'exp' => time() + 120 ), 120 ) ) {
		wp_die( esc_html__( 'Cannot issue authorization code.', 'sitevibe' ) );
	}
	// Exact HTTPS callback pre-registered by the site owner, verified above.
	add_filter( 'allowed_redirect_hosts', static function ( $hosts ) use ( $p ) {
		$hosts[] = wp_parse_url( $p['redirect_uri'], PHP_URL_HOST );
		return $hosts;
	} );
	wp_safe_redirect( add_query_arg( array( 'code' => $code, 'state' => rawurlencode( $p['state'] ) ), $p['redirect_uri'] ) );
	exit;
}

// On this public OAuth route, Basic identifies an OAuth client, not a WordPress user.
add_filter( 'application_password_is_api_request', static function ( $is_api ) {
	return '/sitevibe/v1/token' === ( $GLOBALS['wp']->query_vars['rest_route'] ?? '' ) ? false : $is_api;
} );

function exchange( $request ) {
	$p = $request->get_body_params();
	$c = credential();
	$error = new \WP_REST_Response( array( 'error' => 'invalid_grant' ), 400 );
	$authorization = $request->get_header( 'authorization' );
	$basic = null !== $authorization && '' !== $authorization;
	if ( $basic ) {
		if ( isset( $p['client_secret'] ) || ! preg_match( '~^Basic ([A-Za-z0-9+/=]+)$~iD', $authorization, $matches ) ) {
			return $error;
		}
		$decoded = base64_decode( $matches[1], true );
		if ( false === $decoded || ! str_contains( $decoded, ':' ) ) {
			return $error;
		}
		list( $user, $password ) = explode( ':', $decoded, 2 );
		$user = urldecode( $user );
		if ( isset( $p['client_id'] ) && $p['client_id'] !== $user ) {
			return $error;
		}
		$p['client_id'] = $user;
		$p['client_secret'] = urldecode( $password );
	}
	$id = $p['client_id'] ?? '';
	$refreshing = 'refresh_token' === ( $p['grant_type'] ?? '' );
	$refresh = $p['refresh_token'] ?? '';
	$refresh_key = is_string( $refresh ) ? 'sitevibe_rt_' . hash( 'sha256', $refresh ) : '';
	$saved = $refreshing && $refresh_key ? get_transient( $refresh_key ) : false;
	$uri = $refreshing ? ( $saved['uri'] ?? '' ) : ( $p['redirect_uri'] ?? '' );
	$method = client_method( $c, $id, $uri );
	$secret = $p['client_secret'] ?? '';
	if ( ! is_ssl() || ! $method || ! user_can( $c['owner'], 'manage_options' ) || ! is_string( $secret ) ) {
		return $error;
	}
	if ( 'manual' !== $method && $basic !== ( 'client_secret_basic' === $method ) ) {
		return $error;
	}
	if ( 'legacy' === $method ) {
		if ( ! hash_equals( $c['secret_hash'], hash( 'sha256', $secret ) ) ) {
			return $error;
		}
	} elseif ( 'none' !== $method ) {
		$expected = registration_mac( 'secret.' . $id, str_starts_with( $id, 'svd.' ) ? '' : $uri, $c );
		if ( ! hash_equals( $expected, $secret ) ) {
			return $error;
		}
	}
	$resource = $p['resource'] ?? ( $saved['resource'] ?? ( google_callback( $uri ) ? endpoint() : '' ) );
	if ( endpoint() !== $resource ) {
		return $error;
	}
	$persistent = google_callback( $uri ) && 'none' !== $method;

	if ( $refreshing ) {
		if ( ! $saved || $saved['client'] !== $id || $saved['generation'] !== $c['client_id'] || $saved['resource'] !== endpoint() || ( ! $persistent && ! delete_transient( $refresh_key ) ) ) {
			return $error;
		}
		$offline = true;
	} else {
		if ( 'authorization_code' !== ( $p['grant_type'] ?? '' ) || ! is_string( $p['code'] ?? null ) || ! is_string( $p['code_verifier'] ?? null ) || ! preg_match( '/^[A-Za-z0-9._-]{43,128}$/D', $p['code_verifier'] ) ) {
			return $error;
		}
		$key = 'sitevibe_code_' . hash( 'sha256', $p['code'] );
		$grant = get_transient( $key );
		$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $p['code_verifier'], true ) ), '+/', '-_' ), '=' );
		if ( ! $grant || $grant['exp'] < time() || $grant['client'] !== $id || ( $grant['uri'] ?? $uri ) !== $uri || ( $grant['resource'] ?? $resource ) !== $resource || ! hash_equals( $grant['challenge'], $challenge ) || ! delete_transient( $key ) ) {
			return $error;
		}
		$offline = ! empty( $grant['offline'] );
	}
	$exp = time() + HOUR_IN_SECONDS;
	$chat = 'legacy' !== $method;
	$data = array( 'access_token' => ( $chat ? 'svg.' : 'sv1.' ) . $exp . '.' . token_signature( $c, $exp, $chat ), 'token_type' => 'Bearer', 'expires_in' => HOUR_IN_SECONDS, 'scope' => 'site:operate' );
	if ( $offline ) {
		$reuse = $refreshing && $persistent;
		$next = $reuse ? $refresh : bin2hex( random_bytes( 32 ) );
		if ( ! set_transient( 'sitevibe_rt_' . hash( 'sha256', $next ), array( 'client' => $id, 'generation' => $c['client_id'], 'uri' => $uri, 'resource' => endpoint() ), 30 * DAY_IN_SECONDS ) && ! ( $reuse && get_transient( $refresh_key ) === $saved ) ) {
			return new \WP_REST_Response( array( 'error' => 'server_error' ), 500 );
		}
		$data['refresh_token'] = $next;
		$data['scope'] .= ' offline_access';
	}
	return new \WP_REST_Response( $data, 200, array( 'Cache-Control' => 'no-store' ) );
}
