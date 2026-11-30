<?php
/** Run only on a disposable WordPress fixture: php tests/faq-toc-wordpress.php /path/to/wp */
if ( PHP_SAPI !== 'cli' ) exit;
require rtrim( $argv[1], '/\\' ) . '/wp-load.php';
if ( ! function_exists( 'sac_frontend_faqs' ) ) throw new RuntimeException( 'Enable the connector in the disposable fixture first.' );
require_once dirname( __DIR__ ) . '/modules/post-optimization/module.php';
function faq_toc_check( $value, $message ) { if ( ! $value ) throw new RuntimeException( $message ); }
$created = [];
try {
    register_post_type( 'faq_fixture', [ 'public' => true, 'show_ui' => true, 'supports' => [ 'title', 'editor' ] ] );
    foreach ( [ 'post', 'page', 'faq_fixture' ] as $type ) {
        $id = wp_insert_post( [ 'post_type' => $type, 'post_status' => 'publish', 'post_title' => 'Disposable FAQ fixture',
            'post_content' => '<h2 id="kept">主章節</h2><h3>子章節</h3><h2>第二章</h2>' ], true );
        faq_toc_check( ! is_wp_error( $id ), 'Fixture post created' ); $created[] = $id;
        $rows = [ [ 'question' => '安全問題？', 'answer' => '<p>保留 <strong>格式</strong> 與文字。</p>' ], [ 'question' => '第二題？', 'answer' => '<p>第二個答案。</p>' ] ];
        update_post_meta( $id, '_sac_faq_list', $rows );
        // Deliberately stale schema must not override the visible FAQ list.
        update_post_meta( $id, '_sac_faq_schema', '{"@type":"FAQPage","mainEntity":[]}' );
        $query = new WP_Query( [ 'p' => $id, 'post_type' => $type ] );
        $GLOBALS['wp_query'] = $GLOBALS['wp_the_query'] = $query; $query->the_post();
        ob_start(); sac_frontend_faq_schema(); $json = ob_get_clean();
        preg_match( '~<script[^>]*>(.*?)</script>~s', $json, $m );
        $schema = json_decode( $m[1] ?? '', true );
        faq_toc_check( count( $schema['mainEntity'] ?? [] ) === 2, $type . ' renders real FAQ schema from list' );
        $html = apply_filters( 'the_content', get_post_field( 'post_content', $id ) );
        faq_toc_check( substr_count( $html, 'class="sac-faq-item"' ) === 2, $type . ' renders FAQ accordion' );
        if ( $type === 'post' ) {
            faq_toc_check( strpos( $html, 'href="#kept"' ) !== false && strpos( $html, 'wu-toc-children' ) !== false, 'Article TOC preserves anchor and hierarchy' );
        }
        sac_frontend_faq_assets(); faq_toc_check( wp_script_is( 'sac-faq', 'enqueued' ), 'FAQ assets enqueued on eligible singular' );
        wp_update_post( [ 'ID' => $id, 'post_password' => 'private' ] ); clean_post_cache( $id );
        faq_toc_check( sac_frontend_faqs( $id ) === [], 'Password content does not leak in schema or accordion' );
        wp_update_post( [ 'ID' => $id, 'post_password' => '', 'post_content' => '<!-- wp:yoast/faq-block --><div>Existing FAQ block</div><!-- /wp:yoast/faq-block -->' ] );
        clean_post_cache( $id ); ob_start(); sac_frontend_faq_schema(); faq_toc_check( ob_get_clean() === '', 'Existing FAQ block suppresses second schema' );
    }
    echo "Native WordPress FAQ/schema checks passed for post, page and CPT.\n";
} finally {
    foreach ( $created as $id ) wp_delete_post( $id, true );
    wp_reset_query();
}
