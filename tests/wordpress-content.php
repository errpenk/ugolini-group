<?php
/** Run: php tests/wordpress-content.php */
define( 'ABSPATH', __DIR__ );
$options = array( 'ugolini_wp_content_ready' => true, 'ugolini_wp_media' => array( 'https://example.test/wp-content/themes/ugolini-group/assets/images/hero.jpg' => 7 ), 'ugolini_wp_fragments' => array( 'pattern-hero' => 1, 'collection-editorial' => 2 ) );
function add_action( ...$args ) {}
function add_filter( ...$args ) {}
function get_option( $key, $default = false ) { return $GLOBALS['options'][$key] ?? $default; }
function get_queried_object_id() { return 99; }
function wp_parse_url( $url, $component ) { return parse_url( $url, $component ); }
function get_stylesheet_directory_uri() { return 'https://example.test/wp-content/themes/ugolini-group'; }
function wp_get_attachment_url( $id ) { return 'https://example.test/wp-content/uploads/hero.jpg'; }
function get_post( $id ) { return (object) array( 'post_status' => 'publish', 'post_content' => $id === 1 ? '<h1>Edited in WordPress</h1>' : '<section data-collection-editorial="" hidden>All</section><section data-collection-editorial="pesto" hidden>Pesto</section>' ); }
function get_terms( $args ) { return array( (object) array( 'slug' => 'pesto' ) ); }
function is_wp_error( $value ) { return false; }
function wp_list_pluck( $items, $key ) { return array_map( static fn( $item ) => $item->$key, $items ); }
function is_tax( $taxonomy ) { return true; }
function get_queried_object() { return (object) array( 'slug' => 'pesto' ); }
function check( $ok, $why ) { if ( ! $ok ) throw new RuntimeException( $why ); }
require __DIR__ . '/../inc/wordpress-content.php';
$source = 'https://example.test/wp-content/themes/ugolini-group/assets/images/hero.jpg';
$target = 'https://example.test/wp-content/uploads/hero.jpg';
check( ugolini_wp_media_markup( '<img src="' . $source . '?v=1">' ) === '<img src="' . $target . '?v=1">', 'Absolute media URLs preserve queries and avoid doubled hostnames.' );
check( ugolini_wp_media_markup( '<img src="/wp-content/themes/ugolini-group/assets/images/hero.jpg">' ) === '<img src="' . $target . '">', 'Root-relative media reads WordPress.' );
check( ugolini_wp_media_markup( json_encode( array( $source ) ) ) === json_encode( array( $target ) ), 'Carousel JSON uses WordPress media too.' );
check( ugolini_wp_media_markup( 'https://outside.test/wp-content/themes/ugolini-group/assets/images/hero.jpg' ) === 'https://outside.test/wp-content/themes/ugolini-group/assets/images/hero.jpg', 'Do not corrupt unrelated hostnames.' );
check( ugolini_wp_media_markup( $target ) === $target, 'Rewriting is idempotent.' );
check( ugolini_wp_theme_media_exists( 'assets/images/hero.jpg' ), 'Media remains available from WordPress after deleting the theme file.' );
check( ! ugolini_wp_theme_media_exists( 'assets/images/missing.jpg' ), 'Missing media is detected from the WordPress mapping.' );
foreach ( array( 651, 653, 655 ) as $id ) check( ugolini_wp_protected_product( $id ), 'Independent product pages are excluded.' );
check( ! ugolini_wp_protected_product( 650 ), 'Other products remain database-managed.' );
check( ugolini_wp_fragment( 'pattern-hero' ) === '<h1>Edited in WordPress</h1>', 'Read current WordPress content.' );
check( ugolini_wp_fragment( 'missing' ) === '', 'No repository fallback after migration.' );
check( str_contains( ugolini_wp_collection_editorial(), 'data-collection-editorial="pesto">' ), 'Activate requested saved collection panel.' );
check( str_contains( ugolini_wp_collection_editorial(), 'data-collection-editorial="" hidden>' ), 'Hide other panels.' );
$theme = file_get_contents( __DIR__ . '/../functions.php' );
check( ! preg_match( "/^add_action\\( '(init|admin_init|wp_loaded)', 'ugolini_group_(seed_|refresh_|reset_template_overrides|import_news)/m", $theme ), 'Historical automatic overwrites are retired.' );
$start = strpos( $theme, 'function ugolini_group_render_blog_excerpt' );
check( ! str_contains( substr( $theme, $start, strpos( $theme, "add_filter( 'render_block_core/post-excerpt'" ) - $start ), 'file_get_contents' ), 'Article excerpts never read repository JSON.' );
check( str_contains( file_get_contents( __DIR__ . '/../templates/front-page.html' ), 'wp:post-content' ), 'Homepage reads WordPress page.' );

foreach ( array( 'data', 'patterns', 'assets/images', 'assets/videos', 'assets/documents', 'migration', 'inc/homepage-content' ) as $directory ) check( ! is_dir( __DIR__ . '/../' . $directory ), 'Duplicate content directory remains: ' . $directory );
check( ! str_contains( $theme, 'file_get_contents' ), 'Theme content never reads a repository dataset.' );
check( ! str_contains( file_get_contents( __DIR__ . '/../inc/wordpress-content.php' ), 'remote-media-sources.json' ), 'The finished migration has no import manifest dependency.' );
echo "Passed: WordPress fragments, media URLs and carousel JSON, independent product exclusions, collection selection, retired imports and database homepage.\n";
