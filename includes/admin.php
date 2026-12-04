<?php
/** Connection settings and human review. @package SiteVibe */
namespace SiteVibe;
defined( 'ABSPATH' ) || exit;

function menu() {
	add_menu_page( 'SiteVibe', 'SiteVibe', 'manage_options', 'sitevibe', __NAMESPACE__ . '\\dashboard', 'dashicons-networking', 62 );
}

function form_start( $op, $id = 0 ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'sitevibe_' . $op . '_' . $id );
	echo '<input type="hidden" name="action" value="sitevibe_control"><input type="hidden" name="op" value="' . esc_attr( $op ) . '"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">';
}

function state_label( $state ) {
	return match ( $state ) {
		'pending' => __( 'Pending review', 'sitevibe' ),
		'processing' => __( 'Processing', 'sitevibe' ),
		'applied' => __( 'Applied', 'sitevibe' ),
		'rejected' => __( 'Rejected', 'sitevibe' ),
		'failed' => __( 'Failed', 'sitevibe' ),
		default => $state,
	};
}

function dashboard() {
	global $wpdb;
	$config = credential();
	$verified = get_option( 'sitevibe_verified_client', '' );
	echo '<div class="wrap"><h1>SiteVibe Operator</h1><h2>' . esc_html__( 'Connect an assistant', 'sitevibe' ) . '</h2><p>MCP · Streamable HTTP</p><p><code dir="ltr">' . esc_html( endpoint() ) . '</code></p>';
	require_once __DIR__ . '/guide.php';
	connection_guide();
	if ( ! $config ) {
		form_start( 'start_chat' );
		submit_button( __( 'Set up and open ChatGPT', 'sitevibe' ) );
		echo '</form>';
		form_start( 'start_local' );
		submit_button( __( 'Enable site access', 'sitevibe' ), 'secondary' );
		echo '</form>';
	} else {
		echo '<p>' . esc_html( $verified === $config['client_id'] ? __( 'An OAuth client has successfully used a tool on this site.', 'sitevibe' ) : __( 'Site access is enabled. Verify the destination in your assistant.', 'sitevibe' ) ) . '</p>';
		echo '<a class="button button-primary" href="https://chatgpt.com/plugins">' . esc_html__( 'Open ChatGPT apps', 'sitevibe' ) . '</a>';
		$last_read = get_option( 'sitevibe_identity_read', array() );
		echo '<p>' . esc_html__( 'Site identity tool', 'sitevibe' ) . ' <code dir="ltr">' . esc_html( qualified_tool( site_tool_prefix(), 'site_info' ) ) . '</code></p>';
		if ( $config['client_id'] === ( $last_read['client'] ?? '' ) ) {
			echo '<p>' . esc_html__( 'Last OAuth identity check', 'sitevibe' ) . ' <bdi>' . esc_html( wp_date( 'Y-m-d H:i:s T', $last_read['at'] ) ) . '</bdi></p>';
		}
		if ( get_current_user_id() === $config['owner'] ) {
			connection_policy_form( $config );
			echo '<details><summary>' . esc_html__( 'Manual OAuth client', 'sitevibe' ) . '</summary>';
			form_start( 'issue_oauth' );
			echo '<label>' . esc_html__( 'Paste the exact redirect URI copied from your assistant.', 'sitevibe' ) . ' <input type="url" dir="ltr" class="regular-text" name="redirect_uri" required></label>';
			submit_button( __( 'Generate Client ID and secret', 'sitevibe' ), 'secondary' );
			echo '</form></details>';
			form_start( 'revoke' );
			submit_button( __( 'Disconnect all clients', 'sitevibe' ), 'secondary' );
			echo '</form>';
		}
	}
	if ( $config && get_current_user_id() === $config['owner'] ) {
		echo '<details><summary>' . esc_html__( 'Assistant keys', 'sitevibe' ) . '</summary>';
		foreach ( get_user_meta( $config['owner'], client_meta_key() ) as $client ) {
			form_start( 'remove_client' );
			echo '<input type="hidden" name="client" value="' . esc_attr( $client['id'] ) . '"><strong>' . esc_html( $client['label'] ) . '</strong> · ' . esc_html( $client['scope'] );
			submit_button( __( 'Revoke this key', 'sitevibe' ), 'secondary small', 'submit', false );
			echo '</form>';
		}
		form_start( 'add_client' );
		echo '<p><label>' . esc_html__( 'Assistant name', 'sitevibe' ) . ' <input required name="label" maxlength="80"></label> <select name="scope"><option value="read">' . esc_html__( 'Read only', 'sitevibe' ) . '</option><option value="direct">' . esc_html__( 'Apply permitted changes directly', 'sitevibe' ) . '</option><option value="operate">' . esc_html__( 'Review changes in WordPress', 'sitevibe' ) . '</option></select></p>';
		submit_button( __( 'Create assistant key', 'sitevibe' ), 'secondary' );
		echo '</form></details>';
	}
	echo '<h2>' . esc_html__( 'Requests and change history', 'sitevibe' ) . '</h2>';
	$incident = get_option( 'sitevibe_last_incident', array() );
	if ( $incident ) {
		echo '<details><summary>' . esc_html__( 'Last integration error', 'sitevibe' ) . '</summary><pre dir="ltr">' . esc_html( wp_json_encode( $incident, JSON_PRETTY_PRINT ) ) . '</pre></details>';
	}
	$base = admin_url( 'admin.php?page=sitevibe' );
	$index = max( 1, absint( $_GET['svpage'] ?? 1 ) );
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,tool,state,created FROM %i WHERE owner=%d ORDER BY id DESC LIMIT 21 OFFSET %d', table(), get_current_user_id(), ( $index - 1 ) * 20 ) );
	if ( ! $rows ) {
		echo '<p>' . esc_html__( 'No requests yet.', 'sitevibe' ) . '</p>';
	}
	foreach ( array_slice( $rows, 0, 20 ) as $row ) {
		echo '<p><a href="' . esc_url( add_query_arg( array( 'svjob' => $row->id, 'svpage' => $index ), $base ) ) . '"><code>' . esc_html( '#' . $row->id . ' ' . $row->tool ) . '</code></a> · ' . esc_html( state_label( $row->state ) . ' · ' . $row->created . ' UTC' ) . '</p>';
	}
	if ( $index > 1 ) {
		echo '<a href="' . esc_url( add_query_arg( 'svpage', $index - 1, $base ) ) . '">' . esc_html__( 'Newer', 'sitevibe' ) . '</a> ';
	}
	if ( count( $rows ) > 20 ) {
		echo '<a href="' . esc_url( add_query_arg( 'svpage', $index + 1, $base ) ) . '">' . esc_html__( 'Older', 'sitevibe' ) . '</a>';
	}
	if ( isset( $_GET['svjob'] ) ) {
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE owner=%d AND id=%d', table(), get_current_user_id(), absint( $_GET['svjob'] ) ) );
		if ( $row ) {
			echo '<h3>' . esc_html( '#' . $row->id . ' ' . $row->tool . ' · ' . state_label( $row->state ) ) . '</h3>';
			$data = json_decode( $row->payload ?: $row->outcome, true );
			unset( $data['fingerprint'] );
			if ( isset( $data['base64'] ) ) {
				$bytes = base64_decode( $data['base64'], true );
				$info = $bytes ? @getimagesizefromstring( $bytes ) : false;
				if ( in_array( $info['mime'] ?? '', array( 'image/png', 'image/jpeg', 'image/webp' ), true ) ) {
					echo '<img width="240" alt="' . esc_attr__( 'Upload preview', 'sitevibe' ) . '"  src="data:' . esc_attr( $info['mime'] ) . ';base64,' . esc_attr( base64_encode( $bytes ) ) . '">';
				}
				$data['base64'] = 'SHA-256 ' . hash( 'sha256', (string) $bytes );
			}
			echo '<pre dir="auto" style="white-space:pre-wrap;overflow-wrap:anywhere">' . esc_html( wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . '</pre>';
			if ( 'pending' === $row->state ) {
				foreach ( array( 'approve' => __( 'Approve and apply', 'sitevibe' ), 'reject' => __( 'Reject request', 'sitevibe' ) ) as $op => $label ) {
					form_start( $op, $row->id );
					submit_button( $label, 'approve' === $op ? 'primary' : 'secondary' );
					echo '</form>';
				}
			}
		}
	}
	echo '<p><a href="' . esc_url( admin_url( 'edit.php?post_type=sitevibe_note' ) ) . '">' . esc_html__( 'View snippet drafts', 'sitevibe' ) . '</a></p></div>';
}

function control() {
	if ( ! current_user_can( 'manage_options' ) || 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
		wp_die( esc_html__( 'Forbidden', 'sitevibe' ), '', array( 'response' => 403 ) );
	}
	$op = sanitize_key( $_POST['op'] ?? '' );
	$id = absint( $_POST['id'] ?? 0 );
	check_admin_referer( 'sitevibe_' . $op . '_' . $id );
	switch ( $op ) {
		case 'start_local':
		case 'start_chat':
			if ( ! is_ssl() ) {
				wp_die( esc_html__( 'HTTPS required.', 'sitevibe' ) );
			}
			add_option( 'sitevibe_access', array( 'owner' => get_current_user_id(), 'key_hash' => hash( 'sha256', random_bytes( 32 ) ), 'client_id' => wp_generate_uuid4(), 'secret_hash' => '', 'redirect' => '' ), '', false );
			if ( 'start_chat' === $op ) {
				add_filter( 'allowed_redirect_hosts', static function ( $hosts ) {
					$hosts[] = 'chatgpt.com';
					return $hosts;
				} );
				wp_safe_redirect( 'https://chatgpt.com/plugins' );
				exit;
			}
			break;
		case 'issue_oauth':
			$config = credential();
			if ( ! is_ssl() || get_current_user_id() !== ( $config['owner'] ?? 0 ) ) {
				wp_die( esc_html__( 'Connection owner required.', 'sitevibe' ), '', array( 'response' => 403 ) );
			}
			$uri = wp_unslash( $_POST['redirect_uri'] ?? '' );
			if ( ! supported_callback( $uri ) ) {
				wp_die( esc_html__( 'Unknown redirect URI. Copy it directly from the assistant.', 'sitevibe' ), '', array( 'response' => 400 ) );
			}
			$client = issue_oauth_client( $config, array( $uri ), 'manual' );
			nocache_headers();
			wp_die( '<p>' . esc_html__( 'Copy these values into the OAuth fields in your assistant. This secret is shown once.', 'sitevibe' ) . '</p><p>Client ID</p><code dir="ltr">' . esc_html( $client['client_id'] ) . '</code><p>Client secret</p><code dir="ltr">' . esc_html( $client['client_secret'] ) . '</code>', 'SiteVibe', array( 'response' => 200, 'back_link' => true ) );
			break;
		case 'policy':
			$config = credential();
			$scope = sanitize_key( wp_unslash( $_POST['policy'] ?? '' ) );
			if ( ! is_ssl() || get_current_user_id() !== ( $config['owner'] ?? null ) || ! in_array( $scope, array( 'read', 'operate', 'direct' ), true ) ) {
				wp_die( esc_html__( 'Invalid access policy.', 'sitevibe' ) );
			}
			$config['primary_scope'] = $scope;
			update_option( 'sitevibe_access', $config, false );
			break;
		case 'revoke':
			$config = credential();
			if ( ! is_ssl() || get_current_user_id() !== ( $config['owner'] ?? 0 ) ) {
				wp_die( esc_html__( 'Connection owner required.', 'sitevibe' ), '', array( 'response' => 403 ) );
			}
			delete_option( 'sitevibe_access' );
			delete_option( 'sitevibe_verified_client' );
			delete_option( 'sitevibe_identity_read' );
			if ( $config ) {
				delete_user_meta( $config['owner'], $GLOBALS['wpdb']->prefix . 'sitevibe_peers' );
				delete_user_meta( $config['owner'], client_meta_key() );
			}
			break;
		case 'add_client':
		case 'remove_client':
			$config = credential();
			if ( ! is_ssl() || ! $config || get_current_user_id() !== $config['owner'] ) {
				wp_die( esc_html__( 'Connection owner required.', 'sitevibe' ) );
			}
			if ( 'remove_client' === $op ) {
				$id_to_remove = sanitize_text_field( wp_unslash( $_POST['client'] ?? '' ) );
				foreach ( get_user_meta( $config['owner'], client_meta_key() ) as $client ) {
					if ( $client['id'] === $id_to_remove ) {
						delete_user_meta( $config['owner'], client_meta_key(), $client );
					}
				}
				break;
			}
			$label = sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) );
			$scope = sanitize_key( wp_unslash( $_POST['scope'] ?? '' ) );
			if ( '' === $label || strlen( $label ) > 320 || ! in_array( $scope, array( 'read', 'operate', 'direct' ), true ) ) {
				wp_die( esc_html__( 'Invalid client label or scope.', 'sitevibe' ) );
			}
			$key = 'svc.' . bin2hex( random_bytes( 32 ) );
			$client = array( 'id' => wp_generate_uuid4(), 'generation' => $config['client_id'], 'label' => $label, 'scope' => $scope, 'resource' => endpoint(), 'hash' => hash( 'sha256', $key ) );
			if ( ! add_user_meta( $config['owner'], client_meta_key(), $client ) ) {
				wp_die( esc_html__( 'Could not create client key.', 'sitevibe' ) );
			}
			nocache_headers();
			wp_die( '<p>' . esc_html__( 'Keep this key in your client’s private configuration. It is shown only once.', 'sitevibe' ) . '</p><code>' . esc_html( $key ) . '</code>', 'SiteVibe', array( 'response' => 200, 'back_link' => true ) );
			break;
		case 'approve':
		case 'reject':
			try {
				decide( $id, 'approve' === $op );
			} catch ( \DomainException $e ) {
				wp_die( esc_html( $e->getMessage() ) );
			}
			break;
	}
	wp_safe_redirect( add_query_arg( 'svjob', $id, admin_url( 'admin.php?page=sitevibe' ) ) );
	exit;
}

function connection_policy_form( $config ) {
	form_start( 'policy' );
	echo '<label>' . esc_html__( 'Primary and OAuth permissions', 'sitevibe' ) . ' <select name="policy">';
	foreach ( array( 'read' => __( 'Read only', 'sitevibe' ), 'operate' => __( 'Review changes in WordPress', 'sitevibe' ), 'direct' => __( 'Apply permitted changes directly', 'sitevibe' ) ) as $mode => $label ) {
		echo '<option value="' . esc_attr( $mode ) . '" ' . selected( $config['primary_scope'] ?? 'operate', $mode, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></label>';
	submit_button( __( 'Save permissions', 'sitevibe' ), 'secondary' );
	echo '</form>';
}

