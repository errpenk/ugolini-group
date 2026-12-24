<?php
/** Product structured data for SureCart and the independent WordPress shop pages. */
defined( 'ABSPATH' ) || exit;

/** Use the same published collection as the storefront when no explicit brand was synced. */
function ugolini_schema_brand( $id ) {
	$terms = get_the_terms( $id, 'sc_collection' );
	if ( ! is_array( $terms ) ) return null;
	$brands = array_values( array_filter( $terms, 'ugolini_is_brand_collection' ) );
	if ( count( $brands ) !== 1 ) return null;
	return array( '@type' => 'Brand', 'name' => html_entity_decode( $brands[0]->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
}

/** Read the published policy, including referenced WordPress patterns. Never assume a deadline. */
function ugolini_schema_terms() {
	$page = get_page_by_path( 'spedizioni-e-resi' );
	if ( ! $page || 'publish' !== $page->post_status || $page->post_password ) return array();
	do_action( 'litespeed_tag_add_post', $page->ID );
	$html = $page->post_content;
	if ( str_contains( $html, '<!-- wp:pattern ' ) ) {
		$html = serialize_blocks( resolve_pattern_blocks( parse_blocks( $html ) ) );
	}
	$text = html_entity_decode( wp_strip_all_tags( str_replace( '<', ' <', $html ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = trim( preg_replace( '/[\s\p{Z}]+/u', ' ', $text ) );
	return array( 'url' => get_permalink( $page ), 'text' => $text, 'deliveryTime' => ugolini_schema_delivery_time( $text ) );
}

/** Read explicitly stated day ranges only. No estimates from unrelated products or storage instructions. */
function ugolini_schema_delivery_time( $text ) {
	$time = array();
	foreach ( array( 'handlingTime' => 'preparazione', 'transitTime' => 'transito|trasporto' ) as $key => $label ) {
		if ( ! preg_match( '/\b(?:' . $label . ')\s*:?\s*(\d+)(?:\s*[-–]\s*(\d+))?\s+giorn[oi]\b/iu', $text, $match ) ) continue;
		$min = (int) $match[1];
		$max = (int) ( $match[2] ?? $min );
		if ( $max >= $min ) $time[ $key ] = array( '@type' => 'QuantitativeValue', 'minValue' => $min, 'maxValue' => $max, 'unitCode' => 'DAY' );
	}
	return $time ? array( '@type' => 'ShippingDeliveryTime' ) + $time : null;
}

function ugolini_schema_return_policy( $terms, $country ) {
	$text = $terms['text'] ?? '';
	if ( ! preg_match( '/\brecesso entro (\d+) giorni\b/iu', $text, $match ) || ! (int) $match[1] ) return null;
	$policy = array(
		'@type'                    => 'MerchantReturnPolicy',
		'applicableCountry'        => $country,
		'returnPolicyCategory'     => 'https://schema.org/MerchantReturnFiniteReturnWindow',
		'merchantReturnDays'       => (int) $match[1],
		'merchantReturnLink'       => $terms['url'],
		'itemCondition'            => 'https://schema.org/NewCondition',
	);
	if ( preg_match( '/spese (?:dirette )?di restituzione (?:sono )?a carico del cliente/iu', $text ) ) {
		$policy['returnFees'] = 'https://schema.org/ReturnFeesCustomerResponsibility';
	}
	if ( preg_match( '/restituisci .{0,90}indirizzo/iu', $text ) ) $policy['returnMethod'] = 'https://schema.org/ReturnByMail';
	// Keep the conditions on fresh or opened goods with the policy, not a blanket food exclusion.
	if ( preg_match( '/Eccezioni per prodotti [^.]+\. [^.]+\./iu', $text, $exceptions ) ) {
		$policy['description'] = $exceptions[0];
	}
	return $policy;
}

// Invalidate both the short-lived rate cache and affected HTML after a store settings edit.
add_filter( 'rest_request_after_callbacks', static function ( $response, $handler, $request ) {
	if ( in_array( $request->get_method(), array( 'POST', 'PUT', 'PATCH', 'DELETE' ), true )
		&& preg_match( '~^/surecart/v1/shipping_(?:rates|profiles|zones|protocol|methods)(?:/|$)~', $request->get_route() )
		&& ! is_wp_error( $response ) && current_user_can( 'manage_sc_shop_settings' ) ) {
		delete_transient( 'ugolini_schema_shipping_rates' );
		do_action( 'litespeed_purge', 'ugolini_shipping' );
	}
	return $response;
}, 10, 3 );

/** One shared read of the store's nationwide shipping zone, never a request per variant. */
function ugolini_schema_shipping_rates() {
	do_action( 'litespeed_tag_add', 'ugolini_shipping' );
	$key = 'ugolini_schema_shipping_rates';
	$cached = get_transient( $key );
	if ( is_array( $cached ) ) return $cached;
	try {
		if ( ! class_exists( '\SureCart\Models\ShippingZone' ) || false === ( \SureCart::account()->shipping_protocol->shipping_enabled ?? null ) ) return array();
		$zones = \SureCart\Models\ShippingZone::get();
		if ( ! is_array( $zones ) ) return array();
		$ids = array();
		foreach ( $zones as $zone ) {
			foreach ( $zone->territories ?? array() as $territory ) {
				$territory = (array) $territory;
				if ( 'IT' === strtoupper( $territory['country'] ?? '' ) && empty( $territory['states'] ) && empty( $zone->postal_codes ) ) {
					$ids[] = $zone->id;
				}
			}
		}
		// Avoid combining incompatible profiles if the shop switches to multiple zones.
		if ( count( $ids ) !== 1 ) return array();
		$rates = \SureCart\Models\ShippingRate::where( array( 'shipping_zone_ids' => $ids ) )->get();
		if ( ! is_array( $rates ) ) return array();
		$rows = array();
		foreach ( $rates as $rate ) {
			$row = (array) $rate->calculatable;
			if ( ! is_numeric( $row['amount'] ?? null ) || empty( $row['currency'] ) ) continue;
			$row['type'] = $rate->calculatable_type;
			$row['currency'] = strtoupper( $row['currency'] );
			$row['cost'] = \SureCart\Support\Currency::maybeConvertAmount( $row['amount'], strtolower( $row['currency'] ) );
			foreach ( array( 'min_amount', 'max_amount' ) as $field ) {
				if ( isset( $row[ $field ] ) ) $row[ $field ] = \SureCart\Support\Currency::maybeConvertAmount( $row[ $field ], strtolower( $row['currency'] ) );
			}
			$rows[] = $row;
		}
		if ( $rows ) set_transient( $key, $rows, 5 * MINUTE_IN_SECONDS );
		return $rows;
	} catch ( Throwable $error ) {
		// Do not take a product page offline if the shipping API is unavailable.
		return array();
	}
}

function ugolini_schema_grams( $weight, $unit ) {
	$factor = array( 'g' => 1, 'kg' => 1000, 'lb' => 453.59237, 'oz' => 28.349523125 );
	return is_numeric( $weight ) && isset( $factor[ $unit ] ) ? $weight * $factor[ $unit ] : null;
}

/** Rate for a single unit. Do not treat a cart minimum as unconditional free delivery. */
function ugolini_schema_shipping( $offer, $rates, $grams, $terms ) {
	if ( ! is_numeric( $offer['price'] ?? null ) || empty( $offer['priceCurrency'] ) ) return null;
	$costs = array();
	foreach ( $rates as $rate ) {
		if ( $offer['priceCurrency'] !== $rate['currency'] ) continue;
		switch ( $rate['type'] ) {
			case 'amount':
				if ( $offer['price'] < ( $rate['min_amount'] ?? 0 ) || $offer['price'] > ( $rate['max_amount'] ?? INF ) ) continue 2;
				break;
			case 'weight':
				$unit = $rate['weight_unit'] ?? '';
				$min = ugolini_schema_grams( $rate['min_weight'] ?? 0, $unit );
				$max = ugolini_schema_grams( $rate['max_weight'] ?? INF, $unit );
				if ( null === $grams || null === $min || null === $max || $grams < $min || $grams > $max ) continue 2;
				break;
			case 'flat':
				break;
			default:
				continue 2;
		}
		$costs[ $rate['type'] ][] = $rate['cost'];
	}
	$matched = $costs['amount'] ?? $costs['weight'] ?? $costs['flat'] ?? array();
	if ( ! $matched ) return null;
	$details = array(
		'@type'               => 'OfferShippingDetails',
		'shippingDestination' => array( '@type' => 'DefinedRegion', 'addressCountry' => 'IT' ),
		'shippingRate'        => array( '@type' => 'MonetaryAmount', 'currency' => $offer['priceCurrency'], 'value' => min( $matched ) ),
	);
	if ( ! empty( $terms['url'] ) ) $details['shippingSettingsLink'] = $terms['url'];
	if ( ! empty( $terms['deliveryTime'] ) ) $details['deliveryTime'] = $terms['deliveryTime'];
	return $details;
}

/** Keep SureCart's own offers, reviews, identifiers, and variant URLs intact. */
function ugolini_group_product_schema( $schema, $builder = null, $product = null ) {
	if ( ! is_singular( 'sc_product' ) || ! in_array( $schema['@type'] ?? '', array( 'Product', 'ProductGroup' ), true ) ) return $schema;
	$id = get_queried_object_id();
	$product = $product ?: sc_get_product();
	if ( empty( $schema['brand'] ) ) {
		$brand = ugolini_schema_brand( $id );
		if ( $brand ) $schema['brand'] = $brand;
	}
	if ( empty( $schema['description'] ) ) $schema['description'] = ugolini_card_summary( get_post( $id ) );
	if ( empty( $schema['hasVariant'] ) && empty( $schema['offers'] ) ) return $schema;

	$terms = ugolini_schema_terms();
	$policy = ugolini_schema_return_policy( $terms, 'IT' );
	$rates = ugolini_schema_shipping_rates();
	$variants = array();
	foreach ( $product->variants->data ?? array() as $variant ) $variants[ $variant->id ] = $variant;
	$items = $schema['hasVariant'] ?? array( $schema );
	foreach ( $items as &$item ) {
		foreach ( array( 'description', 'brand' ) as $field ) {
			if ( empty( $item[ $field ] ) && ! empty( $schema[ $field ] ) ) $item[ $field ] = $schema[ $field ];
		}
		if ( empty( $item['offers'] ) ) continue;
		$variant_id = explode( '#variant-', $item['@id'] ?? '', 2 )[1] ?? '';
		$variant = $variants[ $variant_id ] ?? null;
		$owner = isset( $variant->weight ) ? $variant : $product;
		$grams = ugolini_schema_grams( $owner->weight ?? null, $owner->weight_unit ?? '' );
		$single = isset( $item['offers']['@type'] );
		$offers = $single ? array( $item['offers'] ) : $item['offers'];
		foreach ( $offers as &$offer ) {
			if ( 'Offer' !== ( $offer['@type'] ?? '' ) ) continue;
			if ( $policy && empty( $offer['hasMerchantReturnPolicy'] ) ) $offer['hasMerchantReturnPolicy'] = $policy;
			if ( empty( $offer['shippingDetails'] ) && ( $variant->shipping_enabled ?? $product->shipping_enabled ?? true ) ) {
				$shipping = ugolini_schema_shipping( $offer, $rates, $grams, $terms );
				if ( $shipping ) $offer['shippingDetails'] = $shipping;
			}
		}
		unset( $offer );
		$item['offers'] = $single ? $offers[0] : $offers;
	}
	unset( $item );
	if ( isset( $schema['hasVariant'] ) ) $schema['hasVariant'] = $items;
	else $schema = $items[0];
	return $schema;
}
add_filter( 'surecart/product/json_schema', 'ugolini_group_product_schema', 90, 3 );

/** Only parse explicitly priced euro amounts in the published purchase block. */
function ugolini_schema_euros( $text ) {
	if ( ! preg_match( '/^\s*(\d{1,3}(?:\.\d{3})*|\d+)(?:,(\d{2}))?\s*€(?:\s|$)/u', $text, $match ) ) return null;
	$amount = (float) ( str_replace( '.', '', $match[1] ) . '.' . ( $match[2] ?? '00' ) );
	return $amount > 0 ? $amount : null;
}

function ugolini_schema_format_grams( $text ) {
	if ( ! preg_match( '/(?:^|\s)(\d+(?:,\d+)?)\s*(kg|g|gr)\b/iu', $text, $match ) ) return null;
	return ugolini_schema_grams( str_replace( ',', '.', $match[1] ), 'kg' === strtolower( $match[2] ) ? 'kg' : 'g' );
}

/** Read the independent page's prices and use the store tariffs for email orders. */
function ugolini_native_product_schema( $page ) {
	if ( ! class_exists( 'DOMDocument' ) || ! $page->post_content ) return array();
	$dom = new DOMDocument();
	$dom->loadHTML( '<?xml encoding="utf-8"?>' . $page->post_content, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
	$xpath = new DOMXPath( $dom );
	$summary = $xpath->query( '//*[contains(@class,"preview-product-summary")]' )->item( 0 );
	if ( ! $summary || ! $xpath->query( './/a[starts-with(@href,"mailto:")]', $summary )->length ) return array();

	$url = get_permalink( $page );
	$label = $xpath->query( './p[contains(@class,"preview-product-price")]', $summary )->item( 0 )->textContent ?? '';
	$offers = array();
	foreach ( $xpath->query( './table/tbody/tr', $summary ) as $row ) {
		$size = trim( $xpath->query( './th', $row )->item( 0 )->textContent ?? '' );
		$price = ugolini_schema_euros( $xpath->query( './td', $row )->item( 0 )->textContent ?? '' );
		if ( ! $size || ! $price ) continue;
		$offers[] = array( '@type' => 'Offer', 'name' => $size, 'url' => $url, 'price' => $price, 'priceCurrency' => 'EUR' );
	}
	if ( ! $offers ) {
		$price = ugolini_schema_euros( $label );
		if ( ! $price ) return array();
		$offers[] = array( '@type' => 'Offer', 'url' => $url, 'price' => $price, 'priceCurrency' => 'EUR' );
	}
	$terms = ugolini_schema_terms();
	$policy = ugolini_schema_return_policy( $terms, 'IT' );
	$rates = ugolini_schema_shipping_rates();
	foreach ( $offers as &$offer ) {
		$grams = ugolini_schema_format_grams( $offer['name'] ?? $label );
		$shipping = ugolini_schema_shipping( $offer, $rates, $grams, $terms );
		if ( $shipping ) $offer['shippingDetails'] = $shipping;
		if ( preg_match( '/su prenotazione/iu', $label ) ) $offer['availability'] = 'https://schema.org/PreOrder';
		if ( $policy ) $offer['hasMerchantReturnPolicy'] = $policy;
	}
	unset( $offer );
	$brand = trim( $xpath->query( './p[contains(@class,"ugolini-product-card-meta")]', $summary )->item( 0 )->textContent ?? '' );
	$image = $xpath->query( '//img[@data-gallery-main]/@src' )->item( 0 )->nodeValue ?? '';
	$schema = array(
		'@context'    => 'https://schema.org',
		'@type'       => 'Product',
		'@id'         => $url . '#product',
		'url'         => $url,
		'name'        => html_entity_decode( $page->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
		'image'       => $image ?: get_the_post_thumbnail_url( $page, 'full' ),
		'description' => ugolini_card_summary( $page ),
		'offers'      => $offers,
	);
	if ( $brand ) $schema['brand'] = array( '@type' => 'Brand', 'name' => $brand );
	return array_filter( $schema );
}

add_action( 'wp_head', static function () {
	if ( ! is_singular( 'page' ) || ! ugolini_wp_protected_product() ) return;
	$page = get_queried_object();
	if ( 'publish' !== $page->post_status || $page->post_password ) return;
	$schema = ugolini_native_product_schema( $page );
	if ( $schema ) echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_HEX_TAG | JSON_HEX_AMP ) . "</script>\n";
}, 10 );
