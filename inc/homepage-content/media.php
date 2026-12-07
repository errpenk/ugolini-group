<?php
defined( 'ABSPATH' ) || exit;

function ugolini_wp_media_urls() {
	static $urls;
	if ( isset( $urls ) ) return $urls;
	$urls = array();
	foreach ( get_option( 'ugolini_managed_media', array() ) as $source => $id ) {
		$url = wp_get_attachment_url( $id );
		if ( $url ) $urls[ $source ] = $url;
	}
	return $urls;
}

function ugolini_brand_heroes() {
	if ( function_exists( 'ugolini_wp_content_ready' ) && ugolini_wp_content_ready() ) return json_decode( ugolini_wp_media_markup( wp_json_encode( get_option( 'ugolini_wp_brand_heroes', array() ), JSON_UNESCAPED_SLASHES ) ), true );
	$urls = ugolini_wp_media_urls();
	$heroes = array(
		'ugolini-gourmet' => array( 'ugolini-gourmet-hero.jpg', 'Pasta al sugo per la collezione Ugolini Gourmet' ),
		'luxureat' => array( 'luxureat-hero.jpg', 'Tartufi, caviale e pasta al tartufo LuxurEat' ),
	);
	foreach ( $heroes as &$hero ) {
		$source = plugins_url( 'assets/' . $hero[0], __FILE__ );
		$hero[0] = $urls[ $source ] ?? $source;
	}
	return $heroes;
}

// Import only local site files; batches keep image processing within hosting limits.
add_action( 'admin_init', static function () {
	if ( function_exists( 'ugolini_wp_content_ready' ) && ugolini_wp_content_ready() ) return;
	if ( ! current_user_can( 'manage_options' ) ) return;
	$map = get_option( 'ugolini_managed_media', array() );
	$posts = get_posts( array( 'post_type' => array( 'page', 'post', 'ugolini_news', 'sc_product' ), 'post_status' => 'publish', 'posts_per_page' => -1 ) );
	$pages = array();
	foreach ( $posts as $post ) if ( 'page' === $post->post_type ) $pages[ $post->post_name ] = $post->ID;
	$home = (int) get_option( 'page_on_front' );
	$shop = $pages['shop'] ?? $pages['products'] ?? $home;
	$gourmet = $pages['ugolini-gourmet'] ?? $shop;
	$queue = array();
	$add = static function ( $source, $parent, $title, $alt = '' ) use ( &$queue ) {
		if ( $source && ! isset( $queue[ $source ] ) ) $queue[ $source ] = array( $parent, $title, $alt );
	};
	foreach ( ugolini_brand_heroes() as $slug => $hero ) {
		$file = 'ugolini-gourmet' === $slug ? 'ugolini-gourmet-hero.jpg' : 'luxureat-hero.jpg';
		$add( plugins_url( 'assets/' . $file, __FILE__ ), 'ugolini-gourmet' === $slug ? $gourmet : $shop, 'ugolini-gourmet' === $slug ? 'Ugolini Gourmet — pasta al sugo' : 'LuxurEat — tartufi e caviale', $hero[1] );
	}
	$roma = get_page_by_path( 'roma-bar-show-2026', OBJECT, 'ugolini_news' );
	if ( $roma ) foreach ( array( 'roma-bar-show-2026-video-poster.jpg', 'roma-bar-show-2026.mp4?v=h264' ) as $file ) $add( 'https://luxureat.cn/wp-content/themes/luxureat-wordpress-theme/assets/media/brand-news/' . $file, $roma->ID, 'Roma Bar Show 2026', 'Dimostrazione al Roma Bar Show 2026' );
	$attachments = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => -1 ) );
	$by_url = $by_name = array();
	foreach ( $attachments as $attachment ) {
		$url = wp_get_attachment_url( $attachment->ID );
		$by_url[ $url ] = $attachment->ID;
		$by_name[ basename( get_attached_file( $attachment->ID ) ) ] = $attachment->ID;
	}
	$attached = 0;
	$attach = static function ( $id, $parent ) use ( &$attached ) {
		if ( $id && $parent && ! wp_get_post_parent_id( $id ) ) {
			$result = wp_update_post( array( 'ID' => $id, 'post_parent' => $parent ), true );
			if ( ! is_wp_error( $result ) ) $attached++;
		}
	};
	foreach ( json_decode( file_get_contents( __DIR__ . '/media-links.json' ), true ) as $link ) {
		if ( 'attachment' === get_post_type( $link['attachment'] ) && in_array( get_post_type( $link['parent'] ), array( 'post', 'page', 'ugolini_news', 'sc_product' ), true ) ) $attach( $link['attachment'], $link['parent'] );
	}
	foreach ( $posts as $post ) {
		$attach( get_post_thumbnail_id( $post->ID ), $post->ID );
		preg_match_all( '~(?:src|poster)=["\']([^"\']+)["\']~', $post->post_content, $matches );
		foreach ( $matches[1] as $source ) {
			if ( isset( $by_url[ $source ] ) ) $attach( $by_url[ $source ], $post->ID );
			elseif ( str_starts_with( $source, content_url( '/' ) ) ) $add( $source, $post->ID, get_the_title( $post ), get_the_title( $post ) );
		}
	}
	// These imported gallery rows explicitly identify their product; do not guess unused media ownership.
	$csv = get_theme_file_path( 'data/media-targets.csv' );
	if ( is_file( $csv ) && ( $handle = fopen( $csv, 'r' ) ) ) {
		$headers = fgetcsv( $handle, 0, ',', '"', '' );
		while ( $row = fgetcsv( $handle, 0, ',', '"', '' ) ) {
			if ( count( $row ) !== count( $headers ) ) continue;
			$row = array_combine( $headers, $row );
			$product = get_page_by_path( $row['product_slug'], OBJECT, 'sc_product' );
			$attach( $by_url[ $row['target_url'] ] ?? $by_name[ $row['filename'] ] ?? 0, $product->ID ?? 0 );
		}
		fclose( $handle );
	}
	foreach ( glob( __DIR__ . '/assets/*' ) as $file ) {
		if ( ! preg_match( '/\.(jpe?g|png|webp|avif|mp4|svg)$/i', $file ) ) continue;
		$name = basename( $file );
		if ( in_array( $name, array( 'roma-bar-show-2026.mp4', 'roma-bar-show-2026-video-poster.jpg' ), true ) ) continue;
		$parent = str_starts_with( $name, 'fhc-gallery-' ) ? ( $pages['galleria'] ?? $home ) : ( str_starts_with( $name, 'ugolini-gourmet' ) ? $gourmet : $home );
		$title = ucwords( str_replace( array( '-', '_' ), ' ', pathinfo( $name, PATHINFO_FILENAME ) ) );
		$alt = $title;
		foreach ( array( 'gallery', 'brands', 'certifications', 'categories' ) as $fragment ) {
			$html = file_get_contents( __DIR__ . '/' . $fragment . '.html' );
			if ( preg_match( '~<img\b[^>]*src="\{\{ASSETS\}\}' . preg_quote( $name, '~' ) . '"[^>]*alt="([^"]*)"~', $html, $match ) ) { $alt = $match[1]; break; }
		}
		$add( plugins_url( 'assets/' . $name, __FILE__ ), $parent, $title, $alt );
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$processed = 0;
	foreach ( $queue as $source => [ $parent, $title, $alt ] ) {
		if ( isset( $map[ $source ] ) ) continue;
		$path = rawurldecode( wp_parse_url( $source, PHP_URL_PATH ) );
		$prefix = wp_parse_url( content_url( '/' ), PHP_URL_PATH );
		$file = str_starts_with( $source, 'https://luxureat.cn/wp-content/themes/luxureat-wordpress-theme/assets/media/brand-news/roma-bar-show-2026' ) ? realpath( __DIR__ . '/assets/' . basename( $path ) ) : realpath( WP_CONTENT_DIR . '/' . substr( $path, strlen( $prefix ) ) );
		if ( ! $file || ! str_starts_with( $file, realpath( WP_CONTENT_DIR ) . '/' ) || ! preg_match( '/\.(jpe?g|png|webp|avif|mp4|svg)$/i', $file ) ) continue;
		$existing = $by_name[ basename( $file ) ] ?? 0;
		if ( $existing && is_file( get_attached_file( $existing ) ) && md5_file( $file ) === md5_file( get_attached_file( $existing ) ) ) {
			$map[ $source ] = $existing; $attach( $existing, $parent ); continue;
		}
		if ( $processed >= 8 ) continue;
		$processed++;
		if ( str_ends_with( $file, '.svg' ) && dirname( $file ) === realpath( __DIR__ . '/assets' ) ) {
			// Only vetted bundled SVGs are copied; public SVG uploads remain disabled.
			$directory = wp_upload_dir();
			$name = wp_unique_filename( $directory['path'], basename( $file ) );
			$destination = $directory['path'] . '/' . $name;
			$copied = ! $directory['error'] && copy( $file, $destination );
			$upload = array( 'file' => $destination, 'error' => ! $copied );
		} else $upload = wp_upload_bits( basename( $file ), null, file_get_contents( $file ) );
		if ( $upload['error'] ) continue;
		$id = wp_insert_attachment( array( 'post_mime_type' => str_ends_with( $file, '.svg' ) ? 'image/svg+xml' : wp_check_filetype( $upload['file'] )['type'], 'post_title' => $title, 'post_status' => 'inherit' ), $upload['file'], $parent, true );
		if ( is_wp_error( $id ) || ! $id ) continue;
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		update_post_meta( $id, '_ugolini_managed_source', $source );
		$map[ $source ] = $id;
		update_option( 'ugolini_managed_media', $map, false );
	}
	update_option( 'ugolini_managed_media', $map, false );
	$urls = array();
	foreach ( $map as $source => $id ) $urls[ $source ] = wp_get_attachment_url( $id );
	foreach ( $posts as $post ) {
		$content = strtr( $post->post_content, $urls );
		if ( $content !== $post->post_content ) wp_update_post( array( 'ID' => $post->ID, 'post_content' => wp_slash( $content ) ) );
	}
	update_option( 'ugolini_media_report', array( 'managed' => count( $map ), 'pending' => count( array_diff_key( $queue, $map ) ), 'attached_this_visit' => $attached, 'pending_sources' => array_keys( array_diff_key( $queue, $map ) ) ), false );
}, 60 );

add_filter( 'render_block', static function ( $html ) {
	$html = strtr( $html, ugolini_wp_media_urls() );
	if ( str_contains( $html, 'data-preview-shop' ) && ! str_contains( $html, 'data-brand-heroes=' ) ) $html = str_replace( 'data-preview-shop', 'data-preview-shop data-brand-heroes="' . esc_attr( wp_json_encode( ugolini_brand_heroes() ) ) . '"', $html );
	return $html;
}, 200 );
add_filter( 'the_content', static fn( $html ) => strtr( $html, ugolini_wp_media_urls() ), 150 );
add_filter( 'theme_file_uri', static function ( $url, $file ) {
	if ( is_tax( 'sc_collection' ) && isset( ugolini_brand_heroes()[ get_queried_object()->slug ] ) && in_array( $file, array( 'assets/images/home-hero-ugolini.jpeg', 'assets/images/collection-heroes/luxureat.jpg' ), true ) ) return ugolini_brand_heroes()[ get_queried_object()->slug ][0];
	return $url;
}, 20, 2 );
add_action( 'admin_menu', static function () {
	add_submenu_page( 'edit.php', 'Notizie Eventi', 'Notizie Eventi', 'edit_posts', 'edit.php?post_type=ugolini_news' );
} );
add_action( 'admin_notices', static function () {
	if ( ! current_user_can( 'manage_options' ) ) return;
	$report = get_option( 'ugolini_media_report', array() );
	if ( $report && $report['pending'] ) echo '<div class="notice notice-warning"><p>Media da verificare: ' . esc_html( implode( ', ', array_map( 'basename', $report['pending_sources'] ?? array() ) ) ) . '</p></div>';
	if ( $report ) echo '<div class="notice notice-info"><p>Media Ugolini: ' . (int) $report['managed'] . ' file in libreria; ' . (int) $report['pending'] . ' da importare; ' . (int) $report['attached_this_visit'] . ' collegamenti recuperati in questa visita. <a href="' . esc_url( admin_url( 'edit.php?post_type=ugolini_news' ) ) . '">Apri le notizie</a>.</p></div>';
} );
