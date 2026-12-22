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
	add_filter( 'styles_inline_size_limit', static fn( $limit ) => max( $limit, 190000 ) );
	add_filter( 'wp_inline_script_attributes', 'ugolini_group_cache_cart_locale', 10, 2 );
}, PHP_INT_MAX );

/**
 * Cache only the locale script WordPress itself generates. Swap it in the block
 * theme output buffer at the original position, after wp-i18n and before modules.
 * A changed script tag, unavailable buffer or storage failure leaves it inline.
 */
function ugolini_group_cache_cart_locale( $attributes, $code ) {
	if ( ( $attributes['id'] ?? '' ) !== 'surecart-i18n-js-after' || strlen( $code ) < 32768 ) return $attributes;
	$attributes['data-locale-cache'] = 'inline';
	if ( ! str_contains( $code, 'wp.i18n.setLocaleData' ) || ! str_contains( $code, '"surecart"' ) ) return $attributes;

	$uploads = wp_upload_dir();
	if ( $uploads['error'] ) return $attributes;
	$name = 'ugolini-surecart-' . substr( hash( 'sha256', $code ), 0, 24 ) . '.js';
	$file = $uploads['path'] . '/' . $name;
	if ( ! is_readable( $file ) || filesize( $file ) !== strlen( $code ) ) {
		$temp = $file . '.' . wp_generate_uuid4() . '.tmp';
		if ( file_put_contents( $temp, $code ) !== strlen( $code ) || ! rename( $temp, $file ) ) {
			wp_delete_file( $temp );
			return $attributes;
		}
	}
	$src = $uploads['url'] . '/' . $name;
	$attributes['data-locale-cache'] = 'ready';
	add_filter( 'wp_template_enhancement_output_buffer', static function ( $html ) use ( $src ) {
		// The HTML tag processor can prepend attributes, so accept either order.
		$pattern = '~<script (?=[^>]*\bid="surecart-i18n-js-after")(?=[^>]*\bdata-locale-cache="ready")[^>]*>~';
		if ( ! preg_match( $pattern, $html, $match, PREG_OFFSET_CAPTURE ) ) return $html;
		$start = $match[0][1];
		$end = strpos( $html, '</script>', $start );
		if ( false === $end ) return $html;
		$tag = wp_get_script_tag( array( 'id' => 'surecart-i18n-js-after', 'src' => $src ) );
		return substr_replace( $html, $tag, $start, $end + 9 - $start );
	} );
	return $attributes;
}
