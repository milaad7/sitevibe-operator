<?php
/** Run only on a disposable WordPress install with WooCommerce, Yoast and Elementor Pro. */
if ( ! defined( 'SITEVIBE_TEST' ) ) { exit; }
require __DIR__ . '/smoke.php';
$cfg['primary_scope'] = 'direct';
update_option( 'sitevibe_access', $cfg );
wp_set_current_user( 1 );
$suffix = substr( wp_generate_uuid4(), 0, 8 );
function sv_editor_call( $name, $args, $write = false ) {
	global $key;
	$full = SiteVibe\qualified_tool( SiteVibe\site_tool_prefix(), $name );
	if ( $write ) {
		$args += array( 'target_site' => home_url(), 'request_key' => wp_generate_uuid4() );
	}
	$rpc = sv_rpc( 'tools/call', array( 'name' => $full, 'arguments' => $args ), $key )->get_data();
	$result = $rpc['result'] ?? array();
	sv_check( isset( $result['content'][0]['text'] ) && empty( $result['isError'] ), $name . ' ' . wp_json_encode( $rpc ) );
	$value = json_decode( $result['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR );
	if ( $write ) {
		sv_check( 'applied' === $value['state'], $name . ' ' . wp_json_encode( $value ) );
	}
	return $value;
}
foreach ( array( 'posts', 'pages' ) as $kind ) {
	$body = str_repeat( 'متن فارسی ', 950 );
	$job = sv_editor_call( $kind . '_create', array( 'title' => 'Readback QA', 'content' => $body ), true );
	$id = $job['outcome']['result']['id'];
	$readback = $job['outcome']['readback'];
	sv_check( $id === $readback['arguments']['id'] && 'draft' === $readback['status'], 'Independent read target' );
	$first = sv_editor_call( 'content_read', $readback['arguments'] );
	$second = sv_editor_call( 'content_read', array( 'id' => $id, 'offset' => $first['next_offset'] ) );
	$native = sv_editor_call( $kind . '_read', array( 'id' => $id ) );
	sv_check( $native['content']['raw'] === $first['content'] . $second['content'] && trim( $body ) === trim( $native['content']['raw'] ) && null === $second['next_offset'], 'Full Unicode body' );
}
$category = sv_editor_call( 'terms_create', array( 'taxonomy' => 'product_cat', 'name' => 'QA ' . $suffix ), true )['outcome']['result']['id'];
$target = array( 'id' => $category, 'taxonomy' => 'product_cat' );
sv_editor_call( 'product_categories_update', array( 'id' => $category, 'description' => 'متن دسته محصول' ), true );
sv_check( 'متن دسته محصول' === sv_editor_call( 'product_categories_read', array( 'id' => $category ) )['description'], 'Product category body' );
sv_check( $category === sv_editor_call( 'product_categories_list', array( 'search' => $suffix ) )[0]['id'], 'Product term search' );
register_term_meta( 'product_cat', 'sv_editorial_number', array( 'single' => true, 'type' => 'integer', 'show_in_rest' => true ) );
register_term_meta( 'product_cat', 'sv_unpublished_field', array( 'single' => true, 'type' => 'string' ) );
sv_editor_call( 'term_meta_update', $target + array( 'key' => 'sv_editorial_number', 'value' => '12' ), true );
$meta = sv_editor_call( 'term_meta_read', $target )['fields'];
sv_check( 12 === $meta['sv_editorial_number']['value'] && ! isset( $meta['sv_unpublished_field'] ), 'Term metadata type and exposure' );
foreach ( array( array( 'target' => 'post', 'id' => $id ), array( 'target' => 'term' ) + $target ) as $seo ) {
	foreach ( array( 'title', 'description', 'focus_keyphrase' ) as $field ) {
		sv_editor_call( 'yoast_seo_update', $seo + array( 'field' => $field, 'value' => 'آزمون سئو' ), true );
	}
	$stored = sv_editor_call( 'yoast_seo_read', $seo );
	sv_check( 'آزمون سئو' === $stored['title'] && $stored['title'] === $stored['description'] && $stored['title'] === $stored['focus_keyphrase'], 'Yoast preserves sibling fields' );
}
$slug = 'sv_' . $suffix;
sv_editor_call( 'taxonomy_create', array( 'taxonomy' => $slug, 'label' => 'Series', 'hierarchical' => true, 'post_types' => array( 'post' ) ), true );
sv_editor_call( 'taxonomy_update', array( 'taxonomy' => $slug, 'label' => 'Series QA' ), true );
unregister_taxonomy( $slug );
SiteVibe\load_managed_taxonomies();
sv_check( 'Series QA' === get_taxonomy( $slug )->label, 'Persistent taxonomy definition' );
$term_id = sv_editor_call( 'terms_create', array( 'taxonomy' => $slug, 'name' => 'First' ), true )['outcome']['result']['id'];
sv_editor_call( 'terms_update', array( 'taxonomy' => $slug, 'id' => $term_id, 'description' => 'Updated' ), true );
sv_check( 'Updated' === sv_editor_call( 'terms_read', array( 'taxonomy' => $slug, 'id' => $term_id ) )['description'], 'Independent term read' );

$fixture_page = SiteVibe\perform( 'elementor_page_create', array( 'title' => 'Query QA', 'sections' => array( array( 'heading' => 'Preserved', 'body' => 'Original' ) ) ) );
$doc = \Elementor\Plugin::$instance->documents->get( $fixture_page['id'] );
$nodes = $doc->get_elements_data();
$node = array( 'elType' => 'widget', 'id' => 'eeaab12', 'widgetType' => 'posts', 'settings' => array( '_skin' => 'classic', 'posts_post_type' => 'post', 'classic_columns' => '3' ), 'elements' => array() );
$nodes[0]['elements'][] = $node;
sv_check( $doc->save( array( 'elements' => $nodes ) ), 'Create real posts widget fixture' );
$widget = $fixture_page + array( 'widget_id' => $node['id'] );
$snapshot = sv_editor_call( 'elementor_queries_read', $fixture_page );
sv_check( $snapshot['widgets'][0]['widget_id'] === $node['id'], 'Existing widget discovered' );
$category_id = wp_insert_term( 'QA Widget ' . $suffix, 'category' )['term_id'];
$matches = array();
foreach ( array( 'QA A', 'QA B' ) as $title ) {
	$matches[] = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => $title, 'post_category' => array( $category_id ) ) );
}
sv_editor_call( 'elementor_query_update', $widget + array( 'orderby' => 'post_title', 'order' => 'asc', 'include_terms' => array( $category_id ) ), true );
$current = sv_editor_call( 'elementor_queries_read', $fixture_page )['widgets'][0]['current'];
sv_check( 'asc' === $current['order'] && 'post_title' === $current['orderby'] && array( $category_id ) === $current['include_terms'], 'Widget query settings reloaded' );
$saved = $doc->get_elements_data()[0]['elements'];
sv_check( '3' === end( $saved )['settings']['classic_columns'] && 'Preserved' === $saved[0]['settings']['title'], 'Sibling and layout preservation' );
$instance = \Elementor\Plugin::$instance->elements_manager->create_element_instance( end( $saved ) );
$instance->query_posts();
sv_check( $matches === wp_list_pluck( $instance->get_query()->posts, 'ID' ), 'Real Elementor query returns exactly the selected category in title order' );
$invalid = SiteVibe\enqueue( 'elementor_query_update', $widget + array( 'include_terms' => array( $category ) ), wp_generate_uuid4(), true );
sv_check( 'failed' === $invalid['state'] && $current === sv_editor_call( 'elementor_queries_read', $fixture_page )['widgets'][0]['current'], 'Invalid taxonomy rejected without mutation' );
$pending = SiteVibe\enqueue( 'elementor_query_update', $widget + array( 'orderby' => 'post_date' ), wp_generate_uuid4() );
sv_editor_call( 'elementor_query_update', $widget + array( 'order' => 'desc' ), true );
SiteVibe\decide( $pending['job'], true );
sv_check( 'failed' === SiteVibe\job_status( $pending['job'] )['state'], 'Stale proposal rejected' );

$public = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'HTML QA' ) );
$feed = static function ( $pre, $options, $url ) use ( $public ) {
	if ( $url !== get_permalink( $public ) ) { return $pre; }
	sv_check( 0 === $options['redirection'] && empty( $options['cookies'] ), 'Anonymous single request' );
	$category = get_category( (int) get_option( 'default_category' ) );
	$html = '<html><body><nav>Menu only</nav><main><article>متن <b>مقاله</b><a href="/news/">اخبار</a><a href="' . esc_url( get_category_link( $category ) ) . '">' . esc_html( $category->name ) . '</a><button onclick="go()">Button</button><script>ajaxOnly</script><template>laterOnly</template></article></main></body></html>';
	return array( 'response' => array( 'code' => 200 ), 'headers' => array( 'content-type' => 'text/html; charset=UTF-8' ), 'body' => $html );
};
add_filter( 'pre_http_request', $feed, 10, 3 );
$audit = sv_editor_call( 'html_audit', array( 'id' => $public, 'scope' => 'article', 'texts' => array( 'متن مقاله', 'ajaxOnly', 'laterOnly', 'Menu only' ), 'links' => array( '/news/', '/missing/' ) ) );
sv_check( array( true, false, false, false ) === array_column( $audit['text_checks'], 'present' ) && array( true, false ) === array_column( $audit['link_checks'], 'present' ), 'Server HTML, scoped text and href checks' );
sv_check( $audit['assigned_category_checks'][0]['text_present'] && $audit['assigned_category_checks'][0]['href_present'], 'Assigned category markup' );
remove_filter( 'pre_http_request', $feed, 10 );
echo " Editorial MCP readback, catalog, Yoast, term fields, Elementor query, conflict and HTML fixture checks passed.\n";
