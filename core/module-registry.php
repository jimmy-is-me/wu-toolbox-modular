<?php
defined('ABSPATH') || exit;

function wutm_modules(): array {
    return [
        'wp-booking' => ['name' => '預約模組', 'description' => '管理網站預約。首次開啟會從 GitHub 安裝並啟用 WP Booking，沿用本站授權。關閉卡片仍保留外掛與預約資料。', 'search_keywords' => 'Wu Toolbox', 'group' => '獨立外掛', 'settings_url' => 'admin.php?page=wp-booking', 'settings_label' => '預約管理'],
        'web-tools' => ['name' => '其他網頁工具', 'description' => '從同一頁開啟十款 Wumetax 網頁工具。先選工作項目，再查看該工具的使用說明。', 'group' => '網頁工具', 'settings_page' => 'wu-web-tools'],
        'missing-product-images' => ['name' => '遺失商品圖片修復', 'description' => '搬站後商品圖片不見時，掃描商品描述，從來源網站補回相同路徑的圖片。', 'group' => '特殊工具', 'icon' => '🩹', 'requires' => 'woocommerce', 'settings_page' => 'wu-missing-product-images'],
        'wc-coming-soon-customizer' => ['name' => 'WC 即將推出修改', 'description' => '修改 WooCommerce「即將推出」頁面的標題與說明文字，保留原有版面。', 'group' => '特殊工具', 'icon' => '🚀', 'requires' => 'woocommerce', 'settings_url' => 'admin.php?page=wc-settings&tab=site-visibility'],
        'wc-confetti' => ['name' => 'WC 紙片動畫', 'description' => '選擇購物車、結帳或訂單完成頁，設定從畫面兩側飄落的紙片動畫。', 'group' => '電商優化工具', 'icon' => '🎉', 'requires' => 'woocommerce', 'settings_page' => 'wu-wc-confetti'],
        'layout-inspector' => ['name' => '版面檢查器', 'description' => '開啟前台頁面，在管理列掃描區段與容器，檢查版面配置。', 'search_keywords' => 'Section Container', 'group' => '特殊工具', 'icon' => '📐', 'settings_page' => 'wu-layout-inspector'],
        'wp-downgrade' => ['name' => 'WP Downgrade', 'description' => '安裝並啟用 WP Downgrade 以切換 WordPress 核心版本。更換版本前請先備份並測試相容性。', 'group' => '特殊工具', 'icon' => '⏪', 'tag' => '第三方外掛', 'settings_page' => 'wu-wp-downgrade'],
        'wordfence' => ['name' => 'Wordfence', 'description' => '安裝並啟用 Wordfence，接著到此外掛設定網站防護與安全掃描。', 'group' => '安全性', 'icon' => '🛡️', 'tag' => '第三方外掛', 'settings_page' => 'wu-wordfence'],
        'gutenberg-manager' => ['name' => '古騰堡管理', 'description' => '查看文章用了哪些區塊，整理編輯器中可插入的項目，也可啟用進階相簿。', 'group' => '內容管理', 'settings_page' => 'wu-gutenberg-manager'],
        'marquee-announcements' => ['name' => '跑馬燈／公告輪播', 'description' => '新增公告並拖曳排序。可指定全站、首頁或特定頁面顯示，也能用短代碼放到指定位置。', 'group' => '內容管理', 'icon' => '📢', 'settings_page' => 'wu-marquee-announcements'],
        'knowledge-base' => ['name' => '知識庫', 'description' => '建立分類及說明文件，讓訪客搜尋答案。可設定精選內容、快捷連結與前台支援入口。', 'group' => '內容管理', 'icon' => '📚', 'settings_page' => 'wumetax-quick-support', 'related_pages' => ['edit.php?post_type=skb_doc', 'edit-tags.php?taxonomy=skb_category&post_type=skb_doc', 'edit.php?post_type=skb_doc&page=skb-settings']],
        'site-ai-connector' => ['name' => 'AI 連接器', 'description' => '讓 AI 透過 MCP 協助管理文章、頁面、SEO、FAQ 與圖片。連線時只授予需要的操作權限。', 'group' => 'AI功能', 'icon' => '', 'settings_page' => 'site-ai-connector', 'settings_label' => '開啟 AI 連接器', 'search_keywords' => 'AI 文章 AI 圖片 AI SEO AI 網站 ChatGPT OAuth MCP PKCE IP 白名單 CPT 轉址 優惠券'],
        'knowledge-base-ai' => ['name' => '知識庫支援 AI 擴充', 'description' => '在知識庫快速支援中加入 AI 問答。設定模型後，用訪客常問的問題測試回答。', 'search_keywords' => 'Gemini Perplexity OpenAI', 'group' => 'AI功能', 'icon' => '🧠', 'badge' => '需先開啟知識庫功能', 'requires_module' => 'knowledge-base', 'settings_page' => 'wumetax-quick-support-ai'],
        'ai-translate-translatepress' => ['name' => 'AI 翻譯（TranslatePress）', 'description' => '搭配 TranslatePress 使用 AI 翻譯網站內容。先設定翻譯服務與金鑰，並確認供應商的用量費用。', 'search_keywords' => 'Gemini Claude Perplexity OpenAI CSV', 'group' => 'AI功能', 'icon' => '🌐', 'requires' => 'translatepress', 'settings_url' => 'admin.php?page=wu-ai-translate'],
        'wu-ai-card' => ['name' => 'WU AI Card', 'description' => '製作可分享的品牌名片，整理介紹、服務與聯絡連結。可用網址、短代碼、浮動入口或 QR Code 展示。', 'search_keywords' => 'AI', 'group' => 'AI功能', 'icon' => '💬', 'settings_page' => 'wu-ai-card'],
        '404-redirector' => ['name' => '404 重新導向', 'description' => '訪客開啟不存在的網址時，帶往首頁或指定頁。若已知道每個舊網址的新去向，請用「301 指向」。', 'group' => '內容管理', 'icon' => '🔀'],
        'smart-301-redirects' => ['name' => '301 指向', 'description' => '搬移網頁時，將舊網址永久導向新網址。可設站內或外部目標，使用萬用字元前先測試單一網址。', 'group' => '內容管理', 'icon' => '↗️', 'settings_page' => 'wu-smart-301-redirects'],
        'admin-bar-cleaner' => ['name' => '後台介面管理', 'description' => '依角色整理後台管理列、頁尾及選單。要確認哪些 Toolbox 功能已開放，請查看「其他管理員開放清單」。', 'search_keywords' => 'WordPress Newsprint Botanical Flat Bauhaus', 'group' => '後台介面', 'icon' => '🎛️'],
        'admin-menu-editor' => ['name' => '後台選單編輯器', 'description' => '由指定主帳號調整所有管理員共用的選單順序、名稱與可見性。隱藏選單不會撤銷角色權限。', 'group' => '後台介面', 'icon' => '↕️', 'settings_page' => 'wu-admin-menu-editor'],
        'postbox-manager'=>['name'=>'Postbox 管理器','description'=>'整理編輯頁的設定區塊（Postbox），指定哪些要隱藏、收合或展開。', 'search_keywords' => 'CSS','group'=>'後台介面','icon'=>'框','settings_page'=>'wu-postbox-manager'],
        'content-overview' => ['name' => '內容總覽', 'description' => '從同一頁查看頁面階層、文章分類，或搜尋、篩選及排序商品。', 'group' => '內容總覽', 'icon' => '🗂️', 'settings_page' => 'wco-content-overview'],
        'google-maps' => ['name' => 'Google 地圖', 'description' => '在地圖區塊或短代碼直接填景點、地址或座標。常用地圖也可以先儲存再重複選用。', 'search_keywords' => 'API', 'group' => '內容管理', 'icon' => '📍', 'settings_page' => 'edit.php?post_type=wumetax_map', 'settings_url' => 'edit.php?post_type=wumetax_map'],
        'audit-logger' => ['name' => '操作日誌', 'description' => '想知道誰改了網站時，依時間查看使用者登入、文章編輯與後台設定等操作紀錄。', 'group' => '安全性', 'icon' => '📋'],
        'visitor-tracking' => ['name' => '瀏覽追蹤數據', 'description' => '查看訪客與會員瀏覽情形、目前在線人數及熱門頁面，可匯出 CSV。單篇文章計數請用「文章瀏覽及目錄」。', 'group' => '監控追蹤', 'icon' => '📈', 'settings_page' => 'wu-visitor-tracker'],
        'advanced-tracking-manager' => ['name' => '進階追蹤管理', 'description' => '設定網站流量分析、廣告成交追蹤及同意管理。支援 GA4、GTM、Google Ads 與 Meta Pixel。', 'group' => '監控追蹤', 'icon' => '🎯'],
        'seo-core' => ['name' => 'SEO 核心', 'description' => '管理文章與商品分類的搜尋標題、分享內容、品牌及作者資料，並檢查 Sitemap。轉址請另用「301 指向」。', 'search_keywords' => 'SEO', 'group' => 'SEO', 'icon' => '🔎', 'settings_page' => 'wumetax-seo-core', 'related_pages' => ['admin.php?page=wumetax-seo-core-settings', 'admin.php?page=wu-seo-tools']],
        'auto-upload-images' => ['name' => '自動上傳圖片', 'description' => '儲存文章時，將內文中的外站圖片匯入本站媒體庫，並替換為本站圖片網址。', 'group' => '媒體工具', 'icon' => '🖼️'],
        'default-featured-image' => ['name' => '預設精選圖片', 'description' => '文章沒有精選圖片時，顯示你指定的預設圖片。已有精選圖片的文章維持原樣。', 'group' => '媒體工具', 'icon' => '🌄', 'settings_page' => 'wu-default-featured-image'],
        'instant-images' => ['name' => 'Instant Images', 'description' => '安裝並啟用 Instant Images，從圖庫搜尋圖片並匯入媒體庫。', 'group' => '媒體工具', 'icon' => '📷', 'settings_page' => 'wu-instant-images', 'tag' => '第三方外掛'],
        'updraftplus' => ['name' => 'UpdraftPlus', 'description' => '安裝並啟用 UpdraftPlus 備份及還原網站。請另行設定排程，並確認首份備份完成。', 'group' => '備份還原', 'icon' => '💾', 'settings_page' => 'wu-updraftplus', 'tag' => '第三方外掛'],
        'wpvivid' => ['name' => 'WPvivid', 'description' => '安裝並啟用 WPvivid 備份及還原網站。已有其他備份工具時，請先確認排程與可用空間。', 'group' => '備份還原', 'icon' => '🗃️', 'settings_page' => 'wu-wpvivid', 'tag' => '第三方外掛'],
        'media-library-manager' => ['name' => '媒體庫管理', 'description' => '在媒體庫側欄建立資料夾，拖曳整理圖片，再按資料夾篩選檔案。', 'search_keywords' => 'WordPress', 'group' => '媒體工具', 'icon' => '🗂️', 'settings_page' => 'wu-media-library-manager'],
        'clean-youtube-player' => ['name' => '極簡 YT 播放器', 'description' => '先顯示 YouTube 縮圖，訪客點擊後才載入播放器。可使用 Plyr 精簡控制列。', 'group' => '媒體工具', 'icon' => '▶️', 'settings_page' => 'wu-clean-youtube-player'],
        'media-safe-cleaner' => ['name' => '媒體安全清理', 'description' => '按日期、檔名或格式篩選媒體並預覽，可匯出 CSV。永久刪除前請確認引用情形並備份。', 'group' => '媒體工具', 'icon' => '🧹', 'settings_page' => 'wu-media-safe-cleaner'],
        'chunk-upload' => ['name' => '分段上傳', 'description' => '分段上傳大型 MP4 影片，途中可暫停、續傳或重試。檔案驗證完成後加入媒體庫。', 'group' => '媒體工具', 'settings_page' => 'wu-chunk-upload'],
        'media-sync' => ['name' => '媒體掃描匯入', 'description' => '主機已有檔案但媒體庫找不到時，掃描 uploads 資料夾並選取要匯入的檔案。', 'group' => '媒體工具', 'icon' => '🔍', 'settings_page' => 'wu-media-sync'],
        'disable-wordpress-updates' => ['name' => '停用所有更新', 'description' => '停止 WordPress 核心、外掛與佈景主題的更新檢查及自動更新。安全修補也會受影響，請安排恢復時間。', 'group' => '特殊工具', 'icon' => '⏸️', 'settings_page' => 'wu-disable-wordpress-updates'],
        'captcha' => ['name' => '驗證碼', 'description' => '替登入、註冊或留言表單加上人機驗證。儲存後請用無痕視窗測試登入。', 'group' => '安全性', 'icon' => '🤖'],
        'classic-features' => ['name' => '經典功能', 'description' => '依需要啟用經典編輯器、傳統小工具、進階工具或保留原始大圖上傳。', 'group' => '後台介面', 'icon' => '📝'],
        'notice-center' => ['name' => '通知整理工具', 'description' => '將分散的後台通知收進同一個面板。展開面板即可查看待處理訊息。', 'group' => '後台介面', 'icon' => '🔔', 'settings_page' => 'wu-notice-center'],
        'content-duplicator' => ['name' => '內容複製器', 'description' => '以現有文章、頁面或自訂內容建立副本，方便沿用版面。發布前請核對副本的標題與網址。', 'group' => '內容管理', 'icon' => '📄'],
        'content-ordering' => ['name' => '文章及分類排序', 'description' => '在排序設定頁拖曳文章、頁面、商品或分類，再到前台確認顯示順序。', 'group' => '內容管理', 'icon' => '↕️', 'settings_page' => 'wu-content-ordering'],
        'contact-widgets' => ['name' => '浮動聯絡按鈕', 'description' => '設定聯絡方式與前台浮動按鈕，讓訪客快速聯繫你。儲存後可用手機測試連結。', 'group' => '前台介面', 'icon' => '💬'],
        'contact-form'=>['name'=>'聯絡表單','description'=>'建立聯絡表單，設定欄位、必填項與驗證。留言會儲存並寄出通知，需要在後台回覆可用「簡易留言板」。','group'=>'前台介面','icon'=>'信','settings_page'=>'wu-contact-form','related_pages'=>['edit.php?post_type=wu_entry']],
        'test-orders'=>['name'=>'測試訂單產生器','description'=>'依日期、狀態與數量建立有標記的測試訂單。預設不寄信、不扣庫存，測試後可清理。','group'=>'測試工具','icon'=>'測','requires'=>'woocommerce','settings_page'=>'wu-test-orders'],
        'custom-cursor' => ['name' => '自訂網站鼠標', 'description' => '自訂桌面版滑鼠圓環、中心點及互動顏色。可在預覽區測試按鈕與輸入欄位。', 'group' => '前台介面', 'icon' => '🖱️', 'settings_page' => 'wu-custom-cursor'],
        'page-transition' => ['name' => '頁面轉場動畫', 'description' => '設定站內換頁時的全螢幕動畫、品牌色及 Logo。同頁跳轉、外部連結與下載會略過動畫。', 'search_keywords' => 'WooCommerce AJAX', 'group' => '前台介面', 'icon' => '✨', 'settings_page' => 'wu-page-transition'],
        'translatepress' => ['name' => 'TranslatePress', 'description' => '安裝並啟用 TranslatePress，設定網站語言後即可開始翻譯網頁。', 'group' => '網站翻譯', 'icon' => '🌐', 'tag' => '第三方外掛', 'settings_page' => 'wu-translatepress'],
        'translatepress-addons' => ['name' => '多語言管理', 'description' => '搭配 TranslatePress 增加可用語言數量，並查看已設定的語言及運作狀態。', 'group' => '網站翻譯', 'icon' => '🌐', 'requires' => 'translatepress'],
        'gtranslate' => ['name' => 'GTranslate', 'description' => '安裝並啟用 GTranslate，提供訪客切換網頁翻譯語言的入口。', 'group' => '網站翻譯', 'icon' => '🌍', 'tag' => '第三方外掛', 'settings_page' => 'wu-gtranslate'],
        'loco-translate' => ['name' => 'Loco Translate', 'description' => '安裝並啟用 Loco Translate，修改外掛與佈景主題的介面翻譯。', 'group' => '網站翻譯', 'icon' => '🌏', 'tag' => '第三方外掛', 'settings_page' => 'wu-loco-translate'],
        'go-live-update-urls' => ['name' => '網站網址更新', 'description' => '搬站或更換網域時，將資料庫中的舊網址換成新網址。執行前請先備份並核對新舊網址。', 'group' => '內容管理', 'icon' => '🔁'],
        'global-text-replace' => ['name' => '全站文字取代', 'description' => '搜尋並批次替換文章、商品、設定及自訂欄位中的文字。請先備份，再確認要修改的範圍。', 'search_keywords' => 'Meta', 'group' => '特殊工具', 'icon' => '🔎'],
        'timeline' => ['name' => '時間軸 Timeline', 'description' => '建立時間軸，選擇垂直、里程碑或互動刻度樣式，再把短代碼貼到要展示的頁面。', 'group' => '前台介面', 'icon' => '◷', 'settings_page' => 'wu-timeline'],
        'homepage-popup' => ['name' => '首頁 Popup 彈出視窗', 'description' => '在首頁顯示活動圖片、文字與連結，可隨機輪播並設定出現時機。', 'search_keywords' => 'PopUp Roulette Popup', 'group' => '前台介面', 'icon' => '🖼️'],
        'error-monitor' => ['name' => '錯誤監控', 'description' => '網站出錯時，依發生時間查看 PHP 錯誤、例外與致命錯誤。分享紀錄前請遮蔽敏感資料。', 'group' => '監控追蹤', 'icon' => '🧯'],
        'disable-comments' => ['name' => '留言停用', 'description' => '關閉網站留言、其他網站的引用通知（Pingback）及後台留言入口。', 'group' => '安全性', 'icon' => '🚫'],
        'dashboard-status' => ['name' => '儀表板狀態', 'description' => '快速查看網域、SSL 憑證、PHP 版本、磁碟與網站健康。要追查效能問題可用「系統監控」。', 'search_keywords' => 'WordPress', 'group' => '後台介面', 'icon' => '📊'],
        'data-import-export' => ['name' => '資料匯入／匯出', 'description' => '搬移使用者、WooCommerce 訂單或舊密碼驗證資料。匯入前先備份，匯出檔請妥善保管。', 'group' => '特殊工具', 'icon' => '🔄'],
        'all-fields-overview' => ['name' => '顯示網站所有欄位', 'description' => '查看文章、使用者、分類及留言的額外欄位（Meta），包含 ACF 資料。分享前請確認沒有個資。', 'group' => '特殊工具', 'icon' => '🗂️', 'settings_page' => 'wu-all-fields-overview'],
        'order-status-migrator' => ['name' => '訂單狀態遷移工具', 'description' => '將既有訂單從舊狀態分批移到新狀態。先預覽筆數再執行。只需改名請用「訂單狀態管理」。', 'search_keywords' => 'WooCommerce HPOS', 'group' => '特殊工具', 'icon' => '🔁', 'requires' => 'woocommerce', 'settings_page' => 'wu-order-status-migrator'],
        'page-cache' => ['name' => '頁面快取', 'description' => '為未登入訪客快取公開頁面。內容更新後仍看到舊版時，可檢查快取期限、排除原因及清除結果。', 'search_keywords' => 'GZIP TTL', 'group' => '效能優化', 'icon' => '⚡', 'settings_page' => 'wu-page-cache'],
        'website-optimization' => ['name' => '網站優化', 'description' => '設定隨機內容導向、後台定期連線（Heartbeat）及站內引用通知（Pingback）。', 'group' => '效能優化', 'settings_page' => 'wu-website-optimization'],
        'disk-space-manager' => ['name' => '磁碟空間管理', 'description' => '掃描 wp-content 資料夾找出佔用空間的大檔案。清理前先確認用途並備份。', 'group' => '效能優化', 'icon' => '💾'],
        'disable-emojis' => ['name' => '禁用表情符號', 'description' => '停用 WordPress 前後台額外載入的表情符號資源及轉換功能。', 'search_keywords' => 'Emoji', 'group' => '效能優化', 'icon' => '🙂', 'settings_page' => 'wu-disable-emojis'],
        'fluent-smtp' => ['name' => 'FluentSMTP', 'description' => '安裝並啟用 FluentSMTP 設定網站寄信服務。完成後請寄一封測試信確認收件。', 'group' => '郵件工具', 'icon' => '✉️', 'settings_page' => 'wu-fluent-smtp', 'tag' => '第三方外掛'],
        'email-tracking' => ['name' => '郵件追蹤', 'description' => '依日期和狀態查詢寄信紀錄，設定信件保留天數。網站送出成功後仍需確認收件匣。', 'group' => '郵件工具', 'icon' => '📧', 'settings_page' => 'wu-email-tracking'],
        'enhanced-downloader' => ['name' => '增強下載器', 'description' => '提供媒體下載與附件網址，並設定哪些人可存取檔案。可用不同帳號測試下載權限。', 'group' => '後台介面', 'icon' => '⬇️'],
        'enhanced-user-list' => ['name' => '增強使用者列表', 'description' => '在後台使用者列表增加會員資料欄位，方便搜尋及篩選帳號。', 'group' => '後台介面', 'icon' => '👥'],
        'wpcode' => ['name' => 'WPCode', 'description' => '安裝並啟用 WPCode 管理程式碼片段。只需在頁首或頁尾插碼也可用「Header/Footer 代碼」。', 'group' => '代碼注入', 'icon' => '💻', 'tag' => '第三方外掛', 'settings_page' => 'wu-wpcode'],
        'head-footer-code' => ['name' => 'Header/Footer 代碼', 'description' => '在網站頁首或頁尾加入 HTML、JavaScript 或 CSS。加入追蹤碼前先確認沒有其他工具重複載入。', 'search_keywords' => 'JS', 'group' => '代碼注入', 'icon' => '💻'],
        'homepage-products' => ['name' => '首頁商品區塊設定', 'description' => '設定輪播、介紹內容及可篩選的商品清單，再將短代碼貼到首頁。', 'search_keywords' => 'WooCommerce', 'group' => '短代碼注入', 'icon' => '🏠', 'requires' => 'woocommerce', 'settings_page' => 'wu-homepage-products'],
        'faq-shortcode' => ['name' => '常見問題設定', 'description' => '建立可展開的問答清單，用短代碼插入一般頁面。個別商品的問題請用「商品問答 FAQ」。', 'group' => '短代碼注入', 'icon' => '❓', 'settings_page' => 'wu-faq-shortcode'],
        'refund-policy' => ['name' => '退換貨政策', 'description' => '編輯退換貨條款，再將短代碼貼到退換貨說明頁，以卡片展示條款。', 'group' => '短代碼注入', 'icon' => '🔄', 'settings_page' => 'wu-refund-policy'],
        'privacy-policy' => ['name' => '隱私權政策', 'description' => '編輯隱私權前言與條款，將短代碼貼到隱私權頁面後確認前台連結。', 'group' => '短代碼注入', 'icon' => '🔐', 'settings_page' => 'wu-privacy-policy'],
        'product-category-menu' => ['name' => '商品分類選單', 'description' => '用短代碼顯示多層商品分類，訪客可點開上層分類查看子分類。', 'search_keywords' => 'WooCommerce', 'group' => '短代碼注入', 'icon' => '🗂️', 'requires' => 'woocommerce', 'settings_page' => 'wu-product-category-menu'],
        'hide-login-page' => ['name' => '隱藏登入頁', 'description' => '更換 WordPress 登入網址。請先保存新網址，保留目前的登入視窗，另開無痕視窗測試。', 'search_keywords' => 'wp-login.php URL', 'group' => '安全性', 'icon' => '🔒'],
        'login-limiter' => ['name' => '登入限制', 'description' => '設定可容許的登入失敗次數與暫時封鎖時間，降低反覆猜測密碼的風險。', 'group' => '安全性', 'icon' => '🛡️'],
        'woocommerce' => ['name' => 'WooCommerce', 'description' => '安裝並啟用 WooCommerce 建立網路商店。開始接單前請完成付款與配送設定。', 'group' => '電商工具', 'icon' => '🛒', 'tag' => '第三方外掛', 'settings_page' => 'wu-woocommerce'],
        'wc-live-insights' => ['name' => 'Woo即時營運分析', 'description' => '從主選單「營運管理」查看營收、商品銷售、顧客、庫存及獲利。分析獲利前請核對成本。', 'search_keywords' => 'CSV', 'group' => '電商工具', 'icon' => '📊', 'requires' => 'woocommerce', 'settings_page' => 'wu-wc-live-insights'],
        'product-custom-price' => ['name' => '商品自填金額', 'description' => '讓顧客為指定商品輸入購買金額，可設定最低、最高、預設金額及級距提示。', 'group' => '電商工具', 'icon' => '💵', 'requires' => 'woocommerce', 'settings_url' => 'edit.php?post_type=product'],
        'product-badges' => ['name' => '商品徽章', 'description' => '建立商品徽章，設定顏色和順序，再到商品頁或快速編輯套用。徽章用於顯示，不會變更售價。', 'group' => '電商工具', 'icon' => '🏷️', 'requires' => 'woocommerce', 'settings_page' => 'edit-tags.php?taxonomy=wcrm_product_mark&post_type=product', 'settings_url' => 'edit-tags.php?taxonomy=wcrm_product_mark&post_type=product'],
        'simple-message-board' => ['name' => '簡易留言板', 'description' => '用短代碼放置留言表單，直接在後台查看、管理及回覆顧客留言。', 'group' => '電商工具', 'icon' => '💬', 'settings_page' => 'wu-simple-message-board', 'related_pages' => ['edit.php?post_type=wutm_message']],
        'shipping-notification-email' => ['name' => '出貨通知信', 'description' => '為商品或個別規格填寫預計出貨及到貨時間，讓顧客在訂單中查看進度。', 'group' => '電商工具', 'icon' => '📦', 'requires' => 'woocommerce', 'settings_page' => 'wu-shipping-notification-email'],
        'atm-transfer-optimizer' => ['name' => 'ATM 轉帳優化', 'description' => '在訂單提供銀行轉帳資訊，讓顧客回報匯款。收到回報後請核對銀行入帳，再更新對帳狀態。', 'group' => '電商工具', 'icon' => '🏧', 'requires' => 'woocommerce', 'settings_url' => 'admin.php?page=wc-bacs-dashboard'],
        'order-receipt' => ['name' => '列印訂單收據', 'description' => '讓管理員及顧客列印繁體中文訂單收據。若需開立電子發票，請另設發票服務。', 'group' => '電商工具', 'icon' => '🧾', 'requires' => 'woocommerce', 'settings_page' => 'wu-order-receipt'],
        'order-report-export' => ['name'=>'訂單報表匯出','description'=>'依日期及狀態匯出中文 CSV。要看每筆交易選訂單拆列，要核對品項選商品拆列。', 'search_keywords' => 'Excel','group'=>'電商工具','icon'=>'📑','requires'=>'woocommerce','settings_page'=>'wu-order-report-export','related_pages'=>['wctre-order-export-v3']],
        'coupon-optimizer' => ['name' => '折價券優化', 'description' => '設定折價券清單、一鍵套用與推廣連結。不公開的券仍可憑代碼依條件使用，限定對象請另設使用限制。', 'search_keywords' => 'Email QR Code', 'group' => '電商工具', 'icon' => '🏷️', 'requires' => 'woocommerce', 'settings_page' => 'wu-coupon-optimizer'],
        'checkout-login-optimizer' => ['name' => '結帳登入優化', 'description' => '調整結帳頁登入區、會員密碼欄位與帳號設定提示。請分別測試訪客和會員結帳。', 'group' => '電商工具', 'icon' => '🔐', 'requires' => 'woocommerce', 'settings_page' => 'wu-checkout-login-optimizer'],
        'payuni-payment' => ['name' => 'PAYUNi 付款工具', 'description' => '設定 PAYUNi 收款、退款與訂單通知。正式收款前先測試付款，核對後台訂單狀態。', 'group' => '電商第三方金物流', 'icon' => '💳', 'requires' => 'woocommerce', 'settings_page' => 'wu-payuni-payment', 'related_pages'=>['admin.php?page=wc-settings&tab=payuni&section=payment']],
        'payuni-shipping' => ['name'=>'PAYUNi 物流工具','description'=>'設定 PAYUNi 的 7-ELEVEN 取貨或黑貓宅配。請在運送區域加入對應溫層的配送方式，再測試結帳。','group'=>'電商第三方金物流','icon'=>'📦','requires'=>'woocommerce','settings_page'=>'wu-payuni-shipping'],
        'payuni-subscriptions' => ['name'=>'PAYUNi 定期訂閱','description'=>'設定信用卡首期付款、3D 驗證及自動續扣。請分別測試一般商品與訂閱商品。需 PHP 8.1 及相容的 WooCommerce。','group'=>'電商第三方金物流','icon'=>'期','requires'=>'woocommerce','settings_page'=>'wu-payuni-subscriptions','related_pages'=>['admin.php?page=wu-payuni-subscription-list']],
        'linepay-payment' => ['name' => 'LINE Pay 付款工具', 'description' => '串接台灣 LINE Pay 收款及退款，支援區塊結帳。上線前請核對測試訂單的付款及取消結果。', 'group' => '電商第三方金物流', 'icon' => '🟢', 'requires' => 'woocommerce', 'settings_page' => 'wc-settings&tab=linepay-tw'],
        'discord-notifications' => ['name' => 'Discord 通知工具', 'description' => '將新訂單與訂單狀態變動傳到 Discord。啟用前請確認頻道成員有權查看通知內容。', 'search_keywords' => 'WooCommerce', 'group' => '電商工具', 'icon' => '🔔', 'requires' => 'woocommerce', 'settings_page' => 'wu-discord-notifications'],
        'order-status-manager' => ['name' => '訂單狀態管理', 'description' => '新增、改名或停用訂單狀態。要把既有訂單移至另一個狀態，請用「訂單狀態遷移工具」。', 'group' => '電商工具', 'icon' => '🏷️', 'requires' => 'woocommerce', 'settings_page' => 'wu-order-status-manager'],
        'order-bulk-actions-manager' => ['name' => '訂單批次操作管理', 'description' => '選擇後台訂單列表要顯示哪些批次操作，支援傳統訂單與 HPOS。調整選單不會批次修改訂單。', 'group' => '電商工具', 'icon' => '🎛️', 'requires' => 'woocommerce', 'settings_page' => 'wu-order-bulk-actions-manager'],
        'media-encoder' => ['name' => '媒體編碼器', 'description' => '調整圖片尺寸、轉 WebP、清除 EXIF 或套用浮水印。媒體庫可處理單張圖片，批次面板可保存工作進度並檢查重複檔案。', 'search_keywords' => 'Logo', 'group' => '媒體工具', 'icon' => '🎬'],
        'moving-mode' => ['name' => '維護模式', 'description' => '維護網站時讓訪客看到維護頁面。請用無痕視窗確認，施工完成後記得關閉。', 'group' => '效能優化', 'icon' => '🚧'],
        'post-optimization' => ['name' => '文章瀏覽及目錄', 'description' => '查看文章瀏覽量及熱門文章，或依標題建立內嵌及動態島目錄。目錄沒出現時先檢查標題數量。', 'group' => '內容管理', 'icon' => '👁️'],
        'revision-manager' => ['name' => '版本管理', 'description' => '設定每篇文章及頁面保留幾份修訂版本。清理舊版本前，請確認不再需要還原這些內容。', 'group' => '內容管理', 'icon' => '🗂️'],
        'system-monitor' => ['name' => '系統監控', 'description' => '網站變慢時，查看 PHP、主機、資料庫、記憶體與外掛效能。追查錯誤訊息請用「錯誤監控」。', 'group' => '監控追蹤', 'icon' => '🖥️'],
        'site-optimization' => ['name' => '網站修復工具', 'description' => '遇到後台相容性問題時，逐項啟用對應修復。每次只改一項，回到原頁確認效果。', 'group' => '特殊工具', 'icon' => '🛠️'],
        'role-cleanup-manager' => ['name' => '使用者角色管理與清理', 'description' => '查看角色及所屬帳號。先將成員移到適合的角色，再刪除已無人使用的自訂角色。', 'group' => '特殊工具', 'icon' => '👤', 'settings_page' => 'wu-role-cleanup-manager'],
        'spam-cleaner' => ['name' => '垃圾帳號清除', 'description' => '依使用者名稱找出疑似垃圾帳號。先預覽並核對訂單及文章歸屬，再刪除確認無用的帳號。', 'group' => '安全性', 'icon' => '🧹'],
        'transients-manager' => ['name' => 'Transients 管理', 'description' => '搜尋並清理 WordPress 暫存資料（Transients）。建議先處理已過期項目。', 'group' => '效能優化', 'icon' => '🧹'],
        'user-switcher' => ['name' => '使用者切換', 'description' => '切換成會員帳號，檢查權限、訂單與前台畫面。操作會影響該帳號，測試後請切回管理員。', 'group' => '後台介面', 'icon' => '🔄'],
        'wc-optimization-tools' => ['name' => 'WC 優化工具', 'description' => '集中設定結帳、台灣地址、離島配送與 7-11 取貨。若只讓特定商品使用某種物流，請用「商品限制物流」。', 'group' => '電商優化工具', 'icon' => '🛠️', 'requires' => 'woocommerce', 'related_pages' => ['wutm-manual-invoice']],
        'product-size-chart' => ['name' => '商品規格表', 'description' => '在商品頁展示尺寸、材質等自訂規格表。顧客可選購的規格請另在商品資料設定。', 'group' => '電商優化工具', 'icon' => '📋', 'requires' => 'woocommerce', 'settings_page' => 'wu-product-size-chart'],
        'product-list-layout'=>['name'=>'商品列表排列','description'=>'調整後台商品列表的欄位名稱、順序和顯示狀態，保留前台商品排列。','group'=>'電商優化工具','icon'=>'列','requires'=>'woocommerce','settings_page'=>'wu-product-list-layout'],
        'order-list-layout'=>['name'=>'訂單列表排列','description'=>'調整後台訂單列表的欄位名稱、順序和顯示狀態，支援傳統訂單與 HPOS。','group'=>'電商優化工具','icon'=>'list','requires'=>'woocommerce','settings_page'=>'wu-order-list-layout'],
        'product-faq' => ['name' => '商品問答 FAQ', 'description' => '在商品編輯頁加入常見問答，設定展開方式，讓顧客在商品頁籤查看答案。', 'group' => '電商優化工具', 'icon' => '❔', 'requires' => 'woocommerce', 'settings_page' => 'wu-product-faq'],
        'free-shipping-notice' => ['name' => '免運門檻提示', 'description' => '設定單一費率、自行取貨及 7-11 等物流的免運門檻與差額提示。支援免運券，計算時會扣除折價券和新會員優惠。', 'group' => '電商工具', 'icon' => '🚚', 'requires' => 'woocommerce', 'settings_page' => 'wu-free-shipping-notice'],
        'product-shipping-restrict' => ['name' => '商品限制物流', 'description' => '限制商品可用的配送方式。想讓某種配送只開放給指定商品或分類，請到「物流白名單」設定。', 'group' => '電商工具', 'icon' => '📍', 'requires' => 'woocommerce', 'settings_page' => 'wu-product-shipping-restrict'],
        'shipping-temperature' => ['name' => '溫層限制物流', 'description' => '可選皆可、常溫、冷藏或冷凍。冷凍商品需先指定可用物流，且不能和「皆可」商品一起結帳。', 'group' => '電商工具', 'icon' => '溫', 'requires' => 'woocommerce', 'settings_page' => 'wu-shipping-temperature'],
        'product-free-shipping' => ['name'=>'指定商品免運','description'=>'讓指定商品或規格免付運費，保留原配送方式。混合購物車預設只用一般商品計算運費與免運門檻。','group'=>'電商工具','icon'=>'免','requires'=>'woocommerce','settings_page'=>'wu-product-free-shipping'],
        'woocommerce-optimizer' => ['name' => '隱藏WC工具', 'description' => '隱藏 WooCommerce 後台不常用的選單、推廣區及商品編輯分頁。只調整畫面，不停用功能或刪除商品。', 'group' => '電商優化工具', 'icon' => '🛒', 'requires' => 'woocommerce'],
        'product-sales-count' => ['name' => '商品購買量', 'description' => '顯示商品已售件數，可調整前台顯示值。這裡設定的是銷售量顯示，不會限制顧客購買數量。', 'group' => '電商工具', 'icon' => '📊', 'requires' => 'woocommerce', 'settings_page' => 'wu-product-sales-count'],
        'new-member-discount' => ['name' => '新會員優惠', 'description' => '新會員首次消費滿額自動折抵。折扣會影響免運門檻小計，訂單取消後請核對優惠資格。', 'group' => '電商工具', 'icon' => '🎁', 'requires' => 'woocommerce', 'settings_page' => 'wu-new-member-discount'],
        'member-loyalty' => ['name' => '會員點數與階級', 'description' => '設定消費贈點、結帳折抵及會員階級。請分別確認可用點數與升級進度，再設定各級權益。', 'search_keywords' => 'CRM', 'group' => '電商工具', 'icon' => '🏆', 'requires' => 'woocommerce', 'settings_page' => 'wu-member-loyalty', 'legacy_sources' => ['member-points', 'member-tiers']],
        'product-scheduled-unpublish' => ['name' => '商品排程下架', 'description' => '設定商品停止販售時間。到期後仍可瀏覽商品頁，但無法購買。儲存前請核對網站時區。', 'group' => '電商工具', 'icon' => '🕒', 'requires' => 'woocommerce', 'settings_url' => 'edit.php?post_type=product'],
        'ecpay-tools' => ['name' => '綠界金流/物流/電子發票工具', 'description' => '串接綠界付款、超商取貨、宅配與電子發票。填妥商店資料後，逐項測試要啟用的服務。', 'group' => '電商第三方金物流', 'icon' => '💳', 'requires' => 'woocommerce'],
        'newebpay-tools' => ['name'=>'WU 藍新金流／物流／EZPAY 電子發票工具','description'=>'分別啟用藍新收款、超商取貨與 EZPAY 電子發票。適用傳統結帳與訂單儲存，請先完成商家測試。', 'search_keywords' => 'ATM','group'=>'電商第三方金物流','icon'=>'💳','requires'=>'woocommerce','min_php'=>'8.0','settings_page'=>'wu-newebpay-tools','legacy_sources'=>['newebpay-tools','ezpay-invoice']],
        'shopcom-integration' => ['name' => '美安串接', 'description' => '記錄 SHOP.COM 推薦連結的 RID 與 Click_ID，追蹤訂單回報。請用測試連結核對來源和訂單。', 'search_keywords' => 'XML Feed HPOS', 'group' => '專業工具', 'icon' => '🔗', 'requires' => 'woocommerce', 'settings_url' => 'admin.php?page=wc-settings&tab=shopcom'],
    ];
}

function wutm_grouped_modules(): array {
    $groups = [];
    foreach (wutm_modules() as $key => $module) {
        $groups[$module['group']][$key] = $module;
    }

    $ordered = [];
    foreach (['後台介面', '內容總覽', '前台介面', '內容管理', 'SEO', 'AI功能', '效能優化'] as $group) {
        if (!isset($groups[$group])) continue;
        $ordered[$group] = $groups[$group];
        unset($groups[$group]);
    }

    $payments = $groups['電商第三方金物流'] ?? null;
    $commerce_optimization = $groups['電商優化工具'] ?? null;
    $testing=$groups['測試工具']??null;unset($groups['測試工具']);
    $professional = $groups['專業工具'] ?? null;
    $special = $groups['特殊工具'] ?? null;
    $web_tools = $groups['網頁工具'] ?? null;
    $standalone = $groups['獨立外掛'] ?? null;
    unset($groups['獨立外掛']);
    unset($groups['電商第三方金物流'], $groups['電商優化工具'], $groups['專業工具'], $groups['特殊工具'], $groups['網頁工具']);

    if ($commerce_optimization !== null && isset($commerce_optimization['wc-optimization-tools'])) {
        $wc_optimization = $commerce_optimization['wc-optimization-tools'];
        unset($commerce_optimization['wc-optimization-tools']);
        $commerce_optimization = ['wc-optimization-tools' => $wc_optimization] + $commerce_optimization;
    }

    foreach ($groups as $group => $items) {
        $ordered[$group] = $items;
        if ($group === '電商工具' && $payments !== null) {
            $ordered['電商第三方金物流'] = $payments;
            $payments = null;
            if ($commerce_optimization !== null) {
                $ordered['電商優化工具'] = $commerce_optimization;
                $commerce_optimization = null;
            }
        }
    }
    if ($payments !== null) $ordered['電商第三方金物流'] = $payments;
    if ($commerce_optimization !== null) $ordered['電商優化工具'] = $commerce_optimization;
    if ($professional !== null) $ordered['專業工具'] = $professional;
    if ($special !== null) $ordered['特殊工具'] = $special;
    if ($web_tools !== null) $ordered['網頁工具'] = $web_tools;
    if ($standalone !== null) $ordered['獨立外掛'] = $standalone;

    if($testing!==null){$with_testing=[];foreach($ordered as $name=>$items){$with_testing[$name]=$items;if($name==='電商優化工具')$with_testing['測試工具']=$testing;}if(!isset($with_testing['測試工具']))$with_testing['測試工具']=$testing;$ordered=$with_testing;}
    return $ordered;
}

function wutm_get_module(string $key): ?array { $all = wutm_modules(); return $all[$key] ?? null; }

// A site option selects the only accounts allowed to edit menu configurations.
// Before it is configured, use the account matching the site's administrator
// email; fall back to the oldest administrator only when that email is not an
// eligible account. Never grant access to every user with manage_options.
function wutm_admin_menu_editor_owner_ids(): array {
    $stored = get_option('wutm_admin_menu_editor_owner_ids', false);
    if ($stored !== false) {
        $ids = [];
        foreach ((array) $stored as $value) {
            if (!is_scalar($value) || !preg_match('/^[0-9]+$/D', (string) $value)) continue;
            $id = absint($value);
            if ($id) $ids[] = $id;
        }
        $ids = array_values(array_unique($ids));
        return array_values(array_filter($ids, static function (int $id): bool {
            $user = get_userdata($id);
            return $user && user_can($user, 'manage_options');
        }));
    }
    $email = (string) get_option('admin_email', '');
    $user = $email !== '' ? get_user_by('email', $email) : false;
    if ($user && user_can($user, 'manage_options')) return [(int) $user->ID];
    $admins = get_users(['role' => 'administrator', 'orderby' => 'ID', 'order' => 'ASC', 'number' => 1]);
    return $admins && user_can($admins[0], 'manage_options') ? [(int) $admins[0]->ID] : [];
}

function wutm_admin_menu_editor_can_edit(): bool {
    return current_user_can('manage_options')
        && in_array(get_current_user_id(), wutm_admin_menu_editor_owner_ids(), true);
}

function wutm_module_option(string $key): string { return 'wutm_module_' . str_replace('-', '_', $key); }
function wutm_is_enabled(string $key): bool {
    $new = get_option(wutm_module_option($key), null);
    if ($new !== null) return (bool) $new;
    $module = wutm_get_module($key) ?: [];
    $legacy_keys = $module['legacy_sources'] ?? [$module['source'] ?? $key];
    foreach ($legacy_keys as $legacy_key) {
        $previous = get_option(wutm_module_option($legacy_key), null);
        if ($previous !== null) {
            if ((bool) $previous) return true;
            continue;
        }
        $legacy = 'wumetax_module_' . str_replace('-', '_', $legacy_key);
        if ((bool) get_option($legacy, false)) return true;
    }
    return false;
}

// Keep an already active standalone WU AI Card installation enabled when it
// moves into the Toolbox module registry; the module then reuses its settings.
add_action('plugins_loaded', static function (): void {
    if (get_option('wutm_wu_ai_card_migrated', false)) return;
    $key = 'wu-ai-card';
    if (get_option(wutm_module_option($key), null) === null && function_exists('wu_aic_settings_page')) {
        update_option(wutm_module_option($key), 1, false);
    }
    update_option('wutm_wu_ai_card_migrated', 1, false);
}, 19);

// Merge the former points and tiers cards without changing their stored data.
// Enabling either former card keeps the new unified module enabled after update.
add_action('plugins_loaded', function (): void {
    if (get_option('wutm_member_loyalty_merged_240', false)) return;
    if (get_option(wutm_module_option('member-loyalty'), null) === null) {
        update_option(wutm_module_option('member-loyalty'), wutm_is_enabled('member-loyalty') ? 1 : 0, false);
    }
    update_option('wutm_member_loyalty_merged_240', 1, false);
}, 18);

// One-time split migration: preserve the old module's enabled state and existing settings.
add_action('plugins_loaded', function (): void {
    if (get_option('wutm_wc_tools_split_182', false)) return;
    if (get_option(wutm_module_option('wc-optimization-tools'), null) === null) {
        update_option(wutm_module_option('wc-optimization-tools'), wutm_is_enabled('woocommerce-optimizer') ? 1 : 0);
    }
    update_option('wutm_wc_tools_split_182', 1);
}, 19);

// Merge the former no-cache card into Page Cache and retain its saved paths.
add_action('plugins_loaded', function (): void {
    if (get_option('wutm_page_cache_merged_247', false)) return;

    $legacy_enabled = (bool) get_option(wutm_module_option('no-cache-pages'), false)
        || (bool) get_option('wumetax_module_no_cache_pages', false);
    if (get_option(wutm_module_option('page-cache'), null) === null && $legacy_enabled) {
        update_option(wutm_module_option('page-cache'), 1, false);
    }

    $legacy = get_option('wu_no_cache_pages_options', []);
    if (is_array($legacy) && !empty($legacy['pages'])) {
        $current = get_option('wutm_page_cache_settings', []);
        $current = is_array($current) ? $current : [];
        $paths = preg_split('/\R/', (string) ($current['excluded_uri'] ?? "/cart/\n/checkout/\n/my-account/"));
        $paths = array_merge($paths ?: [], preg_split('/\R/', (string) $legacy['pages']) ?: []);
        $paths = array_values(array_unique(array_filter(array_map('trim', $paths))));
        $current['excluded_uri'] = implode("\n", $paths);
        update_option('wutm_page_cache_settings', $current, false);
    }

    update_option('wutm_page_cache_merged_247', 1, false);
}, 18);

add_action('plugins_loaded', function (): void {
    if (get_option('wutm_product_sales_count_split_212', false)) return;
    if (get_option(wutm_module_option('product-sales-count'), null) === null && get_option('wu_woo_show_sales_with_offset', false)) update_option(wutm_module_option('product-sales-count'), 1, false);
    delete_option('wu_woo_show_sales_with_offset');
    update_option('wutm_product_sales_count_split_212', 1, false);
}, 19);

// Preserve existing island/7-11 users when those settings move to the new
// shipping card. Sites that never enabled either feature remain off.
add_action('plugins_loaded', function (): void {
    if (get_option('wutm_shipping_tools_split_197', false)) return;
    if (get_option(wutm_module_option('shipping-optimization-tools'), null) === null) {
        $had_shipping_feature = get_option('wu_woo_enable_island_shipping', false) || get_option('wu_woo_enable_711_shipping', false);
        update_option(wutm_module_option('shipping-optimization-tools'), $had_shipping_feature ? 1 : 0, false);
    }
    update_option('wutm_shipping_tools_split_197', 1, false);
}, 19);

// The points module was removed in v1.8.8. Remove only its loader flags so an
// old enabled value cannot survive in caches or be revived by legacy code.
add_action('plugins_loaded', function (): void {
    if (get_option('wutm_points_rewards_removed_188', false)) return;
    delete_option('wutm_module_points_and_rewards');
    delete_option('wumetax_module_points_and_rewards');
    delete_option('wutm_points_rewards_initialized');
    update_option('wutm_points_rewards_removed_188', 1, false);
}, 18);

// Preserve either former module's enabled state and its stored thresholds.
add_action('plugins_loaded', function (): void {
    if (get_option('wutm_shipping_merged_251')) return;
    if (wutm_is_enabled('free-shipping-notice')) update_option(wutm_module_option('shipping-optimization-tools'), 1, false);
    if (class_exists('WC_Cache_Helper')) WC_Cache_Helper::get_transient_version('shipping', true);
    update_option('wutm_shipping_merged_251', 1, false);
}, 19);

// Keep sites using the old shipping card active when its features move into
// WC optimization. Feature-level options and shipping-zone settings stay put.
add_action('plugins_loaded', function (): void {
    if (get_option('wutm_wc_shipping_merged_345', false)) return;
    $shipping_enabled = (bool) get_option(wutm_module_option('shipping-optimization-tools'), false);
    if ($shipping_enabled && !wutm_is_enabled('wc-optimization-tools')) {
        update_option(wutm_module_option('wc-optimization-tools'), 1, false);
    }
    update_option('wutm_wc_shipping_merged_345', 1, false);
}, 19);

// Existing bookmarks to the retired shipping card lead to the combined page.
add_action('admin_init', function (): void {
    if (!current_user_can('manage_options')) return;
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    if ($page !== 'wu-shipping-optimization-tools' || !wutm_is_enabled('wc-optimization-tools')) return;
    wp_safe_redirect(admin_url('admin.php?page=wu-wc-optimization-tools'));
    exit;
});
