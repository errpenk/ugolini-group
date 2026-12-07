<?php
defined( 'ABSPATH' ) || exit;

function ugolini_group_brand_profiles() {
	if ( function_exists( 'ugolini_wp_content_ready' ) && ugolini_wp_content_ready() ) return json_decode( ugolini_wp_media_markup( wp_json_encode( get_option( 'ugolini_wp_brand_profiles', array() ), JSON_UNESCAPED_SLASHES ) ), true );
	$assets = plugins_url( 'assets/', __FILE__ );
	return array(
		'truffleat' => array( 'name' => 'TrufflEat', 'image' => $assets . 'truffleat.png', 'description' => 'Tartufi, condimenti e specialità al tartufo.' ),
		'ugolini-gourmet' => array( 'name' => 'Ugolini Group', 'image' => $assets . 'ugolini-group-logo.svg', 'description' => 'Sughi, pesti e ricette della tradizione italiana.', 'dark' => true ),
		'caviareat' => array( 'name' => 'CaviarEat', 'image' => $assets . 'caviareat.png', 'description' => 'Caviale e specialità selezionate per la tavola e i professionisti.' ),
		'tin-caviar' => array( 'name' => 'TinCaviar', 'image' => $assets . 'tin-caviar.svg', 'description' => 'Lattine e soluzioni per il confezionamento del caviale.' ),
		'luxureat' => array( 'name' => 'LuxurEat', 'image' => $assets . 'luxureat.png', 'description' => 'Specialità gourmet per la tavola e i professionisti.', 'dark' => true ),
	);
}

add_filter( 'render_block_core/cover', static function ( $html, $block ) {
	$class = $block['attrs']['className'] ?? '';
	if ( is_front_page() && str_contains( $class, 'ugolini-hero' ) ) {
		$images = array( plugins_url( 'assets/hero-products.jpg', __FILE__ ) );
		$html = preg_replace( '~<div\b~', '<div data-carousel-images="' . esc_attr( wp_json_encode( $images ) ) . '"', $html, 1 );
		return preg_replace( '~<div\b[^>]*class="[^"]*\bwp-block-cover__inner-container\b[^"]*"[^>]*>[\s\S]*$~', '<div class="wp-block-cover__inner-container"><h1 class="ugolini-visually-hidden">Ugolini Group — eccellenze gastronomiche italiane</h1></div></div>', $html, 1 );
	}
	if ( ! str_contains( $class, 'ugolini-page-hero' ) ) return $html;
	if ( is_page( 'chi-siamo' ) ) {
		$html = str_replace( 'La mia famiglia', 'Ugolini Group', $html );
		return str_replace( 'Una storia di passione per il cibo buono e naturale, cresciuta attraverso generazioni e diventata Ugolini Gourmet.', 'Ugolini Group riunisce cinque marchi: CaviarEat, TrufflEat, LuxurEat, Ugolini Gourmet e TinCaviar. Identità diverse, un unico punto di incontro per specialità gastronomiche e progetti internazionali.', $html );
	}
	if ( is_page( 'b2b' ) ) {
		$html = str_replace( 'Ugolini per i professionisti', 'Ugolini Group per i professionisti', $html );
		return str_replace( 'Condimenti pronti all’uso nati da esperienza nella ristorazione, cultura gastronomica e ricerca della continuità qualitativa.', 'Cinque marchi, un unico partner per ristorazione, retail e distribuzione.', $html );
	}
	if ( ! is_tax( 'sc_collection' ) && ! is_page( array( 'shop', 'products' ) ) ) return $html;
	$profiles = ugolini_group_brand_profiles();
	$slug = is_tax( 'sc_collection' ) ? get_queried_object()->slug : '';
	$profile = $profiles[ $slug ] ?? null;
	$label = 'Ugolini Group';
	if ( $profile ) {
		$label = '<img class="ugolini-brand-hero-logo' . ( empty( $profile['dark'] ) ? '' : ' is-dark-logo' ) . '" src="' . esc_url( $profile['image'] ) . '" alt="' . esc_attr( $profile['name'] ) . '" width="180" height="72">';
		$html = preg_replace( '~(<div class="wp-block-term-description">\s*<p>)[\s\S]*?(</p>)~', '$1' . esc_html( $profile['description'] ) . '$2', $html, 1 );
	}
	return preg_replace( '~<p class="ugolini-eyebrow[^\"]*">[^<]*</p>~', '<p class="ugolini-eyebrow" data-ugolini-brand-hero data-brand-profiles="' . esc_attr( wp_json_encode( $profiles ) ) . '">' . $label . '</p>', $html, 1 );
}, 40, 2 );

add_filter( 'render_block_core/group', static function ( $html, $block ) {
	if ( is_tax( 'sc_collection' ) || is_page( array( 'shop', 'products' ) ) ) $html = str_replace( array( 'Collezione Ugolini Gourmet', 'COLLEZIONE UGOLINI GOURMET', 'Vantaggi professionali Ugolini Gourmet' ), array( 'Ugolini Group', 'UGOLINI GROUP', 'Vantaggi professionali Ugolini Group' ), $html );
	if ( ! is_page( 'b2b' ) || ! str_contains( $block['attrs']['className'] ?? '', 'ugolini-wholesale-intro' ) ) return $html;
	$html = str_replace( 'Roberto Ugolini ha trasformato oltre vent’anni di esperienza nella ristorazione in una gamma pensata per le esigenze concrete della cucina professionale e della grande distribuzione.', 'Ugolini Group mette in relazione i prodotti di cinque marchi con le esigenze di chef, ristorazione, retail e distribuzione. Dal caviale al tartufo, dai sughi alle altre specialità gourmet, ogni marchio mantiene la propria identità all’interno di un unico shop.', $html );
	return $html;
}, 40, 2 );

