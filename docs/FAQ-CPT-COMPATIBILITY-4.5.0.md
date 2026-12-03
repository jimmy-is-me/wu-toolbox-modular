# FAQ、知識庫與 MCP 公開驗收

## 問題與修復

舊版在 `wp_head` 依資料庫獨立輸出 FAQPage，並在 `the_content` 依 Loop 與全域文章輸出手風琴。元件測試重現 Loop 條件未成立時仍輸出 Schema。WordPress 整合測試另外模擬頁首切換查詢，以及後續篩選器覆蓋已附加的手風琴。

正式站升級前匿名 GET 的四個案例均回傳 HTTP 200、Cloudflare `DYNAMIC` 及一份 FAQPage。Cloudflare CDN、Turnstile 和 YouTube 頁面有零組 SAC 手風琴，Google Search Console 文章有十組。三個 /docs/ 回應未出現內建知識庫正文容器。1619 的 HTML 使用 Blocksy 子主題及 GreenShift 標記，外層 article ID 與 WordPress 文章 class 不同。公開 HTML 足以證實輸出分流，仍需從正式站的實際模板、過濾器及快取紀錄追到觸發條件。

新版依單篇主查詢及公開資格處理文章、頁面與符合 AI 連接器 FAQ 政策的公開 CPT。傳統正文與 WordPress Post Content 區塊沿用原生渲染管線。內建知識庫由實際的 `template_include` 版型在正文結尾補齊 FAQ，再輸出頁尾說明。知識庫目錄維持原有錨點，新增 FAQ 時僅列入其區段標題。CSS 與 JavaScript 由實際產生的 SAC 手風琴載入。

FAQPage JSON-LD 與對應正文一起輸出，沿用已儲存的 `_sac_faq_list`，並即時重建公開 Schema。原 `_sac_faq_schema` 仍可供既有寫入流程使用。正文相鄰的問題和答案、原生手風琴、WU FAQ 短代碼，以及可辨識的 Yoast／Rank Math 標記會參與比較。正文標題可保留「Q1：」等編號，仍須同時核對問題及答案。不同答案保留原文並回報差異。已知第三方 FAQ 區塊保有 Schema 主導權。行為以可觀測的正文標記為準，客製模板若完全跳過 WordPress 內容管線，須由該模板接入明確的文章 ID 渲染入口。

## 診斷

`audit_content_seo` 與 Change Set 的「檢查公開前台」提供 `faq`。它回報 `database_count`、`valid_count`、`schema_count`、`visible_count`、`accordion_count`、`inline_count`、`duplicate_count`、`mismatch_count`、`render_provider`、`render_status`、`assets_status`、`content_region`。公開輸出計數以可辨識問答與資料庫的有效問答配對。可收合但能開啟的答案計入可讀範圍。

狀態包括 `verified`、`inline_only`、`missing`、`duplicate`、`mismatch`、`unavailable`、`not_applicable`。檢查依匿名 HTML，以隱藏屬性與行內樣式排除明顯隱藏的內容。資源狀態表示是否觀測到 HTML 引用，資源合併、外部 CSS 或 JavaScript 需在瀏覽器另查。FAQPage 只代表結構化資料，Google 自行決定搜尋外觀與排序。

原 `frontend_verification.items.faq_visible` 與 `structured_data_verification.items.faq_page` 保留。正文比對回報差異總數和最多 20 筆元素差異，包含類型、索引、預期及實際出現次數、文字摘要及適用的連結。連結樣本省略查詢參數與片段。相對網址、尾端斜線、空白、HTML entity 和常見編輯器包覆有正規化。沒有可信的語言網址對應時，需人工確認多語系連結差異。

## 更新、快取與回滾

1. 先在測試站由「外掛」安裝 v4.5.0 更新。原本的模組開關、FAQ 資料和 AI 連接器授權沿用。
2. 於無痕視窗開啟待驗收文章，核對第一題、鍵盤操作、正文位置及目錄。再使用 MCP 跑公開 SEO 診斷，若有既有操作編號便重跑公開驗收。
3. 若看到舊 HTML，清除本地頁面快取並依實際架構清除 CDN URL，之後重新驗證。Change Set 繼續使用原有快取清除流程。未設定 Cloudflare 清除能力時仍回報 `unavailable`。
4. 正式驗收目標為 1619 和 1623 各 16、15 組手風琴，3079 維持 10 組，1709 的 10 組既有正文問答避免重複。1619 的正文若仍有差異，依 `items.content.mismatches` 逐項核對。
5. 若需要回滾，先備份後以 v4.4.9 的正式 ZIP 取代外掛檔案，再清除頁面快取。此版升級沒有 FAQ 或授權資料表搬遷。

## 測試及檔案

- `tests/faq-toc-wordpress.php` 測試六種內容類型、實際知識庫版型及頁首／頁尾、既有問答、密碼保護與草稿，以及 FAQ 公開診斷。
- `tests/faq-toc-fixture.php` 與 `tests/faq-toc-browser.js` 驗證 1440、1024、768、390、320px、鍵盤、免 JavaScript 與文章目錄。
- `tests/site-ai-connector-wordpress.php` 覆蓋 OAuth、MCP、人工審核、快取及公開驗收。正式站目前只有匿名讀取紀錄，升級後的四篇文章仍須驗收。
- 前台入口位於 `modules/site-ai-connector/faq-frontend.php` 與 `modules/knowledge-base/template.php`，解析與驗收位於 `faq-markup.php`、`verification.php`、`diagnostics.php`。版本與更新紀錄同步至外掛主檔、GitHub 更新程式及 README。
