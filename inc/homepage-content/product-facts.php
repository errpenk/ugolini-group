<?php
defined( 'ABSPATH' ) || exit;

function ugolini_product_facts_fingerprint( $content ) {
	$text = html_entity_decode( wp_strip_all_tags( $content ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return hash( 'sha256', preg_replace( '/[^\p{L}\p{N}]+/u', '', $text ) );
}

// Save reviewed structure in WordPress, preserving the original and any subsequent edits.
function ugolini_apply_product_facts_reviews( $reviews ) {
	if ( ! is_array( $reviews ) || count( $reviews ) !== 83 ) return;
	$updated = 0;
	$pending = $conflicts = array();
	foreach ( $reviews as $slug => $review ) {
		$post = get_page_by_path( $slug, OBJECT, 'sc_product' );
		$hash = hash( 'sha256', $review['content'] );
		if ( $post && get_post_meta( $post->ID, '_ugolini_facts_review_1105', true ) === $hash ) continue;
		if ( $post && hash( 'sha256', $post->post_content ) === $hash ) {
			update_post_meta( $post->ID, '_ugolini_facts_review_1105', $hash );
			continue;
		}
		if ( $updated >= 25 ) { $pending[] = $slug; continue; }
		if ( ! $post || ugolini_product_facts_fingerprint( $post->post_content ) !== $review['before_hash'] ) {
			$conflicts[] = $slug;
			continue;
		}
		if ( ! metadata_exists( 'post', $post->ID, '_ugolini_facts_before_1105' ) ) add_post_meta( $post->ID, '_ugolini_facts_before_1105', wp_slash( $post->post_content ), true );
		$result = wp_update_post( array( 'ID' => $post->ID, 'post_content' => wp_slash( $review['content'] ) ), true );
		if ( is_wp_error( $result ) ) { $conflicts[] = $slug; continue; }
		update_post_meta( $post->ID, '_ugolini_facts_review_1105', $hash );
		$updated++;
	}
	update_option( 'ugolini_facts_review_report_1105', array( 'remaining' => count( $pending ) + count( $conflicts ), 'conflicts' => $conflicts ), false );
	if ( ! $pending && ! $conflicts ) update_option( 'ugolini_facts_review_complete_1105', 1, false );
}

add_action( 'admin_init', static function () {
	if ( function_exists( 'ugolini_wp_content_ready' ) && ugolini_wp_content_ready() ) return;
	if ( ! current_user_can( 'manage_options' ) || get_option( 'ugolini_facts_review_complete_1105' ) ) return;
	ugolini_apply_product_facts_reviews( json_decode( file_get_contents( __DIR__ . '/product-facts-reviewed.json' ), true ) );
}, 55 );

add_action( 'admin_notices', static function () {
	if ( ! current_user_can( 'manage_options' ) ) return;
	$report = get_option( 'ugolini_facts_review_report_1105' );
	if ( ! $report || ! $report['remaining'] ) return;
	echo '<div class="notice notice-warning"><p>Revisione descrizioni: ' . (int) $report['remaining'] . ' prodotti da completare.';
	if ( $report['conflicts'] ) echo ' Contenuti modificati da verificare: ' . esc_html( implode( ', ', $report['conflicts'] ) ) . '.';
	echo '</p></div>';
} );
