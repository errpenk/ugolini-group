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
