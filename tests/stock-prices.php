<?php
require __DIR__ . '/wordpress-content.php';
$product = (object) array(
	'initial_price' => (object) array( 'amount' => 1300 ),
	'has_unlimited_stock' => true,
	'available_stock' => 0,
);
check( ugolini_available_amount( $product ) === 1300, 'Untracked stock uses the current price.' );
$product->variants = (object) array( 'data' => array(
	(object) array( 'amount' => 900, 'available_stock' => 0, 'has_unlimited_stock' => false ),
	(object) array( 'amount' => null, 'available_stock' => 0, 'has_unlimited_stock' => null ),
	(object) array( 'amount' => 1800, 'available_stock' => 1, 'has_unlimited_stock' => false ),
) );
check( ugolini_available_amount( $product ) === 1300, 'Skip cheaper sold-out variants and inherit base price.' );
$product->has_unlimited_stock = false;
check( ugolini_available_amount( $product ) === 1800, 'Respect inherited stock restrictions.' );
$product->variants->data[2]->available_stock = 0;
check( null === ugolini_available_amount( $product ), 'No price when sold out.' );
$product->variants->data[0]->available_stock = 1;
check( ugolini_available_amount( $product ) === 900, 'Restocked options immediately affect price.' );
echo "Passed: available catalogue prices.\n";

$markup = '<div class="preview-product-summary"><p class="preview-product-price">Da&nbsp;<strong>12,34 €</strong> · Note</p><p>99,00 €</p></div>';
check( ugolini_native_starting_price( $markup ) === array( 12.34, 'Da 12,34 € · Note' ), 'Use only the WordPress price paragraph, including conditions.' );
$updated = str_replace( '12,34', '1.234,56', $markup );
check( ugolini_native_starting_price( $updated )[0] === 1234.56, 'Filter on the latest Italian amount.' );
check( null === ugolini_native_starting_price( str_replace( 'Da&nbsp;', '', $markup ) ), 'Fixed offers keep their existing behaviour.' );
check( null === ugolini_native_starting_price( '<p>Da 12,34 €</p>' ), 'Do not infer prices from unrelated copy.' );
