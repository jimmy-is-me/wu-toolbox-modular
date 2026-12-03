<?php
/** FAQ presentation and JSON-LD share the same sanitized, visible dataset. */
if ( ! defined( 'ABSPATH' ) ) exit;
require_once __DIR__ . '/faq-markup.php';

function sac_clean_frontend_faqs( $stored ) {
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

function sac_frontend_faqs( $post_id ) {
    if ( ! is_singular() || is_preview() || (int) $post_id !== (int) get_queried_object_id() || post_password_required( $post_id ) ) return [];
    $post = get_post( $post_id );
    if ( ! $post || ! is_post_publicly_viewable( $post )
        || ! isset( sac_content_types()[ $post->post_type ] )
        || empty( sac_content_extensions( $post->post_type )['faq'] ) ) return [];
    return sac_clean_frontend_faqs( get_post_meta( $post_id, '_sac_faq_list', true ) );
}

function sac_frontend_faq_schema( $faqs ) {
    $schema = [ '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => [] ];
    foreach ( $faqs as $faq ) {
        $schema['mainEntity'][] = [ '@type' => 'Question', 'name' => $faq['question'],
            'acceptedAnswer' => [ '@type' => 'Answer', 'text' => $faq['answer'] ] ];
    }
    $json = wp_json_encode( $schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
    return $json ? '<script type="application/ld+json" id="sac-faq-schema">' . $json . '</script>' : '';
}

function sac_frontend_faq_accordion( $faqs ) {
    wp_enqueue_style( 'sac-faq', WUTM_URL . 'assets/css/sac-faq.css', [], WUTM_VERSION );
    wp_enqueue_script( 'sac-faq', WUTM_URL . 'assets/js/sac-faq.js', [], WUTM_VERSION, true );
    $id = wp_unique_id( 'sac-faq-' );
    $html = '<section class="sac-faq-block" aria-labelledby="' . esc_attr( $id ) . '"><div class="sac-faq-header"><h2 id="' . esc_attr( $id ) . '">常見問題</h2>';
    $html .= '<div class="sac-faq-modes" role="group" aria-label="問答展開方式" hidden><button type="button" data-faq-mode="single" aria-pressed="false">單項展開</button><button type="button" data-faq-mode="multi" aria-pressed="true">多項展開</button></div></div>';
    foreach ( $faqs as $i => $faq ) {
        // Native details keep answers available to keyboard users and without JavaScript.
        $html .= '<details class="sac-faq-item"' . ( $i === 0 ? ' open' : '' ) . '><summary><h3>' . esc_html( $faq['question'] ) . '</h3><span class="sac-faq-chevron" aria-hidden="true"></span></summary><div class="sac-faq-answer">' . $faq['answer'] . '</div></details>';
    }
    return $html . '</section>';
}

function sac_append_frontend_faq( $post_id, $content ) {
    $faqs = sac_frontend_faqs( $post_id );
    if ( ! $faqs || str_contains( $content, 'data-sac-faq-output="' . (int) $post_id . '"' ) ) return $content;

    $questions = [];
    foreach ( $faqs as $faq ) $questions[ sac_faq_text( $faq['question'] ) ][] = sac_faq_text( $faq['answer'] );
    $doc = sac_verify_document( '<body>' . $content . '</body>' );
    $root = $doc ? $doc->query( '//body' )->item( 0 ) : null;
    $existing = $root ? sac_faq_pairs( $doc, $root, $questions ) : [];
    $foreign_schema = sac_faq_block_exists( $post_id ) || ( $doc && sac_faq_schema_pairs( $doc ) );
    $accordion = $visible = $seen = [];
    foreach ( $faqs as $faq ) {
        $question = sac_faq_text( $faq['question'] );
        $answer = sac_faq_text( $faq['answer'] );
        if ( $question === '' || $answer === '' || isset( $seen[ $question ][ $answer ] ) ) continue;
        $seen[ $question ][ $answer ] = true;
        $matching = in_array( $answer, array_column( $existing[ $question ] ?? [], 'answer' ), true );
        if ( ! $matching ) $accordion[] = $faq;
        $visible[] = $matching ? [ 'question' => $question, 'answer' => esc_html( $answer ) ] : $faq;
    }
    $schema = $visible && ! $foreign_schema ? sac_frontend_faq_schema( $visible ) : '';
    $html = $accordion ? sac_frontend_faq_accordion( $accordion ) : '';
    return $html || $schema ? $content . '<div data-sac-faq-output="' . (int) $post_id . '">' . $html . $schema . '</div>' : $content;
}

function sac_render_frontend_faq( $content ) {
    if ( ! in_the_loop() || ! is_main_query() || (int) get_the_ID() !== (int) get_queried_object_id() ) return $content;
    return sac_append_frontend_faq( get_the_ID(), $content );
}
add_filter( 'the_content', 'sac_render_frontend_faq', PHP_INT_MAX );

function sac_render_post_content_block_faq( $html, $parsed, $block ) {
    if ( ! is_main_query() || isset( $block->context['queryId'] ) || doing_filter( 'the_content' ) ) return $html;
    $post_id = $block->context['postId'] ?? 0;
    // Core's Post Content block ends with its wrapper div, including outside the classic loop.
    $end = strrpos( $html, '</div>' );
    if ( ! $post_id || $end === false ) return $html;
    return sac_append_frontend_faq( $post_id, substr( $html, 0, $end ) ) . substr( $html, $end );
}
add_filter( 'render_block_core/post-content', 'sac_render_post_content_block_faq', PHP_INT_MAX, 3 );
