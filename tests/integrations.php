<?php
/** Optional real plugin suite on a disposable site with WooCommerce and Elementor active. */
if ( ! defined( 'SITEVIBE_TEST' ) ) { exit; }
require_once __DIR__ . '/smoke.php';
wp_set_current_user( 1 );
function sv_apply( $name, $args ) {
	$job = SiteVibe\enqueue( $name, $args, wp_generate_uuid4() );
	SiteVibe\decide( $job['job'], true );
	$status = SiteVibe\job_status( $job['job'] );
	sv_check( 'applied' === $status['state'], $name . ' ' . wp_json_encode( $status ) );
	return $status['outcome']['result'];
}
$product = sv_apply( 'products_create', array( 'name' => 'QA', 'regular_price' => '17.50' ) );
sv_check( 'draft' === get_post_status( $product['id'] ), 'Product draft' );
sv_apply( 'products_update', array( 'id' => $product['id'], 'regular_price' => '23' ) );
sv_check( 23.0 === (float) wc_get_product( $product['id'] )->get_regular_price(), 'Product price' );
$order = wc_create_order();
sv_apply( 'orders_set_status', array( 'id' => $order->get_id(), 'status' => 'on-hold' ) );
sv_check( 'on-hold' === wc_get_order( $order->get_id() )->get_status(), 'Order status' );
sv_apply( 'woocommerce_weight_unit_set', array( 'value' => 'lbs' ) );
sv_check( 'lbs' === get_option( 'woocommerce_weight_unit' ), 'Store settings' );
$page = sv_apply( 'elementor_page_create', array( 'title' => 'QA landing', 'sections' => array( array( 'heading' => 'Original', 'body' => 'Body' ) ) ) );
$widgets = SiteVibe\perform( 'elementor_outline', $page );
sv_check( 2 === count( $widgets ), 'Editable Elementor structure' );
sv_apply( 'elementor_text', array( 'id' => $page['id'], 'widget_id' => $widgets[0]['id'], 'text' => 'Updated heading' ) );
$widgets = SiteVibe\perform( 'elementor_outline', $page );
sv_check( 'Updated heading' === $widgets[0]['text'], 'Elementor persistence' );
sv_apply( 'media_upload', array( 'filename' => 'pixel.png', 'base64' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j1ioAAAAASUVORK5CYII=' ) );
$note = sv_apply( 'snippet_draft', array( 'title' => 'Code sample', 'code' => '<?php echo 42;' ) );
sv_check( 'private' === get_post_status( $note['id'] ), 'Private snippet' );
if ( function_exists( 'wpcode_get_snippet' ) ) {
	$source = '/* SiteVibe QA */ .qa::before { content: "\\2192"; }';
	$snippet = sv_apply( 'wpcode_draft', array( 'title' => 'QA style', 'code' => $source, 'code_type' => 'css' ) );
	sv_check( 'draft' === get_post_status( $snippet['id'] ) && $source === get_post_field( 'post_content', $snippet['id'], 'raw' ), 'Inactive WPCode source' );
}
if ( class_exists( 'RankMath\\Helper' ) ) {
	sv_apply( 'rank_math_update', array( 'id' => $page['id'], 'field' => 'description', 'value' => 'QA SEO description' ) );
	sv_check( 'QA SEO description' === SiteVibe\perform( 'rank_math_read', $page )['description'], 'Rank Math persistence' );
}
sv_apply( 'settings_update', array( 'description' => 'QA site description' ) );
sv_check( 'QA site description' === get_option( 'blogdescription' ), 'Core settings' );
sv_apply( 'theme_css_set', array( 'stylesheet' => get_stylesheet(), 'css' => 'body { color: #123456; }' ) );
sv_check( 'body { color: #123456; }' === wp_get_custom_css(), 'Additional CSS' );
if ( wp_is_block_theme() ) {
	$templates = SiteVibe\perform( 'templates_list', array() );
	$template = $templates[0]['id'];
	$markup = '<!-- wp:paragraph --><p>QA template</p><!-- /wp:paragraph -->';
	sv_apply( 'templates_update', array( 'id' => $template, 'content' => $markup ) );
	sv_check( $markup === SiteVibe\perform( 'templates_read', array( 'id' => $template ) )['content']['raw'], 'Block template customization' );
}
echo ' WooCommerce, Elementor, media and snippets passed.';

