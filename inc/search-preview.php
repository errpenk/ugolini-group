<?php
/** Ranking and text selection for the public WordPress search and article cards. */
defined( 'ABSPATH' ) || exit;

/** Group products before pagination and before the live search's six-result limit. */
function ugolini_search_order( $order, $query ) {
	if ( ! $query->get( 'ugolini_title_ingredients_search' ) ) return $order;

	global $wpdb;
	$ids = implode( ',', array_map( 'intval', array_keys( ugolini_group_native_beluga_products() ) ) );
	$product = "{$wpdb->posts}.post_type = 'sc_product'";
	if ( $ids ) $product .= " OR {$wpdb->posts}.ID IN ($ids)";
	$rank = "CASE WHEN $product THEN 0 ELSE 1 END";
	return $rank . ( $order ? ', ' . $order : '' ) . ", {$wpdb->posts}.ID DESC";
}
add_filter( 'posts_orderby', 'ugolini_search_order', 20, 2 );

/** Extract paragraphs without rendering interactive forms, galleries or other queries. */
function ugolini_preview_paragraphs( $post ) {
	$html = $post->post_content;
	if ( 'page' === $post->post_type && str_contains( $html, '<!-- wp:pattern ' ) && function_exists( 'resolve_pattern_blocks' ) ) {
		$html = serialize_blocks( resolve_pattern_blocks( parse_blocks( $html ) ) );
	}
	if ( ! trim( $html ) ) return array();
	if ( ! str_contains( $html, '<' ) ) return preg_split( '/\R+/u', $html );
	if ( ! class_exists( 'DOMDocument' ) ) return array();

	$dom = new DOMDocument();
	$html = preg_replace( '~<br\s*/?>~i', "\n", $html );
	$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
	$xpath = new DOMXPath( $dom );
	if ( ugolini_wp_protected_product( $post->ID ) ) {
		// Only read the introduction. Prices and contact controls can change independently.
		$path = '//*[contains(@class,"preview-product-summary")]/p[not(contains(@class,"price") or contains(@class,"meta") or contains(@class,"purchase") or contains(@class,"note") or .//button)]';
	} elseif ( 'sc_product' === $post->post_type && $dom->getElementsByTagName( 'details' )->length ) {
		$path = '//details[summary[normalize-space(.)="Descrizione"]]//p';
		// Older products put a descriptive headline in the first accordion instead.
		if ( ! $xpath->query( $path )->length ) {
			$path = '(//details)[1][string-length(normalize-space(summary)) > 30]//p';
		}
	} else {
		$path = '//*[contains(@class,"ugolini-page-hero-content")]/p[not(contains(@class,"ugolini-eyebrow"))]';
		if ( ! $xpath->query( $path )->length ) {
			$path = '//p[not(ancestor::form or ancestor::nav or ancestor::figure or ancestor::footer or ancestor::aside or ancestor::details or .//button or .//select or contains(@class,"eyebrow") or contains(@class,"price") or contains(@class,"byline"))]';
		}
	}
	$paragraphs = array();
	foreach ( $xpath->query( $path ) as $node ) {
		if ( $node->firstChild && 'strong' === $node->firstChild->nodeName && str_starts_with( $node->firstChild->nextSibling->textContent ?? '', "\n" ) ) {
			$paragraphs[] = substr( $node->textContent, strlen( $node->firstChild->textContent ) );
		} else {
			$paragraphs[] = $node->textContent;
		}
	}
	return $paragraphs;
}

/** Use one informative sentence. Avoid fragments, headings, bylines and action labels. */
function ugolini_card_summary( $post ) {
	$paragraphs = ugolini_preview_paragraphs( $post );
	$manual = trim( wp_strip_all_tags( $post->post_excerpt ) );
	if ( $manual ) {
		$manual = html_entity_decode( $manual, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		// The shop's short field may be a headline or a translation. Prefer its current description.
		if ( 'sc_product' === $post->post_type || ugolini_wp_protected_product( $post->ID ) ) $paragraphs[] = $manual;
		else array_unshift( $paragraphs, $manual );
	}
	$title = html_entity_decode( $post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$fallback = '';
	foreach ( $paragraphs as $paragraph ) {
		$text = trim( preg_replace( '/[\s\p{Z}]+/u', ' ', strip_shortcodes( $paragraph ) ) );
		if ( ! $text || ! strcasecmp( $text, $title ) || mb_strlen( $text ) < 15 ) continue;
		if ( preg_match( '~^(?:Di .{1,80}[·•|]|Prezzo\b|(?:€|Da )?\d+[,.]\d+\s*€|←|https?://)|(?:@|\[.+?\]|\.{3}$|…$)~iu', $text ) ) continue;
		if ( preg_match( '/ [-–—] /u', $text ) && ( ! preg_match( '/[.!?]$/u', $text ) || ( 'sc_product' === $post->post_type && str_contains( $text, ':' ) ) ) ) continue;
		if ( ! $fallback ) $fallback = $text;
		$sentences = preg_split( '/(?<=[.!?])\s+(?=[\p{Lu}«“])/u', $text );
		foreach ( $sentences as $sentence ) {
			if ( mb_strlen( $sentence ) < 40 || ! preg_match( '/[.!?][»”]?$/u', $sentence ) ) continue;
			return wp_trim_words( $sentence, 40, '…' );
		}
	}
	return wp_trim_words( $fallback, 32, '…' );
}

function ugolini_search_excerpt( $excerpt, $post ) {
	if ( is_admin() || ! is_search() || ! $post instanceof WP_Post || post_password_required( $post ) ) return $excerpt;
	if ( ! in_array( $post->post_type, array( 'sc_product', 'page', 'post' ), true ) ) return $excerpt;
	return ugolini_card_summary( $post );
}
add_filter( 'get_the_excerpt', 'ugolini_search_excerpt', 30, 2 );
