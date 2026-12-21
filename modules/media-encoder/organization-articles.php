<?php
defined('ABSPATH') || exit;

function wme_url_identity(string $url): string {
    $parts=wp_parse_url($url);
    if (!is_array($parts) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) return '';
    if (isset($parts['scheme']) && (!in_array(strtolower($parts['scheme']),['https','http'],true) || empty($parts['host']))) return '';
    $path=$parts['path']??'';
    if ($path==='' || $path[0]!=='/') return '';
    return strtolower($parts['host']??(string)wp_parse_url(home_url(),PHP_URL_HOST)).(isset($parts['port'])?':'.$parts['port']:'').rawurldecode($path);
}

/** Only core image/gallery and ordinary HTML image attributes may be rewritten. */
function wme_article_plan(string $content, array $map, string $leaf): array {
    $aliases=[];
    foreach ($map as $from=>$to) if ($key=wme_url_identity($from)) $aliases[$key]=[$from,$to];
    $changes=[];
    $manual=false;
    $mentions=static fn(string $value): bool => str_contains(rawurldecode($value),$leaf);
    $replace=static function(string $value) use ($aliases,&$changes,$mentions,&$manual): string {
        $pair=$aliases[wme_url_identity($value)]??null;
        if (!$pair) {
            if ($mentions($value)) $manual=true;
            return $value;
        }
        [$from,$to]=$pair;
        $changes[$from]=$to;
        return $to;
    };
    $html=static function(string $fragment) use ($replace,$mentions,&$manual): string {
        if (!class_exists('WP_HTML_Tag_Processor')) {
            if ($mentions($fragment)) $manual=true;
            return $fragment;
        }
        if (preg_match('/elementor|greenshift|data-gs-/i',$fragment)) {
            if ($mentions($fragment)) $manual=true;
            return $fragment;
        }
        $tags=new WP_HTML_Tag_Processor($fragment);
        while ($tags->next_tag()) {
            if (!in_array($tags->get_tag(),['IMG','SOURCE'],true)) continue;
            $src=$tags->get_attribute('src');
            if (is_string($src) && ($next=$replace($src))!==$src) $tags->set_attribute('src',$next);
            $set=$tags->get_attribute('srcset');
            if (!is_string($set)) continue;
            if (stripos($set,'data:')!==false) { if ($mentions($set)) $manual=true; continue; }
            $next=preg_replace_callback('~(^|,)(\s*)([^\s,]+)(?=\s|,|$)~',static fn($match)=>$match[1].$match[2].$replace($match[3]),$set);
            if ($next!==$set) $tags->set_attribute('srcset',$next);
        }
        $updated=$tags->get_updated_html();
        if ($mentions($updated)) $manual=true;
        return $updated;
    };
    // Traverse registered core content containers, leaving third-party blocks opaque.
    $walk=static function(array $blocks) use (&$walk,$html,$replace,$mentions,&$manual): array {
        $containers=['core/group','core/columns','core/column','core/cover','core/media-text','core/gallery','core/details'];
        $editable=['core/image','core/html','core/freeform','core/paragraph','core/list-item','core/quote'];
        foreach ($blocks as &$block) {
            $name=$block['blockName'];
            if ($name!==null && !in_array($name,$containers,true) && !in_array($name,$editable,true)) {
                if ($mentions(serialize_block($block))) $manual=true;
                continue;
            }
            if ($block['innerBlocks']) $block['innerBlocks']=$walk($block['innerBlocks']);
            foreach ($block['innerContent'] as &$fragment) if (is_string($fragment)) $fragment=$html($fragment);
            unset($fragment);
            if ($name==='core/image' && is_string($block['attrs']['url']??null)) $block['attrs']['url']=$replace($block['attrs']['url']);
        }
        unset($block);
        return $blocks;
    };
    $new=serialize_blocks($walk(parse_blocks($content)));
    if ($mentions($new)) $manual=true;
    if ($new===$content) $changes=[];
    return ['content'=>$changes?$new:$content,'changes'=>$changes,'manual'=>$manual];
}

function wme_article_candidates(int $attachment, string $leaf, int $after): array {
    global $wpdb;
    $key='_wme_article_undo_'.$attachment;
    $plain='%'.$wpdb->esc_like($leaf).'%';
    $encoded='%'.$wpdb->esc_like(rawurlencode($leaf)).'%';
    $where=$wpdb->prepare("p.post_type NOT IN ('attachment','revision') AND p.post_status NOT IN ('trash','auto-draft','inherit')
        AND (p.post_content LIKE %s OR p.post_content LIKE %s OR EXISTS
        (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND
        (m.meta_key=%s OR (m.meta_key NOT LIKE %s AND (m.meta_value LIKE %s OR m.meta_value LIKE %s)))))",$plain,$encoded,$key,$wpdb->esc_like('_wutm_').'%',$plain,$encoded);
    $count=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p WHERE $where");
    if ($wpdb->last_error) throw new RuntimeException('無法查詢文章引用');
    $ids=$wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} p WHERE $where AND ID>%d ORDER BY ID LIMIT 11",$after));
    if ($wpdb->last_error) throw new RuntimeException('無法查詢文章引用');
    $inContent=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type NOT IN ('attachment','revision')
        AND post_status NOT IN ('trash','auto-draft','inherit') AND (post_content LIKE %s OR post_content LIKE %s)",$plain,$encoded));
    if ($wpdb->last_error) throw new RuntimeException('無法查詢文章內容');
    return [$count,$ids,$inContent];
}

function wme_article_report(int $attachment, string $leaf, int $after=0): array {
    [$count,$ids,$inContent]=wme_article_candidates($attachment,$leaf,$after);
    $map=wme_replacement_urls($attachment);
    $rows=[];
    foreach (array_slice($ids,0,10) as $id) {
        $id=(int)$id;
        if (!current_user_can('edit_post',$id)) continue;
        $post=get_post($id);
        if (!$post) continue;
        $canEdit=wme_article_can_edit($post);
        $plan=$canEdit?wme_article_plan($post->post_content,$map,$leaf):['changes'=>[],'manual'=>true];
        $undo=get_post_meta($id,'_wme_article_undo_'.$attachment,true);
        $fingerprint=hash('sha256',$post->post_content);
        $rows[]=['id'=>$id,'title'=>get_the_title($id)?:'#'.$id,'url'=>get_edit_post_link($id,'raw'),
            'view'=>$post->post_status==='publish' && is_post_publicly_viewable($post)?get_permalink($post):'',
            'changes'=>$canEdit?$plan['changes']:[],
            'manual'=>!$canEdit || $plan['manual'] || !$plan['changes'],
            'approve'=>$canEdit && $plan['changes']?wp_create_nonce('wme_article_'.$attachment.'_'.$id.'_'.$fingerprint.'_'.hash('sha256',$plan['content'])):'',
            'undo'=>is_array($undo) && ($undo['after']??'')===$fingerprint?wp_create_nonce('wme_undo_'.$attachment.'_'.$id.'_'.$fingerprint):''];
    }
    return ['articles'=>$rows,'candidates'=>$count,'contentMatches'=>$inContent,'nextArticle'=>count($ids)>10?(int)$ids[9]:0];
}

function wme_apply_article(int $attachment, int $id, string $leaf, string $approval, bool $undo): array {
    if (!current_user_can('edit_post',$id)) throw new RuntimeException('沒有編輯這篇文章的權限');
    if (!function_exists('wp_check_post_lock')) require_once ABSPATH.'wp-admin/includes/post.php';
    if (wp_check_post_lock($id)) throw new RuntimeException('另一位使用者正在編輯文章');
    $post=get_post($id);
    if (!$post) throw new RuntimeException('文章已不存在');
    $before=$post->post_content;
    $hash=hash('sha256',$before);
    $key='_wme_article_undo_'.$attachment;
    $saved=get_post_meta($id,$key,true);
    if ($undo) {
        if (!is_array($saved) || ($saved['after']??'')!==$hash || !wp_verify_nonce($approval,'wme_undo_'.$attachment.'_'.$id.'_'.$hash)) {
            throw new RuntimeException('文章已變更，請在編輯器檢查版本紀錄');
        }
        $wanted=$saved['before'];
        foreach (get_post_meta($attachment,'_wutm_media_retired',false) as $file) {
            if (str_contains(rawurldecode($wanted),basename($file))) throw new RuntimeException('請先復原這篇文章需要的舊檔');
        }
    } else {
        if (!wme_article_can_edit($post)) throw new RuntimeException('此文章需人工確認');
        $plan=wme_article_plan($before,wme_replacement_urls($attachment),$leaf);
        $wanted=$plan['content'];
        if (!$plan['changes'] || !wp_verify_nonce($approval,'wme_article_'.$attachment.'_'.$id.'_'.$hash.'_'.hash('sha256',$wanted))) {
            throw new RuntimeException('文章或附件已變更，請重新預覽');
        }
        // Preserve a chain only while this undo record still describes the current content.
        $baseline=is_array($saved) && ($saved['after']??'')===$hash?$saved['before']:$before;
        $entry=['before'=>$baseline,'after'=>hash('sha256',$wanted)];
        update_post_meta($id,$key,wp_slash($entry));
        if (get_post_meta($id,$key,true)!==$entry) throw new RuntimeException('無法保存回復資料，文章未更新');
    }
    $result=wp_update_post(wp_slash(['ID'=>$id,'post_content'=>$wanted]),true);
    $stored=(string)get_post_field('post_content',$id,'raw');
    if (is_wp_error($result) || !$result || $stored!==$wanted) {
        if ($stored!==$before) {
            // Preserve the recovery copy even if a third-party save hook changed the output.
            update_post_meta($id,$key,wp_slash(['before'=>$undo?$wanted:$baseline,'after'=>hash('sha256',$stored)]));
        } elseif (!$undo) {
            if (is_array($saved)) update_post_meta($id,$key,wp_slash($saved));
            else delete_post_meta($id,$key);
        }
        throw new RuntimeException('文章儲存結果與預覽不同，請重新檢查並視需要回復內容');
    }
    if ($undo) delete_post_meta($id,$key);
    return ['message'=>$undo?'已回復文章內容。':'已更新文章圖片網址，請再次檢查引用。'];
}

function wme_article_can_edit(WP_Post $post): bool {
    return !in_array($post->post_type,['attachment','revision'],true)
        && !in_array($post->post_status,['trash','auto-draft','inherit'],true)
        && (in_array($post->post_type,['post','page','product','wp_block'],true) || post_type_supports($post->post_type,'editor'))
        && !get_post_meta($post->ID,'_elementor_data',true)
        && get_post_meta($post->ID,'_elementor_edit_mode',true)!=='builder'
        && strlen($post->post_content)<=1048576;
}
