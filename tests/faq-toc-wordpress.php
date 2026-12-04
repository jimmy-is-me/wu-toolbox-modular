<?php
/** Run only on a disposable WordPress fixture: php tests/faq-toc-wordpress.php /path/to/wp */
if ( PHP_SAPI !== 'cli' ) exit;
require rtrim( $argv[1], '/\\' ) . '/wp-load.php';
if ( ! function_exists( 'sac_frontend_faqs' ) ) throw new RuntimeException( 'Enable the connector in the disposable fixture first.' );
require_once dirname( __DIR__ ) . '/modules/post-optimization/module.php';
if ( ! function_exists( 'wutm_kb_custom_page_templates' ) ) {
    require_once dirname( __DIR__ ) . '/modules/knowledge-base/module.php';
    wutm_kb_register_post_type();
    wutm_kb_register_taxonomy();
}
function faq_toc_check( $value, $message ) { if ( ! $value ) throw new RuntimeException( $message ); }
$created = [];
try {
    foreach ( [ 'faq_fixture', 'wumetax_lab', 'wumetax_portfolio' ] as $type ) {
        if ( ! post_type_exists( $type ) ) register_post_type( $type, [ 'public' => true, 'show_ui' => true, 'supports' => [ 'title', 'editor' ] ] );
    }
    foreach ( [ 'post', 'page', 'faq_fixture', 'skb_doc', 'wumetax_lab', 'wumetax_portfolio' ] as $type ) {
        $id = wp_insert_post( [ 'post_type' => $type, 'post_status' => 'publish', 'post_title' => 'Disposable FAQ fixture',
            'post_content' => '<h2 id="kept">主章節</h2><h3>子章節</h3><h2>第二章</h2>' ], true );
        faq_toc_check( ! is_wp_error( $id ), 'Fixture post created' ); $created[] = $id;
        $rows = [ [ 'question' => '安全問題？', 'answer' => '<p>保留 <strong>格式</strong> 與文字。</p>' ], [ 'question' => '第二題？', 'answer' => '<p>第二個答案。</p>' ] ];
        update_post_meta( $id, '_sac_faq_list', $rows );
        // Deliberately stale schema must not override the visible FAQ list.
        update_post_meta( $id, '_sac_faq_schema', '{"@type":"FAQPage","mainEntity":[]}' );
        $query = new WP_Query( [ 'p' => $id, 'post_type' => $type ] );
        $GLOBALS['wp_query'] = $GLOBALS['wp_the_query'] = $query; $query->the_post();
        if ( $type === 'skb_doc' ) {
            $query->rewind_posts();
            $template = apply_filters( 'template_include', '' );
            faq_toc_check( basename( $template ) === 'template.php' && is_file( $template ), 'Template loader selects the actual knowledge base template' );
            $header = static function () use ( $created ) {
                echo '<!-- fixture-header -->';
                query_posts( [ 'p' => $created[0], 'post_type' => 'post' ] );
                the_post();
            };
            $footer = static function () { echo '<!-- fixture-footer -->'; };
            $late = static function ( $content ) { return preg_replace( '~<div data-sac-faq-output=.*$~s', '', $content ); };
            add_action( 'get_header', $header );
            add_action( 'get_footer', $footer );
            add_filter( 'the_content', $late, PHP_INT_MAX );
            try {
                ob_start();
                include $template;
                $html = ob_get_clean();
            } finally {
                remove_action( 'get_header', $header );
                remove_action( 'get_footer', $footer );
                remove_filter( 'the_content', $late, PHP_INT_MAX );
            }
            faq_toc_check( str_contains( $html, '<!-- fixture-header -->' ) && str_contains( $html, '<!-- fixture-footer -->' ), 'Complete template includes header and footer' );
            faq_toc_check( strpos( $html, 'data-wutm-content-region="knowledge_base"' ) < strpos( $html, 'class="sac-faq-block"' ), 'Accordion is inside document body' );
            [ $root, $region ] = sac_verify_content_region( sac_verify_document( $html ), $id );
            faq_toc_check( $root && $region === 'knowledge_base', 'Diagnostic uses the document body, excluding the rail and footer' );
        } else {
            $html = apply_filters( 'the_content', get_post_field( 'post_content', $id ) );
        }
        preg_match( '~<script type="application/ld\+json" id="sac-faq-schema">.*?</script>~s', $html, $blob );
        $json = $blob[0] ?? '';
        preg_match( '~<script[^>]*>(.*?)</script>~s', $json, $m );
        $schema = json_decode( $m[1] ?? '', true );
        faq_toc_check( count( $schema['mainEntity'] ?? [] ) === 2, $type . ' renders real FAQ schema from list' );
        faq_toc_check( substr_count( $html, 'class="sac-faq-item"' ) === 2, $type . ' renders FAQ accordion' );
        if ( $type === 'post' ) {
            faq_toc_check( strpos( $html, 'href="#kept"' ) !== false && strpos( $html, 'wu-toc-children' ) !== false, 'Article TOC preserves anchor and hierarchy' );
        }
        faq_toc_check( wp_script_is( 'sac-faq', 'enqueued' ) || wp_script_is( 'sac-faq', 'done' ), 'FAQ assets enqueued on eligible singular' );
        if ( $type === 'skb_doc' ) $query->the_post();
        if ( $type === 'page' ) {
            $query->in_the_loop = false;
            $content = '<div class="entry-content"><p>Block template body.</p></div>';
            $block = (object) [ 'context' => [ 'postId' => $id ] ];
            $rendered = apply_filters( 'render_block_core/post-content', $content, [], $block );
            faq_toc_check( substr_count( $rendered, 'class="sac-faq-block"' ) === 1 && str_ends_with( $rendered, '</div></div>' ), 'Main Post Content block renders FAQ without a classic loop' );
            $block->context['queryId'] = 1;
            faq_toc_check( apply_filters( 'render_block_core/post-content', $content, [], $block ) === $content, 'Query Loop cannot append the main FAQ' );
            $query->in_the_loop = true;
        }
        $inline = '<h3>Q1：安全問題？</h3><p>保留 <strong>格式</strong> 與文字。</p><h3>Q2: 第二題？</h3><p>第二個答案。</p>';
        $shown = sac_append_frontend_faq( $id, $inline );
        $doc = sac_verify_document( '<main>' . $shown . '</main>' );
        [ $root, $region ] = sac_verify_content_region( $doc, $id );
        $faq = sac_verify_faq_output( $id, $doc, $root, $region );
        faq_toc_check( $faq['render_status'] === 'inline_only' && $faq['inline_count'] === 2 && $faq['schema_count'] === 2 && $faq['accordion_count'] === 0, 'Exact inline questions and answers retain one matching schema' );
        $native = '<details class="wp-block-details" open><summary>安全問題？</summary><p>保留 <strong>格式</strong> 與文字。</p></details>' .
            '<details class="wp-block-details"><summary>第二題？</summary><p>第二個答案。</p></details>';
        $styled = sac_append_frontend_faq( $id, $native );
        faq_toc_check( substr_count( $styled, 'class="sac-faq-block"' ) === 1 && substr_count( $styled, 'sac-faq-item' ) === 2
            && substr_count( $styled, 'FAQPage' ) === 1 && str_contains( $styled, '<strong>格式</strong>' ), 'Matching native details retain content and use one SAC accordion' );
        faq_toc_check( sac_append_frontend_faq( $id, $styled ) === $styled, 'Repeated filtering keeps one accordion' );
        $unrelated = '<details class="wp-block-details"><summary>其他功能</summary><p>不相關內容</p></details>';
        faq_toc_check( str_contains( sac_append_frontend_faq( $id, $unrelated ), $unrelated ), 'Unrelated details retain original markup' );
        $conflict = sac_append_frontend_faq( $id, '<h3>安全問題？</h3><p>不同回答。</p>' );
        $doc = sac_verify_document( '<main>' . $conflict . '</main>' );
        [ $root, $region ] = sac_verify_content_region( $doc, $id );
        $faq = sac_verify_faq_output( $id, $doc, $root, $region );
        faq_toc_check( $faq['render_status'] === 'mismatch' && $faq['mismatch_count'] === 1 && $faq['accordion_count'] === 2, 'Changed answers remain visible and report disagreement' );
        wp_update_post( [ 'ID' => $id, 'post_password' => 'private' ] ); clean_post_cache( $id );
        faq_toc_check( sac_frontend_faqs( $id ) === [], 'Password content does not leak in schema or accordion' );
        wp_update_post( [ 'ID' => $id, 'post_password' => '', 'post_content' => '<!-- wp:yoast/faq-block --><div>Existing FAQ block</div><!-- /wp:yoast/faq-block -->' ] );
        clean_post_cache( $id );
        faq_toc_check( ! str_contains( sac_append_frontend_faq( $id, '<p>Existing FAQ block</p>' ), 'FAQPage' ), 'Existing FAQ block suppresses second schema' );
    }
    $wp_query = $wp_the_query = new WP_Query( [ 'p' => $created[0] ] );
    $wp_query->the_post();
    $id = $created[0];
    wp_update_post( [ 'ID' => $id, 'post_content' => '<p>Fixture</p>' ] );
    $rows = [ [ 'question' => '安全問題？', 'answer' => '<p>保留 格式 與文字。</p>' ] ];
    update_post_meta( $id, '_sac_faq_list', $rows );
    $pairs = [
        'wutm_shortcode' => '<details class="wutm-faq-item"><summary><span>安全問題？</span><b aria-hidden="true">＋</b></summary><div>保留 格式 與文字。</div></details>',
        'yoast' => '<div class="schema-faq-section"><strong class="schema-faq-question">安全問題？</strong><p class="schema-faq-answer">保留 格式 與文字。</p></div>',
        'rank_math' => '<div class="rank-math-list-item"><h3 class="rank-math-question">安全問題？</h3><div class="rank-math-answer">保留 格式 與文字。</div></div>',
    ];
    foreach ( $pairs as $provider => $markup ) {
        $block = [ 'yoast' => 'yoast/faq-block', 'rank_math' => 'rank-math/faq-block' ][ $provider ] ?? '';
        wp_update_post( [ 'ID' => $id, 'post_content' => $block ? '<!-- wp:' . $block . ' -->' . $markup . '<!-- /wp:' . $block . ' -->' : $markup ] );
        $html = sac_append_frontend_faq( $id, $markup );
        faq_toc_check( ! str_contains( $html, 'class="sac-faq-block"' ) && ( ! $block || ! str_contains( $html, 'FAQPage' ) ), $provider . ' keeps the matching pair and schema ownership' );
    }
    $probe = static function ( $html ) use ( $id ) {
        $doc = sac_verify_document( $html );
        [ $root, $region ] = sac_verify_content_region( $doc, $id );
        return sac_verify_faq_output( $id, $doc, $root, $region );
    };
    $schema = sac_frontend_faq_schema( $rows );
    faq_toc_check( $probe( '<main><p>正文</p>' . $schema . '</main>' )['render_status'] === 'missing', 'Schema alone is not proof of visible FAQ' );
    faq_toc_check( $probe( '<main><div hidden>' . $pairs['wutm_shortcode'] . '</div>' . $schema . '</main>' )['render_status'] === 'missing', 'Hidden FAQ is not counted' );
    faq_toc_check( $probe( '<main>' . str_repeat( $pairs['wutm_shortcode'], 2 ) . $schema . '</main>' )['render_status'] === 'duplicate', 'Repeated pairs are detected' );
    faq_toc_check( $probe( '<body>' . $schema . '</body>' )['render_status'] === 'unavailable', 'Unknown content region stays unavailable' );
    update_post_meta( $id, '_sac_faq_list', [] );
    faq_toc_check( sac_append_frontend_faq( $id, 'empty' ) === 'empty', 'Empty data leaves HTML untouched' );
    update_post_meta( $id, '_sac_faq_list', $rows );
    wp_update_post( [ 'ID' => $id, 'post_status' => 'draft' ] );
    faq_toc_check( sac_append_frontend_faq( $id, 'draft' ) === 'draft', 'Draft has no public FAQ' );
    echo "Native WordPress FAQ/schema checks passed for posts, pages and four CPTs, including the knowledge base template.\n";
} finally {
    foreach ( $created as $id ) wp_delete_post( $id, true );
    wp_reset_query();
}
