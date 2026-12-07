<?php
/** WordPress owns content; the repository only supplies the first import and presentation. */
defined( 'ABSPATH' ) || exit;

function ugolini_wp_content_ready() { return (bool) get_option( 'ugolini_wp_content_ready', false ); }
function ugolini_wp_protected_product( $id = 0 ) { return in_array( (int) ( $id ?: get_queried_object_id() ), array( 651, 653, 655 ), true ); }
function ugolini_wp_fragment( $key ) {
	$ids = get_option( 'ugolini_wp_fragments', array() );
	$post = empty( $ids[ $key ] ) ? null : get_post( $ids[ $key ] );
	return $post && 'publish' === $post->post_status ? $post->post_content : '';
}
function ugolini_wp_save_fragment( $key, $title, $content ) {
	$ids = get_option( 'ugolini_wp_fragments', array() );
	if ( isset( $ids[ $key ] ) && get_post( $ids[ $key ] ) ) return;
	$id = wp_insert_post( wp_slash( array( 'post_type' => 'wp_block', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => $content ) ), true );
	if ( is_wp_error( $id ) ) throw new RuntimeException( $id->get_error_message() );
	$ids[ $key ] = $id;
	update_option( 'ugolini_wp_fragments', $ids, false );
}
function ugolini_content_media_urls() {
	static $urls = null;
	if ( null !== $urls ) return $urls;
	$urls = array();
	foreach ( get_option( 'ugolini_wp_media', array() ) as $source => $id ) {
		$url = wp_get_attachment_url( $id );
		if ( $url ) {
			$urls[ $source ] = $url;
			$urls[ (string) wp_parse_url( $source, PHP_URL_PATH ) ] = $url;
		}
	}
	return $urls;
}
function ugolini_wp_media_markup( $html ) {
	$urls = ugolini_content_media_urls();
	// Replace absolute URLs first so relative keys cannot leave an extra hostname.
	$absolute = array_filter( $urls, static fn( $key ) => str_starts_with( $key, 'http' ), ARRAY_FILTER_USE_KEY );
	foreach ( $absolute as $source => $target ) $absolute[ str_replace( '/', '\\/', $source ) ] = str_replace( '/', '\\/', $target );
	$html = strtr( $html, $absolute );
	return preg_replace_callback( '~(?<![a-zA-Z0-9:/])(/wp-content/(?:themes/ugolini-group|plugins/ugolini-homepage)/[^\s"\'<>?\\\\)]+)~', static fn( $m ) => $urls[ $m[1] ] ?? $m[0], $html );
}
add_filter( 'theme_file_uri', static function ( $url ) {
	if ( ! ugolini_wp_content_ready() || ugolini_wp_protected_product() ) return $url;
	return ugolini_wp_media_markup( $url );
}, 1000 );
add_filter( 'render_block', static function ( $html ) {
	if ( ! ugolini_wp_content_ready() || ugolini_wp_protected_product() ) return $html;
	$html = ugolini_wp_media_markup( $html );
	if ( str_contains( $html, 'data-preview-shop' ) ) {
		$heroes = array();
		foreach ( array_merge( array( '' ), wp_list_pluck( ugolini_group_get_collections(), 'slug' ) ) as $slug ) {
			$key = 'assets/images/collection-heroes/' . ( $slug ?: 'all' ) . '.jpg';
			$url = get_theme_file_uri( $key );
			if ( $slug === 'ugolini-gourmet' || $slug === 'luxureat' ) $url = ugolini_brand_heroes()[ $slug ][0] ?? $url;
			$heroes[ $slug ] = array( ugolini_wp_media_markup( $url ), $slug ?: 'Ugolini Group' );
		}
		$html = preg_replace( '~\sdata-brand-heroes="[^"]*"~', '', $html );
		$html = preg_replace( '~\bdata-preview-shop\b~', 'data-preview-shop data-brand-heroes="' . esc_attr( wp_json_encode( $heroes ) ) . '"', $html, 1 );
	}
	return $html;
}, PHP_INT_MAX );
add_filter( 'the_content', static fn( $html ) => ugolini_wp_content_ready() && ! ugolini_wp_protected_product() ? ugolini_wp_media_markup( $html ) : $html, PHP_INT_MAX );
add_filter( 'style_loader_src', static function ( $url ) {
	if ( ! ugolini_wp_content_ready() || ugolini_wp_protected_product() ) return $url;
	$source = strtok( $url, '?' );
	$styles = get_option( 'ugolini_wp_styles', array() );
	if ( isset( $styles[ $source ] ) && str_starts_with( $source, content_url( '/' ) ) ) {
		$file = WP_CONTENT_DIR . substr( $source, strlen( content_url() ) );
		if ( is_file( $file ) && hash_file( 'sha256', $file ) !== ( get_option( 'ugolini_wp_style_hashes', array() )[ $source ] ?? '' ) ) { ugolini_wp_import_styles(); $styles = get_option( 'ugolini_wp_styles', array() ); }
	}
	return $styles[ $source ] ?? $url;
}, PHP_INT_MAX );
add_action( 'wp_enqueue_scripts', static function () {
	if ( ugolini_wp_protected_product() ) return;
	$media = array( 'faqDividerOne' => get_theme_file_uri( 'assets/images/faq/divider-one.jpg' ), 'faqDividerTwo' => get_theme_file_uri( 'assets/images/faq/divider-two.jpg' ) );
	wp_add_inline_script( 'ugolini-group-interactions', 'window.ugoliniContentMedia=' . wp_json_encode( $media, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
}, 101 );

// Register the saved content under the original pattern slugs, keeping existing page references valid.
add_action( 'init', static function () {
	if ( ! ugolini_wp_content_ready() ) return;
	$registry = WP_Block_Patterns_Registry::get_instance();
	foreach ( get_option( 'ugolini_wp_fragments', array() ) as $key => $id ) {
		if ( ! str_starts_with( $key, 'pattern-' ) ) continue;
		$slug = 'ugolini-group/' . substr( $key, 8 );
		if ( $registry->is_registered( $slug ) ) unregister_block_pattern( $slug );
		register_block_pattern( $slug, array( 'title' => get_the_title( $id ), 'content' => ugolini_wp_fragment( $key ), 'inserter' => false ) );
	}
}, 999 );

function ugolini_wp_collection_editorial() {
	$current = is_tax( 'sc_collection' ) ? get_queried_object()->slug : '';
	$terms = get_terms( array( 'taxonomy' => 'sc_collection', 'hide_empty' => true ) );
	$allowed = array_merge( array( '' ), is_wp_error( $terms ) ? array() : wp_list_pluck( $terms, 'slug' ) );
	$html = preg_replace_callback( '~<section\b[^>]*data-collection-editorial="([^"]*)"[^>]*>.*?</section>~s', static fn( $m ) => in_array( $m[1], $allowed, true ) ? $m[0] : '', ugolini_wp_fragment( 'collection-editorial' ) );
	return preg_replace_callback( '~(<section\b[^>]*data-collection-editorial="([^"]*)")(?: hidden)?(>)~', static fn( $m ) => $m[1] . ( $m[2] === $current ? '' : ' hidden' ) . $m[3], $html );
}

add_action( 'init', static function () {
	register_post_type( 'ugolini_event', array( 'labels' => array( 'name' => 'Eventi', 'singular_name' => 'Evento' ), 'public' => false, 'show_ui' => true, 'show_in_rest' => true, 'menu_icon' => 'dashicons-calendar', 'supports' => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'custom-fields' ) ) );
} );
function ugolini_wp_events() {
	$events = array();
	foreach ( get_posts( array( 'post_type' => 'ugolini_event', 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'menu_order', 'order' => 'ASC' ) ) as $post ) {
		$event = get_post_meta( $post->ID, '_ugolini_event', true );
		if ( ! is_array( $event ) ) continue;
		$event['id'] = $post->post_name;
		$event['title'] = $post->post_title;
		$event['detailTitle'] = $event['detailTitle'] ?? $post->post_title;
		$event['detailHtml'] = $post->post_content;
		$event['description'] = $post->post_excerpt;
		$event['imageUrl'] = get_the_post_thumbnail_url( $post, 'full' ) ?: ( $event['imageUrl'] ?? '' );
		$events[] = $event;
	}
	return $events;
}
add_action( 'add_meta_boxes_ugolini_event', static function () {
	add_meta_box( 'ugolini-event-fields', 'Dati evento', static function ( $post ) {
		wp_nonce_field( 'ugolini_event_fields', 'ugolini_event_nonce' );
		$event = get_post_meta( $post->ID, '_ugolini_event', true );
		foreach ( array( 'startDate' => 'Data inizio', 'endDate' => 'Data fine', 'location' => 'Luogo', 'lead' => 'Introduzione', 'highlight' => 'In evidenza', 'detailMeta' => 'Dettagli data e luogo', 'detailTitle' => 'Titolo dettaglio', 'galleryId' => 'ID galleria' ) as $key => $label ) echo '<p><label>' . esc_html( $label ) . '<br><input class="widefat" name="ugolini_event[' . esc_attr( $key ) . ']" value="' . esc_attr( $event[ $key ] ?? '' ) . '"' . ( str_ends_with( $key, 'Date' ) ? ' type="date"' : '' ) . '></label></p>';
	}, 'ugolini_event', 'normal' );
} );
add_action( 'save_post_ugolini_event', static function ( $id ) {
	if ( ! current_user_can( 'edit_post', $id ) || ! isset( $_POST['ugolini_event_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ugolini_event_nonce'] ) ), 'ugolini_event_fields' ) || wp_is_post_revision( $id ) ) return;
	$event = get_post_meta( $id, '_ugolini_event', true ) ?: array();
	foreach ( array( 'startDate', 'endDate', 'location', 'lead', 'highlight', 'detailMeta', 'detailTitle', 'galleryId' ) as $key ) $event[ $key ] = sanitize_text_field( wp_unslash( $_POST['ugolini_event'][ $key ] ?? '' ) );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $event['startDate'] ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $event['endDate'] ) || $event['endDate'] < $event['startDate'] ) return;
	update_post_meta( $id, '_ugolini_event', $event );
} );

function ugolini_wp_import_patterns() {
	foreach ( glob( get_stylesheet_directory() . '/patterns/*.php' ) as $file ) {
		$name = basename( $file, '.php' );
		ugolini_wp_save_fragment( 'pattern-' . $name, 'Ugolini · ' . $name, ugolini_group_page_pattern_content( $name ) );
	}
	$plugin = WP_PLUGIN_DIR . '/ugolini-homepage';
	foreach ( array( 'brands', 'categories', 'certifications', 'global', 'gallery' ) as $key ) {
		$file = $plugin . '/' . $key . '.html';
		if ( is_readable( $file ) ) ugolini_wp_save_fragment( 'homepage-' . $key, 'Ugolini · Home ' . $key, str_replace( '{{ASSETS}}', plugins_url( 'ugolini-homepage/assets/' ), file_get_contents( $file ) ) );
	}
	update_option( 'ugolini_wp_brand_profiles', ugolini_group_brand_profiles(), false );
	update_option( 'ugolini_wp_brand_heroes', ugolini_brand_heroes(), false );
	ugolini_wp_save_fragment( 'collection-editorial', 'Ugolini · Collection editorial', apply_filters( 'render_block', ugolini_group_collection_editorial_shortcode(), array( 'blockName' => 'core/html', 'attrs' => array() ), new WP_Block( array( 'blockName' => 'core/html', 'attrs' => array(), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) ) ) );
	foreach ( json_decode( file_get_contents( get_theme_file_path( 'data/events.json' ) ), true ) as $index => $event ) {
		if ( isset( $event['kind'] ) || get_page_by_path( $event['id'], OBJECT, 'ugolini_event' ) ) continue;
		$id = wp_insert_post( wp_slash( array( 'post_type' => 'ugolini_event', 'post_status' => 'publish', 'post_name' => $event['id'], 'post_title' => $event['title'], 'post_content' => $event['detailHtml'] ?? '', 'post_excerpt' => $event['description'] ?? '', 'menu_order' => $index ) ), true );
		if ( is_wp_error( $id ) ) throw new RuntimeException( $id->get_error_message() );
		$event['imageUrl'] = ugolini_group_event_image_url( $event );
		update_post_meta( $id, '_ugolini_event', wp_slash( $event ) );
	}
}

function ugolini_wp_import_product( $id ) {
	if ( ugolini_wp_protected_product( $id ) ) return;
	global $wp_query, $post;
	$old_query = $wp_query; $old_post = $post;
	$GLOBALS['ugolini_wp_exporting'] = true;
	try {
		$wp_query = new WP_Query( array( 'p' => $id, 'post_type' => 'sc_product' ) );
		$post = get_post( $id ); setup_postdata( $post );
		foreach ( array( 'ugolini_group_product_story_shortcode', 'ugolini_group_product_guide_shortcode', 'ugolini_group_product_editorial', 'ugolini_group_product_films', 'ugolini_group_collection_films', 'ugolini_group_cooking_suggestions_shortcode' ) as $fn ) ugolini_wp_save_fragment( 'product-' . $id . '-' . $fn, get_the_title( $id ) . ' · ' . str_replace( array( 'ugolini_group_', '_shortcode' ), '', $fn ), '<!-- wp:html -->' . $fn() . '<!-- /wp:html -->' );
	} finally {
		$wp_query = $old_query; $post = $old_post; unset( $GLOBALS['ugolini_wp_exporting'] );
		if ( $post ) setup_postdata( $post );
	}
}

function ugolini_wp_media_files() {
	$files = array();
	foreach ( array( get_stylesheet_directory() . '/assets', WP_PLUGIN_DIR . '/ugolini-homepage/assets' ) as $root ) {
		if ( ! is_dir( $root ) ) continue;
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) ) as $file ) if ( $file->isFile() && preg_match( '/\.(jpe?g|png|gif|webp|avif|svg|mp4|webm|pdf)$/i', $file->getFilename() ) ) $files[] = $file->getPathname();
	}
	sort( $files );
	return $files;
}
function ugolini_wp_import_media( $file ) {
	$content_root = realpath( WP_CONTENT_DIR );
	$file = realpath( $file );
	if ( ! $file || ! str_starts_with( $file, $content_root . '/' ) || ! preg_match( '/\.(jpe?g|png|gif|webp|avif|svg|mp4|webm|pdf)$/i', $file ) ) throw new RuntimeException( 'Invalid bundled media path.' );
	$source = content_url( substr( $file, strlen( $content_root ) ) );
	$map = get_option( 'ugolini_wp_media', array() );
	if ( ! empty( $map[ $source ] ) && is_file( get_attached_file( $map[ $source ] ) ) ) return;
	$hash = hash_file( 'sha256', $file );
	$hashes = get_option( 'ugolini_wp_media_hashes', array() );
	$id = $hashes[ $hash ] ?? 0;
	if ( ! $id || ! is_file( get_attached_file( $id ) ) ) {
		$uploads = wp_upload_dir();
		if ( $uploads['error'] ) throw new RuntimeException( $uploads['error'] );
		$name = wp_unique_filename( $uploads['path'], basename( $file ) );
		$target = $uploads['path'] . '/' . $name;
		if ( ! copy( $file, $target ) ) throw new RuntimeException( 'Cannot copy ' . basename( $file ) );
		$mime = str_ends_with( $file, '.svg' ) ? 'image/svg+xml' : wp_check_filetype( $file )['type'];
		// These are existing, trusted site files; this does not enable public SVG uploads.
		$id = wp_insert_attachment( array( 'post_mime_type' => $mime, 'post_title' => ucwords( str_replace( array( '-', '_' ), ' ', pathinfo( $name, PATHINFO_FILENAME ) ) ), 'post_status' => 'inherit' ), $target, 0, true );
		if ( is_wp_error( $id ) ) throw new RuntimeException( $id->get_error_message() );
		if ( str_starts_with( (string) $mime, 'image/' ) && ! str_ends_with( $file, '.svg' ) ) {
			$size = wp_getimagesize( $target );
			if ( $size ) wp_update_attachment_metadata( $id, array( 'width' => $size[0], 'height' => $size[1], 'file' => _wp_relative_upload_path( $target ), 'sizes' => array() ) );
		}
		update_post_meta( $id, '_ugolini_wp_source', $source );
		update_post_meta( $id, '_ugolini_wp_sha256', $hash );
		$hashes[ $hash ] = $id;
		update_option( 'ugolini_wp_media_hashes', $hashes, false );
	}
	$map[ $source ] = $id;
	update_option( 'ugolini_wp_media', $map, false );
}

function ugolini_wp_remote_media() {
	$urls = array_fill_keys( json_decode( file_get_contents( __DIR__ . '/remote-media-sources.json' ), true ), true );
	foreach ( get_posts( array( 'post_type' => array( 'post', 'page', 'sc_product', 'ugolini_news', 'wp_block' ), 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => -1 ) ) as $post ) {
		if ( ugolini_wp_protected_product( $post->ID ) ) continue;
		preg_match_all( '~(?:src|poster)=["\'](https://[^"\'<>]+)["\']~', $post->post_content, $matches );
		foreach ( $matches[1] as $url ) {
			$url = html_entity_decode( $url, ENT_QUOTES );
			if ( in_array( wp_parse_url( $url, PHP_URL_HOST ), array( 'ugolinigourmet.it', 'cdn.shopify.com', 'luxureat.cn' ), true ) ) $urls[ strtok( $url, '?' ) ] = true;
		}
	}
	return array_keys( $urls );
}
function ugolini_wp_import_remote( $source ) {
	$map = get_option( 'ugolini_wp_media', array() );
	if ( isset( $map[ $source ] ) && is_file( get_attached_file( $map[ $source ] ) ) ) return;
	if ( ! in_array( wp_parse_url( $source, PHP_URL_HOST ), array( 'ugolinigourmet.it', 'cdn.shopify.com', 'luxureat.cn' ), true ) ) throw new RuntimeException( 'Unapproved media host.' );
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$id = media_sideload_image( $source, 0, null, 'id' );
	if ( is_wp_error( $id ) ) throw new RuntimeException( $id->get_error_message() );
	$map[ $source ] = $id;
	update_option( 'ugolini_wp_media', $map, false );
}

function ugolini_wp_import_styles() {
	// Keep CSS as presentation code, with all relative content media resolved to the Media Library.
	$styles = $hashes = array();
	$css_files = array_merge( array( get_stylesheet_directory() . '/style.css' ), glob( get_stylesheet_directory() . '/assets/css/*.css' ), glob( WP_PLUGIN_DIR . '/ugolini-homepage/*.css' ) );
	$uploads = wp_upload_dir();
	foreach ( $css_files as $file ) {
		$hashes[ content_url( substr( $file, strlen( WP_CONTENT_DIR ) ) ) ] = hash_file( 'sha256', $file );
		$source = content_url( substr( $file, strlen( WP_CONTENT_DIR ) ) );
		$css = preg_replace_callback( '~url\(\s*(["\']?)([^)"\']+)\1\s*\)~', static function ( $m ) use ( $file, $source ) {
			$ref = trim( $m[2] );
			if ( preg_match( '~^(?:data:|https?:|//|#)~', $ref ) ) return 'url("' . ugolini_wp_media_markup( $ref ) . '")';
			$path = realpath( dirname( $file ) . '/' . strtok( $ref, '?' ) );
			$url = $path && str_starts_with( $path, WP_CONTENT_DIR . '/' ) ? content_url( substr( $path, strlen( WP_CONTENT_DIR ) ) ) : dirname( $source ) . '/' . $ref;
			return 'url("' . ugolini_wp_media_markup( $url ) . '")';
		}, file_get_contents( $file ) );
		$name = 'ugolini-' . substr( hash( 'sha256', $css ), 0, 16 ) . '.css';
		if ( false === file_put_contents( $uploads['path'] . '/' . $name, $css ) ) throw new RuntimeException( 'Cannot save media-aware stylesheet.' );
		$styles[ $source ] = $uploads['url'] . '/' . $name;
	}
	update_option( 'ugolini_wp_styles', $styles, false );
	update_option( 'ugolini_wp_style_hashes', $hashes, false );
}

function ugolini_wp_finish_import() {
	$urls = ugolini_content_media_urls();
	foreach ( get_posts( array( 'post_type' => array( 'post', 'page', 'ugolini_news', 'sc_product', 'ugolini_event', 'wp_block', 'wp_template_part' ), 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => -1 ) ) as $post ) {
		if ( ugolini_wp_protected_product( $post->ID ) || in_array( $post->post_name, array( 'checkout', 'customer-dashboard', 'saved-items', 'cart', 'order-confirmation' ), true ) ) continue;
		$content = ugolini_wp_media_markup( $post->post_content );
		// Legacy page saves sometimes contain unexpanded relative image tokens.
		$content = preg_replace_callback( '~(?<=["\'])assets/(images|videos)/[^"\'<>]+~', static fn( $m ) => ugolini_wp_media_markup( get_stylesheet_directory_uri() . '/' . $m[0] ), $content );
		if ( $content !== $post->post_content ) {
			wp_save_post_revision( $post->ID );
			$result = wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_content' => $content ) ), true );
			if ( is_wp_error( $result ) ) throw new RuntimeException( $result->get_error_message() );
		}
		if ( 'ugolini_event' === $post->post_type ) {
			$event = get_post_meta( $post->ID, '_ugolini_event', true );
			$source = $event['imageUrl'] ?? '';
			$event['imageUrl'] = ugolini_wp_media_markup( $source );
			update_post_meta( $post->ID, '_ugolini_event', wp_slash( $event ) );
			$id = attachment_url_to_postid( $event['imageUrl'] );
			if ( $id ) set_post_thumbnail( $post->ID, $id );
		}
	}
	ugolini_wp_import_styles();
	// Update the existing additions plugin without installing another content layer.
	$patch_root = __DIR__ . '/homepage-content';
	foreach ( glob( $patch_root . '/*' ) as $file ) {
		$target = WP_PLUGIN_DIR . '/ugolini-homepage/' . basename( $file );
		$expected = get_option( 'ugolini_wp_plugin_hashes', array() )[ basename( $file ) ] ?? '';
		if ( ! is_file( $target ) || ( $expected && hash_file( 'sha256', $target ) !== $expected && hash_file( 'sha256', $target ) !== hash_file( 'sha256', $file ) ) ) throw new RuntimeException( 'Homepage plugin changed during import: ' . basename( $file ) );
		if ( ! copy( $file, $target ) ) throw new RuntimeException( 'Cannot update homepage plugin: ' . basename( $file ) );
		if ( function_exists( 'opcache_invalidate' ) ) opcache_invalidate( $target, true );
	}
	update_option( 'ugolini_wp_content_ready', gmdate( 'c' ), false );
	do_action( 'litespeed_purge_all' );
}

add_action( 'admin_menu', static function () {
	add_management_page( 'Ugolini WordPress Content', 'Ugolini WordPress Content', 'manage_options', 'ugolini-wordpress-content', 'ugolini_wp_content_screen' );
	add_submenu_page( 'edit.php?post_type=page', 'Ugolini Content Blocks', 'Ugolini Content Blocks', 'edit_pages', 'ugolini-content-blocks', 'ugolini_wp_blocks_screen' );
} );
function ugolini_wp_blocks_screen() {
	echo '<div class="wrap notranslate" translate="no"><h1>Ugolini Content Blocks</h1><p>Shared sections are stored in WordPress. Editing a section here changes the site without a Git deployment.</p><table class="widefat striped"><tbody>';
	foreach ( get_option( 'ugolini_wp_fragments', array() ) as $key => $id ) echo '<tr><td>' . esc_html( get_the_title( $id ) ) . '</td><td><a href="' . esc_url( get_edit_post_link( $id ) ) . '">Edit in WordPress</a></td></tr>';
	echo '</tbody></table></div>';
}
function ugolini_wp_content_screen() {
	$state = ugolini_wp_content_ready() ? ugolini_wp_verify_import() : get_option( 'ugolini_wp_import_state', array() );
	echo '<div class="wrap notranslate" translate="no"><h1>Ugolini WordPress Content</h1><p>Articles, product sections, events and media belong to WordPress. Prices and purchasing belong to SureCart. Existing content and the three independent product pages are preserved.</p><pre id="ugolini-import-status" role="status">' . esc_html( wp_json_encode( $state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) . '</pre><button id="ugolini-import-start" class="button button-primary">' . ( ugolini_wp_content_ready() ? 'Verify completed migration' : 'Start / resume synchronization' ) . '</button><p><a href="' . esc_url( admin_url( 'tools.php?page=ugolini-content-backup' ) ) . '">Download content backup</a> · <a href="' . esc_url( admin_url( 'edit.php?post_type=page&page=ugolini-content-blocks' ) ) . '">Edit content blocks</a></p></div>';
	$nonce = wp_create_nonce( 'ugolini_wp_content_import' );
	echo '<script>document.getElementById("ugolini-import-start").addEventListener("click",async function(){this.disabled=true;const status=document.getElementById("ugolini-import-status");try{for(;;){const body=new URLSearchParams({action:"ugolini_wp_content_import",_ajax_nonce:' . wp_json_encode( $nonce ) . '});const response=await fetch(ajaxurl,{method:"POST",body});const result=await response.json();if(!result.success)throw new Error(result.data||"Synchronization failed");status.textContent=JSON.stringify(result.data,null,2);if(result.data.complete)break;}}catch(error){status.textContent+="\nERROR: "+error.message;}this.disabled=false;});</script>';
}
function ugolini_wp_verify_import() {
	$before = get_option( 'ugolini_wp_preserved', array() );
	$errors = array();
	foreach ( $before as $id => $expected ) {
		$post = get_post( $id );
		if ( ! $post || $post->post_status !== $expected['status'] || $post->post_name !== $expected['slug'] || $post->post_title !== $expected['title'] ) $errors[] = 'Changed record: ' . $id;
		elseif ( ugolini_wp_protected_product( $id ) && hash( 'sha256', $post->post_content ) !== $expected['hash'] ) $errors[] = 'Changed protected product: ' . $id;
		elseif ( ! ugolini_wp_protected_product( $id ) && wp_strip_all_tags( $post->post_content ) !== $expected['text'] ) $errors[] = 'Changed text: ' . $id;
	}
	return array( 'complete' => ugolini_wp_content_ready(), 'source' => 'WordPress + SureCart', 'preserved_records' => count( $before ), 'content_blocks' => count( get_option( 'ugolini_wp_fragments', array() ) ), 'media_mappings' => count( get_option( 'ugolini_wp_media', array() ) ), 'protected_products' => array( 651, 653, 655 ), 'errors' => $errors );
}
add_action( 'wp_ajax_ugolini_wp_content_import', static function () {
	if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Forbidden', 403 );
	check_ajax_referer( 'ugolini_wp_content_import' );
	if ( ugolini_wp_content_ready() ) {
		$pending = array_diff( json_decode( file_get_contents( __DIR__ . '/remote-media-sources.json' ), true ), array_keys( get_option( 'ugolini_wp_media', array() ) ) );
		try {
			foreach ( array_slice( $pending, 0, 3 ) as $source ) ugolini_wp_import_remote( $source );
			if ( $pending ) do_action( 'litespeed_purge_all' );
		} catch ( Throwable $error ) { wp_send_json_error( $error->getMessage() ); }
		wp_send_json_success( count( $pending ) > 3 ? array( 'phase' => 'missing-media', 'remaining' => count( $pending ) - 3 ) : ugolini_wp_verify_import() );
	}
	if ( ! add_option( 'ugolini_wp_import_lock', time(), '', false ) ) {
		if ( time() - (int) get_option( 'ugolini_wp_import_lock' ) < 120 ) wp_send_json_error( 'Another synchronization is running.' );
		delete_option( 'ugolini_wp_import_lock' );
		wp_send_json_error( 'Stale synchronization lock cleared; resume.' );
	}
	try {
		$state = get_option( 'ugolini_wp_import_state', array( 'phase' => 'content', 'offset' => 0 ) );
		if ( ! get_option( 'ugolini_wp_preserved' ) ) {
			$preserved = array();
			foreach ( get_posts( array( 'post_type' => array( 'post', 'page', 'sc_product', 'ugolini_news', 'attachment' ), 'post_status' => array_keys( get_post_stati() ), 'posts_per_page' => -1 ) ) as $post ) $preserved[ $post->ID ] = array( 'slug' => $post->post_name, 'status' => $post->post_status, 'title' => $post->post_title, 'hash' => hash( 'sha256', $post->post_content ), 'text' => wp_strip_all_tags( $post->post_content ) );
			update_option( 'ugolini_wp_preserved', $preserved, false );
			$hashes = array();
			foreach ( glob( __DIR__ . '/homepage-content/*' ) as $file ) $hashes[ basename( $file ) ] = hash_file( 'sha256', WP_PLUGIN_DIR . '/ugolini-homepage/' . basename( $file ) );
			update_option( 'ugolini_wp_plugin_hashes', $hashes, false );
			$hashes = array();
			foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) {
				$file = get_attached_file( $id );
				if ( $file && is_file( $file ) ) $hashes[ hash_file( 'sha256', $file ) ] = $id;
			}
			update_option( 'ugolini_wp_media_hashes', $hashes, false );
		}
		if ( 'content' === $state['phase'] ) { ugolini_wp_import_patterns(); $state = array( 'phase' => 'products', 'offset' => 0 ); }
		elseif ( 'products' === $state['phase'] ) {
			$ids = get_posts( array( 'post_type' => 'sc_product', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC' ) );
			foreach ( array_slice( $ids, $state['offset'], 5 ) as $id ) ugolini_wp_import_product( $id );
			$state['offset'] += 5; $state['total'] = count( $ids );
			if ( $state['offset'] >= count( $ids ) ) $state = array( 'phase' => 'media', 'offset' => 0 );
		} elseif ( 'media' === $state['phase'] ) {
			$files = ugolini_wp_media_files();
			foreach ( array_slice( $files, $state['offset'], 12 ) as $file ) ugolini_wp_import_media( $file );
			$state['offset'] += 12; $state['total'] = count( $files );
			if ( $state['offset'] >= count( $files ) ) $state = array( 'phase' => 'remote-media', 'offset' => 0 );
		} elseif ( 'remote-media' === $state['phase'] ) {
			$urls = ugolini_wp_remote_media();
			foreach ( array_slice( $urls, $state['offset'], 3 ) as $url ) ugolini_wp_import_remote( $url );
			$state['offset'] += 3; $state['total'] = count( $urls );
			if ( $state['offset'] >= count( $urls ) ) $state = array( 'phase' => 'finish', 'offset' => 0 );
		} elseif ( 'finish' === $state['phase'] ) { ugolini_wp_finish_import(); $state = ugolini_wp_verify_import(); }
		update_option( 'ugolini_wp_import_state', $state, false );
		delete_option( 'ugolini_wp_import_lock' );
		wp_send_json_success( $state );
	} catch ( Throwable $error ) {
		delete_option( 'ugolini_wp_import_lock' );
		wp_send_json_error( $error->getMessage() );
	}
} );
