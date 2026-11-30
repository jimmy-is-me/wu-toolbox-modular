# Wumetax Search Console 中央服務

## 部署

1. 選用 Wumetax 管理的專用 HTTPS WordPress 站。將 `services/search-console/wutm-gsc-service.php` 放到該站的 `wp-content/mu-plugins/`。客戶站只需安裝 Toolbox。服務支援 PHP 8.0 以上及 OpenSSL。
2. 在 Google Cloud 啟用 Search Console API，設定 OAuth 同意畫面，建立「網頁應用程式」用戶端。將中央站的 REST 回呼加入已授權重新導向 URI，例如 `https://你的授權站/wp-json/wutm-gsc/v1/callback`。實際回呼以該站 `rest_url('wutm-gsc/v1/callback')` 為準。只授權 `https://www.googleapis.com/auth/webmasters.readonly`。測試模式先加入測試使用者，對外營運前完成 Google Cloud 要求的驗證。
3. 在**中央站**的 `wp-config.php` 或主機祕密管理設定以下常數。勿將正式值加進 Git 或發行 ZIP。

```php
define('WUTM_GSC_GOOGLE_ID', 'Google OAuth Client ID');
define('WUTM_GSC_GOOGLE_SECRET', 'Google OAuth Client Secret');
define('WUTM_GSC_ENCRYPTION_KEY', '以 bin2hex(random_bytes(32)) 產生的固定 64 位十六進位值');
define('WUTM_GSC_SITES', json_encode([
    'customer-a' => [
        'url' => 'https://customer.example/',
        'user_id' => 42, // 站長在中央 WordPress 的 Wumetax 帳號 ID
        'key_hash' => '該站亂數金鑰的 SHA-256 雜湊',
    ],
]));
```

每站產生獨立的 64 位小寫十六進位亂數 `bin2hex(random_bytes(32))`。中心端只存 `hash('sha256', $secret)`，交給站長的金鑰是 `customer-a.<亂數原值>`。站點識別只能使用小寫英數、底線、連字號，長度最多 48。不同站不必逐一登記 Google 回呼。若更換站點所有者，先撤銷既有中央站點資料再配發新金鑰。

中央 REST API 請排除 CDN／頁面快取、轉送 Authorization 標頭，並在反向代理限制每站與總流量。避免記錄完整 OAuth 回呼查詢參數或 Authorization 標頭。保留資料庫與加密金鑰備份。若更換加密金鑰，原有站點需要重新授權。

## 客戶站操作

1. 開啟 **SEO 核心**，再開啟 **SEO → Search Console 成效**。SEO 欄位、Sitemap 和本機診斷可獨立使用。
2. 在 Search Console 成效設定頁填中央服務網址，例如 `https://你的授權站/wp-json/wutm-gsc/v1`，再填站點連線金鑰。可用客戶站的 `WUTM_GSC_SERVICE_URL` 常數預設服務網址。
3. 按「準備 Google 授權」，開啟連結，登入已配對的 Wumetax 帳號，再完成 Google 授權。回到原本的 WordPress 分頁按「讀取可用資源」，從下拉選單選取對應資源。
4. 開啟 SEO 儀表板並更新資料。中央報表依已核發金鑰對應的站點網址篩選。資源須已在 Search Console 驗證，且登入 Google 帳號須有該資源權限。
5. 「解除中央授權」會刪除中央站保存的授權與 WordPress 的資源選擇。Google 帳戶若要撤銷整個 Wumetax 應用程式的存取權，可在 Google 帳戶的第三方連線頁處理。已設定自備 OAuth 的站可沿用原設定，中央與自備兩種模式可切換。

本版採 Wumetax 管理員配發站點金鑰的方式，Wumetax 帳號使用中央 WordPress 的帳號。若已有會員系統，可由部署方將中央 WordPress 登入與既有帳號整合。Google OAuth 憑證只配置於中央站，客戶外掛不持有 Google refresh token（自備 OAuth 模式例外）。正式 Google 授權請用至少兩個不同網域測試資源隔離，再開放給客戶。
