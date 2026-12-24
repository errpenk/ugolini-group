<?php
/**
 * Ugolini Group theme setup.
 *
 * @package UgoliniGroup
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Complete SureCart's structured data for the two Ugolini pantry products. */
function ugolini_group_product_schema( $schema ) {
	if ( ! is_singular( 'sc_product' ) || ! in_array( get_post_field( 'post_name', get_queried_object_id() ), array( 'crema-funghi-porcini', 'bruschetta-piccantina' ), true ) ) return $schema;

	$brand = array( '@type' => 'Brand', 'name' => 'Ugolini Group' );
	$policy = array(
		'@type'                => 'MerchantReturnPolicy',
		'applicableCountry'    => 'IT',
		'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
		'merchantReturnDays'   => 14,
		'returnMethod'         => 'https://schema.org/ReturnByMail',
		'returnFees'           => 'https://schema.org/ReturnShippingFees',
		'url'                  => home_url( '/spedizioni-e-resi/' ),
	);
	$schema['brand'] = $brand;
	$variants = isset( $schema['hasVariant'] ) ? $schema['hasVariant'] : array( $schema );
	foreach ( $variants as &$variant ) {
		$variant['brand'] = $brand;
		if ( empty( $variant['description'] ) && ! empty( $schema['description'] ) ) $variant['description'] = $schema['description'];
		if ( ! empty( $variant['offers'] ) ) {
			foreach ( $variant['offers'] as &$offer ) $offer['hasMerchantReturnPolicy'] = $policy;
			unset( $offer );
		}
	}
	unset( $variant );
	if ( isset( $schema['hasVariant'] ) ) $schema['hasVariant'] = $variants;
	else $schema = $variants[0];
	return $schema;
}
add_filter( 'surecart/product/json_schema', 'ugolini_group_product_schema' );

/** SureCart skips the script for an empty schema. Check the final data, including any review filters. */
function ugolini_group_filter_product_snippet( $schema ) {
	if ( 'Product' === ( $schema['@type'] ?? '' )
		&& empty( $schema['offers'] )
		&& empty( $schema['review'] )
		&& empty( $schema['aggregateRating'] ) ) {
		return array();
	}
	return $schema;
}
add_filter( 'surecart/product/json_schema', 'ugolini_group_filter_product_snippet', 99 );

// Keep the legacy article naming convention out of collection names and page blocks.
add_filter( 'the_content', static fn( $value ) => 'post' === get_post_type() ? str_ireplace( 'Ugolini Gourmet', 'Ugolini Group', $value ) : $value );
add_filter( 'the_title', static fn( $value, $id = 0 ) => $id && 'post' === get_post_type( $id ) ? str_ireplace( 'Ugolini Gourmet', 'Ugolini Group', $value ) : $value, 10, 2 );
add_filter( 'get_the_excerpt', static fn( $value, $post = null ) => 'post' === ( $post->post_type ?? '' ) ? str_ireplace( 'Ugolini Gourmet', 'Ugolini Group', $value ) : $value, 10, 2 );
add_filter( 'render_block', static function ( $html ) {
	return str_replace( 'ugolini-wordmark.svg"', 'ugolini-wordmark.svg?v=6.66.86"', $html );
}, 201 );

/** Resolve the header slot from the published WordPress page on every render. */
function ugolini_group_reviews_navigation( $block ) {
	if ( 'core/navigation' !== ( $block['blockName'] ?? '' ) || empty( $block['innerBlocks'] ) ) return $block;
	foreach ( $block['innerBlocks'] as $index => $item ) {
		if ( 'ugolini-reviews-link' !== ( $item['attrs']['className'] ?? '' ) ) continue;
		$page = get_page_by_path( 'recensioni-verificate' );
		if ( ! $page || 'publish' !== $page->post_status || $page->post_password || ! trim( $page->post_title ) ) {
			// Navigation children correspond to the null placeholders in innerContent.
			$slots = array_keys( $block['innerContent'], null, true );
			array_splice( $block['innerBlocks'], $index, 1 );
			if ( isset( $slots[ $index ] ) ) array_splice( $block['innerContent'], $slots[ $index ], 1 );
		} else {
			$block['innerBlocks'][ $index ]['attrs'] = array_merge( $item['attrs'], array(
				'id'    => $page->ID,
				'kind'  => 'post-type',
				'type'  => 'page',
				'url'   => get_permalink( $page ),
				'label' => get_the_title( $page ),
			) );
		}
		break;
	}
	return $block;
}
add_filter( 'render_block_data', 'ugolini_group_reviews_navigation' );

/**
 * Enable editor parity with the front end.
 */
function ugolini_group_setup() {
	load_theme_textdomain( 'ugolini-group', get_template_directory() . '/languages' );
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'editor-styles' );
	add_editor_style(
		array(
			'assets/css/base.css',
			'assets/css/header.css',
			'assets/css/home.css',
			'assets/css/pages.css',
			'assets/css/content.css',
			'assets/css/footer.css',
			'assets/css/responsive.css',
			'assets/css/surecart.css',
		)
	);
}
add_action( 'after_setup_theme', 'ugolini_group_setup' );

/**
 * Return the block markup stored in WordPress.
 *
 * @param string $file Pattern filename without the extension.
 * @return string
 */
function ugolini_group_page_pattern_content( $file ) {
	return ugolini_wp_fragment( 'pattern-' . $file );
}

require_once __DIR__ . '/inc/search-preview.php';

/** Native product galleries contribute their controls to WordPress auto-excerpts. */
function ugolini_group_clean_gallery_excerpt( $excerpt, $post ) {
	if ( ! $post instanceof WP_Post || ! str_contains( $post->post_content, 'data-gallery-count' ) ) {
		return $excerpt;
	}

	return preg_replace( '/^\s*←\s*→\s*\d+\s*\/\s*\d+\s*/u', '', $excerpt );
}
add_filter( 'get_the_excerpt', 'ugolini_group_clean_gallery_excerpt', 20, 2 );

/* The block context identifies the article even if its permalink changes. */
function ugolini_group_render_blog_excerpt( $block_content, $block, $instance ) {
	if ( is_admin() || is_search() || empty( $instance->context['postId'] ) ) return $block_content;
	$post = get_post( $instance->context['postId'] );
	if ( ! $post instanceof WP_Post || 'post' !== $post->post_type || post_password_required( $post ) ) return $block_content;
	$excerpt = ugolini_card_summary( $post );
	if ( ! $excerpt ) return $block_content;

	return '<div class="wp-block-post-excerpt"><p class="wp-block-post-excerpt__excerpt">' . esc_html( $excerpt ) . '</p><p class="wp-block-post-excerpt__more-text"><a class="wp-block-post-excerpt__more-link" href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html__( 'Leggi di più →', 'ugolini-group' ) . '</a></p></div>';
}
add_filter( 'render_block_core/post-excerpt', 'ugolini_group_render_blog_excerpt', 10, 3 );

/** Keep the public byline identical to the curated local preview. */
function ugolini_group_render_post_author_name( $block_content ) {
	if ( is_admin() || ! in_array( get_post_type(), array( 'post', 'ugolini_news' ), true ) ) {
		return $block_content;
	}

	$author = 'ugolini_news' === get_post_type() ? get_post_meta( get_the_ID(), '_ugolini_news_author', true ) : 'Ugolini Group';
	return '<div class="wp-block-post-author-name">' . esc_html( $author ?: 'LuxurEat' ) . '</div>';
}
add_filter( 'render_block_core/post-author-name', 'ugolini_group_render_post_author_name' );

/** Format dates in Italian even when the WordPress dashboard locale is different. */
function ugolini_group_render_post_date( $block_content ) {
	if ( is_admin() || ! in_array( get_post_type(), array( 'post', 'ugolini_news' ), true ) ) {
		return $block_content;
	}

	$months = array( 1 => 'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre' );
	$time   = get_post_timestamp();
	$date   = wp_date( 'j', $time ) . ' ' . $months[ (int) wp_date( 'n', $time ) ] . ' ' . wp_date( 'Y', $time );
	return '<time class="wp-block-post-date" datetime="' . esc_attr( get_the_date( DATE_W3C ) ) . '">' . esc_html( $date ) . '</time>';
}
add_filter( 'render_block_core/post-date', 'ugolini_group_render_post_date' );

/** Use the approved page heroes even when an older cover block is saved in WordPress. */
function ugolini_group_render_page_hero_image( $html, $block ) {
	if ( ! ( is_page() || is_tax( 'sc_collection' ) ) || ! str_contains( $block['attrs']['className'] ?? '', 'ugolini-page-hero' ) ) {
		return $html;
	}
	$images = array(
		'shop'      => array( 'collection-heroes/all.jpg', 'Selezione delle specialità Ugolini Group' ),
		'collections' => array( 'collection-heroes/all.jpg', 'Selezione delle specialità Ugolini Group' ),
		'caviareat' => array( 'collection-heroes/caviareat.jpg', 'Storione in acqua' ),
		'luxureat' => array( 'collection-heroes/luxureat.jpg', 'Specialità LuxurEat al tartufo' ),
		'marmellate' => array( 'collection-heroes/marmellate.jpg', 'Marmellate e frutta' ),
		'olio-al-tartufo' => array( 'collection-heroes/olio-al-tartufo.jpg', 'Oli aromatizzati alle erbe' ),
		'pesto' => array( 'collection-heroes/pesto.jpg', 'Pesto verde in un vasetto' ),
		'salse-funghi' => array( 'collection-heroes/salse-funghi.jpg', 'Funghi freschi affettati' ),
		'salse-tartufo' => array( 'collection-heroes/salse-tartufo.jpg', 'Tartufi neri' ),
		'sughi' => array( 'collection-heroes/sughi.jpg', 'Sugo al pomodoro con basilico' ),
		'tin-caviar' => array( 'collection-heroes/tin-caviar.jpg', 'Caviale servito su crostini' ),
		'truffleat' => array( 'collection-heroes/truffleat.jpg', 'Gamma Truffleat' ),
		'chi-siamo' => array( 'about/about-hero.jpg', 'Condivisione a tavola' ),
		'b2b'       => array( 'page-heroes/b2b-20261007.jpg', 'Professionisti al lavoro' ),
		'blog'      => array( 'page-heroes/blog.jpg', 'Tazza di tè e quaderno' ),
		'faq'       => array( 'page-heroes/faq.jpg', 'Persona al lavoro con computer' ),
		'contatti'  => array( 'page-heroes/contact.jpg', 'Colleghi in un incontro di lavoro' ),
		'supporto'  => array( 'support/hero.jpg', 'Team di assistenza al lavoro' ),
	);
	$slug = is_tax( 'sc_collection' ) ? get_queried_object()->slug : get_post_field( 'post_name', get_queried_object_id() );
	if ( ! isset( $images[ $slug ] ) ) {
		return $html;
	}
	$url = esc_url( add_query_arg( 'v', '6.65.75', get_theme_file_uri( 'assets/images/' . $images[ $slug ][0] ) ) );
	$alt = esc_attr( $images[ $slug ][1] );
	$html = preg_replace_callback(
		'/<img\b(?=[^>]*\bclass="[^"]*\bwp-block-cover__image-background\b)[^>]*>/',
		static function ( $match ) use ( $url, $alt ) {
			$image = preg_replace( '/\bsrc="[^"]*"/', 'src="' . $url . '"', $match[0], 1 );
			$image = preg_replace( '/\balt="[^"]*"/', 'alt="' . $alt . '"', $image, 1 );
			return preg_replace( '/\s+srcset="[^"]*"/', '', $image );
		},
		$html,
		1
	);
	return $html;
}
add_filter( 'render_block_core/cover', 'ugolini_group_render_page_hero_image', 10, 2 );

/** Apply payment-logo semantics to saved footer templates as well as theme files. */
add_filter( 'render_block_core/html', static function ( $html ) {
	if ( ! str_contains( $html, 'class="ugolini-footer-payments"' ) ) return $html;
	$html = str_replace( '<div class="ugolini-footer-payments" aria-label=', '<div class="ugolini-footer-payments" role="group" aria-label=', $html );
	return preg_replace( '/(<span class="is-[^"]+" )aria-label=/', '$1role="img" aria-label=', $html );
} );

/** Give the visible homepage cover priority without changing saved block content. */
add_filter( 'render_block_core/cover', static function ( $html, $block ) {
	if ( ! is_front_page() || ! str_contains( $block['attrs']['className'] ?? '', 'ugolini-hero' ) ) return $html;
	$large = esc_url( get_theme_file_uri( 'assets/images/home-hero-ugolini.jpeg' ) );
	$html = preg_replace_callback( '/<img\b(?=[^>]*\bclass="[^"]*\bwp-block-cover__image-background\b)[^>]*>/', static function ( $match ) use ( $large ) {
		$image = preg_replace( '/\s+(?:loading|fetchpriority|decoding|srcset|sizes|width|height)="[^"]*"/', '', $match[0] );
		$image = preg_replace( '/\s+src="[^"]*"/', ' src="' . $large . '"', $image, 1 );
		$attrs = ' fetchpriority="high" decoding="async" width="1600" height="659"';
		return str_replace( '<img ', '<img' . $attrs . ' ', $image );
	}, $html, 1 );
	return $html;
}, 20, 2 );

require_once __DIR__ . '/inc/home-performance.php';

/** Keep the catalogue image current when the B2B pattern is saved in a page. */
add_filter( 'render_block_core/cover', function ( $html, $block ) {
	if ( ! is_page( 'b2b' ) || ! str_contains( $block['attrs']['className'] ?? '', 'ugolini-catalogue-panel' ) ) return $html;
	$url = esc_url( 'https://ugolinigroup.com/wp-content/uploads/2026/08/8862-ragu-vegano-ugolini-gourmet-1-1024x683.jpg' );
	return preg_replace_callback( '/<img\b(?=[^>]*\bclass="[^"]*\bwp-block-cover__image-background\b)[^>]*>/', static function ( $match ) use ( $url ) {
		$image = preg_replace( '/\bsrc="[^"]*"/', 'src="' . $url . '"', $match[0], 1 );
		return preg_replace( '/\s+srcset="[^"]*"/', '', $image );
	}, $html, 1 );
}, 10, 2 );

/** Existing page content stores image URLs independently of theme patterns. */
add_filter( 'the_content', function ( $content ) {
	if ( ! is_page( 'b2b' ) ) return $content;
	$groups = array(
		'ugolini-wholesale-services__media' => array( 'service-01.jpg', 'service-02.jpg', 'service-03.jpg', 'service-04.jpg', 'service-05.jpg' ),
		'ugolini-context-cta' => array( 'context-01.jpg', 'context-02.jpg', 'context-03.jpg' ),
	);
	foreach ( $groups as $class => $files ) {
		$content = preg_replace_callback( '~<[^>]+class="[^"]*' . preg_quote( $class, '~' ) . '[^"]*"[^>]*>.*?(?=<div class="ugolini-context-cta__copy"|</div>|</section>)~s', static function ( $match ) use ( $files ) {
			$index = 0;
			return preg_replace_callback( '/<img\b[^>]*>/', static function ( $image ) use ( $files, &$index ) {
				if ( ! isset( $files[ $index ] ) ) return $image[0];
				$url = esc_url( get_theme_file_uri( 'assets/images/b2b/' . $files[ $index++ ] ) );
				return preg_replace( '/\bsrc="[^"]*"/', 'src="' . $url . '"', $image[0], 1 );
			}, $match[0] );
		}, $content, 1 );
	}
	return $content;
}, 20 );

/** Give the product catalogue its own URL beside collection archives. */
add_action( 'init', function () { add_rewrite_rule( '^products/?$', 'index.php?pagename=shop', 'top' ); } );
add_action( 'admin_init', function () {
	if ( get_option( 'ugolini_group_products_route_66599' ) ) return;
	flush_rewrite_rules();
	update_option( 'ugolini_group_products_route_66599', 1, false );
} );
add_filter( 'redirect_canonical', function ( $redirect ) {
	return trim( wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' ) === 'products' ? false : $redirect;
} );
add_action( 'template_redirect', function () {
	$path = trim( wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' );
	if ( in_array( $path, array( 'collections/ugolini-products', 'collections', 'shop' ), true ) ) $destination = home_url( '/products/' );
	elseif ( is_404() && in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) ) {
		if ( 'catalogo' === $path ) {
			$destination = home_url( '/products/' );
		} elseif ( 'gluten-free-sauces-by-ugolini-gourmet-sauces-suitable-for-celiacs' === $path ) {
			// Use the published translation's current permalink, leaving the English draft intact.
			$article = get_post( 178 );
			if ( ! $article || 'post' !== $article->post_type || ! is_post_publicly_viewable( $article ) || $article->post_password ) return;
			$destination = get_permalink( $article );
			if ( ! $destination || trim( wp_parse_url( $destination, PHP_URL_PATH ), '/' ) === $path ) return;
		} else return;
	} else return;
	wp_safe_redirect( $destination, 301 );
	exit;
}, 0 );
add_filter( 'the_content', function ( $content ) {
	$content = str_replace( 'href="/shop/#ugolini-products"', 'href="/products/#ugolini-products"', $content );
	$content = preg_replace( '~href="/shop/#([a-z0-9-]+)"~', 'href="/collections/$1/"', $content );
	return str_replace( array( 'href="/shop/"', 'href="/collections/"', 'href="/collections/ugolini-products/"' ), array( 'href="/products/"', 'href="/products/"', 'href="/products/"' ), $content );
}, 100 );

/** Render the identical product-card markup used by the generated preview. */
function ugolini_group_preview_product_grid( $limit = 20 ) {
	$ids = get_posts( array( 'post_type' => 'sc_product', 'post_status' => 'publish', 'posts_per_page' => absint( $limit ), 'fields' => 'ids', 'orderby' => 'menu_order title', 'order' => 'ASC' ) );
	return $ids ? ugolini_group_live_product_grid( '', $ids ) : '<div class="preview-product-grid"></div>';
}

/** Return the lowest purchasable amount in minor units, or null if sold out. */
function ugolini_available_amount( $product ) {
	$base = $product->initial_price->amount ?? 0;
	$lowest = null;
	$variants = $product->variants->data ?? array();
	foreach ( $variants ?: array( $product ) as $choice ) {
		$unlimited = $choice->has_unlimited_stock ?? $product->has_unlimited_stock;
		if ( ! $unlimited && (int) $choice->available_stock <= 0 ) continue;
		$amount = $choice->amount ?? $base;
		if ( null === $lowest || $amount < $lowest ) $lowest = $amount;
	}
	return $lowest;
}

/** Use the synced product for this specific card, even within a related-products loop. */
function ugolini_card_price( $id ) {
	$product = function_exists( 'sc_get_product' ) ? \SureCart::productPost()->getModel( $id ) : null;
	if ( ! $product ) return 0;
	$amount = ugolini_available_amount( $product );
	return null === $amount ? null : \SureCart\Support\Currency::maybeConvertAmount( $amount, $product->initial_price->currency ?? null );
}

/** Read a starting price and its purchase conditions from the independent page. */
function ugolini_native_starting_price( $content ) {
	if ( ! class_exists( 'DOMDocument' ) || ! str_contains( $content, 'preview-product-price' ) ) return null;

	$dom = new DOMDocument();
	$dom->loadHTML( '<?xml encoding="utf-8"?>' . $content, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
	$xpath = new DOMXPath( $dom );
	$node = $xpath->query( '//*[contains(@class,"preview-product-summary")]/p[contains(concat(" ",normalize-space(@class)," ")," preview-product-price ")]' )->item( 0 );
	if ( ! $node ) return null;

	// Leave fixed-format offers and external purchase links on their existing card flow.
	$label = trim( preg_replace( '/\s+/u', ' ', $node->textContent ) );
	if ( ! preg_match( '/^Da (\d+(?:\.\d{3})*)(?:,(\d{2}))? *€/iu', $label, $match ) ) return null;
	$price = (float) ( str_replace( '.', '', $match[1] ) . '.' . ( $match[2] ?? '00' ) );
	return array( $price, $label );
}

/** Render published SureCart products before JavaScript runs, including on phones. */
function ugolini_group_live_product_grid( $collection = '', $product_ids = array(), $related = false ) {
	$args = array( 'post_type' => 'sc_product', 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'menu_order title', 'order' => 'ASC' );
	if ( $product_ids ) {
		$args['post__in'] = array_map( 'absint', $product_ids );
		$args['orderby'] = 'post__in';
	}
	$html = '';
	$seen = array();
	$native = ugolini_group_native_beluga_products();
	$native_category = get_term_by( 'slug', 'caviale-e-mare', 'sc_collection' );
	$posts = get_posts( $args );
	if ( ! $product_ids ) $posts = array_merge( $posts, ugolini_group_native_beluga_pages() );
	foreach ( $posts as $post ) {
		if ( 'sc_product' === $post->post_type && in_array( $post->post_name, array_column( $native, 0 ), true ) ) continue;
		$key = get_post_meta( $post->ID, 'sc_id', true ) ?: $post->ID;
		if ( isset( $seen[ $key ] ) ) continue;
		$seen[ $key ] = true;
		$terms = get_the_terms( $post, 'sc_collection' );
		$terms = is_array( $terms ) ? $terms : array();
		if ( isset( $native[ $post->ID ] ) ) {
			$terms = array( (object) array( 'name' => $native[ $post->ID ][2], 'slug' => $native[ $post->ID ][1] ) );
			if ( $native_category ) $terms[] = $native_category;
		}
		$names = implode( ' | ', wp_list_pluck( $terms, 'name' ) );
		$term_slugs = wp_list_pluck( $terms, 'slug' );
		$slugs = implode( '|', $term_slugs );
		$name = get_the_title( $post );
		$link = get_permalink( $post );
		$image = get_the_post_thumbnail_url( $post, 'large' );
		if ( ! $image && isset( $native[ $post->ID ] ) && preg_match( '~<img\b[^>]*\bsrc="([^"]+)"~', $post->post_content, $match ) ) $image = html_entity_decode( $match[1], ENT_QUOTES );
		$starting_price = isset( $native[ $post->ID ] ) ? ugolini_native_starting_price( $post->post_content ) : null;
		$price = isset( $native[ $post->ID ] ) ? ( $starting_price[0] ?? 0 ) : ugolini_card_price( $post->ID );
		$price_label = null === $price ? __( 'Esaurito', 'ugolini-group' ) : ( $price > 0 ? number_format( $price, 2, ',', '.' ) . ' €' : 'Prezzo su richiesta' );
		$html .= '<article class="ugolini-product-card preview-product-card" data-product-card data-name="' . esc_attr( strtolower( $name ) ) . '" data-collections="' . esc_attr( $slugs ) . '" data-price="' . esc_attr( $price ?: '' ) . '"' . ( $collection && ! in_array( $collection, $term_slugs, true ) ? ' hidden' : '' ) . '>';
		$html .= '<a class="preview-product-media" href="' . esc_url( $link ) . '">' . ( $image ? '<img src="' . esc_url( $image ) . '" alt="' . esc_attr( $name ) . '" loading="lazy">' : '<span aria-hidden="true"></span>' );
		if ( $related ) {
			$description = wp_trim_words( wp_strip_all_tags( get_the_excerpt( $post ) ), 18, '…' );
			$html .= '<span class="ugolini-related-overlay" aria-hidden="true"><strong>' . esc_html( $name ) . '</strong><span>' . esc_html( $description ?: 'Scopri il prodotto' ) . '</span></span>';
		}
		$html .= '</a>';
		$display_price = esc_html( $starting_price[1] ?? ( 651 === $post->ID ? 'Prezzo su Amazon' : $price_label ) );
		if ( null === $price ) $display_price = '<span class="ug-stock-badge">' . $display_price . '</span>';
		$html .= '<p class="ugolini-product-card-meta">' . esc_html( $names ) . '</p><h3><a href="' . esc_url( $link ) . '">' . esc_html( $name ) . '</a></h3><p class="preview-product-price">' . $display_price . '</p><a class="preview-quick-view" href="' . esc_url( $link ) . '">Vista prodotto</a></article>';
	}
	return '<div class="preview-product-grid">' . $html . '</div>';
}

/** Render the catalogue controls and live SureCart product cards. */
function ugolini_group_preview_shop() {
	$collection = is_tax( 'sc_collection' ) ? get_queried_object()->slug : '';
	$grid = ugolini_group_live_product_grid();
	$count = $collection ? ugolini_group_collection_count( get_queried_object() ) : substr_count( $grid, 'data-product-card' );
	$brands = '';
	$categories = array();
	foreach ( ugolini_group_get_collections() as $term ) {
		$link = '<a class="' . ( $collection === $term->slug ? 'is-active' : '' ) . '" href="' . esc_url( get_term_link( $term ) ) . '" data-shop-collection="' . esc_attr( $term->slug ) . '" data-shop-label="' . esc_attr( strtolower( $term->name ) ) . '">' . esc_html( $term->name ) . '</a>';
		if ( in_array( $term->slug, array( 'caviareat', 'luxureat', 'tin-caviar', 'truffleat', 'ugolini-gourmet' ), true ) ) $brands .= '<label><input type="checkbox" value="' . esc_attr( $term->slug ) . '" data-filter-brand data-shop-collection="' . esc_attr( $term->slug ) . '"><span>' . esc_html( $term->name ) . '</span></label>';
		// Editors can see empty terms in WordPress, but the shop only lists published products.
		elseif ( $term->count > 0 || ugolini_group_native_beluga_pages( $term->slug ) ) $categories[ $term->slug ] = $link;
	}
	$all = '<a class="' . ( isset( $categories[ $collection ] ) ? '' : 'is-active' ) . '" href="' . esc_url( home_url( '/products/' ) ) . '" data-shop-collection="" data-shop-label="">Tutti i prodotti</a>';
	$ordered_categories = '';
	foreach ( array( 'caviale-e-mare', 'tartufi', 'olio-al-tartufo', 'salse-tartufo', 'sughi', 'pesto', 'salse-funghi', 'marmellate', 'altre-specialita', 'packaging-e-accessori' ) as $slug ) {
		$ordered_categories .= $categories[ $slug ] ?? '';
		unset( $categories[ $slug ] );
	}
	$ordered_categories .= implode( '', $categories );
	$tabs = '<div class="preview-shop-tab-row"><span>Categorie</span><div class="preview-shop-tab-links">' . $all . $ordered_categories . '</div></div>';
	return '<div class="alignwide preview-shop" data-preview-shop data-catalogue-complete><div class="preview-shop-bar"><div class="preview-shop-tabs">' . $tabs . '</div><div class="preview-shop-actions"><p class="ugolini-shop-count" data-shop-count aria-live="polite">' . esc_html( $count . ' prodotti' ) . '</p><button type="button" data-filter-open aria-haspopup="dialog" aria-controls="ugolini-filter-dialog">' . ugolini_group_icon( 'sliders-horizontal' ) . '<span data-filter-label>Filtri</span></button><label><span>Cerca</span><input type="search" data-shop-search placeholder="Cerca prodotti"></label><label><span>Ordina</span><select data-shop-sort><option value="featured">In evidenza</option><option value="az">Nome, A–Z</option><option value="za">Nome, Z–A</option><option value="low">Prezzo crescente</option><option value="high">Prezzo decrescente</option></select></label></div><div class="ugolini-filter-chips" data-filter-chips aria-label="Filtri applicati" hidden></div></div>' .
		'<dialog id="ugolini-filter-dialog" class="preview-filter-dialog" data-filter-dialog aria-labelledby="ugolini-filter-title"><form><header class="ugolini-filter-header"><h2 id="ugolini-filter-title">Filtri</h2><button type="button" class="preview-filter-close" aria-label="Chiudi filtri">' . ugolini_group_icon( 'x' ) . '</button></header><div class="ugolini-filter-body"><fieldset class="ugolini-filter-brands"><legend>Marchi</legend>' . $brands . '</fieldset><fieldset class="preview-price-filter"><legend>Prezzo</legend><p class="ugolini-filter-range" data-price-range></p><div class="preview-price-inputs"><label>Minimo € <input type="number" min="0" step="0.01" inputmode="decimal" data-price-min aria-describedby="ugolini-filter-error"></label><label>Massimo € <input type="number" min="0" step="0.01" inputmode="decimal" data-price-max aria-describedby="ugolini-filter-error"></label></div><p id="ugolini-filter-error" class="ugolini-filter-error" data-filter-error role="status" hidden></p></fieldset></div><footer class="ugolini-filter-footer"><button type="button" class="wp-element-button" data-filter-clear>Azzera filtri</button><button type="submit" class="wp-element-button" data-filter-apply>Mostra prodotti</button></footer></form></dialog>' .
		'<template data-filter-chip><button type="button"><span></span>' . ugolini_group_icon( 'x' ) . '</button></template><div class="ugolini-filter-empty" data-filter-empty hidden><p>Nessun prodotto corrisponde alla selezione.</p><button type="button" class="wp-element-button" data-results-reset>Cancella ricerca e filtri</button></div>' . $grid . '</div>';
}

/** Replace SureCart's version-dependent list wrapper with preview-identical cards. */
function ugolini_group_render_product_list_parity( $block_content, $block ) {
	$class = $block['attrs']['className'] ?? '';
	$limit = $block['attrs']['limit'] ?? ( $block['attrs']['query']['perPage'] ?? 8 );
	return false !== strpos( $class, 'ugolini-shop-list' ) ? ugolini_group_preview_shop() : '<div class="alignwide preview-product-list">' . ugolini_group_preview_product_grid( $limit ) . '</div>';
}
add_filter( 'render_block_surecart/product-list', 'ugolini_group_render_product_list_parity', 10, 2 );

/** Expand dynamic theme tokens even when a nested pattern saved them as text. */
function ugolini_group_expand_legacy_shortcodes( $content ) {
	$shortcodes = array(
		'[ugolini_collection_grid]'      => 'ugolini_group_collection_grid_shortcode',
		'[ugolini_collection_tabs]'      => 'ugolini_group_collection_tabs_shortcode',
		'[ugolini_collection_editorial]' => 'ugolini_group_collection_editorial_shortcode',
		'[ugolini_product_story]'        => 'ugolini_group_product_story_shortcode',
		'[ugolini_product_guide]'        => 'ugolini_group_product_guide_shortcode',
		'[ugolini_cooking_suggestions]'  => 'ugolini_group_cooking_suggestions_shortcode',
		'[ugolini_news]'                 => 'ugolini_group_news_archive',
		'[ugolini_events context="home"]' => 'ugolini_group_events_shortcode',
	);
	foreach ( $shortcodes as $token => $callback ) {
		if ( false !== strpos( $content, $token ) ) {
			$rendered = call_user_func( $callback );
			$content  = preg_replace( '#<p(?:\s[^>]*)?>\s*' . preg_quote( $token, '#' ) . '\s*</p>#', $rendered, $content );
			$content  = str_replace( $token, $rendered, $content );
		}
	}
	return $content;
}
add_filter( 'render_block', 'ugolini_group_expand_legacy_shortcodes', 99 );
add_filter( 'the_content', 'ugolini_group_expand_legacy_shortcodes', 99 );

/**
 * Load the theme stylesheet and the conservative SureCart layer when relevant.
 */
function ugolini_group_enqueue_assets() {
	$theme = wp_get_theme();
	$version = $theme->get( 'Version' );

	wp_enqueue_style(
		'ugolini-group',
		get_stylesheet_uri(),
		array(),
		$version
	);
	wp_enqueue_style( 'ugolini-group-controls', get_theme_file_uri( 'assets/css/controls.css' ), array( 'ugolini-group' ), $version );
	wp_enqueue_script( 'ugolini-group-interactions', get_theme_file_uri( 'assets/js/theme.js' ), array(), $version, true );
	if ( is_singular( array( 'post', 'ugolini_news' ) ) || ( is_page( 'events' ) && ugolini_group_requested_event() ) ) {
		wp_enqueue_script( 'ugolini-group-share', get_theme_file_uri( 'assets/js/share.js' ), array(), $version, true );
	}
	if ( is_page( 'galleria' ) ) wp_enqueue_script( 'ugolini-group-gallery', get_theme_file_uri( 'assets/js/gallery.js' ), array(), $version, true );
	wp_enqueue_script( 'ugolini-group-catalogue-parity', get_theme_file_uri( 'assets/js/catalogue-parity.js' ), array(), $version, true );
}
add_action( 'wp_enqueue_scripts', 'ugolini_group_enqueue_assets' );

/**
 * Replace the Tawk plugin's eager footer embed with the theme's click gate.
 * The plugin remains installed so its property/widget settings stay editable.
 */
function ugolini_group_disable_tawk_auto_embed() {
	global $tawkto;

	if ( is_object( $tawkto ) ) {
		remove_action( 'wp_footer', array( $tawkto, 'print_embed_code' ) );
	}
}
add_action( 'after_setup_theme', 'ugolini_group_disable_tawk_auto_embed', 99 );

/** Load the local chat UI without contacting Tawk until a visitor clicks it. */
function ugolini_group_enqueue_chat_gate() {
	$version   = wp_get_theme()->get( 'Version' );
	$page_id   = get_option( 'tawkto-embed-widget-page-id', '6ab93e3ca532fa3442d54ef6' );
	$widget_id = get_option( 'tawkto-embed-widget-widget-id', '1k3hpm76n' );

	if ( ! preg_match( '/^[a-zA-Z0-9]+$/', $page_id ) || ! preg_match( '/^[a-zA-Z0-9]+$/', $widget_id ) ) {
		return;
	}

	wp_enqueue_script(
		'ugolini-group-chat',
		get_theme_file_uri( 'assets/js/tawk-chat.js' ),
		array(),
		$version,
		true
	);
	wp_add_inline_script(
		'ugolini-group-chat',
		'window.ugoliniChatConfig=' . wp_json_encode(
			array(
				'embedUrl' => 'https://embed.tawk.to/' . $page_id . '/' . $widget_id,
				'chatUrl'  => 'https://tawk.to/chat/' . $page_id . '/' . $widget_id,
			)
		) . ';',
		'before'
	);
}
add_action( 'wp_enqueue_scripts', 'ugolini_group_enqueue_chat_gate', 20 );

/**
 * Group bundled patterns in the block inserter.
 */
function ugolini_group_register_pattern_categories() {
	register_block_pattern_category(
		'ugolini-sections',
		array( 'label' => __( 'Ugolini sections', 'ugolini-group' ) )
	);

	register_block_pattern_category(
		'ugolini-pages',
		array( 'label' => __( 'Ugolini pages', 'ugolini-group' ) )
	);

	register_block_style( 'core/button', array( 'name' => 'outline-dark', 'label' => __( 'Outline dark', 'ugolini-group' ) ) );
	register_block_style( 'core/button', array( 'name' => 'outline-light', 'label' => __( 'Outline light', 'ugolini-group' ) ) );
}
add_action( 'init', 'ugolini_group_register_pattern_categories' );

/**
 * Return SureCart collection terms for live navigation and discovery.
 * Editors can preview draft-product relationships during this build phase.
 *
 * @return WP_Term[]
 */
function ugolini_group_get_collections() {
	if ( ! taxonomy_exists( 'sc_collection' ) ) {
		return array();
	}

	$terms = get_terms(
		array(
			'taxonomy'   => 'sc_collection',
			'hide_empty' => ! current_user_can( 'edit_posts' ),
			'orderby'    => 'name',
			'order'      => 'ASC',
		)
	);

	return is_wp_error( $terms ) ? array() : $terms;
}

/**
 * Find a representative image from a product in a collection.
 *
 * @param WP_Term $term Collection term.
 * @return string
 */
function ugolini_group_collection_image( $term ) {
	$query = new WP_Query(
		array(
			'post_type'              => 'sc_product',
			'post_status'            => current_user_can( 'edit_posts' ) ? array( 'publish', 'draft' ) : 'publish',
			'posts_per_page'         => 1,
			'orderby'                => 'menu_order',
			'order'                  => 'ASC',
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'tax_query'              => array(
				array(
					'taxonomy' => 'sc_collection',
					'field'    => 'term_id',
					'terms'    => $term->term_id,
				),
			),
		)
	);

	$image = $query->posts ? (string) get_the_post_thumbnail_url( $query->posts[0], 'medium' ) : '';
	return 'cdn.shopify.com' === wp_parse_url( $image, PHP_URL_HOST ) ? add_query_arg( 'width', 360, $image ) : $image;
}

/** Count products related to a collection, including drafts for editors. */
function ugolini_group_collection_count( $term ) {
	$query = new WP_Query(
		array(
			'post_type'      => 'sc_product',
			'post_status'    => current_user_can( 'edit_posts' ) ? array( 'publish', 'draft' ) : 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'tax_query'      => array(
				array(
					'taxonomy' => 'sc_collection',
					'field'    => 'term_id',
					'terms'    => $term->term_id,
				),
			),
		)
	);

	return (int) $query->found_posts + count( ugolini_group_native_beluga_pages( $term->slug ) );
}

/** Render the desktop Shop mega menu from real SureCart collections. */
function ugolini_group_collection_menu_shortcode() {
	$terms = ugolini_group_get_collections();
	if ( ! $terms ) {
		return '<a class="ugolini-shop-direct" href="' . esc_url( home_url( '/products/' ) ) . '">' . esc_html__( 'Shop', 'ugolini-group' ) . '</a>';
	}

	$items = '';
	foreach ( $terms as $term ) {
		$link = get_term_link( $term );
		if ( is_wp_error( $link ) ) {
			continue;
		}
		$count = ugolini_group_collection_count( $term );
		$items .= '<li><a href="' . esc_url( $link ) . '"><span>' . esc_html( $term->name ) . '</span><small>' . esc_html( sprintf( _n( '%d prodotto', '%d prodotti', $count, 'ugolini-group' ), $count ) ) . '</small></a></li>';
	}

	return '<details class="ugolini-mega-menu"><summary><a href="' . esc_url( home_url( '/products/' ) ) . '">' . esc_html__( 'Shop', 'ugolini-group' ) . '</a></summary><div class="ugolini-mega-panel"><div><p class="ugolini-eyebrow">' . esc_html__( 'Collezioni Ugolini', 'ugolini-group' ) . '</p><h2>' . esc_html__( 'Esplora il gusto italiano', 'ugolini-group' ) . '</h2><a class="ugolini-text-link" href="' . esc_url( home_url( '/products/' ) ) . '">' . esc_html__( 'Tutti i prodotti', 'ugolini-group' ) . '</a></div><ul>' . $items . '</ul></div></details>';
}
add_shortcode( 'ugolini_collection_menu', 'ugolini_group_collection_menu_shortcode' );

add_filter( 'body_class', function ( $classes ) {
	if ( is_front_page() || is_page( array( 'shop', 'b2b' ) ) || is_tax( 'sc_collection' ) ) $classes[] = 'has-overlay-header';
	return $classes;
} );

/** Render image-led collection cards from real SureCart collection terms. */
function ugolini_group_collection_grid_shortcode() {
	$terms = ugolini_group_get_collections();
	if ( ! $terms ) {
		return '';
	}

	$cards = '';
	foreach ( $terms as $term ) {
		$link = get_term_link( $term );
		if ( is_wp_error( $link ) ) {
			continue;
		}
		$image = ugolini_group_collection_image( $term );
		$media = $image ? '<img src="' . esc_url( $image ) . '" alt="" loading="lazy" decoding="async">' : '<span class="ugolini-collection-fallback" aria-hidden="true"></span>';
		$count = ugolini_group_collection_count( $term );
		$cards .= '<article class="ugolini-collection-card"><a href="' . esc_url( $link ) . '"><span class="ugolini-collection-media">' . $media . '</span><span class="ugolini-collection-copy"><strong>' . esc_html( $term->name ) . '</strong><small>' . esc_html( sprintf( _n( '%d prodotto', '%d prodotti', $count, 'ugolini-group' ), $count ) ) . '</small></span></a></article>';
	}

	return '<div class="ugolini-collection-grid">' . $cards . '</div>';
}
add_shortcode( 'ugolini_collection_grid', 'ugolini_group_collection_grid_shortcode' );

/** Render compact collection navigation above the native SureCart filters. */
function ugolini_group_collection_tabs_shortcode() {
	$links   = '<a class="' . ( is_tax( 'sc_collection' ) ? '' : 'is-active' ) . '" href="' . esc_url( home_url( '/products/' ) ) . '">' . esc_html__( 'Tutti i prodotti', 'ugolini-group' ) . '</a>';
	$current = get_queried_object_id();
	foreach ( ugolini_group_get_collections() as $term ) {
		$link = get_term_link( $term );
		if ( ! is_wp_error( $link ) ) {
			$links .= '<a class="' . ( $current === $term->term_id ? 'is-active' : '' ) . '" href="' . esc_url( $link ) . '">' . esc_html( $term->name ) . '</a>';
		}
	}

	return '<nav class="ugolini-shop-tabs" aria-label="' . esc_attr__( 'Filtra per collezione', 'ugolini-group' ) . '">' . $links . '</nav>';
}
add_shortcode( 'ugolini_collection_tabs', 'ugolini_group_collection_tabs_shortcode' );

/** Render an image-led, collapsible introduction for the current collection. */
function ugolini_group_collection_editorial_shortcode() {
	return ugolini_wp_collection_editorial();
}
add_shortcode( 'ugolini_collection_editorial', 'ugolini_group_collection_editorial_shortcode' );

/** Minimal inline Lucide set: official 24px paths, no runtime dependency. */
function ugolini_group_icon( $name, $label = '' ) {
	$icons = array(
		'search'        => '<path d="m21 21-4.34-4.34"/><circle cx="11" cy="11" r="8"/>',
		'user'          => '<circle cx="12" cy="8" r="5"/><path d="M20 21a8 8 0 0 0-16 0"/>',
		'shopping-bag'  => '<path d="M16 10a4 4 0 0 1-8 0"/><path d="M3.103 6.034h17.794"/><path d="M3.4 5.467a2 2 0 0 0-.4 1.2V20a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6.667a2 2 0 0 0-.4-1.2l-2-2.667A2 2 0 0 0 17 2H7a2 2 0 0 0-1.6.8z"/>',
		'badge-check'   => '<path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76Z"/><path d="m16 9-5.5 5.5L8 12"/>',
		'package-check' => '<path d="M12 22V12"/><path d="m16 17 2 2 4-4"/><path d="M21 11.127V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.729l7 4a2 2 0 0 0 2 .001l1.32-.753"/><path d="M3.29 7 12 12l8.71-5"/>',
		'shield-check'  => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
		'arrow-up'      => '<path d="m5 12 7-7 7 7"/><path d="M12 19V5"/>',
		'x'             => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
		'sliders-horizontal' => '<line x1="21" x2="14" y1="4" y2="4"/><line x1="10" x2="3" y1="4" y2="4"/><line x1="21" x2="12" y1="12" y2="12"/><line x1="8" x2="3" y1="12" y2="12"/><line x1="21" x2="16" y1="20" y2="20"/><line x1="12" x2="3" y1="20" y2="20"/><line x1="14" x2="14" y1="2" y2="6"/><line x1="8" x2="8" y1="10" y2="14"/><line x1="16" x2="16" y1="18" y2="22"/>',
		'mail'           => '<rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
		'phone'          => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.69 2.8a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.9.33 1.84.56 2.8.69A2 2 0 0 1 22 16.92z"/>',
		'map-pin'        => '<path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
		'calendar'       => '<path d="M8 2v4M16 2v4M3 10h18"/><rect width="18" height="18" x="3" y="4" rx="2"/>',
		'message-circle' => '<path d="M21 15a4 4 0 0 1-4 4H8l-5 3 1.7-5.1A7 7 0 0 1 3 12V8a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4Z"/>',
		'utensils'       => '<path d="M3 2v7c0 1.1.9 2 2 2h4c1.1 0 2-.9 2-2V2"/><path d="M7 2v20"/><path d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"/>',
		'sparkles'       => '<path d="m12 3-1.9 5.1L5 10l5.1 1.9L12 17l1.9-5.1L19 10l-5.1-1.9Z"/><path d="M5 3v4M3 5h4M19 17v4M17 19h4"/>',
		'book-open'      => '<path d="M12 7v14"/><path d="M3 18a1 1 0 0 1-1-1V5a2 2 0 0 1 2-2h5a3 3 0 0 1 3 3v15a3 3 0 0 0-3-3Z"/><path d="M21 18a1 1 0 0 0 1-1V5a2 2 0 0 0-2-2h-5a3 3 0 0 0-3 3v15a3 3 0 0 1 3-3Z"/>',
		'tag'            => '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42Z"/><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"/>',
	);
	if ( ! isset( $icons[ $name ] ) ) return '';
	return '<svg class="lucide lucide-' . esc_attr( $name ) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"' . ( $label ? ' role="img" aria-label="' . esc_attr( $label ) . '"' : ' aria-hidden="true"' ) . '>' . $icons[ $name ] . '</svg>';
}

/** Read the WordPress event records shared by Home and Events. */
function ugolini_group_events_data() {
	return ugolini_wp_events();
}

/** Compare calendar dates only, using the WordPress site timezone for today. */
function ugolini_group_event_status( $event, $today = '' ) {
	$today = $today ?: wp_date( 'Y-m-d' );
	if ( $event['endDate'] < $today ) return 'past';
	if ( $event['startDate'] <= $today ) return 'current';
	return 'upcoming';
}

/** Format an event range without converting it through UTC. */
function ugolini_group_event_date_label( $start, $end ) {
	$months = array( 1 => 'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre' );
	$start_parts = array_map( 'intval', explode( '-', $start ) );
	$end_parts   = array_map( 'intval', explode( '-', $end ) );
	if ( $start_parts[0] === $end_parts[0] && $start_parts[1] === $end_parts[1] ) {
		return $start_parts[2] . '–' . $end_parts[2] . ' ' . $months[ $end_parts[1] ] . ' ' . $end_parts[0];
	}
	return $start_parts[2] . ' ' . $months[ $start_parts[1] ] . ' ' . $start_parts[0] . ' – ' . $end_parts[2] . ' ' . $months[ $end_parts[1] ] . ' ' . $end_parts[0];
}

/** Resolve a requested event only from the bundled event data. */
function ugolini_group_requested_event() {
	$id = isset( $_GET['evento'] ) && is_string( $_GET['evento'] ) ? sanitize_title( wp_unslash( $_GET['evento'] ) ) : '';
	if ( ! $id ) return null;
	foreach ( ugolini_group_events_data() as $event ) {
		if ( sanitize_title( $event['id'] ) === $id && ! empty( $event['detailHtml'] ) ) return $event;
	}
	return null;
}

function ugolini_group_event_url( $event ) {
	return add_query_arg( 'evento', sanitize_title( $event['id'] ), home_url( '/events/' ) );
}

function ugolini_group_event_image_url( $event ) {
	return ! empty( $event['imageUrl'] ) ? esc_url_raw( $event['imageUrl'] ) : get_theme_file_uri( 'assets/images/events/' . $event['image'] );
}

function ugolini_group_event_detail( $event ) {
	$image = ugolini_group_event_image_url( $event );
	$gallery_link = ! empty( $event['galleryId'] ) ? '<p><a href="' . esc_url( add_query_arg( 'evento', sanitize_title( $event['galleryId'] ), home_url( '/galleria/' ) ) ) . '#ugolini-gallery-title">Guarda i video dell’evento →</a></p>' : '';
	return '<article class="ugolini-event-detail"><div class="alignwide"><header><p class="ugolini-eyebrow">Eventi · ' . esc_html( $event['title'] ) . '</p><h1>' . esc_html( $event['detailTitle'] ?? $event['title'] ) . '</h1><p class="ugolini-event-detail__meta">' . esc_html( $event['detailMeta'] ?? ugolini_group_event_date_label( $event['startDate'], $event['endDate'] ) ) . '</p>' . ugolini_group_share_markup( ugolini_group_event_url( $event ), $event['detailTitle'] ?? $event['title'] ) . '</header><figure><img src="' . esc_url( $image ) . '" alt="' . esc_attr( $event['alt'] ?? $event['title'] ) . '"></figure><div class="ugolini-event-detail__body">' . wp_kses_post( $event['detailHtml'] ) . $gallery_link . '</div><a class="ugolini-event-detail__back" href="' . esc_url( home_url( '/events/' ) ) . '">← Tutti gli eventi</a></div></article>';
}

add_filter( 'document_title_parts', static function ( $parts ) {
	if ( is_page( 'events' ) && ( $event = ugolini_group_requested_event() ) ) $parts['title'] = $event['detailTitle'] ?? $event['title'];
	return $parts;
} );
add_filter( 'body_class', static function ( $classes ) {
	if ( is_page( 'events' ) && ugolini_group_requested_event() ) $classes[] = 'ugolini-event-detail-page';
	if ( is_page( array( 'blog', 'recensioni-verificate' ) ) ) $classes[] = 'has-overlay-header';
	return $classes;
} );

/** Render one accessible event deck with image, details, thumbnails and controls. */
function ugolini_group_event_deck( $events, $heading, $home = false ) {
	if ( ! $events ) return '';
	$status_labels = array( 'current' => 'In corso', 'upcoming' => 'In programma', 'past' => 'Concluso' );
	$slides = '';
	$thumbs = '';
	foreach ( $events as $index => $event ) {
		$status = ugolini_group_event_status( $event );
		$image  = ugolini_group_event_image_url( $event );
		$base   = pathinfo( $event['image'], PATHINFO_FILENAME );
		$has_sizes = ugolini_wp_theme_media_exists( 'assets/images/events/' . $base . '-400.jpg' ) && ugolini_wp_theme_media_exists( 'assets/images/events/' . $base . '-1200.jpg' );
		$small  = $has_sizes ? get_theme_file_uri( 'assets/images/events/' . $base . '-400.jpg' ) : $image;
		$large  = $has_sizes ? get_theme_file_uri( 'assets/images/events/' . $base . '-1200.jpg' ) : $image;
		$srcset = $has_sizes ? ' srcset="' . esc_url( $small ) . ' 400w, ' . esc_url( $large ) . ' 1200w" sizes="(max-width: 767px) 100vw, 50vw"' : '';
		$link   = ugolini_group_event_url( $event );
		$hidden = $index ? ' hidden' : '';
		$slides .= '<article id="' . esc_attr( $event['id'] ) . '" class="ugolini-event-slide" data-event-slide data-event-index="' . esc_attr( $index ) . '"' . $hidden . '>';
		$slides .= '<figure class="ugolini-event-media"><a href="' . esc_url( $link ) . '"><img src="' . esc_url( $large ) . '"' . $srcset . ' alt="' . esc_attr( $event['alt'] ?? $event['title'] ) . '" loading="lazy" decoding="async"></a></figure>';
		$slides .= '<div class="ugolini-event-copy"><p class="ugolini-eyebrow">' . esc_html( $status_labels[ $status ] ) . '</p><h3><a href="' . esc_url( $link ) . '">' . esc_html( $event['title'] ) . '</a></h3>';
		$slides .= '<p class="ugolini-event-lead"><strong>' . esc_html( $event['lead'] ) . '</strong></p><p>' . esc_html( $event['description'] ) . '</p><p class="ugolini-event-highlight"><strong>' . esc_html( $event['highlight'] ) . '</strong></p>';
		$slides .= '<p class="ugolini-event-brands">' . esc_html( implode( ' · ', $event['brands'] ?? array() ) ) . '</p><div class="ugolini-event-meta"><span>' . ugolini_group_icon( 'map-pin' ) . esc_html( $event['location'] ) . '</span><span>' . ugolini_group_icon( 'calendar' ) . esc_html( ugolini_group_event_date_label( $event['startDate'], $event['endDate'] ) ) . '</span></div>';
		if ( $home ) $slides .= '<a class="ugolini-event-link" href="' . esc_url( $link ) . '">Scopri l’evento <span aria-hidden="true">→</span></a>';
		$slides .= '</div></article>';
		$thumbs .= '<button type="button" data-event-go="' . esc_attr( $index ) . '" aria-label="Mostra ' . esc_attr( $event['title'] . ', ' . implode( ', ', $event['brands'] ?? array() ) ) . '" aria-current="' . ( $index ? 'false' : 'true' ) . '"><img src="' . esc_url( $small ) . '" alt="" loading="lazy" decoding="async"></button>';
	}
	return '<section class="ugolini-events-group"><div class="ugolini-section-heading"><div><p class="ugolini-eyebrow">Eventi</p><h2>' . esc_html( $heading ) . '</h2></div></div><div class="ugolini-event-deck" data-event-deck><div class="ugolini-event-slides">' . $slides . '</div><nav class="ugolini-event-thumbs" aria-label="Seleziona evento">' . $thumbs . '</nav><div class="ugolini-event-controls"><button type="button" data-event-prev aria-label="Evento precedente">←</button><output aria-live="polite">1 / ' . count( $events ) . '</output><button type="button" data-event-next aria-label="Evento successivo">→</button></div></div></section>';
}

/** Render every event as an editorial card on the Events archive. */
function ugolini_group_event_list( $events, $heading, $id ) {
	$status_labels = array( 'current' => 'In corso', 'upcoming' => 'In programma', 'past' => 'Concluso' );
	$cards = '';
	foreach ( $events as $event ) {
		$status = ugolini_group_event_status( $event );
		$image  = ugolini_group_event_image_url( $event );
		$link   = ugolini_group_event_url( $event );
		$cards .= '<article id="' . esc_attr( $event['id'] ) . '" class="ugolini-event-card"><a class="ugolini-event-card__link" href="' . esc_url( $link ) . '"><figure><img src="' . esc_url( $image ) . '" alt="' . esc_attr( $event['alt'] ?? $event['title'] ) . '" loading="lazy"></figure><div><p class="ugolini-eyebrow">' . esc_html( $status_labels[ $status ] ) . '</p><h3>' . esc_html( $event['title'] ) . '</h3><p class="ugolini-event-lead"><strong>' . esc_html( $event['lead'] ) . '</strong></p><p>' . esc_html( $event['description'] ) . '</p><p class="ugolini-event-highlight"><strong>' . esc_html( $event['highlight'] ) . '</strong></p><p class="ugolini-event-brands">' . esc_html( implode( ' · ', $event['brands'] ?? array() ) ) . '</p><div class="ugolini-event-meta"><span>' . ugolini_group_icon( 'map-pin' ) . esc_html( $event['location'] ) . '</span><span>' . ugolini_group_icon( 'calendar' ) . esc_html( ugolini_group_event_date_label( $event['startDate'], $event['endDate'] ) ) . '</span></div><span class="ugolini-event-card__more">Scopri l’evento →</span></div></a></article>';
	}
	if ( ! $cards ) $cards = '<p class="ugolini-event-empty">Nessun evento in questa sezione.</p>';
	return '<section id="' . esc_attr( $id ) . '" class="ugolini-event-list-section"><div class="ugolini-section-heading"><div><h2>' . esc_html( $heading ) . '</h2></div></div><div class="ugolini-event-list">' . $cards . '</div></section>';
}

/** Render active events on Home, and active plus past events on the archive. */
function ugolini_group_events_shortcode( $attributes = array() ) {
	$attributes = shortcode_atts( array( 'context' => 'home' ), $attributes, 'ugolini_events' );
	if ( 'archive' === $attributes['context'] && ( $event = ugolini_group_requested_event() ) ) return ugolini_group_event_detail( $event );
	$today      = wp_date( 'Y-m-d' );
	$active     = array();
	$past       = array();
	foreach ( ugolini_group_events_data() as $event ) {
		if ( 'past' === ugolini_group_event_status( $event, $today ) ) $past[] = $event;
		else $active[] = $event;
	}
	usort( $active, static fn( $a, $b ) => strcmp( $b['startDate'], $a['startDate'] ) ?: strcmp( $b['endDate'], $a['endDate'] ) );
	usort( $past, static fn( $a, $b ) => strcmp( $b['endDate'], $a['endDate'] ) ?: strcmp( $b['startDate'], $a['startDate'] ) );
	if ( 'home' === $attributes['context'] ) {
		if ( ! $active ) return '';
		return '<section class="ugolini-home-events ugolini-section"><div class="alignwide">' . ugolini_group_event_deck( $active, 'Prossimi appuntamenti', true ) . '</div></section>';
	}
	$html = ugolini_group_event_list( $active, 'Prossimi eventi', 'sezione-prossimi-eventi' );
	$html .= ugolini_group_event_list( $past, 'Eventi passati', 'sezione-eventi-passati' );
	return '<div class="ugolini-events-archive ugolini-section"><div class="alignwide">' . $html . '</div></div>';
}
add_shortcode( 'ugolini_events', 'ugolini_group_events_shortcode' );

/** LuxurEat brand news live in Events but use the existing Blog article template. */
function ugolini_group_register_news() {
	register_post_type( 'ugolini_news', array(
		'labels'       => array( 'name' => 'Notizie Eventi', 'singular_name' => 'Notizia Evento' ),
		'public'       => true,
		'has_archive'  => false,
		'show_in_rest' => true,
		'menu_icon'    => 'dashicons-megaphone',
		'rewrite'      => array( 'slug' => 'events/notizie' ),
		'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail', 'author' ),
		'taxonomies'   => array( 'category' ),
	) );
}
add_action( 'init', 'ugolini_group_register_news', 0 );

/** Import one article per administrator visit, so media processing stays bounded. */


function ugolini_group_news_archive() {
	if ( ugolini_group_requested_event() ) return '';
	$posts = get_posts( array( 'post_type' => 'ugolini_news', 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'date', 'order' => 'DESC' ) );
	$cards = '';
	foreach ( $posts as $post ) {
		$cards .= '<article class="ugolini-news-card"><a href="' . esc_url( get_permalink( $post ) ) . '">' . get_the_post_thumbnail( $post, 'large', array( 'loading' => 'lazy' ) ) . '<span class="ugolini-news-card__body"><time datetime="' . esc_attr( get_the_date( 'Y-m-d', $post ) ) . '">' . esc_html( get_the_date( 'j F Y', $post ) ) . '</time><h3>' . esc_html( get_the_title( $post ) ) . '</h3><p>' . esc_html( get_the_excerpt( $post ) ) . '</p><span class="ugolini-news-card__link">Leggi la notizia →</span></span></a></article>';
	}
	if ( ! $cards ) return '';
	return '<div class="ugolini-news-banner" role="img" aria-label="Crostini con salmone, uova e aneto"></div><section id="sezione-notizie-dal-gruppo" class="ugolini-news-archive ugolini-section"><div class="alignwide"><div class="ugolini-section-heading"><div><h2>Notizie dal gruppo</h2></div></div><div class="ugolini-news-grid">' . $cards . '</div></div></section>';
}
add_shortcode( 'ugolini_news', 'ugolini_group_news_archive' );

/** Collection-aware editorial and cooking blocks for product pages. */
function ugolini_group_product_story_shortcode() {
	return ugolini_wp_fragment( 'product-' . get_queried_object_id() . '-ugolini_group_product_story_shortcode' );
}
add_shortcode( 'ugolini_product_story', 'ugolini_group_product_story_shortcode' );

/** Series-specific tasting and use guide. Product labels remain the authority. */
function ugolini_group_product_guide_shortcode() {
	return ugolini_wp_fragment( 'product-' . get_queried_object_id() . '-ugolini_group_product_guide_shortcode' );
}
add_shortcode( 'ugolini_product_guide', 'ugolini_group_product_guide_shortcode' );

/** Collection editorial, rendered as its own section immediately after product details. */
function ugolini_group_product_editorial() {
	return ugolini_wp_fragment( 'product-' . get_queried_object_id() . '-ugolini_group_product_editorial' );
}
/** Product pair films shown before the collection guide. */
function ugolini_group_product_films() {
	return ugolini_wp_fragment( 'product-' . get_queried_object_id() . '-ugolini_group_product_films' );
}
/** Five portrait films shared by every product in the same collection. */
function ugolini_group_collection_films() {
	return ugolini_wp_fragment( 'product-' . get_queried_object_id() . '-ugolini_group_collection_films' );
}
function ugolini_group_caviareat_editorial_after_details( $html, $block ) {
	if ( is_singular( 'sc_product' ) && in_array( $block['blockName'] ?? '', array( 'core/shortcode', 'core/paragraph' ), true ) && str_contains( $html, '[ugolini_related_products]' ) ) return '';
	if ( is_singular( 'sc_product' ) && 'core/group' === ( $block['blockName'] ?? '' ) && str_contains( $block['attrs']['className'] ?? '', 'ugolini-related-products' ) ) return ugolini_group_related_products_shortcode();
	if ( is_page( 'b2b' ) && 'core/html' === ( $block['blockName'] ?? '' ) && str_contains( $html, '<section class="ugolini-wholesale-services"' ) ) {
		return str_replace( '<section class="ugolini-wholesale-services"', '<section id="dalla-selezione-al-riordino" class="ugolini-wholesale-services"', $html );
	}
	if ( 'core/html' === ( $block['blockName'] ?? '' ) && str_contains( $html, '/assets/images/ugolini-family.png' ) ) return str_replace( '/wp-content/themes/ugolini-group/assets/images/ugolini-family.png', 'https://ugolinigroup.com/wp-content/uploads/2026/10/ugolini-family.png', $html );
	if ( is_page( 'chi-siamo' ) && 'core/html' === ( $block['blockName'] ?? '' ) && str_contains( $html, 'class="ugolini-timeline"' ) ) {
		return ugolini_wp_fragment( 'pattern-brand-timeline-about' );
	}
	if ( is_page( 'shop' ) && 'core/group' === ( $block['blockName'] ?? '' ) ) {
		$class = $block['attrs']['className'] ?? '';
		if ( str_contains( $class, 'ugolini-home-collections' ) ) return '';
	}
	if ( is_tax( 'sc_collection' ) && 'core/group' === ( $block['blockName'] ?? '' ) && str_contains( $block['attrs']['className'] ?? '', 'ugolini-collection-editorial-section' ) ) return $html . do_blocks( ugolini_group_page_pattern_content( 'professional-assurances' ) );
	if ( is_singular( 'sc_product' ) && 'core/group' === ( $block['blockName'] ?? '' ) && str_contains( $block['attrs']['className'] ?? '', 'ugolini-product-after' ) ) return ugolini_group_product_films() . $html;
	if ( 'core/group' !== ( $block['blockName'] ?? '' ) || ! str_contains( $block['attrs']['className'] ?? '', 'ugolini-product-information' ) ) return $html;
	return ugolini_group_collection_films() . $html . ugolini_group_product_editorial() . ugolini_group_related_products_shortcode();
}
add_filter( 'render_block', 'ugolini_group_caviareat_editorial_after_details', 10, 2 );

/** Use the same public routes for robots, metadata and the WordPress page sitemap. */
function ugolini_group_public_page_slugs() {
	return array( 'home', 'shop', 'recensioni-verificate', 'chi-siamo', 'galleria', 'events', 'b2b', 'blog', 'faq', 'contatti', 'supporto', 'privacy-policy', 'cookie-policy', 'termini-e-condizioni', 'spedizioni-e-resi', 'caviale-beluga-huso-huso', 'caviale-beluga-huso-huso-blue-tin', 'caviale-beluga-100-huso-huso' );
}

add_filter( 'wp_sitemaps_posts_query_args', static function( $args, $post_type ) {
	if ( 'page' !== $post_type ) return $args;
	$ids = array();
	foreach ( ugolini_group_public_page_slugs() as $slug ) {
		$page = get_page_by_path( $slug );
		if ( $page && ! $page->post_password ) $ids[] = $page->ID;
	}
	$ids = array_merge( $ids, wp_list_pluck( ugolini_group_native_beluga_pages(), 'ID' ) );
	$args['post__in'] = $ids ?: array( 0 );
	return $args;
}, 10, 2 );

/** The catalogue route is /products/, even though its WordPress page is shop. */
add_filter( 'get_canonical_url', static function( $url, $post ) {
	if ( $post->ID !== get_queried_object_id() ) return $url;
	if ( is_page( 'shop' ) ) return home_url( '/products/' );
	if ( is_page( 'events' ) && ( $event = ugolini_group_requested_event() ) ) return ugolini_group_event_url( $event );
	return $url;
}, 10, 2 );

add_filter( 'wp_sitemaps_posts_entry', static function( $entry, $post, $post_type ) {
	if ( 'page' === $post_type && 'shop' === $post->post_name ) $entry['loc'] = home_url( '/products/' );
	return $entry;
}, 10, 3 );

/** WordPress event records keep their existing detail URLs in the sitemap. */
add_action( 'wp_sitemaps_init', static function() {
	wp_register_sitemap_provider( 'events', new class extends WP_Sitemaps_Provider {
		protected $name = 'events';
		protected $object_type = 'event';

		public function get_url_list( $page_num, $object_subtype = '' ) {
			$page = get_page_by_path( 'events' );
			if ( 1 !== (int) $page_num || ! $page || 'publish' !== $page->post_status ) return array();
			$urls = array();
			foreach ( ugolini_group_events_data() as $event ) {
				if ( ! empty( $event['detailHtml'] ) ) $urls[] = array( 'loc' => ugolini_group_event_url( $event ) );
			}
			return $urls;
		}

		public function get_max_num_pages( $object_subtype = '' ) {
			$page = get_page_by_path( 'events' );
			if ( ! $page || 'publish' !== $page->post_status ) return 0;
			foreach ( ugolini_group_events_data() as $event ) {
				if ( ! empty( $event['detailHtml'] ) ) return 1;
			}
			return 0;
		}
	} );
} );

add_filter( 'wp_sitemaps_add_provider', static function( $provider, $name ) {
	return 'users' === $name ? false : $provider;
}, 10, 2 );

/** Present the existing WordPress sitemap entries as one live URL list. */
add_action( 'parse_request', static function() {
	if ( ! in_array( wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), array( '/sitemap.xml', '/ugolini-sitemap.xml' ), true ) ) return;
	$server = wp_sitemaps_get_server();
	$urls = array();
	foreach ( $server->registry->get_providers() as $provider ) {
		foreach ( $provider->get_sitemap_type_data() as $type ) {
			for ( $page = 1; $page <= $type['pages']; $page++ ) {
				$urls = array_merge( $urls, $provider->get_url_list( $page, $type['name'] ) );
			}
		}
	}
	$server->renderer->render_sitemap( $urls );
	exit;
}, 0 );

add_filter( 'robots_txt', static function( $output ) {
	return str_replace( home_url( '/wp-sitemap.xml' ), home_url( '/ugolini-sitemap.xml' ), $output );
}, 20 );

add_filter( 'wp_robots', static function( $robots ) {
	if ( is_author() ) return wp_robots_no_robots( $robots );
	if ( is_page() && ! is_page( ugolini_group_public_page_slugs() ) ) return wp_robots_no_robots( $robots );
	return $robots;
} );

add_action( 'wp_head', static function() {
	if ( ! is_front_page() ) return;
	echo '<meta name="google-site-verification" content="toiuSxyGfHYXxxKSD-yP7M3Y9zf11Kh1WwOIxkGYxoQ" />' . "\n";
	echo '<meta name="baidu-site-verification" content="codeva-dyDL5Tym1F" />' . "\n";
} );

/** Supply editorial metadata where SureCart does not already own the page head. */
add_action( 'wp_head', static function() {
	if ( is_404() || is_search() || is_author() || is_singular( 'sc_product' ) ) return;
	if ( ! is_front_page() && ! is_singular( array( 'page', 'post', 'ugolini_news' ) ) && ! is_tax( 'sc_collection' ) && ! is_category() ) return;
	if ( is_page() && ! is_page( ugolini_group_public_page_slugs() ) ) return;

	$descriptions = array(
		'home'                 => 'Scopri Ugolini Group: salse, tartufi, caviale e specialità italiane selezionate per portare gusto e qualità in tavola.',
		'shop'                 => 'Esplora le collezioni Ugolini Group: salse, sughi, pesti, tartufi, caviale e altre specialità italiane.',
		'chi-siamo'            => 'Conosci la storia, la famiglia e la passione per la gastronomia italiana che guidano Ugolini Group.',
		'galleria'             => 'Esplora la galleria aziendale Ugolini Group: foto e video dagli eventi, dalle fiere internazionali e dal mondo dei nostri brand.',
		'b2b'                  => 'Scopri le specialità Ugolini Group per professionisti, distributori e partner commerciali.',
		'blog'                 => 'Leggi gli articoli Ugolini Group su ingredienti, cucina, ricette e specialità italiane.',
		'faq'                  => 'Trova risposte alle domande frequenti su prodotti, ordini, spedizioni e assistenza Ugolini Group.',
		'contatti'             => 'Contatta Ugolini Group per informazioni sui prodotti, ordini e collaborazioni commerciali.',
		'supporto'             => 'Trova informazioni e assistenza per acquisti, spedizioni e prodotti Ugolini Group.',
		'privacy-policy'       => 'Leggi l’informativa sulla privacy e sul trattamento dei dati personali di Ugolini Group.',
		'cookie-policy'        => 'Scopri come Ugolini Group utilizza i cookie e gestisce le tue preferenze.',
		'termini-e-condizioni' => 'Consulta i termini e le condizioni di vendita e utilizzo del sito Ugolini Group.',
		'spedizioni-e-resi'     => 'Informazioni su spedizioni, consegne, recesso, resi e rimborsi per gli acquisti Ugolini Group.',
	);
	$image = get_theme_file_uri( 'assets/images/home-hero-ugolini.jpeg' );
	$url = '';
	$description = '';
	if ( is_front_page() ) {
		$url = home_url( '/' );
		$description = $descriptions['home'];
	} elseif ( is_page() ) {
		$page = get_queried_object();
		$url = is_page( 'shop' ) ? home_url( '/products/' ) : get_permalink( $page );
		$description = $descriptions[ $page->post_name ] ?? '';
		if ( is_page( 'events' ) && ( $event = ugolini_group_requested_event() ) ) {
			$url = ugolini_group_event_url( $event );
			$description = trim( $event['description'] ) ?: ( $event['detailTitle'] ?? $event['title'] );
			$image = ugolini_group_event_image_url( $event );
		} else {
			// The archive's editable introduction precedes dynamic event and news shortcodes.
			if ( is_page( 'events' ) ) $description = trim( $page->post_excerpt ) ?: ( ugolini_card_summary( $page ) ?: get_the_title( $page ) );
			$heroes = array( 'chi-siamo' => 'about/about-hero.jpg', 'galleria' => 'page-heroes/gallery-hero-caviar.jpg', 'events' => 'page-heroes/events.jpg', 'b2b' => 'page-heroes/b2b.jpg', 'blog' => 'page-heroes/blog.jpg', 'faq' => 'page-heroes/faq.jpg', 'contatti' => 'page-heroes/contact.jpg', 'supporto' => 'support/hero.jpg', 'shop' => 'collection-heroes/all.jpg' );
			if ( isset( $heroes[ $page->post_name ] ) ) $image = get_theme_file_uri( 'assets/images/' . $heroes[ $page->post_name ] );
		}
		if ( is_page( 'recensioni-verificate' ) ) {
			// Use the editable introduction instead of the filter controls or individual reviews.
			$description = ugolini_card_summary( $page ) ?: get_the_title( $page );
		}
		if ( ! $description && ! is_page( 'events' ) ) $description = $page->post_excerpt ?: $page->post_content;
	} elseif ( is_singular( array( 'post', 'ugolini_news' ) ) ) {
		$post = get_queried_object();
		$url = get_permalink( $post );
		$description = $post->post_excerpt ?: $post->post_content;
		if ( has_post_thumbnail( $post ) ) $image = get_the_post_thumbnail_url( $post, 'full' );
	} else {
		$term = get_queried_object();
		$url = get_term_link( $term );
		if ( is_wp_error( $url ) ) return;
		$description = term_description( $term );
		if ( ! $description ) $description = 'Scopri ' . $term->name . ' e le specialità selezionate da Ugolini Group.';
		if ( is_tax( 'sc_collection' ) ) {
			$path = 'assets/images/collection-heroes/' . $term->slug . '.jpg';
			if ( ugolini_wp_theme_media_exists( $path ) ) $image = get_theme_file_uri( $path );
		}
		echo '<link rel="canonical" href="' . esc_url( $url ) . '" />' . "\n";
	}
	$description = wp_trim_words( trim( wp_strip_all_tags( strip_shortcodes( $description ) ) ), 28, '…' );
	$title = wp_get_document_title();
	echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
	echo '<meta property="og:locale" content="' . esc_attr( get_locale() ) . '" />' . "\n";
	echo '<meta property="og:type" content="' . ( is_singular( array( 'post', 'ugolini_news' ) ) ? 'article' : 'website' ) . '" />' . "\n";
	echo '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '" />' . "\n";
	echo '<meta property="og:title" content="' . esc_attr( $title ) . '" />' . "\n";
	echo '<meta property="og:description" content="' . esc_attr( $description ) . '" />' . "\n";
	echo '<meta property="og:url" content="' . esc_url( $url ) . '" />' . "\n";
	echo '<meta property="og:image" content="' . esc_url( $image ) . '" />' . "\n";
	echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
	echo '<meta name="twitter:title" content="' . esc_attr( $title ) . '" />' . "\n";
	echo '<meta name="twitter:description" content="' . esc_attr( $description ) . '" />' . "\n";
	echo '<meta name="twitter:image" content="' . esc_url( $image ) . '" />' . "\n";
}, 20 );

function ugolini_group_cooking_suggestions_shortcode() {
	return ugolini_wp_fragment( 'product-' . get_queried_object_id() . '-ugolini_group_cooking_suggestions_shortcode' );
}
add_shortcode( 'ugolini_cooking_suggestions', 'ugolini_group_cooking_suggestions_shortcode' );

/** Recommend products from the same collection first, then fill any remaining places. */
function ugolini_group_related_products_shortcode() {
	if ( ! is_singular( 'sc_product' ) ) return '';
	static $rendered = false;
	if ( $rendered ) return '';
	$rendered = true;
	$product_id = get_queried_object_id();
	$terms = wp_get_post_terms( $product_id, 'sc_collection' );
	$term = is_array( $terms ) ? ( $terms[0] ?? null ) : null;
	$ids = array();
	if ( $term instanceof WP_Term ) {
		$ids = get_posts( array( 'post_type' => 'sc_product', 'post_status' => 'publish', 'posts_per_page' => 3, 'fields' => 'ids', 'orderby' => 'rand', 'post__not_in' => array( $product_id ), 'tax_query' => array( array( 'taxonomy' => 'sc_collection', 'field' => 'term_id', 'terms' => $term->term_id ) ) ) );
	}
	$needs_extra = count( $ids ) < 3;
	if ( $needs_extra ) {
		$extra = get_posts( array( 'post_type' => 'sc_product', 'post_status' => 'publish', 'posts_per_page' => 3 - count( $ids ), 'fields' => 'ids', 'orderby' => 'rand', 'post__not_in' => array_merge( array( $product_id ), $ids ) ) );
		$ids = array_merge( $ids, $extra );
	}
	if ( ! $ids ) return '';
	$title = $needs_extra ? 'Altre proposte' : 'Altre specialità ' . $term->name;
	$grid = ugolini_group_live_product_grid( '', $ids, true );
	$hero_path = 'assets/images/collection-heroes/' . ( $term instanceof WP_Term ? $term->slug : 'all' ) . '.jpg';
	if ( ! ugolini_wp_theme_media_exists( $hero_path ) ) $hero_path = 'assets/images/collection-heroes/all.jpg';
	$banner = '<div class="ugolini-related-collection-banner" aria-hidden="true" style="--ugolini-related-hero:url(\'' . esc_url( get_theme_file_uri( $hero_path ) ) . '\')"></div>';
	return $banner . '<section class="alignfull ugolini-section ugolini-related-products"><div class="ugolini-section-heading alignwide"><h2>' . esc_html( $title ) . '</h2><p class="ugolini-editorial-link"><a href="' . esc_url( home_url( '/products/' ) ) . '">Tutti i prodotti</a></p></div>' . $grid . '</section>';
}
add_shortcode( 'ugolini_related_products', 'ugolini_group_related_products_shortcode' );

/** Remove confirmed duplicate uploads from SureCart's rendered gallery. */
add_filter( 'render_block', static function( $html, $block ) {
	if ( ! is_singular( 'sc_product' ) || 'surecart/product-media' !== ( $block['blockName'] ?? '' ) ) return $html;
	$duplicates = array(
		265 => array( 403, 404, 405, 406, 407, 408, 409 ),
		267 => array( 403, 404, 405, 406, 407, 408, 409 ),
		268 => array( 403, 404, 405, 406, 407, 408, 409 ),
		269 => array( 403, 404, 405, 406, 407, 408, 409 ),
		270 => array( 411, 412, 413, 414, 416 ),
		276 => array( 403, 404, 405, 406, 407, 408, 409 ),
	);
	$remove = $duplicates[ get_queried_object_id() ] ?? array();
	if ( ! $remove || ! class_exists( 'DOMDocument' ) ) return $html;
	$dom = new DOMDocument();
	$previous = libxml_use_internal_errors( true );
	$loaded = $dom->loadHTML( '<?xml encoding="utf-8"?><div id="ugolini-gallery-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
	libxml_clear_errors();
	libxml_use_internal_errors( $previous );
	if ( ! $loaded ) return $html;
	$xpath = new DOMXPath( $dom );
	foreach ( $remove as $id ) {
		foreach ( $xpath->query( '//*[@data-wp-key="' . $id . '"]' ) as $node ) $node->parentNode->removeChild( $node );
	}
	foreach ( $xpath->query( '//*[@data-wp-context]' ) as $node ) {
		$context = json_decode( $node->getAttribute( 'data-wp-context' ), true );
		if ( ! is_array( $context ) || ! isset( $context['images'] ) ) continue;
		$context['images'] = array_values( array_filter( $context['images'], static fn( $image ) => ! in_array( is_array( $image ) ? ( $image['id'] ?? null ) : $image, $remove, true ) ) );
		$node->setAttribute( 'data-wp-context', wp_json_encode( $context ) );
	}
	$root = $dom->getElementById( 'ugolini-gallery-root' );
	if ( ! $root ) return $html;
	$output = '';
	foreach ( $root->childNodes as $child ) $output .= $dom->saveHTML( $child );
	return $output;
}, 20, 2 );

/** Share the canonical detail URL; Instagram receives a copied link because it has no web URL share dialog. */
function ugolini_group_share_markup( $url, $title ) {
	$assets = get_theme_file_uri( 'assets/images/social/' );
	$facebook = 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $url );
	$x = 'https://x.com/intent/tweet?url=' . rawurlencode( $url ) . '&text=' . rawurlencode( $title );
	$copy_icon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="8" y="8" width="13" height="13" rx="2"/><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/></svg>';
	return '<section class="ugolini-share" data-share data-share-url="' . esc_attr( $url ) . '" aria-label="Condividi questa pagina"><div class="ugolini-share__actions">'
		. '<button type="button" data-share-copy>' . $copy_icon . '<span data-share-copy-label aria-live="polite">Copia link</span></button>'
		. '<a href="https://www.instagram.com/" target="_blank" rel="noopener noreferrer" data-share-instagram aria-label="Copia il link e apri Instagram"><img src="' . esc_url( $assets . 'instagram.png' ) . '" alt=""><span>Instagram</span></a>'
		. '<a href="' . esc_url( $facebook ) . '" target="_blank" rel="noopener noreferrer" data-share-facebook><img src="' . esc_url( $assets . 'facebook.png' ) . '" alt=""><span>Facebook</span></a>'
		. '<a href="' . esc_url( $x ) . '" target="_blank" rel="noopener noreferrer" data-share-x><img src="' . esc_url( $assets . 'x.png' ) . '" alt=""><span>X</span></a>'
		. '</div></section>';
}

function ugolini_group_share_shortcode() {
	if ( ! is_singular( array( 'post', 'ugolini_news' ) ) ) return '';
	return ugolini_group_share_markup( get_permalink(), get_the_title() );
}
add_shortcode( 'ugolini_share', 'ugolini_group_share_shortcode' );

/** Render circular previous/next links so the first and last posts connect. */
function ugolini_group_post_navigation_shortcode() {
	if ( ! is_singular( array( 'post', 'ugolini_news' ) ) ) {
		return '';
	}

	$type     = get_post_type();
	$previous = get_next_post();
	$next     = get_previous_post();
	if ( ! $previous ) {
		$previous = get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'posts_per_page' => 1, 'post__not_in' => array( get_the_ID() ), 'orderby' => 'date', 'order' => 'ASC' ) )[0] ?? null;
	}
	if ( ! $next ) {
		$next = get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'posts_per_page' => 1, 'post__not_in' => array( get_the_ID() ), 'orderby' => 'date', 'order' => 'DESC' ) )[0] ?? null;
	}

	$link = static function ( $post, $label ) {
		return $post ? '<a href="' . esc_url( get_permalink( $post ) ) . '"><small>' . esc_html( $label ) . '</small><span>' . esc_html( get_the_title( $post ) ) . '</span></a>' : '<span></span>';
	};
	return '<nav class="ugolini-post-navigation alignwide" aria-label="' . esc_attr__( 'Navigazione articoli', 'ugolini-group' ) . '">' . $link( $previous, '← Articolo precedente' ) . $link( $next, 'Articolo successivo →' ) . '</nav>';
}
add_shortcode( 'ugolini_post_navigation', 'ugolini_group_post_navigation_shortcode' );

/** Render three recommendations without repeating the current article. */
function ugolini_group_related_posts_shortcode() {
	if ( ! is_singular( array( 'post', 'ugolini_news' ) ) ) {
		return '';
	}
	$query = new WP_Query(
		array(
			'post_type'           => get_post_type(),
			'post_status'         => 'publish',
			'posts_per_page'      => 3,
			'post__not_in'        => array( get_the_ID() ),
			'category__in'        => wp_get_post_categories( get_the_ID() ),
			'ignore_sticky_posts' => true,
		)
	);
	$posts = $query->posts;
	if ( count( $posts ) < 3 ) {
		$fallback = get_posts(
			array(
				'post_type'      => get_post_type(),
				'post_status'    => 'publish',
				'posts_per_page' => 3 - count( $posts ),
				'post__not_in'   => array_merge( array( get_the_ID() ), wp_list_pluck( $posts, 'ID' ) ),
			)
		);
		$query->posts      = array_merge( $posts, $fallback );
		$query->post_count = count( $query->posts );
	}
	if ( ! $query->have_posts() ) {
		return '';
	}
	$cards = '';
	while ( $query->have_posts() ) {
		$query->the_post();
		$cards .= '<article class="ugolini-related-card"><a href="' . esc_url( get_permalink() ) . '"><span class="ugolini-related-media">' . get_the_post_thumbnail( get_the_ID(), 'large', array( 'loading' => 'lazy' ) ) . '</span><span class="ugolini-related-copy"><strong>' . esc_html( get_the_title() ) . '</strong><small>' . esc_html( get_the_date() ) . '</small></span></a></article>';
	}
	wp_reset_postdata();

	return '<div class="ugolini-related-grid">' . $cards . '</div>';
}
add_shortcode( 'ugolini_related_posts', 'ugolini_group_related_posts_shortcode' );

/** Render compact collection links in the footer. */
function ugolini_group_collection_links_shortcode() {
	$terms = ugolini_group_get_collections();
	$links = '<ul class="ugolini-footer-collection-links"><li><a href="' . esc_url( home_url( '/products/' ) ) . '">' . esc_html__( 'Tutti i prodotti', 'ugolini-group' ) . '</a></li>';
	foreach ( $terms as $term ) {
		$link = get_term_link( $term );
		if ( ! is_wp_error( $link ) ) {
			$links .= '<li><a href="' . esc_url( $link ) . '">' . esc_html( $term->name ) . '</a></li>';
		}
	}

	return $links . '</ul>';
}
add_shortcode( 'ugolini_collection_links', 'ugolini_group_collection_links_shortcode' );

/** Return compact live-search results from the same public content as search.php. */
function ugolini_group_live_search( WP_REST_Request $request ) {
	$search = sanitize_text_field( (string) $request->get_param( 's' ) );
	$length = function_exists( 'mb_strlen' ) ? mb_strlen( $search ) : strlen( $search );
	if ( $length < 2 ) {
		return rest_ensure_response( array() );
	}

	$query = new WP_Query(
		array(
			'post_type'           => array( 'sc_product', 'post', 'page' ),
			'post_status'         => 'publish',
			's'                   => $search,
			'ugolini_title_ingredients_search' => true,
			'posts_per_page'      => 6,
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
		)
	);
	$labels = array( 'sc_product' => 'Prodotto', 'post' => 'Articolo', 'page' => 'Pagina' );
	$items  = array();
	foreach ( $query->posts as $post ) {
		$items[] = array(
			'title' => html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ),
			'url'   => get_permalink( $post ),
			'type'  => ugolini_wp_protected_product( $post->ID ) ? $labels['sc_product'] : ( $labels[ $post->post_type ] ?? 'Risultato' ),
		);
	}

	return rest_ensure_response( $items );
}

/** Match each word against titles, ingredients and current collection membership. */
function ugolini_group_title_ingredients_search( $search, $query ) {
	if ( ! $query->get( 'ugolini_title_ingredients_search' ) || ! $query->is_search() && ! $query->get( 's' ) ) {
		return $search;
	}

	global $wpdb;
	$terms = preg_split( '/\s+/', trim( (string) $query->get( 's' ) ) );
	$terms = array_values( array_filter( array_map( 'trim', $terms ) ) );
	if ( ! $terms ) {
		return $search;
	}

	$clauses = array();
	foreach ( $terms as $term ) {
		$like = '%' . $wpdb->esc_like( $term ) . '%';
		$ingredient_like = '%' . $wpdb->esc_like( '<summary>Ingredienti</summary>' ) . '%' . $wpdb->esc_like( '<p>' ) . $wpdb->esc_like( $term ) . '%';
		// Avoid duplicating products (and pagination counts) when several terms match.
		$matches = array(
			$wpdb->prepare( "{$wpdb->posts}.post_title LIKE %s", $like ),
			$wpdb->prepare( "({$wpdb->posts}.post_type = 'sc_product' AND {$wpdb->posts}.post_content LIKE %s)", $ingredient_like ),
			$wpdb->prepare(
				"({$wpdb->posts}.post_type = 'sc_product' AND EXISTS (
					SELECT 1 FROM {$wpdb->term_relationships} rel
					JOIN {$wpdb->term_taxonomy} tax ON tax.term_taxonomy_id = rel.term_taxonomy_id
					JOIN {$wpdb->terms} t ON t.term_id = tax.term_id
					WHERE rel.object_id = {$wpdb->posts}.ID AND tax.taxonomy = 'sc_collection'
					AND (t.name LIKE %s OR t.slug LIKE %s)
				))",
				$like, $like
			),
		);
		// Independent pages use the same collection mapping as the catalogue.
		foreach ( ugolini_group_native_beluga_products() as $id => $product ) {
			if ( false !== stripos( $product[1], $term ) || false !== stripos( $product[2], $term ) ) {
				$matches[] = $wpdb->prepare( "{$wpdb->posts}.ID = %d", $id );
			}
		}
		$clauses[] = '(' . implode( ' OR ', $matches ) . ')';
	}

	return ' AND ' . implode( ' AND ', $clauses );
}
add_filter( 'posts_search', 'ugolini_group_title_ingredients_search', 10, 2 );

/** Register the public, read-only endpoint used by the header search. */
function ugolini_group_register_live_search() {
	register_rest_route(
		'ugolini/v1',
		'/search',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'ugolini_group_live_search',
			'permission_callback' => '__return_true',
			'args'                => array( 's' => array( 'sanitize_callback' => 'sanitize_text_field' ) ),
		)
	);
}
add_action( 'rest_api_init', 'ugolini_group_register_live_search' );

/** Render live WordPress search in an accessible editorial overlay. */
function ugolini_group_search_overlay_shortcode() {
	return '<button class="ugolini-search-open" type="button" aria-expanded="false" aria-controls="ugolini-search-dialog">' . ugolini_group_icon( 'search' ) . '<span class="screen-reader-text">' . esc_html__( 'Apri ricerca', 'ugolini-group' ) . '</span></button>' .
		'<div id="ugolini-search-dialog" class="ugolini-search-dialog" role="dialog" aria-modal="true" aria-labelledby="ugolini-search-title" hidden><div class="ugolini-search-dialog-inner"><button class="ugolini-search-close" type="button">' . ugolini_group_icon( 'x' ) . '<span class="screen-reader-text">' . esc_html__( 'Chiudi ricerca', 'ugolini-group' ) . '</span></button><form action="' . esc_url( home_url( '/' ) ) . '" method="get" role="search" data-live-search data-search-endpoint="' . esc_url( rest_url( 'ugolini/v1/search' ) ) . '"><label id="ugolini-search-title" for="ugolini-search-input">' . esc_html__( 'Cerca prodotti, collezioni e ricette', 'ugolini-group' ) . '</label><div class="ugolini-search-row"><input id="ugolini-search-input" name="s" type="search" placeholder="' . esc_attr__( 'Cosa stai cercando?', 'ugolini-group' ) . '" autocomplete="off" aria-controls="ugolini-live-search-results"><button type="submit">' . ugolini_group_icon( 'search' ) . esc_html__( 'Cerca', 'ugolini-group' ) . '</button></div><div id="ugolini-live-search-results" class="ugolini-live-search" aria-live="polite" hidden></div></form></div></div>';
}
add_shortcode( 'ugolini_search_overlay', 'ugolini_group_search_overlay_shortcode' );

/** Include editorial content and SureCart products in the public site search. */
function ugolini_group_global_search( $query ) {
	if ( ! is_admin() && $query->is_main_query() && $query->is_search() ) {
		$query->set( 'post_type', array( 'post', 'page', 'sc_product' ) );
		// Match live search even for staff who can view archived SureCart products.
		$query->set( 'post_status', 'publish' );
		$query->set( 'ugolini_title_ingredients_search', true );
	}
}
add_action( 'pre_get_posts', 'ugolini_group_global_search' );

/** Keep the public search heading Italian even when WordPress uses another admin locale. */
function ugolini_group_search_heading( $block_content ) {
	if ( is_admin() || ! is_search() ) {
		return $block_content;
	}

	return '<h1 class="wp-block-query-title alignwide">' . esc_html__( 'Risultati di ricerca per:', 'ugolini-group' ) . ' <span>“' . esc_html( get_search_query() ) . '”</span></h1>';
}
add_filter( 'render_block_core/query-title', 'ugolini_group_search_heading' );

/** Header account/cart links share the same Lucide visual language. */
function ugolini_group_header_commerce_shortcode() {
	$account = '<a class="ugolini-header-icon" href="' . esc_url( home_url( '/customer-dashboard/' ) ) . '" aria-label="' . esc_attr__( 'Account', 'ugolini-group' ) . '">' . ugolini_group_icon( 'user' ) . '</a>';
	$cart = shortcode_exists( 'sc_cart_menu_icon' )
		? '<span class="ugolini-surecart-cart">' . do_shortcode( '[sc_cart_menu_icon cart_icon="shopping-bag" cart_menu_always_shown=1]' ) . '</span>'
		: '<a class="ugolini-header-icon" href="' . esc_url( home_url( '/checkout/' ) ) . '" aria-label="' . esc_attr__( 'Carrello', 'ugolini-group' ) . '">' . ugolini_group_icon( 'shopping-bag' ) . '</a>';
	return $account . $cart;
}
add_shortcode( 'ugolini_header_commerce', 'ugolini_group_header_commerce_shortcode' );

/**
 * Render only business-approved reviews supplied by a site-level integration.
 * An empty array deliberately produces no production markup.
 */
function ugolini_group_verified_reviews_shortcode() {
	$reviews = apply_filters( 'ugolini_group_verified_reviews', array() );
	if ( ! is_array( $reviews ) || ! $reviews ) {
		return '';
	}

	$items = '';
	foreach ( $reviews as $review ) {
		if ( empty( $review['quote'] ) || empty( $review['name'] ) || empty( $review['source'] ) ) {
			continue;
		}
		$items .= '<figure class="ugolini-review-card"><blockquote>' . esc_html( $review['quote'] ) . '</blockquote><figcaption><strong>' . esc_html( $review['name'] ) . '</strong><span>' . esc_html( $review['source'] ) . '</span></figcaption></figure>';
	}

	return $items ? '<div class="ugolini-review-track" aria-label="' . esc_attr__( 'Recensioni verificate', 'ugolini-group' ) . '">' . $items . '</div>' : '';
}
add_shortcode( 'ugolini_verified_reviews', 'ugolini_group_verified_reviews_shortcode' );

/** Route the three Beluga products to their matching purchase or contact destination. */
function ugolini_group_amazon_beluga_products() {
	return array(
		'caviale-beluga-huso-huso'          => '2f123339-7b5e-4cd9-961e-b4d96881cce4',
		'caviale-beluga-huso-huso-blue-tin' => 'cc7de64a-8a13-4f5a-a8e6-59e780379d77',
		'caviale-beluga-100-huso-huso'      => 'e8a47512-13ff-4e35-8a1c-a6b0afe13de5',
	);
}

function ugolini_group_is_amazon_beluga_page() {
	return is_singular( 'sc_product' ) && array_key_exists( get_post_field( 'post_name', get_queried_object_id() ), ugolini_group_amazon_beluga_products() );
}

// A sold-out radio can still be selected to inspect its price. SureCart
// retains its stock state and disables both purchase actions independently.
add_filter( 'render_block_surecart/product-variant-pill', function ( $html ) {
	return str_replace( 'data-wp-bind--aria-disabled="state.isOptionUnavailable"', '', $html );
} );

add_filter( 'render_block_surecart/product-variant-pills', function ( $html ) {
	if ( ! ugolini_group_is_amazon_beluga_page() ) return $html;
	$slug = get_post_field( 'post_name', get_queried_object_id() );
	if ( 'caviale-beluga-100-huso-huso' === $slug ) return '';
	$grams = 'caviale-beluga-huso-huso-blue-tin' === $slug ? 1000 : 50;
	return '<div class="wp-block-surecart-product-variant-pills ugolini-amazon-variants"><span class="sc-form-label">Peso</span><div class="sc-pill-option__wrapper" role="radiogroup" aria-label="Peso"><button type="button" role="radio" aria-checked="true" class="sc-pill-option__button ugolini-amazon-variant sc-pill-option__button--selected">' . esc_html( $grams . ' gr' ) . '</button></div></div>';
}, 10 );

add_filter( 'render_block_surecart/product-buy-buttons', function ( $html ) {
	if ( ! ugolini_group_is_amazon_beluga_page() ) return $html;
	$slug = get_post_field( 'post_name', get_queried_object_id() );
	$purchases = array(
		'caviale-beluga-huso-huso'          => array( 'https://www.amazon.it/Caviale-Beluga-Huso-50/dp/B0BHF58598/ref=ast_sto_dp_puis', 'Acquista su Amazon' ),
		'caviale-beluga-100-huso-huso'      => array( 'https://luxureat.it/products/caviale-beluga-100-huso-huso', 'Acquista su LuxurEat' ),
		'caviale-beluga-huso-huso-blue-tin' => array( 'mailto:info@ugolinigroup.com?subject=Caviale%20Beluga%20Huso%20Huso%20Blue%20Tin', 'Contattaci per acquistare' ),
	);
	return '<div class="wp-block-surecart-product-buy-buttons ugolini-amazon-buy-buttons"><a class="wp-block-button__link wp-element-button ugolini-amazon-buy" data-amazon-grams="0" href="' . esc_url( $purchases[ $slug ][0] ) . '" rel="noopener noreferrer">' . esc_html( $purchases[ $slug ][1] ) . '</a></div>';
}, 10 );

add_filter( 'render_block_surecart/product-quantity', function ( $html ) {
	return ugolini_group_is_amazon_beluga_page() ? '' : $html;
}, 10 );

// Translators can replace the text node that SureCart updates on each selection.
// Protect only bound amounts before translation starts. Keep adjacent labels localizable.
function ugolini_group_preserve_price_binding( $html ) {
	$tags = new WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag() ) {
		if ( ! in_array( $tags->get_attribute( 'data-wp-text' ), array( 'state.selectedDisplayAmount', 'context.selectedPrice.scratch_display_amount' ), true ) ) continue;
		$tags->add_class( 'notranslate' );
		$tags->set_attribute( 'translate', 'no' );
	}
	return $tags->get_updated_html();
}
add_filter( 'render_block_surecart/product-selected-price-amount', 'ugolini_group_preserve_price_binding' );
add_filter( 'render_block_surecart/product-selected-price-scratch-amount', 'ugolini_group_preserve_price_binding' );

add_filter( 'render_block_surecart/product-page', function ( $html ) {
	if ( ! ugolini_group_is_amazon_beluga_page() ) return $html;
	return str_replace( 'I pagamenti sono gestiti tramite SureCart.', 'L’acquisto avviene tramite il collegamento indicato.', $html );
}, 20 );

/** An existing SureCart cart must not be able to finalize a Beluga purchase. */
add_filter( 'surecart/checkout/validate', function ( $errors, $args, $request ) {
	if ( ! class_exists( '\\SureCart\\Models\\Checkout' ) ) return $errors;
	$checkout_id = (string) $request->get_param( 'id' );
	if ( ! $checkout_id ) return $errors;
	$checkout = \SureCart\Models\Checkout::with( array( 'line_items.price' ) )->find( $checkout_id );
	if ( is_wp_error( $checkout ) || empty( $checkout->line_items->data ) ) return $errors;
	$blocked_ids = array_values( ugolini_group_amazon_beluga_products() );
	foreach ( $checkout->line_items->data as $item ) {
		$product_id = $item->price->product_id ?? $item->product_id ?? '';
		if ( in_array( (string) $product_id, $blocked_ids, true ) ) {
			$errors->add( 'ugolini_amazon_beluga', 'Questo caviale non è acquistabile tramite questo carrello. Rimuovilo per completare gli altri acquisti.' );
			break;
		}
	}
	return $errors;
}, 10, 3 );

/** Reject saved non-Italian shipping addresses during SureCart checkout finalization. */
add_filter( 'surecart/checkout/validate', function ( $errors, $args ) {
	$shipping_address = $args['shipping_address'] ?? array();
	$country = is_array( $shipping_address ) ? strtoupper( (string) ( $shipping_address['country'] ?? '' ) ) : '';
	if ( $country && 'IT' !== $country ) {
		$errors->add( 'ugolini_shipping_country', 'La spedizione online è disponibile solo in Italia. Contattaci per altre destinazioni.' );
	}
	return $errors;
}, 10, 2 );

/** Prioritize the payment options offered in the Stripe Payment Element. */
add_action( 'wp_enqueue_scripts', function () {
	if ( is_page( array_keys( ugolini_group_native_beluga_products() ) ) ) return;
	wp_enqueue_script( 'wp-hooks' );
	wp_add_inline_script(
		'wp-hooks',
		"wp.hooks.addFilter('surecart_stripe_payment_element_payment_method_order', 'ugolini-group/payment-method-order', function () { return ['card', 'satispay', 'revolut_pay', 'alipay']; });"
	);
} );

/** Use the current theme scripts, including when an older plugin supplies a catalogue URL. */
add_filter( 'script_loader_src', function ( $src, $handle ) {
	$file = array( 'ugolini-group-interactions' => 'theme.js', 'ugolini-group-catalogue-parity' => 'catalogue-parity.js', 'ugolini-group-chat' => 'tawk-chat.js' )[ $handle ] ?? '';
	if ( ! $file ) return $src;
	return add_query_arg( 'ver', (string) filemtime( get_theme_file_path( 'assets/js/' . $file ) ), get_theme_file_uri( 'assets/js/' . $file ) );
}, 1000, 2 );

/** Independent WordPress pages manage their own purchasing terms. */
function ugolini_group_native_beluga_products() {
	return array(
		651 => array( 'caviale-beluga-huso-huso', 'caviareat', 'CaviarEat' ),
		653 => array( 'caviale-beluga-huso-huso-blue-tin', 'caviareat', 'CaviarEat' ),
		655 => array( 'caviale-beluga-100-huso-huso', 'luxureat', 'LuxurEat' ),
	);
}

function ugolini_group_native_beluga_pages( $collection = '' ) {
	$products = ugolini_group_native_beluga_products();
	$pages = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'include' => array_keys( $products ), 'numberposts' => -1, 'orderby' => 'menu_order title', 'order' => 'ASC' ) );
	return array_values( array_filter( $pages, static function ( $page ) use ( $products, $collection ) {
		return ! $collection || 'caviale-e-mare' === $collection || $products[ $page->ID ][1] === $collection;
	} ) );
}

/** Reuse the WordPress testimonials and CaviarEat closing panel on the independent pages. */
function ugolini_group_native_product_outro( $html, $block, $instance ) {
	if ( is_admin() || ! is_page( array_keys( ugolini_group_native_beluga_products() ) ) || (int) ( $instance->context['postId'] ?? 0 ) !== get_queried_object_id() ) return $html;
	return $html . do_blocks( '<!-- wp:block {"ref":944} /--><!-- wp:block {"ref":2947} /-->' );
}
add_filter( 'render_block_core/post-content', 'ugolini_group_native_product_outro', 20, 3 );

// The native pages keep the former /products/ URLs without loading a commerce product.
add_filter( 'request', static function ( $query ) {
	$path = trim( wp_parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' );
	foreach ( ugolini_group_native_beluga_products() as $id => $product ) {
		if ( 'products/' . $product[0] === $path && 'publish' === get_post_status( $id ) ) return array( 'page_id' => $id, 'post_type' => 'page' );
	}
	return $query;
}, 100 );

// Keep the familiar header links without instantiating the remote cart on enquiry pages.
add_filter( 'pre_do_shortcode_tag', static function ( $output, $tag ) {
	if ( 'ugolini_header_commerce' !== $tag || ! is_page( array_keys( ugolini_group_native_beluga_products() ) ) ) return $output;
	return '<a class="ugolini-header-icon" href="' . esc_url( home_url( '/customer-dashboard/' ) ) . '" aria-label="Account">' . ugolini_group_icon( 'user' ) . '</a><a class="ugolini-header-icon" href="' . esc_url( home_url( '/checkout/' ) ) . '" aria-label="Carrello">' . ugolini_group_icon( 'shopping-bag' ) . '</a>';
}, 10, 2 );

add_filter( 'pre_render_block', static function ( $output, $block ) {
	return is_page( array_keys( ugolini_group_native_beluga_products() ) ) && str_starts_with( $block['blockName'] ?? '', 'surecart/' ) ? '' : $output;
}, 5, 2 );

function ugolini_group_native_beluga_assets() {
	if ( ! is_page( array_keys( ugolini_group_native_beluga_products() ) ) ) return;
	$styles = wp_styles();
	foreach ( $styles->queue as $handle ) {
		if ( preg_match( '/surecart|stripe/i', $handle . ' ' . ( $styles->registered[ $handle ]->src ?? '' ) ) ) wp_dequeue_style( $handle );
	}
	$scripts = wp_scripts();
	foreach ( $scripts->queue as $handle ) {
		if ( preg_match( '/surecart|stripe/i', $handle . ' ' . ( $scripts->registered[ $handle ]->src ?? '' ) ) ) wp_dequeue_script( $handle );
	}
	$modules = wp_script_modules();
	if ( method_exists( $modules, 'get_queue' ) ) {
		foreach ( $modules->get_queue() as $id ) {
			if ( preg_match( '/surecart|stripe/i', $id ) ) wp_dequeue_script_module( $id );
		}
	}
}
add_action( 'wp_enqueue_scripts', 'ugolini_group_native_beluga_assets', PHP_INT_MAX );
add_action( 'wp_head', 'ugolini_group_native_beluga_assets', 7 );
add_action( 'wp_footer', 'ugolini_group_native_beluga_assets', 0 );

// Suppress the commerce catalogue discovery link on the three independent pages.
add_filter( 'pre_option_surecart_agent_catalog_enabled', static function ( $value ) {
	return is_page( array_keys( ugolini_group_native_beluga_products() ) ) ? 0 : $value;
} );

// Fail closed if a later plugin tries to contact a payment service on these pages.
add_filter( 'pre_http_request', static function ( $response, $args, $url ) {
	if ( ! preg_match( '/surecart|stripe/i', wp_parse_url( $url, PHP_URL_HOST ) ?? '' ) ) return $response;
	$path = trim( wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' );
	foreach ( ugolini_group_native_beluga_products() as $product ) {
		if ( 'products/' . $product[0] === $path ) return new WP_Error( 'ugolini_independent_product', 'Payment services are disabled for this WordPress product page.' );
	}
	return $response;
}, 0, 3 );
require_once __DIR__ . '/inc/wordpress-content.php';
