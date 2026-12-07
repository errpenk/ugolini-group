<?php
/**
 * Plugin Name: Ugolini Homepage Additions
 * Description: Three homepage sections using the existing theme typography.
 * Version: 1.13.2
 */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/group.php';
require_once __DIR__ . '/tincaviar.php';
require_once __DIR__ . '/categories.php';
require_once __DIR__ . '/product-facts.php';
require_once __DIR__ . '/catalogue-groups.php';
require_once __DIR__ . '/gourmet.php';
require_once __DIR__ . '/media.php';
require_once __DIR__ . '/forms.php';
add_action( 'wp_enqueue_scripts', static function () {
	wp_enqueue_style( 'ugolini-site-ui', plugins_url( 'ui.css', __FILE__ ), array( 'ugolini-group', 'ugolini-group-controls' ), '1.13.2' );
	wp_enqueue_script( 'ugolini-site-refinements', plugins_url( 'site.js', __FILE__ ), array( 'ugolini-group-catalogue-parity' ), '1.11.0', true );
	wp_enqueue_script( 'ugolini-catalogue-menu', plugins_url( 'catalogue-menu.js', __FILE__ ), array( 'ugolini-group-interactions' ), '1.11.0', true );
	wp_enqueue_script( 'ugolini-public-forms', plugins_url( 'forms.js', __FILE__ ), array(), '1.11.0', true );
}, 100 );
add_action( 'wp_enqueue_scripts', static function () {
	if ( ! is_front_page() && ! is_page( 'chi-siamo' ) ) return;
	wp_enqueue_style( 'ugolini-homepage-additions', plugins_url( 'home.css', __FILE__ ), array( 'ugolini-group' ), '1.13.2' );
	if ( is_front_page() ) wp_enqueue_script( 'ugolini-homepage-motion', plugins_url( 'home.js', __FILE__ ), array(), '1.3.0', true );
} );
/* Reuse the existing rail and live product cards, selecting up to three per collection. */
add_filter( 'render_block_surecart/product-list', static function ( $html, $block ) {
	if ( ( ! is_front_page() && ! is_page( 'chi-siamo' ) ) || ! str_contains( $block['attrs']['className'] ?? '', 'ugolini-product-list' ) || ! function_exists( 'ugolini_group_live_product_grid' ) ) return $html;
	$terms = get_terms( array( 'taxonomy' => 'sc_collection', 'hide_empty' => true, 'orderby' => 'name' ) );
	if ( is_wp_error( $terms ) ) return $html;
	$ids = array();
	foreach ( $terms as $term ) {
		if ( isset( ugolini_catalogue_categories()[ $term->slug ] ) ) continue;
		$candidates = get_posts( array(
			'post_type' => 'sc_product', 'post_status' => 'publish', 'posts_per_page' => -1,
			'fields' => 'ids', 'orderby' => 'menu_order title', 'order' => 'ASC',
			'tax_query' => array( array( 'taxonomy' => 'sc_collection', 'field' => 'term_id', 'terms' => $term->term_id ) ),
		) );
		// Shared products already selected for another collection count toward this one.
		$remaining = max( 0, 3 - count( array_intersect( $ids, $candidates ) ) );
		$ids = array_merge( $ids, array_slice( array_diff( $candidates, $ids ), 0, $remaining ) );
	}
	return $ids ? '<div class="alignwide preview-product-list ugolini-curated-rail">' . ugolini_group_live_product_grid( '', $ids ) . '</div>' : $html;
}, 30, 2 );
add_filter( 'render_block', static function ( $html, $block ) {
	if ( ! is_front_page() || 'core/group' !== ( $block['blockName'] ?? '' ) ) return $html;
	$class = $block['attrs']['className'] ?? '';
	if ( preg_match( '/\bugolini-(home-collections|products-section)\b/', $class ) ) {
		$label = str_contains( $class, 'home-collections' ) ? 'Tutti i prodotti' : 'Scopri tutti';
		$pattern = '~<p class="ugolini-editorial-link[^\"]*"><a[^>]*>' . preg_quote( $label, '~' ) . '</a></p>~i';
		if ( preg_match( $pattern, $html ) ) {
			$html = preg_replace( $pattern, '', $html, 1 );
			$button = '<p class="ugolini-home-button-row"><a href="' . esc_url( home_url( '/products/' ) ) . '">' . esc_html( $label ) . '</a></p>';
			$end = strrpos( $html, '</div>' );
			if ( false !== $end ) $html = substr_replace( $html, $button, $end, 0 );
		}
	}
	$section = '';
	if ( in_array( 'ugolini-home-collections', explode( ' ', $class ), true ) ) $section = 'brands';
	if ( in_array( 'ugolini-section-heading', explode( ' ', $class ), true ) && str_contains( $html, 'I più amati' ) ) $section = 'categories';
	if ( in_array( 'ugolini-discovery', explode( ' ', $class ), true ) ) $section = 'certifications';
	if ( ! $section ) return $html;
	$fragment = ugolini_wp_home_fragment( $section );
	if ( 'certifications' === $section ) $fragment = ugolini_wp_home_fragment( 'global' ) . $fragment;
	return str_replace( '{{ASSETS}}', esc_url( plugins_url( 'assets/', __FILE__ ) ), $fragment ) . $html;
}, 30, 2 );

/** Extend the saved gallery markup before its existing filter/lightbox script runs. */
add_filter( 'render_block_core/html', static function ( $html ) {
	if ( ! is_page( 'galleria' ) || ! str_contains( $html, 'data-company-gallery' ) ) return $html;
	$html = preg_replace( '~(<h3 id="ugolini-gallery-sial-title">[^<]+</h3>)~', '$1<p>Show cooking dal vivo: preparazioni degli chef, abbinamenti e degustazioni per scoprire come valorizzare le specialità del gruppo in cucina.</p>', $html, 1 );
	if ( str_contains( $html, 'id="ugolini-gallery-fhc"' ) ) return $html;
	$fragment = ugolini_wp_home_fragment( 'gallery' );
	$fragment = str_replace( '{{ASSETS}}', esc_url( plugins_url( 'assets/', __FILE__ ) ), $fragment );
	return preg_replace( '~(?=<section class="ugolini-gallery__section")~', $fragment, $html, 1 );
} );

/** Publish only the two requested articles; retain existing posts and page revisions. */
add_action( 'admin_init', static function () {
	if ( function_exists( 'ugolini_wp_content_ready' ) && ugolini_wp_content_ready() ) return;
	if ( ! current_user_can( 'manage_options' ) || get_option( 'ugolini_home_fhc_news_110' ) || ! post_type_exists( 'ugolini_news' ) ) return;
	$news = json_decode( file_get_contents( __DIR__ . '/news.json' ), true );
	if ( ! is_array( $news ) || count( $news ) !== 2 ) return;
	require_once ABSPATH . 'wp-admin/includes/image.php';
	foreach ( $news as $item ) {
		$existing = get_page_by_path( $item['id'], OBJECT, 'ugolini_news' );
		if ( $existing ) continue;
		$content = $item['content'] . '<p><a href="' . esc_url( home_url( '/events/?evento=fhc-shanghai-2026' ) ) . '">Evento correlato: FHC Shanghai 2026 →</a></p><p><a href="' . esc_url( home_url( '/galleria/?evento=fhc-shanghai-2026#ugolini-gallery-title' ) ) . '">Guarda le foto di FHC Shanghai 2026 →</a></p><p><a href="' . esc_url( $item['source'] ) . '">Fonte originale: LuxurEat ↗</a></p>';
		$id = wp_insert_post( array( 'post_type' => 'ugolini_news', 'post_status' => 'draft', 'post_name' => $item['id'], 'post_title' => $item['title'], 'post_excerpt' => $item['intro'], 'post_content' => wp_kses_post( $content ), 'post_date' => $item['date'] . ' 12:00:00', 'comment_status' => 'closed', 'ping_status' => 'closed' ), true );
		if ( is_wp_error( $id ) ) return;
		$file = wp_upload_bits( $item['image'], null, file_get_contents( __DIR__ . '/assets/' . $item['image'] ) );
		if ( $file['error'] ) { wp_trash_post( $id ); return; }
		$attachment = wp_insert_attachment( array( 'post_mime_type' => 'image/webp', 'post_title' => $item['title'], 'post_status' => 'inherit' ), $file['file'], $id, true );
		if ( is_wp_error( $attachment ) ) { wp_trash_post( $id ); return; }
		wp_update_attachment_metadata( $attachment, wp_generate_attachment_metadata( $attachment, $file['file'] ) );
		set_post_thumbnail( $id, $attachment );
		update_post_meta( $id, '_ugolini_news_author', 'LuxurEat' );
		update_post_meta( $id, '_ugolini_news_source', $item['source'] );
		update_post_meta( $id, '_ugolini_event_id', 'fhc-shanghai-2026' );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
	}
	update_option( 'ugolini_home_fhc_news_110', 1, false );
}, 40 );

/** Put the new FHC stories first using the archive’s own card markup. */
function ugolini_home_fhc_prioritize_news( $html, $tag = 'ugolini_news' ) {
	if ( 'ugolini_news' !== $tag || ! str_contains( $html, 'ugolini-news-grid' ) ) return $html;
	$cards = '';
	foreach ( array( 'truffelixir-sweet-world', 'fhc-shanghai-2026-new-products' ) as $slug ) {
		$post = get_page_by_path( $slug, OBJECT, 'ugolini_news' );
		if ( ! $post || 'publish' !== $post->post_status ) continue;
		$url = get_permalink( $post );
		$html = preg_replace( '~<article class="ugolini-news-card"><a href="' . preg_quote( esc_url( $url ), '~' ) . '">.*?</article>~s', '', $html );
		$cards .= '<article class="ugolini-news-card"><a href="' . esc_url( $url ) . '">' . get_the_post_thumbnail( $post, 'large', array( 'loading' => 'lazy' ) ) . '<span class="ugolini-news-card__body"><time datetime="' . esc_attr( get_the_date( 'Y-m-d', $post ) ) . '">' . esc_html( get_the_date( 'j F Y', $post ) ) . '</time><h3>' . esc_html( $post->post_title ) . '</h3><p>' . esc_html( $post->post_excerpt ) . '</p><span class="ugolini-news-card__link">Leggi la notizia →</span></span></a></article>';
	}
	return str_replace( '<div class="ugolini-news-grid">', '<div class="ugolini-news-grid">' . $cards, $html );
}
add_filter( 'do_shortcode_tag', 'ugolini_home_fhc_prioritize_news', 20, 2 );
// Saved legacy theme tokens bypass do_shortcode_tag and expand at priority 99.
add_filter( 'the_content', static function ( $html ) {
	return is_page( 'events' ) ? ugolini_home_fhc_prioritize_news( $html ) : $html;
}, 110 );

function ugolini_wp_home_fragment( $key ) {
	return function_exists( 'ugolini_wp_content_ready' ) && ugolini_wp_content_ready() ? ugolini_wp_fragment( 'homepage-' . $key ) : file_get_contents( __DIR__ . '/' . $key . '.html' );
}
