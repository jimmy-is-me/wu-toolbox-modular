<?php
defined( 'ABSPATH' ) || exit;

function sac_verify_document( $html ) {
    if ( ! class_exists( 'DOMDocument' ) ) return null;
    $doc = new DOMDocument();
    return $doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) ? new DOMXPath( $doc ) : null;
}

function sac_normalize_visible_text( $text ) {
    return trim( preg_replace( '/[\s\p{Z}]+/u', ' ', $text ) ?? '' );
}

function sac_visible_node( $node ) {
    for ( ; $node instanceof DOMElement; $node = $node->parentNode ) {
        if ( $node->hasAttribute( 'hidden' ) || $node->getAttribute( 'aria-hidden' ) === 'true'
            || in_array( $node->tagName, [ 'script', 'style', 'template', 'noscript' ], true )
            || preg_match( '/(?:^|;)\s*(?:display\s*:\s*none|visibility\s*:\s*(?:hidden|collapse))\s*(?:!important\s*)?(?:;|$)/i', $node->getAttribute( 'style' ) ) ) return false;
    }
    return true;
}

function sac_faq_node_text( $node ) {
    if ( $node instanceof DOMText ) return $node->nodeValue;
    if ( ! sac_visible_node( $node ) ) return '';
    $text = '';
    foreach ( $node->childNodes as $child ) $text .= sac_faq_node_text( $child );
    return preg_match( '/^(?:h[1-6]|p|div|li|ul|ol|br|td|th|blockquote)$/', $node->nodeName ) ? ' ' . $text . ' ' : $text;
}

function sac_faq_text( $html ) {
    $fragment = sac_verify_document( '<body>' . $html . '</body>' );
    $body = $fragment ? $fragment->query( '//body' )->item( 0 ) : null;
    return $body ? sac_normalize_visible_text( sac_faq_node_text( $body ) ) : trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
}

function sac_faq_pairs( $xpath, $root, $questions = [] ) {
    $pairs = [];
    $add = static function ( $question, $answer, $kind, $provider ) use ( &$pairs ) {
        $question = sac_normalize_visible_text( $question );
        $answer = sac_normalize_visible_text( $answer );
        if ( $question !== '' && $answer !== '' ) $pairs[ $question ][] = compact( 'answer', 'kind', 'provider' );
    };
    foreach ( $xpath->query( './/details[summary]', $root ) as $details ) {
        if ( ! sac_visible_node( $details ) ) continue;
        $summary = $xpath->query( './summary[1]', $details )->item( 0 );
        $label = $xpath->query( './h3|./span[1]', $summary )->item( 0 ) ?? $summary;
        if ( ! sac_visible_node( $summary ) ) continue;
        $answer = '';
        foreach ( $details->childNodes as $child ) {
            if ( $child->nodeName !== 'summary' ) $answer .= sac_faq_node_text( $child );
        }
        $class = ' ' . $details->getAttribute( 'class' ) . ' ';
        $provider = str_contains( $class, ' sac-faq-item ' ) ? 'sac' : ( str_contains( $class, ' wutm-faq-item ' ) ? 'wutm_shortcode' : 'native_details' );
        $add( sac_faq_node_text( $label ), $answer, 'accordion', $provider );
    }
    foreach ( [ 'yoast' => [ 'schema-faq-section', 'schema-faq-question', 'schema-faq-answer' ], 'rank_math' => [ 'rank-math-list-item', 'rank-math-question', 'rank-math-answer' ] ] as $provider => [ $item_class, $question_class, $answer_class ] ) {
        foreach ( $xpath->query( './/*[' . sac_faq_class_xpath( $item_class ) . ']', $root ) as $item ) {
            if ( $xpath->evaluate( 'boolean(ancestor::details)', $item ) ) continue;
            $q = $xpath->query( './/*[' . sac_faq_class_xpath( $question_class ) . ']', $item )->item( 0 );
            $a = $xpath->query( './/*[' . sac_faq_class_xpath( $answer_class ) . ']', $item )->item( 0 );
            if ( $q && $a ) $add( sac_faq_node_text( $q ), sac_faq_node_text( $a ), 'inline', $provider );
        }
    }
    $selector = './/h2|.//h3|.//h4|.//h5|.//h6|.//p';
    foreach ( $xpath->query( $selector, $root ) as $node ) {
        if ( $xpath->evaluate( 'boolean(ancestor::details|ancestor::*[' . sac_faq_class_xpath( 'schema-faq-section' ) . ' or ' . sac_faq_class_xpath( 'rank-math-list-item' ) . '])', $node ) ) continue;
        $question = sac_faq_inline_question( $node, $questions );
        if ( ! isset( $questions[ $question ] ) ) continue;
        $answer = '';
        for ( $next = $node->nextSibling; $next; $next = $next->nextSibling ) {
            if ( ! $next instanceof DOMElement ) {
                if ( $next instanceof DOMText && trim( $next->nodeValue ) !== '' ) break;
                continue;
            }
            if ( ! in_array( $next->tagName, [ 'p', 'ul', 'ol', 'blockquote' ], true ) ) break;
            if ( isset( $questions[ sac_faq_inline_question( $next, $questions ) ] ) ) break;
            $answer .= ' ' . sac_faq_node_text( $next );
            if ( in_array( sac_normalize_visible_text( $answer ), $questions[ $question ], true ) ) break;
        }
        $add( $question, $answer, 'inline', 'inline' );
    }
    return $pairs;
}

function sac_faq_inline_question( $node, $questions ) {
    $label = sac_normalize_visible_text( sac_faq_node_text( $node ) );
    if ( isset( $questions[ $label ] ) ) return $label;
    // Existing articles commonly number questions as “Q1：”. Compare the label without that prefix.
    return preg_replace( '/^Q\s*[0-9]+\s*[:：]\s*/iu', '', $label ) ?? $label;
}

function sac_faq_class_xpath( $class ) {
    return 'contains(concat(" ", normalize-space(@class), " "), " ' . $class . ' ")';
}

function sac_faq_schema_pairs( $xpath ) {
    $pairs = [];
    $visit = static function ( $node ) use ( &$visit, &$pairs ) {
        if ( in_array( 'FAQPage', (array) ( $node['@type'] ?? [] ), true ) ) {
            foreach ( (array) ( $node['mainEntity'] ?? [] ) as $item ) {
                if ( is_string( $item['name'] ?? null ) && is_string( $item['acceptedAnswer']['text'] ?? null ) ) {
                    $pairs[ sac_faq_text( $item['name'] ) ][] = sac_faq_text( $item['acceptedAnswer']['text'] );
                }
            }
        }
        foreach ( $node as $child ) if ( is_array( $child ) ) $visit( $child );
    };
    foreach ( $xpath->query( '//script[translate(@type,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="application/ld+json"]' ) as $script ) {
        $schema = json_decode( $script->textContent, true, 24 );
        if ( is_array( $schema ) ) $visit( $schema );
    }
    return $pairs;
}
