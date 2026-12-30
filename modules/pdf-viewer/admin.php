<?php
defined('ABSPATH') || exit;

function wutm_pdf_admin_url($tab='list', $id=0) {
    return add_query_arg(['page'=>'wu-pdf-viewer','tab'=>$tab,'viewer'=>$id], admin_url('admin.php'));
}

function wutm_pdf_guard() {
    if (!wutm_can_configure('pdf-viewer')) wp_die('權限不足。', '', ['response'=>403]);
}

add_action('admin_menu', static function () {
    $hook = add_submenu_page('wu-toolbox-modular','PDF 檢視器','PDF 檢視器','manage_options','wu-pdf-viewer','wutm_pdf_admin');
    if (!$hook) return;
    add_action('load-'.$hook, static function () {
        wutm_pdf_guard();
        if (in_array($_GET['tab'] ?? '', ['edit','copy','check'], true)) wp_enqueue_media();
        wp_enqueue_script('wutm-pdf-picker',WUTM_URL.'modules/pdf-viewer/picker.js',[],WUTM_VERSION,true);
        wp_enqueue_style('wutm-pdf-admin',WUTM_URL.'modules/pdf-viewer/admin.css',[],WUTM_VERSION);
    });
});

function wutm_pdf_submitted() {
    $data = wp_unslash((array)($_POST['pdf'] ?? []));
    foreach (['download','heading','open','sidebar','search','full','border'] as $key) $data[$key] = !empty($data[$key]);
    return wutm_pdf_options($data);
}

add_action('admin_post_wutm_pdf_save', static function () {
    wutm_pdf_guard();
    $id = absint($_POST['viewer'] ?? 0);
    check_admin_referer('wutm_pdf_save_'.$id);
    if ($id && !wutm_pdf_record($id)) wp_die('找不到這份設定。');
    if ($id && !empty($_POST['remove'])) {
        if (!wp_delete_post($id,true)) wp_die('無法移除設定。');
        wp_safe_redirect(wutm_pdf_admin_url());
        exit;
    }
    $a = wutm_pdf_submitted();
    if (!empty($_POST['defaults'])) {
        unset($a['id'],$a['title']);
        update_option('wutm_pdf_defaults',$a,false);
        $url = wutm_pdf_admin_url('defaults');
    } else {
        $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        $url = wutm_pdf_source($a['id']);
        if (!$name || !$url || !current_user_can('read_post',$a['id'])) wp_die('請填寫管理名稱並選取公開的 PDF。');
        $id = wp_insert_post(wp_slash(['ID'=>$id,'post_type'=>'wutm_pdf_viewer','post_title'=>$name,
            'post_excerpt'=>wp_basename(wp_parse_url($url,PHP_URL_PATH)),'post_status'=>'publish',
            'meta_input'=>['_wutm_pdf'=>$a]]), true);
        if (is_wp_error($id) || !$id) wp_die('文件未儲存，請再試一次。');
        $url = wutm_pdf_admin_url('edit',$id);
    }
    wp_safe_redirect(add_query_arg('saved',1,$url));
    exit;
});

add_action('wp_ajax_wutm_pdf_preview', static function () {
    wutm_pdf_guard();
    check_ajax_referer('wutm_pdf_preview','token');
    $html = wutm_pdf_render(wutm_pdf_submitted());
    send_frame_options_header();
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="zh-Hant"><head><meta charset="utf-8">';
    wp_print_styles(['wutm-pdf']);
    echo '</head><body>'.$html;
    wp_scripts()->do_items(['wutm-pdf'], 1);
    echo '</body></html>';
    exit;
});

function wutm_pdf_copy($id) {
    echo '<input readonly aria-label="短代碼" value="'.esc_attr('[wutm_pdf viewer_id="'.$id.'"]').'"> <button type="button" class="button" data-copy>複製短代碼</button>';
}

function wutm_pdf_references($ids) {
    global $wpdb;
    $refs = [];
    if (!$ids) return $refs;
    $cursor = 0;
    do {
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT ID,post_content FROM {$wpdb->posts} WHERE ID>%d AND post_type IN ('post','page')
             AND post_status IN ('publish','private','draft','future','pending') AND post_content LIKE %s ORDER BY ID LIMIT 50",
            $cursor, '%'.$wpdb->esc_like('[wutm_pdf').'%'));
        foreach ($rows as $row) {
            $cursor = (int)$row->ID;
            if (!current_user_can('edit_post',$cursor)) continue;
            preg_match_all('/'.get_shortcode_regex(['wutm_pdf']).'/s',$row->post_content,$matches,PREG_SET_ORDER);
            foreach ($matches as $m) {
                if ($m[1]==='[' && $m[6]===']') continue;
                $key = absint(shortcode_parse_atts($m[3])['viewer_id'] ?? 0);
                if (in_array($key,$ids,true)) $refs[$key][$cursor] = $cursor;
            }
        }
    } while (count($rows)===50);
    return $refs;
}

function wutm_pdf_list() {
    $term = sanitize_text_field(wp_unslash($_GET['q'] ?? ''));
    $page = max(1,absint($_GET['paged'] ?? 1));
    $query = new WP_Query(['post_type'=>'wutm_pdf_viewer','post_status'=>'publish','orderby'=>'modified',
        's'=>$term,'posts_per_page'=>10,'paged'=>$page]);
    $refs = wutm_pdf_references(wp_list_pluck($query->posts,'ID'));
    ?>
    <form method="get"><input type="hidden" name="page" value="wu-pdf-viewer">
        <input type="search" name="q" aria-label="文件名稱或檔名" placeholder="文件名稱或 PDF 檔名" value="<?php echo esc_attr($term); ?>">
        <button class="button">搜尋</button> <a class="button button-primary" href="<?php echo esc_url(wutm_pdf_admin_url('edit')); ?>">新增 PDF</a>
    </form>
    <p>引用只計算你可編輯的文章及頁面正文中的固定短代碼。頁面編輯器、樣板及其他欄位可能另有使用。</p>
    <div style="overflow:auto"><table class="widefat striped"><thead><tr><th>文件名稱</th><th>PDF 檔案</th><th>短代碼</th><th>更新日期</th><th>操作</th></tr></thead><tbody>
    <?php if (!$query->posts) echo '<tr><td colspan="5">沒有符合的文件。選擇「新增 PDF」即可開始。</td></tr>';
    foreach ($query->posts as $post):
        $id = $post->ID;
        $links = $refs[$id] ?? [];
        $file = wutm_pdf_source(get_post_meta($id,'_wutm_pdf',true)['id'] ?? 0);
        ?>
        <tr><td><strong><?php echo esc_html($post->post_title); ?></strong>
        <details><summary>引用 <?php echo count($links); ?> 篇</summary>
        <?php foreach ($links as $pid) echo '<a href="'.esc_url(get_edit_post_link($pid)).'">'.esc_html(get_the_title($pid) ?: '#'.$pid).'</a><br>'; ?>
        </details></td>
        <td><?php echo esc_html($file ? wp_basename(wp_parse_url($file,PHP_URL_PATH)) : '附件失效或未公開'); ?></td>
        <td><?php wutm_pdf_copy($id); ?></td><td><?php echo esc_html(get_post_modified_time('Y-m-d H:i',false,$post)); ?></td>
        <td><a href="<?php echo esc_url(wutm_pdf_admin_url('edit',$id).'#preview'); ?>">預覽</a> ·
        <a href="<?php echo esc_url(wutm_pdf_admin_url('edit',$id)); ?>">編輯</a> ·
        <a href="<?php echo esc_url(wutm_pdf_admin_url('copy',$id)); ?>">複製設定</a>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-remove="<?php echo count($links); ?>">
            <?php wp_nonce_field('wutm_pdf_save_'.$id); ?>
            <input type="hidden" name="action" value="wutm_pdf_save"><input type="hidden" name="viewer" value="<?php echo $id; ?>">
            <button type="submit" class="button-link-delete" name="remove" value="1">移除設定</button>
        </form></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php echo wp_kses_post(paginate_links(['base'=>add_query_arg('paged','%#%'),'current'=>$page,'total'=>$query->max_num_pages]));
}

function wutm_pdf_edit($tab) {
    $defaults = $tab === 'defaults';
    $id = $defaults ? 0 : absint($_GET['viewer'] ?? 0);
    $record = wutm_pdf_record($id);
    if ($id && !$record) wp_die('找不到文件設定。');
    $a = wutm_pdf_options((array)($id ? get_post_meta($id,'_wutm_pdf',true) : get_option('wutm_pdf_defaults',[])));
    if ($tab==='copy') $id=0;
    if ($id) wutm_pdf_copy($id);
    ?>
    <p><a href="<?php echo esc_url(wutm_pdf_admin_url()); ?>">返回文件管理</a></p>
    <p><?php echo $defaults ? '只套用到日後新增的文件，不影響既有文件、區塊及附件短代碼。' : '選取公開 PDF、調整設定並儲存後，將固定短代碼貼到文章。修改後所有引用同步生效，必要時請清除網頁快取。'; ?></p>
    <form method="post" id="pdf-config" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <?php wp_nonce_field('wutm_pdf_save_'.$id); ?>
    <input type="hidden" name="action" value="wutm_pdf_save"><input type="hidden" name="viewer" value="<?php echo $id; ?>">
    <div class="wupdf-fields">
    <?php if ($defaults): ?><input type="hidden" name="defaults" value="1">
    <?php else: ?>
        <label>管理用文件名稱<input required name="name" value="<?php echo esc_attr(($record->post_title ?? '').($tab==='copy'?' 副本':'')); ?>"></label>
        <div><button class="button" data-select type="button">選取或更換 PDF</button>
        <input type="hidden" name="pdf[id]" value="<?php echo $a['id']; ?>"><span role="status"><?php echo esc_html($a['id'] ? get_the_title($a['id']) : '尚未選擇'); ?></span></div>
        <label>前台標題<input name="pdf[title]" placeholder="預設使用附件標題" value="<?php echo esc_attr($a['title']); ?>"></label>
    <?php endif; ?>
    <?php foreach (['height'=>['桌機高度 px',320,1200],'mobile'=>['手機高度 px',260,1000],'page'=>['起始頁碼',1,999999],'radius'=>['圓角 px',0,40]] as $k=>$v): ?>
        <label><?php echo esc_html($v[0]); ?><input type="number" required name="pdf[<?php echo $k; ?>]" min="<?php echo $v[1]; ?>" max="<?php echo $v[2]; ?>" value="<?php echo $a[$k]; ?>"></label>
    <?php endforeach; ?>
    <label>初始縮放<select name="pdf[zoom]"><?php foreach (['width'=>'符合寬度','page'=>'符合頁面','actual'=>'100%'] as $k=>$label) echo '<option value="'.$k.'" '.selected($a['zoom'],$k,false).'>'.$label.'</option>'; ?></select></label>
    <?php foreach (['heading'=>'顯示標題','sidebar'=>'縮圖側欄','search'=>'搜尋','download'=>'下載按鈕','open'=>'另開 PDF','full'=>'全螢幕','border'=>'顯示邊框'] as $k=>$label): ?>
        <label><input type="checkbox" name="pdf[<?php echo $k; ?>]" value="1" <?php checked($a[$k]); ?>> <?php echo esc_html($label); ?></label>
    <?php endforeach; ?>
    </div><p>手機預設符合寬度。隱藏按鈕無法保護公開檔案，載入失敗時仍提供另開連結。</p>
    <button class="button button-primary"><?php echo $defaults?'儲存預設值':'儲存並產生短代碼'; ?></button>
    </form>
    <?php if (!$defaults): ?><h2 id="preview">即時預覽</h2>
    <iframe title="文件預覽" data-token="<?php echo esc_attr(wp_create_nonce('wutm_pdf_preview')); ?>" allowfullscreen></iframe><?php endif;
}

function wutm_pdf_admin() {
    wutm_pdf_guard();
    $tab = sanitize_key($_GET['tab'] ?? 'list');
    wutm_admin_page_open('PDF 檢視器','集中管理多份文件，日後更換檔案可沿用同一組短代碼。');
    echo '<div id="wupdf-admin"><nav class="nav-tab-wrapper">';
    foreach (['list'=>'PDF 文件管理','edit'=>'新增 PDF','defaults'=>'顯示設定','check'=>'閱讀環境檢查'] as $key=>$label) {
        echo '<a class="nav-tab '.($tab===$key?'nav-tab-active':'').'" href="'.esc_url(wutm_pdf_admin_url($key)).'">'.$label.'</a>';
    }
    echo '</nav><section class="wu-info-panel">';
    if (!empty($_GET['saved'])) echo '<p role="status">已儲存設定。</p>';
    if ($tab==='check') {
        echo '<div data-base="'.esc_url(WUTM_URL.'modules/pdf-viewer/').'"><h2>閱讀環境檢查</h2><p>重新檢查會實際繪製內建文件。「測試閱讀」可選擇媒體庫 PDF，確認這台瀏覽器能讀取文件。</p>
        <button type="button" class="button" data-check>重新檢查</button> <button type="button" class="button button-primary" data-test>測試閱讀</button>
        <table class="widefat"><tbody>';
        foreach (['PDF 閱讀引擎','Web Worker','必要資源','PDF 文件存取','閱讀測試'] as $item) echo '<tr><th>'.$item.'</th><td role="status">尚未檢查</td></tr>';
        echo '</tbody></table><details><summary>詳細結果與排除方式</summary><pre></pre></details><canvas hidden></canvas></div>';
    } elseif (in_array($tab,['edit','copy','defaults'],true)) wutm_pdf_edit($tab);
    else wutm_pdf_list();
    echo '</section></div>';
    wutm_admin_page_close();
}
