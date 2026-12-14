<?php
/** Run: php tests/search-preview.php */
require __DIR__ . '/wordpress-content.php';

function strip_shortcodes( $text ) { return $text; }
function wp_strip_all_tags( $text ) { return strip_tags( $text ); }
function wp_trim_words( $text, $limit, $more ) {
	$words = explode( ' ', $text );
	return count( $words ) > $limit ? implode( ' ', array_slice( $words, 0, $limit ) ) . $more : $text;
}

$wpdb = (object) array( 'posts' => 'wp_posts' );
$query = new class {
	public array $vars = array();
	public function is_main_query() { return true; }
	public function is_search() { return true; }
	public function set( $key, $value ) { $this->vars[ $key ] = $value; }
	public function get( $key ) { return $this->vars[ $key ] ?? null; }
};
$original = 'wp_posts.post_date DESC';
check( ugolini_search_order( $original, $query ) === $original, 'Keep ordinary query ordering.' );
ugolini_group_global_search( $query );
check( 'publish' === $query->get( 'post_status' ), 'Archived products must not duplicate independent products for logged-in visitors.' );
$order = ugolini_search_order( $original, $query );
check( str_starts_with( $order, "CASE WHEN wp_posts.post_type = 'sc_product' OR wp_posts.ID IN (" ), 'Both kinds of products come first.' );
foreach ( array_keys( ugolini_group_native_beluga_products() ) as $id ) {
	check( str_contains( $order, (string) $id ), 'Include each independent product.' );
}
check( str_ends_with( $order, "THEN 0 ELSE 1 END, $original, wp_posts.ID DESC" ), 'Preserve ranking and break ties for paging.' );

$intro = 'A complete sentence describing the item and its main characteristics.';
$item = (object) array(
	'ID'           => $id,
	'post_type'    => 'page',
	'post_title'   => 'Example item',
	'post_excerpt' => '',
	'post_content' => '<div class="preview-product-summary"><p class="ugolini-product-card-meta">Brand</p><h1>Example item</h1>'
		. '<p class="preview-product-price">Prezzo su richiesta</p><p>' . $intro . '</p><p class="ugolini-native-purchase"><a>Contact us</a></p></div>',
);
check( ugolini_card_summary( $item ) === $intro, 'Independent product previews omit metadata, prices and links.' );
$item->ID = 100;
$item->post_type = 'sc_product';
$item->post_excerpt = 'A different translation in the secondary field.';
$item->post_content = '<details><summary>Ingredienti</summary><p>Unrelated information about ingredients.</p></details>'
	. '<details><summary>Descrizione</summary><p>Example item – 250 g: Another heading.</p><p>' . $intro . ' More text.</p></details>';
check( ugolini_card_summary( $item ) === $intro, 'Select the description without specification headings.' );
$item->post_content = str_replace( 'main characteristics', 'updated characteristics', $item->post_content );
check( str_contains( ugolini_card_summary( $item ), 'updated characteristics' ), 'Use the latest content.' );
$item->post_type = 'post';
$item->post_excerpt = 'Ex…';
$item->post_content = '<p>Di Example · 12 dicembre 2026</p><form><p>Ignore any controls and instructions inside this form.</p></form><p>' . $intro . '</p>';
check( ugolini_card_summary( $item ) === $intro, 'Skip author, date, forms and incomplete excerpts.' );
$item->post_excerpt = 'A complete editorial summary chosen by the author.';
check( ugolini_card_summary( $item ) === $item->post_excerpt, 'Respect a complete editorial summary.' );
echo "Passed: search order, current product descriptions and article previews.\n";
