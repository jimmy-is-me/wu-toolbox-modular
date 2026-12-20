<?php
defined('ABSPATH') || exit;

function wme_panels(array $s): void {
    $active=$s['profile']??'預設';
    $profile=wme_profile();
    $profiles=$s['profiles']??[$active=>array_intersect_key($profile,wme_fields()['stamp']+wme_fields()['privacy'])];
    foreach (wme_fields() as $group=>$fields): ?>
    <section id="wme-<?php echo esc_attr($group); ?>" role="tabpanel" aria-labelledby="wme-tab-<?php echo esc_attr($group); ?>" hidden>
      <div class="wme-panel">
      <?php if ($group==='stamp'): ?>
        <h2>自動浮水印</h2>
        <p><strong>已儲存設定</strong> · 自動套印<?php echo $profile['auto']?'開啟':'關閉'; ?> · WebP 轉換<?php echo !empty($s['webp_enabled'])?'開啟':'關閉'; ?></p>
        <ul>
          <?php if (empty($s['webp_enabled'])): ?><li>若希望套印後輸出 WebP，可另外開啟「格式轉換 → 上傳時自動轉換」。</li><?php endif; ?>
          <?php if (!$profile['auto']): ?><li>請在下方開啟「上傳時自動套印」，再按「儲存全部設定」。</li><?php endif; ?>
          <?php if (!empty($_COOKIE['wutm_skip_stamp'])): ?><li>此瀏覽器目前暫停套印。請在上傳視窗取消「略過浮水印」，或等 15 分鐘再試。</li><?php endif; ?>
          <li>預覽不會修改舊圖。儲存後請新上傳一張照片，到「處理紀錄」查看是否套印或略過原因。</li>
        </ul>
        <div class="wme-row"><label>載入設定檔
          <select id="wme-presets" data-profiles="<?php echo esc_attr(wp_json_encode($profiles)); ?>">
          <?php foreach ($profiles as $name=>$values): ?><option <?php echo (string)$name===(string)$active?'selected':''; ?>><?php echo esc_html($name); ?></option><?php endforeach; ?>
          </select></label>
          <label>另存或更新名稱 <input form="wme-save" name="profile" maxlength="40" required value="<?php echo esc_attr($active); ?>"></label>
        </div>
        <p>以新名稱儲存即可新增並啟用設定檔。包含 EXIF 和排除規則。支援媒體庫、區塊編輯器和 WordPress REST 媒體上傳。同時開啟 WebP 轉換時，符合條件的新圖會先套印再輸出 WebP。上傳品牌素材前請勾選略過。</p>
        <p>預覽取最近可用圖片，不會修改原圖。預設使用內建繁中字型，無須下載。變數可用 {site_name}、{site_domain}、{year}、{author}、{copyright}。多筆排除條件以逗號分隔。</p>
        <div class="wme-studio"><div>
      <?php else: ?>
        <h2>EXIF 隱私</h2>
        <p>自動清理新上傳的支援圖片，保留 EXIF 作者、著作權和 ICC。所有重新編碼僅寫回允許的欄位。清理後原圖只留加密備份，優先於保留公開原檔設定。略過的圖片不會清理，敏感照片請先在本機移除定位。</p>
      <?php endif; ?>
      <?php foreach ($fields as $key=>$spec): $value=$profile[$key]; ?>
        <label class="wme-field"><span><?php echo esc_html($spec[0]); ?></span>
        <?php if (is_array($spec[2]??null)):
            $choices=$spec[2];
            if ($key==='font') {
                $fonts=array_keys(wme_fonts());
                $choices=[''=>'內建 Noto Sans TC']+array_combine($fonts,$fonts);
            } ?>
            <select form="wme-save" name="wm[<?php echo esc_attr($key); ?>]">
            <?php foreach ($choices as $k=>$label): ?><option value="<?php echo esc_attr($k); ?>" <?php echo $value===$k?'selected':''; ?>><?php echo esc_html($label); ?></option><?php endforeach; ?>
            </select>
        <?php else: ?>
            <input form="wme-save" name="wm[<?php echo esc_attr($key); ?>]"
            <?php if (is_bool($spec[1])): ?>type="checkbox" value="1" <?php checked($value); ?>
            <?php else: ?>value="<?php echo esc_attr($value); ?>" <?php if (is_int($spec[1])): ?>type="number" min="<?php echo (int)$spec[2]; ?>" max="<?php echo (int)$spec[3]; ?>"
            <?php else: ?>type="<?php echo $key==='color'?'color':'text'; ?>"<?php endif; endif; ?>>
        <?php endif; ?></label>
      <?php endforeach; ?>
      <?php if ($group==='stamp'): ?>
        </div><aside><h3>即時預覽</h3><img id="wme-preview" alt="浮水印預覽" hidden><p id="wme-hint" role="status"></p></aside></div>
      <?php endif; ?>
      <button class="wme-button wme-primary" type="submit" form="wme-save">儲存全部設定</button>
      </div>
    </section>
    <?php endforeach; ?>
    <section id="wme-backup" role="tabpanel" aria-labelledby="wme-tab-backup" hidden>
      <div class="wme-panel"><h2>原始圖片備份</h2>
        <p>首次處理前自動加密並讀回驗證。原圖備份存於 uploads/wutm-vault，亦可由主機設定 WUTM_MEDIA_PRIVATE_DIR 指向站外私有目錄。搬站請同時保留備份檔與資料庫金鑰。刪除附件後仍保留加密檔。</p>
        <p>在媒體清單選取附件後按「還原原圖」。這會重新公開原始 EXIF。處理既有附件會產生新網址，文章中寫死的舊網址和快取不會同步替換。</p>
        <button type="button" class="wme-button" data-go="library">前往媒體清單</button>
      </div>
    </section>
    <section id="wme-log" role="tabpanel" aria-labelledby="wme-tab-log" hidden>
      <div class="wme-panel"><h2>處理紀錄</h2><p>最近 80 筆，重新載入以更新。</p>
        <?php foreach ((array)get_option('wutm_media_history',[]) as $entry): ?>
          <div class="wme-activity"><?php echo esc_html(implode(' · ',$entry)); ?></div>
        <?php endforeach; ?>
      </div>
    </section>
    <?php
}

add_action('pre-upload-ui',static function(){
    if (!wme_profile()['auto']) return;
    ?>
    <label><input type="checkbox" name="wutm_skip_stamp" value="1" class="wme-skip" <?php checked(!empty($_COOKIE["wutm_skip_stamp"])); ?>> 此瀏覽器略過浮水印 15 分鐘（取消勾選即恢復）</label>
    <?php
});

// This hook also runs inside WordPress text/html templates. Never nest a script there.
add_action('admin_enqueue_scripts',static function(){
    if (wme_profile()['auto'] && current_user_can('upload_files')) {
        wp_enqueue_script('wme-skip',plugins_url('skip.js',__FILE__),[],WUTM_VERSION,true);
    }
});
