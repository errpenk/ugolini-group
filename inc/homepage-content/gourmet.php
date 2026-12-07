<?php
defined( 'ABSPATH' ) || exit;

// A real collection reuses the existing template, filters, counts and category cards.
add_action( 'admin_init', static function () {
	if ( function_exists( 'ugolini_wp_content_ready' ) && ugolini_wp_content_ready() ) return;
	if ( ! current_user_can( 'manage_options' ) || get_option( 'ugolini_gourmet_collection_171' ) || ! taxonomy_exists( 'sc_collection' ) || ! function_exists( 'ugolini_group_bundled_products' ) ) return;
	$term = term_exists( 'ugolini-gourmet', 'sc_collection' );
	if ( ! $term ) $term = wp_insert_term( 'Ugolini Gourmet', 'sc_collection', array( 'slug' => 'ugolini-gourmet', 'description' => 'Sughi, pesti, salse, oli e marmellate gastronomiche della tradizione italiana.' ) );
	if ( is_wp_error( $term ) ) return;
	$id = (int) $term['term_id'];
	$products = ugolini_group_bundled_products();
	if ( count( $products ) !== 20 ) return;
	foreach ( $products as $product ) {
		$post = get_page_by_path( sanitize_title( $product['slug'] ), OBJECT, 'sc_product' );
		if ( ! $post || 'publish' !== $post->post_status || is_wp_error( wp_set_object_terms( $post->ID, array( $id ), 'sc_collection', true ) ) ) return;
	}
	update_option( 'ugolini_gourmet_collection_171', 1, false );
}, 45 );

add_filter( 'request', static function ( $query ) {
	if ( ( $query['pagename'] ?? '' ) !== 'ugolini-gourmet' || ! term_exists( 'ugolini-gourmet', 'sc_collection' ) ) return $query;
	unset( $query['pagename'], $query['page_id'], $query['name'], $query['post_type'] );
	$query['taxonomy'] = 'sc_collection';
	$query['term'] = 'ugolini-gourmet';
	return $query;
} );

add_filter( 'term_link', static function ( $url, $term, $taxonomy ) {
	return 'sc_collection' === $taxonomy && 'ugolini-gourmet' === $term->slug ? home_url( '/ugolini-gourmet/' ) : $url;
}, 10, 3 );

add_filter( 'script_loader_src', static function ( $src, $handle ) {
	return 'ugolini-group-catalogue-parity' === $handle ? plugins_url( 'catalogue.js', __FILE__ ) . '?ver=1.10.10' : $src;
}, 20, 2 );

add_filter( 'render_block_core/cover', static function ( $html, $block ) {
	if ( ! is_tax( 'sc_collection' ) || ! isset( ugolini_brand_heroes()[ get_queried_object()->slug ] ) || ! str_contains( $block['attrs']['className'] ?? '', 'ugolini-page-hero' ) ) return $html;
	return preg_replace_callback( '~<img\b[^>]*class="[^"]*wp-block-cover__image-background[^"]*"[^>]*>~', static function ( $match ) {
		$image = preg_replace( '~\bsrc="[^"]*"~', 'src="' . esc_url( ugolini_brand_heroes()[ get_queried_object()->slug ][0] ) . '"', $match[0], 1 );
		$image = preg_replace( '~\balt="[^"]*"~', 'alt="' . esc_attr( ugolini_brand_heroes()[ get_queried_object()->slug ][1] ) . '"', $image, 1 );
		return preg_replace( '~\s+srcset="[^"]*"~', '', $image );
	}, $html, 1 );
}, 50, 2 );

function ugolini_gourmet_collection_markup( $html ) {
	if ( function_exists( 'ugolini_wp_content_ready' ) && ugolini_wp_content_ready() ) return $html;
	$html = preg_replace_callback( '~(<section\b[^>]*data-collection-editorial="ugolini-gourmet"[^>]*>)([\s\S]*?)(</section>)~', static function ( $match ) {
		$body = preg_replace( '~(<img\b[^>]*\bsrc=")[^"]*(")~', '$1' . esc_url( plugins_url( 'assets/ugolini-gourmet.jpg', __FILE__ ) ) . '$2', $match[2], 1 );
		$body = preg_replace( '~(<details open>\s*<summary>[\s\S]*?</summary>\s*<p>)[\s\S]*?(</p>)~', '$1La gamma comprende sughi, pesti, salse al tartufo, oli e marmellate gastronomiche. Ricette da portare in tavola e da utilizzare nella cucina di ogni giorno.$2', $body, 1 );
		$body = preg_replace( '~(<div class="ugolini-collection-editorial__intro">\s*<p>)[\s\S]*?(</p>)~', '$1Prodotti Ugolini Gourmet.$2', $body, 1 );
		return $match[1] . $body . $match[3];
	}, $html );
	return preg_replace_callback( '~(<nav aria-label="Shop">)([\s\S]*?)(</nav>)~', static function ( $match ) {
		return $match[1] . preg_replace( '~<a href="(?:https://ugolinigroup.com)?/products/">Tutti i prodotti</a>~', '<a href="' . esc_url( home_url( '/ugolini-gourmet/' ) ) . '">Ugolini Gourmet</a>', $match[2], 1 ) . $match[3];
	}, $html );
}
add_filter( 'render_block', 'ugolini_gourmet_collection_markup', 80 );
add_filter( 'the_content', 'ugolini_gourmet_collection_markup', 115 );
