# v4.4.2 FAQ 與文章目錄

## 操作入口

- AI 連接器原有 FAQ／整合式 Change Set 流程維持不變。文章、頁面及支援編輯器的 CPT 有 `_sac_faq_list` 時，單篇前台自動呈現 FAQ 手風琴。預設第一題展開，可切換「單項展開」或「多項展開」。模式只影響當次頁面，不修改文章或授權。
- WU Toolbox → 文章目錄設定（`wu-post-optimization`）沿用目錄開關、最少標題數及捲動偏移。前台目錄依 H2–H6 分層，各子章節可獨立展開，並提供「全部展開」「收合子項目」。點標題前往內容，右側按鈕控制子目錄。
- WU Toolbox → SEO 診斷與工具（`wu-seo-tools`）保留本機診斷、Sitemap 及 IndexNow。Search Console 成效維持 v4.4.1 的暫停狀態。

## Schema 與升級

FAQPage JSON-LD 從與前台相同的已清理問答資料建立，答案保留允許的 HTML。舊問答即使缺少或存在過期 `_sac_faq_schema`，也不需重新匯入或重新審核。原有儲存欄位、API、Scope 和人工審核流程不變。空白及無效問答不輸出，密碼保護內容不輸出 FAQ 或其 Schema。文章內已有 Yoast／Rank Math FAQ 區塊時，不額外輸出連接器的 FAQPage，保留既有擁有權判斷。

Schema 是內容結構化描述，不代表搜尋引擎承諾收錄或排名。Google 在 2026 年已停止 FAQ 豐富搜尋結果並移除該功能文件，見 [Google Search 更新紀錄](https://developers.google.com/search/updates#june-2026)。FAQPage 本身仍是 [Schema.org 定義](https://schema.org/FAQPage)。

更新後請清除 WordPress 頁面快取及 CDN 快取，使舊文章 HTML 與新版本樣式同步。無需重存文章。前台資源只由已啟用的對應模組載入，沒有 FAQ 的頁面不載入 FAQ 資源。樣式限定元件範圍，不載入外部字型、Tailwind 或展示頁版面。

## 驗證

自動化測試涵蓋舊問答、Schema 與可見問答一致、空白資料、密碼保護、FAQ 區塊擁有權、既有錨點與編號、H2–H6 分層、目錄停用，以及桌面／平板／手機 1440、768、390、320px、鍵盤、單項／多項展開、捲動偏移、減少動畫及無 JavaScript 回退。

```sh
php tests/faq-toc-fixture.php policy
node tests/faq-toc-browser.js
php tests/faq-toc-wordpress.php /path/to/disposable/wordpress
```

瀏覽器測試使用 Playwright，可透過 `PHP_BINARY` 與 `WUTM_TEST_CHROME` 指定本機執行檔。原生 WordPress 測試只應在已啟用 AI 連接器的暫用站執行，會建立並清除自己的文章、頁面及 CPT 測試資料。正式站主題覆寫、頁面建構器及實際 CDN 快取仍需站長升級後確認；本次不操作正式站。
