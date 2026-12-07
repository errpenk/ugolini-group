<?php
defined( 'ABSPATH' ) || exit;

/** Import only the supplied TinCaviar article, once, without changing existing posts. */
add_action( 'admin_init', static function () {
	if ( function_exists( 'ugolini_wp_content_ready' ) && ugolini_wp_content_ready() ) return;
	if ( ! current_user_can( 'manage_options' ) || get_option( 'ugolini_tincaviar_article_112' ) ) return;
	$article = json_decode( file_get_contents( __DIR__ . '/tincaviar-article.json' ), true );
	if ( empty( $article['slug'] ) || empty( $article['title'] ) || empty( $article['content'] ) || empty( $article['image'] ) ) return;
	if ( get_page_by_path( $article['slug'], OBJECT, 'post' ) ) {
		update_option( 'ugolini_tincaviar_article_112', 1, false );
		return;
	}
	$term = term_exists( $article['category'], 'category' );
	if ( ! $term ) $term = wp_insert_term( $article['category'], 'category' );
	if ( is_wp_error( $term ) ) return;
	$id = wp_insert_post( array(
		'post_type' => 'post', 'post_status' => 'draft', 'post_name' => $article['slug'],
		'post_title' => sanitize_text_field( $article['title'] ), 'post_content' => wp_kses_post( $article['content'] ),
		'post_excerpt' => sanitize_text_field( $article['excerpt'] ), 'post_date' => str_replace( 'T', ' ', $article['date'] ),
		'post_category' => array( (int) ( is_array( $term ) ? $term['term_id'] : $term ) ),
		'comment_status' => 'closed', 'ping_status' => 'closed',
	), true );
	if ( is_wp_error( $id ) ) return;
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$file = wp_upload_bits( $article['image'], null, file_get_contents( __DIR__ . '/assets/' . basename( $article['image'] ) ) );
	if ( $file['error'] ) { wp_trash_post( $id ); return; }
	$attachment = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'TinCaviar — Original Tins · Global Supply', 'post_status' => 'inherit' ), $file['file'], $id, true );
	if ( is_wp_error( $attachment ) ) { wp_trash_post( $id ); return; }
	wp_update_attachment_metadata( $attachment, wp_generate_attachment_metadata( $attachment, $file['file'] ) );
	update_post_meta( $attachment, '_wp_attachment_image_alt', 'TinCaviar — Original Tins · Global Supply' );
	if ( ! set_post_thumbnail( $id, $attachment ) ) { wp_trash_post( $id ); return; }
	$result = wp_update_post( array( 'ID' => $id, 'post_status' => 'publish', 'post_date' => str_replace( 'T', ' ', $article['date'] ), 'edit_date' => true ), true );
	if ( is_wp_error( $result ) ) { wp_trash_post( $id ); return; }
	update_option( 'ugolini_tincaviar_article_112', 1, false );
}, 40 );
