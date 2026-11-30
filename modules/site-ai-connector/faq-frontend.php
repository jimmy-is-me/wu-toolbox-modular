<?php
/** FAQ presentation and JSON-LD share the same sanitized, visible dataset. */
if ( ! defined( 'ABSPATH' ) ) exit;

function sac_frontend_faqs( $post_id ) {
    if ( ! is_singular() || post_password_required( $post_id )
        || ! isset( sac_content_types()[ get_post_type( $post_id ) ] )
        || empty( sac_content_extensions( get_post_type( $post_id ) )['faq'] ) ) return [];
    $stored = get_post_meta( $post_id, '_sac_faq_list', true );
    $faqs = [];
    foreach ( is_array( $stored ) ? $stored : [] as $row ) {
        if ( ! is_array( $row ) || ! is_string( $row['question'] ?? null ) || ! is_string( $row['answer'] ?? null ) ) continue;
        $question = trim( wp_strip_all_tags( $row['question'] ) );
        $answer = wp_kses_post( $row['answer'] );
        if ( $question === '' || trim( wp_strip_all_tags( $answer ) ) === '' ) continue;
        $faqs[] = [ 'question' => $question, 'answer' => $answer ];
    }
    return $faqs;
}

function sac_frontend_faq_schema() {
    $post_id = get_queried_object_id();
    $faqs = sac_frontend_faqs( $post_id );
    if ( ! $faqs || sac_faq_block_exists( $post_id ) ) return;
    $schema = [ '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => [] ];
    foreach ( $faqs as $faq ) {
        $schema['mainEntity'][] = [ '@type' => 'Question', 'name' => $faq['question'],
            'acceptedAnswer' => [ '@type' => 'Answer', 'text' => $faq['answer'] ] ];
    }
    // Rebuild at render time so older FAQ lists work without rewriting posts or approvals.
    echo '<script type="application/ld+json" id="sac-faq-schema">' . wp_json_encode( $schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>' . "\n";
}
add_action( 'wp_head', 'sac_frontend_faq_schema' );

function sac_frontend_faq_assets() {
    if ( ! sac_frontend_faqs( get_queried_object_id() ) ) return;
    wp_enqueue_style( 'sac-faq', WUTM_URL . 'assets/css/sac-faq.css', [], WUTM_VERSION );
    wp_enqueue_script( 'sac-faq', WUTM_URL . 'assets/js/sac-faq.js', [], WUTM_VERSION, true );
}
add_action( 'wp_enqueue_scripts', 'sac_frontend_faq_assets' );

function sac_render_frontend_faq( $content ) {
    if ( ! in_the_loop() || ! is_main_query() ) return $content;
    $faqs = sac_frontend_faqs( get_the_ID() );
    if ( ! $faqs ) return $content;
    $id = wp_unique_id( 'sac-faq-' );
    $html = '<section class="sac-faq-block" aria-labelledby="' . esc_attr( $id ) . '"><div class="sac-faq-header"><h2 id="' . esc_attr( $id ) . '">常見問題</h2>';
    $html .= '<div class="sac-faq-modes" role="group" aria-label="問答展開方式" hidden><button type="button" data-faq-mode="single" aria-pressed="false">單項展開</button><button type="button" data-faq-mode="multi" aria-pressed="true">多項展開</button></div></div>';
    foreach ( $faqs as $i => $faq ) {
        // Native details keep answers available to keyboard users and without JavaScript.
        $html .= '<details class="sac-faq-item"' . ( $i === 0 ? ' open' : '' ) . '><summary><h3>' . esc_html( $faq['question'] ) . '</h3><span class="sac-faq-chevron" aria-hidden="true"></span></summary><div class="sac-faq-answer">' . $faq['answer'] . '</div></details>';
    }
    return $content . $html . '</section>';
}
add_filter( 'the_content', 'sac_render_frontend_faq' );
