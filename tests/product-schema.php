<?php
require __DIR__ . '/wordpress-content.php';

$product = array( '@type' => 'Product' );
check( array() === ugolini_group_filter_product_snippet( $product ), 'Skip incomplete standalone products.' );
check( array() === ugolini_group_filter_product_snippet( $product + array(
	'offers' => array(), 'review' => null, 'aggregateRating' => array(),
) ), 'Empty fields do not qualify a product.' );

$offer = array( '@type' => 'Offer', 'availability' => 'https://schema.org/OutOfStock', 'price' => 10, 'priceCurrency' => 'EUR' );
foreach ( array(
	$product + array( 'offers' => array( $offer ) ),
	$product + array( 'review' => array( '@type' => 'Review' ) ),
	$product + array( 'aggregateRating' => array( '@type' => 'AggregateRating' ) ),
	array( '@type' => 'ProductGroup', 'hasVariant' => array( $product + array( 'offers' => array( $offer ) ) ) ),
) as $schema ) {
	check( $schema === ugolini_group_filter_product_snippet( $schema ), 'Preserve qualifying products and variant groups unchanged.' );
}
echo "Passed: SureCart product snippets.\n";

function is_singular( $type ) { return 'sc_product' === $type; }
function get_the_terms( $id, $taxonomy ) { return array( (object) array( 'slug' => 'luxureat', 'name' => 'Test Brand' ) ); }
function get_transient( $key ) { return $GLOBALS['rates']; }
function wp_strip_all_tags( $html ) { return strip_tags( $html ); }

$rates = array(
	array( 'type' => 'flat', 'currency' => 'EUR', 'cost' => 4 ),
	array( 'type' => 'weight', 'currency' => 'EUR', 'min_weight' => 1, 'weight_unit' => 'kg', 'cost' => 9 ),
	array( 'type' => 'amount', 'currency' => 'EUR', 'min_amount' => 50, 'cost' => 0 ),
);
$reviews_page = (object) array(
	'post_status' => 'publish', 'post_password' => '', 'url' => 'https://example.test/terms/',
	'post_content' => '<h2>Recesso entro 8 giorni</h2><p>Le spese di restituzione sono a carico del cliente.</p>',
);
$test_product = (object) array( 'variants' => (object) array( 'data' => array( (object) array( 'id' => 'x', 'weight' => 1000, 'weight_unit' => 'g' ) ) ) );
$group = array(
	'@type' => 'ProductGroup', 'description' => 'Group description',
	'hasVariant' => array(
		$product + array( '@id' => '#variant-x', 'offers' => array( $offer ) ),
		$product + array( 'description' => 'Own text', 'gtin' => 'retained', 'offers' => array( array( 'price' => 50 ) + $offer ) ),
	),
);
$output = ugolini_group_product_schema( $group, null, $test_product );
list( $first, $second ) = $output['hasVariant'];
check( 'Group description' === $first['description'] && 'Own text' === $second['description'], 'Inherit only missing descriptions.' );
check( 'Test Brand' === $first['brand']['name'] && $output['brand'] === $second['brand'] && 'retained' === $second['gtin'], 'Use assigned brand while retaining identifiers.' );
check( 9 === $first['offers'][0]['shippingDetails']['shippingRate']['value'], 'Match a variant weight across units.' );
check( 0 === $second['offers'][0]['shippingDetails']['shippingRate']['value'], 'Free delivery includes the threshold.' );
$policy = $first['offers'][0]['hasMerchantReturnPolicy'];
check( 8 === $policy['merchantReturnDays'] && 'https://schema.org/ReturnFeesCustomerResponsibility' === $policy['returnFees'] && ! isset( $policy['returnShippingFeesAmount'] ), 'Read policy without inventing a merchant fee.' );
$plain = ugolini_group_product_schema( $product + array( 'offers' => $offer, 'description' => 'Plain', 'brand' => 'Original' ), null, $test_product );
check( 'Original' === $plain['brand'] && 4 === $plain['offers']['shippingDetails']['shippingRate']['value'], 'Single offer and explicit brand.' );
check( ! isset( $plain['offers']['shippingDetails']['deliveryTime'] ), 'Never invent fulfillment times.' );
check( ! ugolini_schema_shipping( $offer, array_slice( $rates, 1 ), null, array() ), 'No rate eligible without weight or threshold.' );
check( ! ugolini_schema_return_policy( array(), 'IT' ), 'Never assume a return window.' );
check( 3 === ugolini_schema_delivery_time( 'Preparazione 0-1 giorni. Trasporto 2–3 giorni.' )['transitTime']['maxValue'], 'Read published timing.' );
check( 1234.56 === ugolini_schema_euros( '1.234,56 € · 1 kg' ) && ! ugolini_schema_euros( 'Da 1.234,56 €' ) && ! ugolini_schema_euros( 'Prezzo esterno' ), 'Only use concrete WP prices.' );
echo "Passed: offer policies, variants, pricing and shipping.\n";
