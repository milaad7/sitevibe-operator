<?php
/** Run separately per SITEVIBE_TEST_LOCALE on a disposable WordPress site. */
if ( ! defined( 'SITEVIBE_TEST' ) ) { exit; }
$expected = array( 'en_US' => 'Connection guide', 'fa_IR' => 'راهنمای گام‌به‌گام اتصال', 'de_DE' => 'Verbindung einrichten', 'es_ES' => 'Guía de conexión' );
$locale = getenv( 'SITEVIBE_TEST_LOCALE' );
if ( ! isset( $expected[ $locale ] ) ) { throw new RuntimeException( 'Unknown test locale.' ); }
$GLOBALS['wp_filter']['determine_locale'][10][] = array( 'function' => static fn() => $locale, 'accepted_args' => 0 );
require_once getenv( 'SITEVIBE_TEST_WP' ) . '/wp-load.php';
require_once WP_PLUGIN_DIR . '/sitevibe/includes/guide.php';
ob_start();
SiteVibe\connection_guide();
$html = ob_get_clean();
if ( ! str_contains( $html, '<h2>' . $expected[ $locale ] . '</h2>' ) || ! str_contains( $html, 'Gemini CLI' ) ) {
	throw new RuntimeException( 'Guide locale did not match ' . $locale );
}
$note = get_post_type_object( 'sitevibe_note' );
$editor = get_role( 'editor' );
foreach ( get_object_vars( $note->cap ) as $cap ) {
	if ( $editor->has_cap( $cap ) ) { throw new RuntimeException( 'Editor access to private snippet drafts' ); }
}
echo $locale . " guide and snippet access passed.\n";
