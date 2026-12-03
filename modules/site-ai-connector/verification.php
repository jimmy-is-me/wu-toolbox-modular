<?php
defined( 'ABSPATH' ) || exit;

function sac_change_cache_context( $post ) {
    $urls = [ sac_public_post_url( $post ), get_post_type_archive_link( $post->post_type ) ];
    $terms = wp_get_object_terms( $post->ID, get_object_taxonomies( $post->post_type ) );
    foreach ( is_array( $terms ) ? $terms : [] as $term ) {
        $url = get_term_link( $term );
        if ( is_string( $url ) ) $urls[] = $url;
    }
    if ( $post->post_type === 'post' ) $urls[] = get_option( 'page_for_posts' ) ? get_permalink( (int) get_option( 'page_for_posts' ) ) : home_url( '/' );
    return [ 'urls' => array_values( array_unique( array_filter( $urls ) ) ),
        'terms' => is_array( $terms ) ? array_map( static fn( $term ) => (int) $term->term_taxonomy_id, $terms ) : [] ];
}

function sac_change_purge( $post, $previous ) {
    $started = gmdate( DATE_ATOM );
    $current = sac_change_cache_context( $post );
    $urls = array_values( array_unique( array_merge( $previous['urls'] ?? [], $current['urls'] ) ) );
    $local = [ 'state' => 'not_applicable' ];
    try {
        if ( is_callable( [ 'WUTM_Page_Cache', 'purge_content' ] ) ) {
            $local = WUTM_Page_Cache::purge_content( $post, $previous['terms'] ?? [], $urls );
        }
        if ( has_action( 'litespeed_purge_post' ) ) do_action( 'litespeed_purge_post', $post->ID );
    } catch ( Throwable $error ) {
        $local = [ 'state' => 'failed', 'code' => 'cache_adapter_failed' ];
    }
    foreach ( $urls as $url ) {
        delete_transient( 'sac_rendered_' . md5( $url . ':' . $post->post_modified_gmt ) );
        delete_transient( 'wu_seo_page_' . md5( $url ) );
    }
    return [
        'state' => $local['state'] === 'purged' ? 'verified' : $local['state'],
        'cache_purge_status' => $local['state'], 'affected_urls' => $urls,
        'purged_urls' => $local['purged_urls'] ?? [], 'failed_urls' => $local['failed_urls'] ?? [],
        'local_cache_status' => $local['state'], 'cloudflare_cache_status' => 'unavailable',
        'seo_audit_cache_status' => 'invalidated', 'started_at' => $started, 'completed_at' => gmdate( DATE_ATOM ),
        'error_code' => $local['code'] ?? null, 'warnings' => [ 'cloudflare_purge_not_configured' ],
    ];
}

function sac_verify_text( $text ) {
    return trim( preg_replace( '/[\s\p{Z}]+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ?? '' );
}

function sac_verify_urls( $url, $base ) {
    if ( ! is_string( $url ) || trim( $url ) === '' ) return '';
    return untrailingslashit( WP_Http::make_absolute_url( trim( $url ), $base ) );
}

function sac_verify_items( $xpath, $root, $base ) {
    $items = [];
    foreach ( $xpath->query( './/h1|.//h2|.//h3|.//h4|.//p|.//li|.//table|.//a[@href]', $root ) as $element ) {
        if ( ! sac_visible_node( $element ) || $xpath->evaluate( 'boolean(ancestor::nav|ancestor::aside|ancestor::header|ancestor::footer|ancestor::*[@data-sac-faq-output or ' . sac_faq_class_xpath( 'sac-faq-block' ) . ' or ' . sac_faq_class_xpath( 'wu-toc' ) . '])', $element ) ) continue;
        $tag = $element->nodeName;
        $text = sac_normalize_visible_text( sac_faq_node_text( $element ) );
        $url = $tag === 'a' ? sac_verify_urls( $element->getAttribute( 'href' ), $base ) : '';
        $identity = $tag === 'a' ? $url : $text;
        if ( $tag === 'table' ) {
            $rows = [];
            foreach ( $xpath->query( './/tr', $element ) as $row ) {
                $cells = [];
                foreach ( $xpath->query( './th|./td', $row ) as $cell ) $cells[] = [ $cell->nodeName, sac_normalize_visible_text( sac_faq_node_text( $cell ) ), $cell->getAttribute( 'colspan' ) ?: '1', $cell->getAttribute( 'rowspan' ) ?: '1' ];
                $rows[] = $cells;
            }
            $identity = wp_json_encode( $rows );
        }
        if ( $identity === '' ) continue;
        $key = $tag . ':' . hash( 'sha256', $identity );
        if ( ! isset( $items[ $key ] ) ) {
            $items[ $key ] = [ 'type' => $tag, 'index' => count( $items ) + 1, 'text' => wp_html_excerpt( $text, 140 ), 'count' => 0 ];
            if ( $url !== '' ) $items[ $key ]['url'] = sac_verification_url_sample( $url );
        }
        $items[ $key ]['count']++;
    }
    return $items;
}

function sac_verification_url_sample( $url ) {
    $parsed = wp_parse_url( $url );
    return isset( $parsed['host'] ) && ! isset( $parsed['user'] ) && ! isset( $parsed['pass'] )
        && in_array( $parsed['scheme'] ?? '', [ 'https', 'http' ], true )
        ? wp_html_excerpt( strtok( $url, '?#' ), 240 ) : null;
}

function sac_verify_content_region( $doc, $post_id ) {
    $post_class = sac_faq_class_xpath( 'post-' . (int) $post_id );
    $article = '//article[' . $post_class . ' or @id="post-' . (int) $post_id . '"]';
    $regions = [
        'knowledge_base' => '//article//*[' . sac_faq_class_xpath( 'skb-article-content' ) . ']',
        'post_content' => $article . '//*[' . sac_faq_class_xpath( 'entry-content' ) . ' or ' . sac_faq_class_xpath( 'wp-block-post-content' ) . '][count(ancestor::article)=1]',
        'theme_content' => '//main//*[' . sac_faq_class_xpath( 'entry-content' ) . ' or ' . sac_faq_class_xpath( 'wp-block-post-content' ) . ']',
        'post_article' => $article,
        'article' => '//main//article',
        'standalone_article' => '//article[not(ancestor::aside or ancestor::nav)]',
        'main' => '//main[not(descendant::article)]',
    ];
    foreach ( $regions as $name => $selector ) {
        $nodes = $doc->query( $selector );
        if ( $nodes->length > 1 ) break;
        if ( $nodes->length === 1 && sac_visible_node( $nodes->item( 0 ) ) ) return [ $nodes->item( 0 ), $name ];
    }
    return [ null, null ];
}

function sac_verify_faq_output( $post_id, $doc = null, $root = null, $region = null, $expected = null ) {
    $stored = get_post_meta( $post_id, '_sac_faq_list', true );
    $faqs = sac_clean_frontend_faqs( $stored );
    $result = [
        'database_count' => is_array( $stored ) ? count( $stored ) : 0, 'valid_count' => count( $faqs ),
        'schema_count' => null, 'visible_count' => null, 'accordion_count' => null, 'inline_count' => null,
        'duplicate_count' => null, 'mismatch_count' => null, 'render_provider' => null, 'render_status' => 'unavailable',
        'assets_status' => 'unavailable', 'content_region' => $region,
    ];
    if ( ! $doc ) return $result;
    $schema = sac_faq_schema_pairs( $doc );
    $result['schema_count'] = array_sum( array_map( 'count', $schema ) );
    if ( ! $root ) return $result;

    $questions = [];
    foreach ( $expected ?? $faqs as $faq ) {
        $q = sac_faq_text( $faq['question'] );
        $a = sac_faq_text( $faq['answer'] );
        if ( $q !== '' && $a !== '' ) $questions[ $q ][ $a ] = $a;
    }
    $pairs = sac_faq_pairs( $doc, $root, $questions );
    foreach ( [ 'visible_count', 'accordion_count', 'inline_count', 'duplicate_count', 'mismatch_count', 'matched_schema_count', 'expected_count' ] as $field ) $result[ $field ] = 0;
    $providers = [];
    foreach ( $questions as $q => $answers ) {
        $observed = $pairs[ $q ] ?? [];
        $schema_answers = $schema[ $q ] ?? [];
        foreach ( $answers as $a ) {
            $result['expected_count']++;
            $matching = array_filter( $observed, static fn( $pair ) => $pair['answer'] === $a );
            $kinds = array_column( $matching, 'kind' );
            $schema_matches = count( array_keys( $schema_answers, $a, true ) );
            $result['visible_count'] += (int) (bool) $matching;
            $result['inline_count'] += (int) in_array( 'inline', $kinds, true );
            $result['accordion_count'] += (int) in_array( 'accordion', $kinds, true );
            $result['matched_schema_count'] += (int) ( $schema_matches > 0 );
            $result['duplicate_count'] += max( 0, count( $matching ) - 1, $schema_matches - 1 );
            $result['mismatch_count'] += (int) ( (bool) array_diff( array_column( $observed, 'answer' ), $answers )
                || (bool) array_diff( $schema_answers, $answers ) || ( $matching && ! $schema_matches ) );
            $providers = array_merge( $providers, array_column( $matching, 'provider' ) );
        }
    }
    $providers = array_values( array_unique( $providers ) );
    $result['render_provider'] = count( $providers ) > 1 ? 'mixed' : ( $providers[0] ?? null );
    $result['assets_status'] = 'not_applicable';
    if ( in_array( 'sac', $providers, true ) ) {
        $style = $doc->evaluate( 'boolean(//link[@id="sac-faq-css" or contains(@href,"/sac-faq.css")])' );
        $script = $doc->evaluate( 'boolean(//script[@id="sac-faq-js" or contains(@src,"/sac-faq.js")])' );
        $result['assets_status'] = $style && $script ? 'references_observed' : 'references_unconfirmed';
    }
    $result['render_status'] = match ( true ) {
        ! $result['expected_count'] => 'not_applicable',
        (bool) $result['duplicate_count'] => 'duplicate',
        ! $result['visible_count'] => 'missing',
        (bool) $result['mismatch_count'], $result['visible_count'] !== $result['expected_count'] => 'mismatch',
        ! $result['accordion_count'] => 'inline_only',
        default => 'verified',
    };
    return $result;
}

function sac_verify_check( $expected, $actual, $reason = 'value_comparison' ) {
    return [ 'state' => $expected === $actual ? 'verified' : 'mismatch', 'expected' => $expected, 'actual' => $actual, 'reason' => $reason ];
}

function sac_verify_section( $checks ) {
    $states = array_column( $checks, 'state' );
    return [ 'state' => ! $states ? 'not_applicable' : ( in_array( 'mismatch', $states, true ) ? 'mismatch' :
        ( in_array( 'unavailable', $states, true ) ? 'partial' : 'verified' ) ), 'items' => $checks ];
}

function sac_verify_public_change( $post, $payload ) {
    $url = sac_public_post_url( $post );
    $checked = gmdate( DATE_ATOM );
    $unavailable = [ 'state' => 'unavailable', 'checked_at' => $checked ];
    $empty = [ 'structured_data_verification' => $unavailable, 'media_verification' => $unavailable ];
    if ( ! $url ) return [ 'frontend_verification' => [ 'reason' => 'content_not_public' ] + $unavailable ] + $empty;
    $empty['faq'] = sac_verify_faq_output( $post->ID ) + [ 'checked_at' => $checked ];
    $response = sac_public_fetch( $url );
    if ( ! empty( $response['error'] ) || ! empty( $response['challenge'] ) || ( $response['status'] ?? 0 ) !== 200
        || ! class_exists( 'DOMDocument' ) || ! preg_match( '~^(text/html|application/xhtml\+xml)(?:;|$)~i', $response['type'] ?? '' ) ) {
        return [ 'frontend_verification' => [ 'reason' => ! empty( $response['challenge'] ) ? 'cloudflare_challenge' : 'public_response_unavailable',
            'http_status' => $response['status'] ?? null, 'recommended_action' => 'check_public_access' ] + $unavailable ] + $empty;
    }
    $doc = sac_verify_document( $response['body'] );
    if ( ! $doc ) return [ 'frontend_verification' => [ 'reason' => 'html_unreadable' ] + $unavailable ] + $empty;
    $page = $response['url'];
    $values = $payload['values'];
    $expected = $payload['expected'];
    $checks = $schema = $media = [];
    $selectors = [
        'title' => '//head/title',
        'description' => '//head/meta[@name="description"]/@content',
        'canonical' => '//head/link[@rel="canonical"]/@href',
        'og_title' => '//head/meta[@property="og:title"]/@content',
        'og_description' => '//head/meta[@property="og:description"]/@content',
        'og_image_id' => '//head/meta[@property="og:image"]/@content',
    ];
    $planned = $values['seo'] ?? [];
    foreach ( $selectors as $field => $selector ) {
        if ( ! array_key_exists( $field, $planned ) ) continue;
        $nodes = $doc->query( $selector );
        $actual = $nodes->item( 0 )?->textContent ?? '';
        $wanted = $planned[ $field ];
        if ( in_array( $field, [ 'canonical', 'og_image_id' ], true ) ) {
            if ( $field === 'og_image_id' ) $wanted = $planned[ $field ] ? wp_get_attachment_url( $planned[ $field ] ) : '';
            if ( $wanted === '' || $wanted === false ) {
                $checks[ $field ] = [ 'state' => 'unavailable', 'reason' => 'provider_default_or_missing_image' ];
                continue;
            }
            $actual = sac_verify_urls( $actual, $page );
            $wanted = sac_verify_urls( $wanted, $page );
        } else {
            $actual = sac_verify_text( $actual );
            $wanted = sac_verify_text( $wanted );
        }
        $checks[ $field ] = $wanted === '' ? [ 'state' => 'unavailable', 'reason' => 'provider_default' ] : sac_verify_check( $wanted, $actual );
        if ( $field === 'canonical' && $nodes->length !== 1 ) $checks['canonical_count'] = sac_verify_check( 1, $nodes->length );
    }
    $robots = $doc->evaluate( 'string(//head/meta[@name="robots"]/@content)' ) . ',' . ( $response['robots'] ?? '' );
    foreach ( [ 'noindex', 'nofollow' ] as $flag ) {
        if ( array_key_exists( $flag, $planned ) ) $checks[ $flag ] = sac_verify_check( $planned[ $flag ], (bool) preg_match( '/\b' . $flag . '\b/i', $robots ) );
    }
    [ $root, $region ] = sac_verify_content_region( $doc, $post->ID );
    if ( isset( $expected['content']['content'] ) ) {
        $checks['content'] = [ 'state' => 'unavailable', 'reason' => 'no_comparable_static_content' ];
        $before = sac_verify_document( '<body>' . ( $payload['before']['content']['content'] ?? '' ) . '</body>' );
        $after = sac_verify_document( '<body>' . $expected['content']['content'] . '</body>' );
        if ( $root && $before && $after ) {
            $old = sac_verify_items( $before, $before->query( '//body' )->item( 0 ), $page );
            $new = sac_verify_items( $after, $after->query( '//body' )->item( 0 ), $page );
            $seen = sac_verify_items( $doc, $root, $page );
            $changes = $matched = 0;
            $mismatches = [];
            $links = [];
            foreach ( $seen as $item ) if ( $item['type'] === 'a' && $item['text'] !== '' ) $links[ $item['text'] ][] = $item;
            foreach ( array_keys( $old + $new ) as $key ) {
                $n = $new[ $key ]['count'] ?? 0;
                if ( ( $old[ $key ]['count'] ?? 0 ) === $n ) continue;
                $changes++;
                $actual = $seen[ $key ]['count'] ?? 0;
                if ( $actual === $n ) {
                    $matched++;
                } elseif ( count( $mismatches ) < 20 ) {
                    $item = $new[ $key ] ?? $old[ $key ];
                    $diff = [ 'type' => $item['type'], 'index' => $item['index'], 'expected_count' => $n, 'actual_count' => $actual,
                        'expected_text' => $n ? $item['text'] : null, 'actual_text' => $actual ? $seen[ $key ]['text'] : null,
                        'reason' => $actual ? 'occurrence_count_differs' : 'not_found' ];
                    if ( $item['type'] === 'a' ) {
                        $candidates = $links[ $item['text'] ] ?? [];
                        $other = $n && ! $actual && count( $candidates ) === 1 && $candidates[0]['text'] === $item['text'] ? $candidates[0] : null;
                        $diff['expected_url'] = $n ? $item['url'] : null;
                        $diff['actual_url'] = $actual ? $seen[ $key ]['url'] : ( $other['url'] ?? null );
                        if ( $other ) $diff['reason'] = 'link_destination_differs';
                    }
                    $mismatches[] = $diff;
                }
            }
            if ( $changes ) $checks['content'] = sac_verify_check( $changes, $matched, 'changed_static_headings_tables_text_and_links' )
                + [ 'content_region' => $region, 'mismatches' => $mismatches, 'mismatch_count' => $changes - $matched ];
        }
    }
    foreach ( [ 'title' => 'h1', 'excerpt' => 'p' ] as $field => $tag ) {
        if ( ! isset( $expected['content'][ $field ] ) ) continue;
        $text = sac_verify_text( $expected['content'][ $field ] );
        $found = false;
        $field_root = $root;
        if ( $field === 'title' && $root && ! $doc->query( './/h1', $root )->length ) {
            $field_root = $doc->query( 'ancestor::article[1]|ancestor::main[not(descendant::article)]', $root )->item( 0 ) ?? $root;
        }
        if ( $field_root ) foreach ( $doc->query( './/' . $tag, $field_root ) as $node ) $found = $found || sac_verify_text( $node->textContent ) === $text;
        $checks[ 'content_' . $field ] = $root && $text !== '' ? sac_verify_check( true, $found ) : [ 'state' => 'unavailable', 'reason' => 'no_comparable_public_field' ];
    }
    if ( array_key_exists( 'faqs', $expected ) ) {
        if ( $expected['faqs'] ) {
            $planned_faq = sac_verify_faq_output( $post->ID, $doc, $root, $region, $expected['faqs'] );
            $checks['faq_visible'] = $root ? sac_verify_check( $planned_faq['expected_count'], $planned_faq['visible_count'], $planned_faq['render_status'] )
                : [ 'state' => 'unavailable', 'reason' => 'content_region_unknown' ];
            if ( in_array( $planned_faq['render_status'], [ 'duplicate', 'mismatch' ], true ) ) $checks['faq_visible']['state'] = 'mismatch';
            $schema['faq_page'] = $root ? sac_verify_check( $planned_faq['expected_count'], $planned_faq['matched_schema_count'] )
                : [ 'state' => 'unavailable', 'reason' => 'content_region_unknown' ];
        } else {
            $schema['faq_page'] = [ 'state' => 'unavailable', 'reason' => 'other_faq_providers_may_render' ];
        }
    }
    $images = [];
    if ( isset( $expected['content']['featured_image_id'] ) ) $images['featured'] = $expected['content']['featured_image_id'];
    if ( isset( $expected['media']['alt_text'] ) ) $images['alt'] = $expected['media']['id'];
    foreach ( $images as $kind => $id ) {
        $media[ $kind ] = [ 'state' => 'unavailable', 'reason' => 'image_or_theme_markup_unknown' ];
        if ( ! $id ) continue;
        $sizes = array_keys( wp_get_attachment_metadata( $id )['sizes'] ?? [] );
        $urls = array_filter( array_map( static fn( $size ) => wp_get_attachment_image_url( $id, $size ), array_merge( [ 'full' ], $sizes ) ) );
        foreach ( $doc->query( '//img[@src]' ) as $img ) {
            $class = $img->getAttribute( 'class' );
            if ( $kind === 'featured' && ! preg_match( '/(?:^|\s)(?:wp-post-image|attachment-post-thumbnail)(?:\s|$)/', $class ) ) continue;
            $matches = in_array( sac_verify_urls( $img->getAttribute( 'src' ), $page ), $urls, true ) || preg_match( '/(?:^|\s)wp-image-' . $id . '(?:\s|$)/', $class );
            if ( $kind === 'featured' ) {
                $media[ $kind ] = sac_verify_check( true, (bool) $matches );
                if ( $matches ) break;
            } elseif ( $matches ) {
                $media[ $kind ] = sac_verify_check( $expected['media']['alt_text'], $img->getAttribute( 'alt' ) );
                if ( $media[ $kind ]['state'] === 'verified' ) break;
            }
        }
    }
    if ( isset( $checks['og_image_id'] ) ) $media['og_image'] = $checks['og_image_id'];
    foreach ( array_intersect( [ 'terms', 'custom_fields', 'slug', 'author_id', 'parent_id' ], array_keys( $expected['content'] ?? [] ) ) as $field ) {
        $checks[ 'content_' . $field ] = [ 'state' => 'unavailable', 'reason' => 'theme_output_not_standardized' ];
    }
    if ( array_intersect( [ 'title', 'caption', 'description' ], array_keys( $expected['media'] ?? [] ) ) ) {
        $media['attachment_text'] = [ 'state' => 'unavailable', 'reason' => 'theme_output_not_standardized' ];
    }
    $section = sac_verify_section( $checks ) + [ 'checked_at' => $checked, 'http_status' => 200, 'url' => $page, 'robots' => trim( $robots, ',' ),
        'cache_headers' => $response['cache_headers'] ?? [] ];
    if ( $section['state'] === 'mismatch' && preg_match( '/\b(?:hit|stale)\b/i', implode( ' ', $section['cache_headers'] ) ) ) {
        $section['state'] = 'stale_cache';
        $section['recommended_action'] = 'retry_cache_purge_and_verify';
    }
    return [ 'frontend_verification' => $section, 'structured_data_verification' => sac_verify_section( $schema ) + [ 'checked_at' => $checked ],
        'media_verification' => sac_verify_section( $media ) + [ 'checked_at' => $checked ],
        'faq' => sac_verify_faq_output( $post->ID, $doc, $root, $region ) + [ 'checked_at' => $checked ] ];
}
