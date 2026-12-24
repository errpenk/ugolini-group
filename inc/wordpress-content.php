<?php
/** Read migrated WordPress content and media; this theme contains no import dataset. */
defined( 'ABSPATH' ) || exit;

function ugolini_wp_content_ready() { return (bool) get_option( 'ugolini_wp_content_ready', false ); }
function ugolini_wp_protected_product( $id = 0 ) { return in_array( (int) ( $id ?: get_queried_object_id() ), array( 651, 653, 655 ), true ); }
function ugolini_wp_fragment( $key ) {
	$ids = get_option( 'ugolini_wp_fragments', array() );
	$post = empty( $ids[ $key ] ) ? null : get_post( $ids[ $key ] );
	return $post && 'publish' === $post->post_status ? $post->post_content : '';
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
function ugolini_wp_theme_media_exists( $path ) {
	return isset( ugolini_content_media_urls()[ get_stylesheet_directory_uri() . '/' . $path ] );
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
	if ( ! ugolini_wp_content_ready() ) return $url;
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
	if ( ! ugolini_wp_content_ready() ) return $url;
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
		echo '<p><label>Marchi (uno per riga)<br><textarea class="widefat" rows="4" name="ugolini_event[brands]">' . esc_textarea( implode( "\n", (array) ( $event['brands'] ?? array() ) ) ) . '</textarea></label></p>';
		echo '<p><label>Testo alternativo dell’immagine<br><input class="widefat" name="ugolini_event[alt]" value="' . esc_attr( $event['alt'] ?? '' ) . '"></label></p>';
	}, 'ugolini_event', 'normal' );
} );
add_action( 'save_post_ugolini_event', static function ( $id ) {
	if ( ! current_user_can( 'edit_post', $id ) || ! isset( $_POST['ugolini_event_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ugolini_event_nonce'] ) ), 'ugolini_event_fields' ) || wp_is_post_revision( $id ) ) return;
	$event = get_post_meta( $id, '_ugolini_event', true ) ?: array();
	$fields = wp_unslash( $_POST['ugolini_event'] ?? array() );
	if ( ! is_array( $event ) || ! is_array( $fields ) || ! $fields ) return;
	foreach ( array( 'startDate', 'endDate', 'location', 'lead', 'highlight', 'detailMeta', 'detailTitle', 'galleryId', 'alt' ) as $key ) {
		if ( ! is_string( $fields[ $key ] ?? null ) ) continue;
		$value = sanitize_text_field( $fields[ $key ] );
		// Leave an absent image description unset so the event title remains its fallback.
		if ( 'alt' !== $key || '' !== $value || isset( $event['alt'] ) ) $event[ $key ] = $value;
	}
	if ( is_string( $fields['brands'] ?? null ) ) {
		$brands = array_map( 'sanitize_text_field', preg_split( '/\r\n|\r|\n/', $fields['brands'] ) );
		$event['brands'] = array_values( array_filter( $brands, 'strlen' ) );
	}
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $event['startDate'] ?? '' ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $event['endDate'] ?? '' ) || $event['endDate'] < $event['startDate'] ) return;
	update_post_meta( $id, '_ugolini_event', wp_slash( $event ) );
} );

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
			$url = WP_Http::make_absolute_url( $ref, $source );
			return 'url("' . ugolini_wp_media_markup( $url ) . '")';
		}, file_get_contents( $file ) );
		$name = 'ugolini-' . substr( hash( 'sha256', $css ), 0, 16 ) . '.css';
		if ( false === file_put_contents( $uploads['path'] . '/' . $name, $css ) ) throw new RuntimeException( 'Cannot save media-aware stylesheet.' );
		$styles[ $source ] = $uploads['url'] . '/' . $name;
	}
	update_option( 'ugolini_wp_styles', $styles, false );
	update_option( 'ugolini_wp_style_hashes', $hashes, false );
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
	echo '<div class="wrap notranslate" translate="no"><h1>Ugolini WordPress Content</h1><p>Articles, product sections, events and media belong to WordPress. Prices and purchasing belong to SureCart. Existing content and the three independent product pages are preserved.</p><pre id="ugolini-import-status" role="status">' . esc_html( wp_json_encode( $state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) . '</pre><button id="ugolini-import-start" class="button button-primary">' . 'Verify WordPress content' . '</button><p><a href="' . esc_url( admin_url( 'tools.php?page=ugolini-content-backup' ) ) . '">Download content backup</a> · <a href="' . esc_url( admin_url( 'edit.php?post_type=page&page=ugolini-content-blocks' ) ) . '">Edit content blocks</a></p></div>';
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
	wp_send_json_success( ugolini_wp_verify_import() );
} );

/**
 * Register the welcome before the public forms script scans the DOM.
 * The synced pattern owns the dates, media, localized copy, links and form.
 */
function ugolini_enqueue_seasonal_welcome() {
	$pattern = get_page_by_path( 'ugolini-seasonal-welcome', OBJECT, array( 'wp_block' ) );
	if ( ! $pattern || 'publish' !== $pattern->post_status || '' !== $pattern->post_password || ! trim( $pattern->post_content ) ) return;

	$card = do_blocks( $pattern->post_content );
	$tags = new WP_HTML_Tag_Processor( $card );
	if ( ! $tags->next_tag( array( 'class_name' => 'ug-welcome-card' ) ) ) return;
	$start = strtotime( (string) $tags->get_attribute( 'data-start' ) );
	$end   = strtotime( (string) $tags->get_attribute( 'data-end' ) );
	if ( ! $start || time() < $start || time() >= $end ) return;

	$handle = 'ugolini-seasonal-welcome';
	$css    = 'assets/css/seasonal-welcome.css';
	$js     = 'assets/js/seasonal-welcome.js';
	wp_enqueue_style( $handle, get_theme_file_uri( $css ), array( 'ugolini-group-controls' ), filemtime( get_theme_file_path( $css ) ) );
	wp_enqueue_script( $handle, get_theme_file_uri( $js ), array(), filemtime( get_theme_file_path( $js ) ), true );
	wp_add_inline_script( $handle, 'window.ugoliniSeasonalWelcome=' . wp_json_encode( $card, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
}
add_action( 'wp_enqueue_scripts', 'ugolini_enqueue_seasonal_welcome', 1 );
