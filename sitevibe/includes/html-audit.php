<?php
/** Inspect the public server response without running scripts or sending credentials. @package SiteVibe */
namespace SiteVibe;
defined( 'ABSPATH' ) || exit;

function audit_public_post( $post, $args ) {
	$url = get_permalink( $post );
	if ( ! is_post_publicly_viewable( $post ) || '' !== $post->post_password || ! $url || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || wp_parse_url( home_url(), PHP_URL_HOST ) !== wp_parse_url( $url, PHP_URL_HOST ) ) {
		throw new \DomainException( 'A published, password-free post or page on this HTTPS site is required.' );
	}
	if ( ! class_exists( 'DOMDocument' ) ) {
		throw new \DomainException( 'Enable the PHP DOM extension to inspect initial HTML.' );
	}
	$limit = 2 * MB_IN_BYTES;
	$response = wp_safe_remote_get( $url, array( 'timeout' => 10, 'redirection' => 0, 'limit_response_size' => $limit + 1, 'headers' => array( 'Accept' => 'text/html' ) ) );
	if ( is_wp_error( $response ) ) {
		throw new \DomainException( 'The public permalink could not be fetched from this WordPress host.' );
	}
	$html = wp_remote_retrieve_body( $response );
	$status = wp_remote_retrieve_response_code( $response );
	if ( 200 !== $status || ! preg_match( '~^text/html(?:\s*;|$)~i', wp_remote_retrieve_header( $response, 'content-type' ) ) || ! $html || strlen( $html ) > $limit ) {
		throw new \DomainException( 'Expected a complete HTML response under 2 MiB at the permalink. HTTP ' . (int) $status . '.' );
	}
	$charset = wp_remote_retrieve_header( $response, 'content-type' );
	if ( preg_match( '/charset\s*=\s*["\x27]?([a-zA-Z0-9_-]+)/i', $charset, $match ) && ! in_array( strtolower( $match[1] ), array( 'utf-8', 'utf8' ), true ) ) {
		throw new \DomainException( 'The HTML audit currently requires UTF-8.' );
	}
	$categories = array();
	foreach ( get_the_category( $post->ID ) as $term ) {
		$link = get_term_link( $term );
		if ( ! is_wp_error( $link ) ) {
			$categories[] = array( 'name' => $term->name, 'link' => $link );
		}
	}
	return inspect_initial_html( $html, $url, $args, $categories );
}

function audit_href( $href, $base ) {
	$href = trim( $href );
	if ( '' === $href || '#' === $href[0] || preg_match( '/[\x00-\x20\\\\]/', $href ) ) {
		return null;
	}
	$url = \WP_Http::make_absolute_url( $href, $base );
	return in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ), array( 'https', 'http' ), true ) && wp_parse_url( $url, PHP_URL_HOST ) ? $url : null;
}

function audit_text( $value ) {
	return trim( preg_replace( '/\s+/u', ' ', $value ) );
}

function inspect_initial_html( $html, $url, $args, $categories ) {
	$doc = new \DOMDocument();
	if ( ! $doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) ) {
		throw new \DomainException( 'Could not parse the public HTML.' );
	}
	$xpath = new \DOMXPath( $doc );
	$base = $xpath->query( '//head/base[@href]' )->item( 0 );
	$base = $base ? ( audit_href( $base->getAttribute( 'href' ), $url ) ?? $url ) : $url;
	foreach ( $xpath->query( '//script|//style|//template|//noscript' ) as $node ) {
		$node->parentNode->removeChild( $node );
	}
	$scope = $args['scope'] ?? 'document';
	$selector = array( 'document' => '//body', 'main' => '//main|//*[@role="main"]', 'article' => '//article' )[ $scope ];
	$roots = $xpath->query( $selector );
	if ( ! $roots->length ) {
		throw new \DomainException( 'Requested HTML region missing. Try scope=document to inspect the full response.' );
	}
	$links = array();
	$texts = array();
	foreach ( $roots as $root ) {
		$parts = array();
		foreach ( $xpath->query( './/text()', $root ) as $text ) {
			$parts[] = $text->nodeValue;
		}
		$texts[] = audit_text( implode( ' ', $parts ) );
		foreach ( $xpath->query( './/a[@href]', $root ) as $anchor ) {
			$dest = audit_href( $anchor->getAttribute( 'href' ), $base );
			if ( $dest ) {
				$label = audit_text( $anchor->textContent );
				if ( ! isset( $links[ $dest ] ) || '' === $links[ $dest ] ) {
					$links[ $dest ] = mb_substr( $label, 0, 140, 'UTF-8' );
				}
			}
		}
	}
	$contains = static function ( $needle ) use ( $texts ) {
		$needle = audit_text( $needle );
		foreach ( $texts as $text ) {
			if ( '' !== $needle && str_contains( $text, $needle ) ) {
				return true;
			}
		}
		return false;
	};
	$result = array( 'url' => $url, 'scope' => $scope, 'source' => 'initial HTML; CSS visibility, JavaScript and index status not evaluated', 'unique_http_links' => count( $links ), 'link_sample' => array(), 'text_checks' => array(), 'link_checks' => array(), 'assigned_category_checks' => array() );
	foreach ( array_slice( $links, 0, 30, true ) as $dest => $label ) {
		$result['link_sample'][] = array( 'href' => $dest, 'text' => $label );
	}
	foreach ( $args['texts'] ?? array() as $text ) {
		$result['text_checks'][] = array( 'text' => $text, 'present' => $contains( $text ) );
	}
	foreach ( $args['links'] ?? array() as $link ) {
		$result['link_checks'][] = array( 'href' => $link, 'present' => isset( $links[ audit_href( $link, $base ) ] ) );
	}
	foreach ( $categories as $category ) {
		$result['assigned_category_checks'][] = $category + array( 'text_present' => $contains( $category['name'] ), 'href_present' => isset( $links[ $category['link'] ] ) );
	}
	return $result;
}
