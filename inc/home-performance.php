<?php
/** Front page delivery optimizations. */
defined( 'ABSPATH' ) || exit;

/** Start the visible hero request before the browser reaches the page body. */
add_action( 'wp_head', static function () {
	if ( ! is_front_page() ) return;
	$large = esc_url( get_theme_file_uri( 'assets/images/home-hero-ugolini.jpeg' ) );
	echo '<link rel="preload" as="image" href="' . $large . '" fetchpriority="high">' . "\n";
}, 0 );

/** The homepage plugin already plays these backgrounds on intersection. Autoplay overrides preload=none. */
add_filter( 'render_block_core/post-content', static function ( $html ) {
	if ( ! is_front_page() || ! str_contains( $html, '<video' ) ) return $html;
	$tags = new WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag( 'VIDEO' ) ) {
		if ( $tags->has_class( 'ugolini-brand-video' ) || $tags->has_class( 'ugolini-category-video' ) || $tags->has_class( 'ugolini-global-video' ) ) {
			$tags->remove_attribute( 'autoplay' );
			$tags->set_attribute( 'preload', 'none' );
			$tags->set_attribute( 'loading', 'lazy' );
		}
	}
	return $tags->get_updated_html();
}, 30 );

/** Let WordPress inline the small local cart styles in cascade order, including their relative URLs. */
add_action( 'wp_enqueue_scripts', static function () {
	if ( ! is_front_page() ) return;
	$folder = 'surecart/packages/blocks-next/build/styles/';
	$prefix = plugins_url( $folder );
	foreach ( wp_styles()->registered as $handle => $style ) {
		if ( ! str_starts_with( $handle, 'surecart-' ) || ! str_starts_with( (string) $style->src, $prefix ) ) continue;
		$name = substr( $style->src, strlen( $prefix ) );
		$path = WP_PLUGIN_DIR . '/' . $folder . $name;
		if ( preg_match( '/^[a-z0-9-]+\.css$/i', $name ) && is_readable( $path ) ) wp_style_add_data( $handle, 'path', $path );
	}
	add_filter( 'styles_inline_size_limit', static fn( $limit ) => max( $limit, 160000 ) );
}, PHP_INT_MAX );

/**
 * SureCart attaches the entire locale at priority 1. Keep the same handle, dependency
 * and execution order, but cache the public catalog separately from the page.
 * Leave the original inline script intact if the plugin changes or storage fails.
 */
add_action( 'wp_print_footer_scripts', static function () {
	if ( ! is_front_page() || ! wp_script_is( 'surecart-i18n', 'enqueued' ) ) return;
	$scripts = wp_scripts();
	$handle  = 'surecart-i18n';
	$script  = $scripts->registered[ $handle ] ?? null;
	$after   = $scripts->get_data( $handle, 'after' );
	if ( ! $script || $script->src || ! is_array( $after ) || count( $after ) !== 1 ) return;
	$code = $after[0] ?? null;
	if ( ! is_string( $code ) || strlen( $code ) < 32768 || ! str_starts_with( $code, '( function( domain, translations )' ) || ! str_contains( $code, 'wp.i18n.setLocaleData' ) ) return;

	$uploads = wp_upload_dir();
	if ( $uploads['error'] ) return;
	$name = 'ugolini-surecart-' . substr( hash( 'sha256', $code ), 0, 24 ) . '.js';
	$file = $uploads['basedir'] . '/' . $name;
	if ( ! is_readable( $file ) || filesize( $file ) !== strlen( $code ) ) {
		if ( ! is_writable( $uploads['basedir'] ) ) return;
		$temp = $file . '.' . wp_generate_uuid4() . '.tmp';
		if ( file_put_contents( $temp, $code ) !== strlen( $code ) || ! rename( $temp, $file ) ) {
			wp_delete_file( $temp );
			return;
		}
	}
	$script->src = $uploads['baseurl'] . '/' . $name;
	$script->ver = null;
	$scripts->add_data( $handle, 'after', array() );
}, 5 );
