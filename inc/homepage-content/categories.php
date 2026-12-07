<?php
defined( 'ABSPATH' ) || exit;

function ugolini_catalogue_categories() {
	return array(
		'caviale-e-mare' => array( 'Caviale e specialità di mare', 'Caviali di storione e vegani, tartare di pesce, crostacei e acciughe.', 'caviareat' ),
		'tartufi' => array( 'Tartufi', 'Tartufi freschi, interi e affettati, carpacci e specialità in purezza.', 'truffleat' ),
		'altre-specialita' => array( 'Altre specialità', 'Pasta, riso, cioccolatini, burger di Fassona, sale al tartufo e olio al peperoncino.', 'all' ),
		'packaging-e-accessori' => array( 'Packaging e accessori', 'Lattine per caviale e affettatartufi per la preparazione e il servizio.', 'tin-caviar' ),
	);
}

// Move the broad grouping into specific food categories; keep all brands and existing cross-listings.
add_action( 'admin_init', static function () {
	if ( function_exists( 'ugolini_wp_content_ready' ) && ugolini_wp_content_ready() ) return;
	if ( ! current_user_can( 'manage_options' ) || get_option( 'ugolini_category_coverage_1102' ) || ! taxonomy_exists( 'sc_collection' ) ) return;
	$ids = array();
	foreach ( ugolini_catalogue_categories() as $slug => $category ) {
		$term = term_exists( $slug, 'sc_collection' );
		if ( ! $term ) $term = wp_insert_term( $category[0], 'sc_collection', array( 'slug' => $slug, 'description' => $category[1] ) );
		if ( is_wp_error( $term ) ) return;
		$ids[ $slug ] = (int) ( is_array( $term ) ? $term['term_id'] : $term );
	}
	$products = json_decode( file_get_contents( __DIR__ . '/category-products.json' ), true );
	if ( ! is_array( $products ) || count( $products ) !== 83 ) return;
	foreach ( array_unique( array_values( $products ) ) as $category ) {
		if ( isset( $ids[ $category ] ) ) continue;
		$term = term_exists( $category, 'sc_collection' );
		if ( ! $term || is_wp_error( $term ) ) return;
		$ids[ $category ] = (int) ( is_array( $term ) ? $term['term_id'] : $term );
	}
	foreach ( $products as $slug => $category ) {
		$post = get_page_by_path( $slug, OBJECT, 'sc_product' );
		if ( ! $post || ! isset( $ids[ $category ] ) || is_wp_error( wp_set_object_terms( $post->ID, array( $ids[ $category ] ), 'sc_collection', true ) ) ) return;
		if ( is_wp_error( wp_remove_object_terms( $post->ID, 'condimenti-e-specialita', 'sc_collection' ) ) ) return;
		if ( 'tartufo-estivo-intero' === $slug && is_wp_error( wp_remove_object_terms( $post->ID, 'salse-tartufo', 'sc_collection' ) ) ) return;
	}
	foreach ( ugolini_expanded_category_copy() as $slug => $description ) {
		if ( is_wp_error( wp_update_term( $ids[ $slug ], 'sc_collection', array( 'description' => $description ) ) ) ) return;
	}
	update_option( 'ugolini_category_coverage_1102', 1, false );
}, 50 );

// Reuse existing editorial photography rather than requesting nonexistent new files.
add_filter( 'theme_file_uri', static function ( $url, $file ) {
	foreach ( ugolini_catalogue_categories() as $slug => $category ) {
		if ( $file === 'assets/images/collection-editorial/' . $slug . '.jpg' ) return get_theme_file_uri( 'assets/images/collection-editorial/' . $category[2] . '.jpg' );
		if ( $file === 'assets/images/collection-heroes/' . $slug . '.jpg' ) return get_theme_file_uri( 'assets/images/collection-heroes/' . $category[2] . '.jpg' );
	}
	return $url;
}, 25, 2 );

function ugolini_expanded_category_copy() {
	return array(
		'olio-al-tartufo' => 'Oli e condimenti aromatizzati al tartufo bianco e nero di Ugolini Gourmet, TrufflEat e LuxurEat. Consulta ogni scheda per composizione, formato e utilizzo.',
		'salse-funghi' => 'Creme e salse ai funghi porcini e champignon, anche con tartufo, di Ugolini Gourmet e TrufflEat. Per pasta, risotti, crostini e ripieni.',
		'salse-tartufo' => 'Salse, creme, mostarde, maionesi e altri condimenti al tartufo di Ugolini Gourmet, TrufflEat e LuxurEat. Ingredienti e indicazioni sono riportati nelle singole schede.',
	);
}

add_filter( 'render_block', static function ( $html ) {
	if ( function_exists( 'ugolini_wp_content_ready' ) && ugolini_wp_content_ready() ) return $html;
	foreach ( ugolini_expanded_category_copy() as $slug => $description ) {
		$html = preg_replace_callback( '~(<section\b[^>]*data-collection-editorial="' . $slug . '"[^>]*>)([\s\S]*?)(</section>)~', static function ( $match ) use ( $description ) {
			$body = preg_replace( '~(<details open>\s*<summary>[\s\S]*?</summary>\s*<p>)[\s\S]*?(</p>)~', '$1' . esc_html( $description ) . '$2', $match[2], 1 );
			return $match[1] . $body . $match[3];
		}, $html );
	}
	return $html;
}, 85 );

// Keep the retired URL useful without leaving a duplicate category in navigation.
add_action( 'template_redirect', static function () {
	if ( ! is_tax( 'sc_collection', 'condimenti-e-specialita' ) ) return;
	wp_safe_redirect( home_url( '/products/' ), 301 );
	exit;
} );

// New navigation categories must not select an unrelated fallback story on product pages.
add_filter( 'get_object_terms', static function ( $terms, $object_ids, $taxonomies ) {
	if ( ! is_singular( 'sc_product' ) || ! in_array( 'sc_collection', (array) $taxonomies, true ) || is_wp_error( $terms ) || ! $terms || ! is_object( reset( $terms ) ) ) return $terms;
	$categories = ugolini_catalogue_categories();
	usort( $terms, static fn( $a, $b ) => isset( $categories[ $a->slug ] ) <=> isset( $categories[ $b->slug ] ) );
	return $terms;
}, 20, 3 );
