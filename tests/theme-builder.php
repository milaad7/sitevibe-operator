<?php
/** Disposable integration test with Elementor and Elementor Pro active. */
if ( ! defined( 'SITEVIBE_TEST' ) ) { exit; }
require __DIR__ . '/smoke.php';
wp_set_current_user( 1 );
function sv_theme_write( $name, $args ) {
	$job = SiteVibe\enqueue( $name, $args, wp_generate_uuid4(), true );
	sv_check( 'applied' === $job['state'], $name . ' ' . wp_json_encode( $job ) );
	return $job['outcome']['result']['id'] ?? null;
}
$catalog = SiteVibe\perform( 'elementor_templates_list', array() );
sv_check( in_array( 'header', $catalog['types'], true ), 'Header discovery' );
$id = sv_theme_write( 'elementor_template_create', array( 'type' => 'header', 'title' => 'QA Theme Header' ) );
$read = static fn() => SiteVibe\perform( 'elementor_template_read', array( 'id' => $id ) );
sv_check( 'draft' === $read()['status'], 'Draft creation' );
foreach ( array( 'First', 'Second' ) as $heading ) {
	sv_theme_write( 'elementor_template_append', array( 'id' => $id, 'heading' => $heading, 'body' => 'Test', 'parent' => 'root' ) );
}
$initial = $read();
$order = array_reverse( array_column( $initial['layout'], 'id' ) );
sv_theme_write( 'elementor_template_reorder', array( 'id' => $id, 'parent' => 'root', 'order' => $order ) );
sv_check( $order === array_column( $read()['layout'], 'id' ), 'Reorder persisted' );
$outline = SiteVibe\perform( 'elementor_outline', array( 'id' => $id ) );
sv_theme_write( 'elementor_text', array( 'id' => $id, 'widget_id' => $outline[0]['id'], 'text' => 'Updated' ) );
sv_check( 'Updated' === SiteVibe\perform( 'elementor_outline', array( 'id' => $id ) )[0]['text'], 'Template widget update' );
sv_check( in_array( 'theme-post-title', $read()['widgets'], true ), 'Native widget discovery' );
sv_theme_write( 'elementor_template_widget', array( 'id' => $id, 'parent' => $order[0], 'widget' => 'theme-post-title' ) );
$with_widget = $read()['layout'];
$widget = end( $with_widget[0]['children'] );
sv_check( 'theme-post-title' === $widget['type'], 'Native widget inserted' );
sv_theme_write( 'elementor_template_move', array( 'id' => $id, 'parent' => $order[1], 'element' => $widget['id'] ) );
$after_move = $read()['layout'];
sv_check( $widget === end( $after_move[1]['children'] ), 'Move preserves widget identity' );
$cycle = SiteVibe\enqueue( 'elementor_template_move', array( 'id' => $id, 'element' => $order[0], 'parent' => $order[0] ), wp_generate_uuid4(), true );
sv_check( 'failed' === $cycle['state'] && $after_move === $read()['layout'], 'Invalid destination preserves layout' );
$rules = array( 'include/general', 'exclude/singular/page' );
sv_theme_write( 'elementor_template_rules', array( 'id' => $id, 'rules' => $rules ) );
sv_check( $rules === $read()['rules'], 'Native rules round trip' );
$invalid = SiteVibe\enqueue( 'elementor_template_rules', array( 'id' => $id, 'rules' => array( 'include/unknown' ) ), wp_generate_uuid4(), true );
sv_check( 'failed' === $invalid['state'] && $rules === $read()['rules'], 'Invalid rule preserves assignments' );
sv_theme_write( 'elementor_template_publish', array( 'id' => $id, 'status' => 'publish' ) );
sv_check( 'publish' === $read()['status'] && $rules === $read()['rules'], 'Publish preserves conditions' );
$list = SiteVibe\perform( 'elementor_templates_list', array( 'search' => 'QA Theme Header' ) );
sv_check( in_array( $id, array_column( $list['templates'], 'id' ), true ), 'Template found by search' );
$other = sv_theme_write( 'elementor_template_create', array( 'type' => 'header', 'title' => 'QA Other Header' ) );
$conflict = SiteVibe\enqueue( 'elementor_template_rules', array( 'id' => $other, 'rules' => array( 'include/general' ) ), wp_generate_uuid4(), true );
sv_check( 'failed' === $conflict['state'], 'Conflicting native include condition refused' );
sv_theme_write( 'elementor_template_rules', array( 'id' => $id, 'rules' => array() ) );
sv_check( array() === $read()['rules'], 'Assignments cleared' );
echo " Theme Builder draft, structure, text, display rules, publication and conflict checks passed.\n";
