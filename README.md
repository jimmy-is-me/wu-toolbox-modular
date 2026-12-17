# WU Toolbox Modular

WordPress 工具箱的模組化版本。每個功能都是獨立檔案，只有在後台啟用後才會載入；停用功能不會註冊 hooks、載入設定頁或消耗前台資源。

## 結構

- `wu-toolbox-modular.php`：極輕量外掛入口
- `core/`：模組註冊、延遲載入與設定總覽
- `modules/<slug>/module.php`：一個功能一個模組，保留原功能的設定與相容性
- `docs/MODULES.md`：功能與相依性清單

WC 優化工具的操作方式請見[手動發票管理](docs/MANUAL-INVOICE.md)。

## v4.5.9

商品限制物流 → 物流白名單 → 設定 → 白名單模式 → 儲存物流設定，再搜尋並加入商品。可選擇直接分類或個別規格。空白名單會隱藏物流。專屬選項只在該配送實際可用時隱藏其他非專屬方式。每包裹獨立取交集，不改費率。停用前請先關閉不應開放的配送方式。

## v4.5.8

修正上傳模板外露，媒體庫直接上傳可自動套印。預覽使用最近可編輯照片及實際套印流程，不回寫附件。內附 [Noto Sans TC](https://github.com/google/fonts/tree/main/ofl/notosanstc) 與 [OFL 授權](modules/media-encoder/fonts/OFL.txt)。品牌素材請先勾選略過，未關聯文章的照片無法依未來商品或文章分類排除。

## v4.5.7

- [指定商品免運](docs/PRODUCT-FREE-SHIPPING.md) 預設關閉。支援規格例外、集中管理、混合包裹計費與整單免運，保留原物流與選店流程。修正商品限制物流未註冊篩選的問題。
- 媒體編碼器即時預覽使用頁面字體，無須選擇或下載字型。

## v4.5.6

- 媒體編碼器整合尺寸、WebP、文字與透明 Logo 浮水印、EXIF 隱私、原圖備份、批次處理與紀錄。沿用舊設定，新套印和隱私開關預設關閉。詳見 [媒體工作流程與還原](docs/MEDIA-STUDIO.md)。
- Paper 可透過 `wutm_paper_status()` 取得 version、licensed、settings_url、license_url。沿用本機有效性與寬限期，無有效結果且通訊異常時為 null，不觸發遠端驗證。
- 啟用 Advanced Tracking Manager 同意介面後，讀取 `window.wutmAdsConsent === true` 並監聽 window 的 `wutm:ads-consent` 事件（detail.granted）。僅明確行銷同意為真。未載入、未知、僅分析或拒絕均不得投放。沒有新增廣告載入器。

## v4.5.5

Google 地圖的嵌入框會抵抗外部縮放樣式，讓手機地圖填滿設定的範圍。直接輸入與地圖管理共用這項修正。

文章自動顯示的瀏覽量保留 0.9em 字級，改用 SVG 圖示，首次進入畫面時數字由零遞增至實際顯示值。啟用「減少動態效果」、停用 JavaScript 或瀏覽器不支援時，直接呈現最終數字。動畫不會增加瀏覽次數，[wu_views] 短代碼維持純數字輸出。

## v4.5.4

在「文章瀏覽及目錄 → 文章目錄設定」選擇傳統內嵌、Dynamic Island 動態島或同時顯示。原有網站沿用內嵌模式，瀏覽量設定不變。動態島會顯示目前章節與正文進度，點擊可展開，按 Esc 可關閉。關閉指定裝置或停用 JavaScript 時保留內嵌連結。可在設定頁拖動預覽進度和切換章節。

- 可選 H2～H6，並設定最少標題數、編號及固定頁首偏移。目錄會保留既有合法 ID。
- 在標題加 data-toc-ignore 可排除該區域，data-toc-title 可自訂文字，data-toc-depth 可指定 2～6 階。其他含文字的元素可加 data-toc 主動納入，例如下方段落。
- 可調整底部位置、尺寸、裝置、顯示時機、動畫、遮罩及配色。若有固定導覽列，可提高底部間距或在主題設定 CSS 變數 --wu-toc-clearance。自訂文字對比不足時，自動改用黑或白。系統要求減少動態效果時會略過動畫。

~~~html
<h2 id="transport" data-toc-title="交通">如何抵達目的地？</h2>
<p data-toc data-toc-depth="3">搭乘公車</p>
<h3 data-toc-ignore>延伸閱讀</h3>
~~~

## v4.5.3

「Google 地圖」啟用後，插入「WUMETAX 地圖」即可輸入景點、地址、緯度與經度或完整 Google Maps 網址，按「預覽地圖」核對位置。定位依序採用專用網址、座標、主要輸入欄、地點名稱。名稱搜尋可能有同名結果，請核對後再發佈。支援 Google Maps 的 place、search、q、embed?pb 與 d/embed?mid 等格式，不代查短網址。僅有嵌入碼時可另填目的地供導航。預覽和前台載入地圖時會連線 Google，無須提供 API 金鑰。

既有地圖可切換來源選用，舊 mapId 與短代碼維持原設定。直接輸入只儲存在文章中。Elementor、Greenshift 可使用以下短代碼。

~~~text
[wumetax_map id="123"]
[wumetax_map address="銀山溫泉" height="360" mobile_height="280"]
[wumetax_map address="宮城県仙台市青葉区中央1丁目1-1" title="仙台東大都會飯店"]
[wumetax_map lat="38.2602" lng="140.8823" height="400" show_directions="1"]
~~~

AI 連接器可依現有正文或區塊審核流程提交下列標記，無須建立地圖文章或提交 iframe。

~~~html
<!-- wp:wumetax/map {"sourceMode":"direct","address":"銀山溫泉","height":360,"showDirections":true} /-->
~~~

## v4.5.2

WC 優化工具新增手動發票管理，可在訂單後台登錄、查詢、快速編輯與查看異動紀錄。支援傳統訂單、HPOS 及相容性同步，並可選擇整合報表、會員中心與顧客通知信。手動管理預設關閉，原有結帳發票資料會保留。

## v4.5.1

AI 連接器優先以 FAQ 欄位建立手風琴，正文中與已核准問答相符的 WordPress 詳細資料也使用相同風格。登入頁採用簡潔卡片。折價券新增「公開顯示」選項，未公開的折價券可使用代碼或連結並遵守原有使用限制。舊券保留顯示狀態，新券預設不公開顯示。

## v4.5.0

AI 連接器依實際正文輸出 FAQ 和 FAQPage，涵蓋文章、頁面、知識庫及其他符合規則的公開內容類型。正文已有相同問答時保留原位置。MCP 驗收區分手風琴、正文問答、重複、缺漏及無法驗證，並提供正文元素差異。詳見 [FAQ 與 CPT 相容性](docs/FAQ-CPT-COMPATIBILITY-4.5.0.md)。

## v4.4.9

PAYUNi 定期付款在傳統結帳依 WooCommerce Subscriptions 的實際購買選擇顯示。可訂閱商品選單次購買時隱藏定期付款，選擇有效訂閱方案時可使用定期付款。付款頁與送出付款依訂單的訂閱關聯判斷。

## v4.4.8

在「前台介面」啟用「時間軸 Timeline」，從設定建立並儲存一組項目，再複製短代碼，例如 `[wu_timeline id="1"]`。可用 `style="vertical"`、`style="roadmap"` 或 `style="ticks"` 覆寫預設版型。同頁可放多組。里程碑進度依狀態，減少動態效果及無 JavaScript 時提供完整列表。自訂游標同步改善彈窗疊層。

## v4.4.7

免運門檻提示支援 PAYUNi 7-Eleven 常溫、冷凍及黑貓常溫、冷藏、冷凍。請於 WooCommerce → 設定 → 運送編輯各 PAYUNi 物流原有免運條件。免運提示設定頁會列出各實例的條件，傳統購物車及結帳會依可用物流顯示尚差金額或免運券提示。單一費率與自行取貨仍可依金額或免運折價券擇一免運。

## v4.4.6

溫層限制物流新增「冷凍運送」。更新後到「溫層限制物流」勾選冷凍允許的物流，再將商品設為冷凍。皆可商品不能與冷凍混購；冷凍未設定物流會阻擋結帳。原冷藏物流對應不自動搬移，請自行核對既有冷凍配送服務目前是否被設在冷藏欄。原商品設定及常溫／冷藏未勾選的行為保留。

## v4.4.5

隱藏登入頁及 CAPTCHA 更新為白底 Slate Wireframe 風格，保留既有登入路由、背景圖、圓角、Logo 開關及驗證機制。更新後清除快取。字型採 General Sans 優先及系統字型回退，不載入外部字型。手機操作區留有安全邊界，支援減少動態效果。

## v4.4.4

自訂游標在文字欄位、textarea、select 及 contenteditable 上持續顯示，小點與圓環不再切換為原生文字游標。文字插入點與輸入、選取及選值功能維持原生行為。系統下拉面板和 iframe 的限制見 [連續游標操作說明](docs/CURSOR-4.4.4.md)。v4.4.3 已發布，本次使用新版本與新標籤保留更新相容性。

## v4.4.3

自訂網站鼠標補上欄位原生游標回退，外環改為 28px、互動 42px，跟隨時間常數降至 42ms。AI 品牌資訊卡新增珊瑚漸層與 Launch 鈷藍風格，原有資料、配色與分享功能保留。操作與驗證見 [游標與 AI 卡片](docs/CURSOR-AI-CARD-4.4.3.md)。

## v4.4.2

AI 連接器 FAQ 改為 #141C2B 重點色手風琴，提供單項／多項展開，並依可見問答輸出 FAQPage JSON-LD。舊 `_sac_faq_list` 不需重新匯入。文章目錄支援分層與各自收合子章節。後台 `wu-seo-tools` 更名為「SEO 診斷與工具」。操作及驗證見 [FAQ 與文章目錄](docs/FAQ-TOC-4.4.2.md)。

## 安裝

v4.3.10：進階追蹤管理器新增 Cookie 設定文字連結模式。於「Cookie 與隱私同意 → 重新開啟 Cookie 設定」選擇文字連結，即可隱藏浮動按鈕；在頁尾或選單填入 `#wu-cookie-preferences`，或 `https://你的網站/#wu-cookie-preferences`。首次詢問方式與既有同意紀錄維持原設定，開啟連結不代表同意追蹤。更新外掛與儲存設定後請清除頁面快取。

將整個 repository 放入 `wp-content/plugins/wu-toolbox-modular/`，於 WordPress 後台啟用外掛，然後從「WU Toolbox」逐一開啟需要的功能。

v4.4.1 暫停 Search Console 成效，後台卡片與連線入口已隱藏，程式及既有授權設定保留供後續開發。中央服務原始碼說明見 [Search Console 中央服務](docs/SEARCH-CONSOLE-SERVICE.md)。

## 相容性

使用與舊版相同的 `wumetax_module_*` 設定鍵，已啟用的功能可延續設定；新核心同時讀取新舊鍵，避免搬遷後意外啟用所有模組。

License: GPL-2.0-or-later.

v4.0.1 新增 SEO 列表、快速編輯、批次預覽、修改歷史、CSV 與按需技術診斷，完整操作與驗證界線見 [SEO 管理與診斷](docs/SEO-4.0.1.md)。

v4.3.8 修正側邊選單輸出。限制其他管理員時，選單工具稍後重建的入口也會依模組開放設定篩選。

v4.3.7 新增「獨立外掛 → 預約模組」。完成 Wu Toolbox 授權後，由具安裝及啟用權限的管理員開啟卡片。首次開啟會下載、校驗及啟用 WP Booking 最新正式版。已安裝時沿用現有版本，關閉卡片保留外掛與預約資料。另修正限制模式下的側邊選單顯示。

v4.3.6 新增唯讀變更驗證與分類審核工具，並以標準 MCP 工具宣告公開所需 OAuth Scope。升級後請重新整理工具並確認追加授權。詳見 [AI 連接器操作文件](docs/site-ai-connector.md)。

v4.3.5 修正 AI 連接器與隱藏登入的相容性，重新授權會列出先前同意與本次新增的權限。從「AI 連接器 → 連線總覽」檢查登入與 OAuth。有效授權可以沿用，追加 Scope 須重新確認。詳見 [AI 連接器操作文件](docs/site-ai-connector.md)。

v4.3.4 改善 OAuth 權限探索與追加授權，Dry Run 顯示實際缺少的 Scope。站長可更新舊客戶端的註冊權限，新增授權仍須使用者同意。詳見 [AI 連接器操作文件](docs/site-ai-connector.md)。

v4.3.3 增加 Change Set 草稿狀態前置檢查、Dry Run、MCP 診斷與同一 OAuth 客戶端的重連重試。詳見 [AI 連接器操作文件](docs/site-ai-connector.md)。

v4.3.2 將 AI 變更的資料庫驗收、關聯快取清除和公開頁實際比對分開，新增分段圖片傳輸與搜尋、社群分享及授權審核預覽。詳見 [AI 連接器操作文件](docs/site-ai-connector.md)。

v4.3.1 擴充 AI 連接器的文章變更流程。長文審核可分段展開，獨立欄位各自檢查衝突，批次變更經 WordPress 核准後直接套用並逐項核對。另改善圖片上傳收據，新增公開 SEO 與 Sitemap 診斷。已授權的 OAuth 連線可沿用，請重新整理 MCP 工具清單。詳見 [AI 連接器操作文件](docs/site-ai-connector.md)。

v4.3.0 更新 AI 連接器後台，以緊湊欄位、固定位置的複製按鈕和分頁工作區呈現連線設定。

v4.2.9 將 [AI 連接器](docs/site-ai-connector.md) 升級為原生 OAuth。新版使用 PKCE S256、個別授權與細項權限，可管理 CPT 草稿、SEO、FAQ 和圖片。舊固定金鑰需要改用 OAuth 授權。

v4.2.7 將內建 LINE Pay 付款工具更新至 1.4.0，整合 CVE-2026-128833 修補與付款狀態查詢。 升級前已開始的付款可能仍使用舊回呼網址。如果顧客被導回購物車，請先在 WooCommerce 訂單的 LINE Pay 區塊查詢交易狀態，再決定是否收款或請顧客重新付款。

v4.2.8 擴充 AI 連接器，集中工具與操作紀錄，支援透過 REST／MCP 管理授權的文章、頁面及自訂內容類型。

v4.2.6 新增 [IndexNow 自動通知與發布健檢](docs/SEO-INDEXNOW.md)。

v4.2.5 簡化進階追蹤總覽、改善 Cookie 偏好視窗，並補強 [GTM 載入與診斷](docs/ADVANCED-TRACKING-MANAGER.md#gtm-與-cookie-偏好-334)。

v4.2.4 新增 [課程與自訂內容的商品瀏覽追蹤](docs/ADVANCED-TRACKING-MANAGER.md#內容商品對應與首次同意-333)，並改善首次行銷同意後的 Browser／Server 配對。

v4.2.3 將 [Meta 追蹤測試與驗收](docs/ADVANCED-TRACKING-MANAGER.md#追蹤測試與驗收-332) 集中到 WU Toolbox，並簡化 WooCommerce 訂單介面。

v4.2.2 新增 [WooCommerce Meta 購買事件管理與模擬測試](docs/ADVANCED-TRACKING-MANAGER.md#woocommerce-訂單)。

v4.2.1 新增 [WU SEO 視覺化儀表板](docs/SEO-DASHBOARD.md)，集中查看搜尋成效、Google 索引狀態、Sitemap 與關鍵字。

SEO 核心的功能、設定順序與發佈後驗證方式見 [SEO 核心使用說明](docs/SEO-CORE.md)。

商品預計時間、不同訂單批次及客人查詢頁的設定見 [出貨進度與通知信](docs/SHIPPING-PROGRESS.md)。

商品規格表的後台操作及商品編輯隱藏開關見 [電商後台介面](docs/COMMERCE-ADMIN.md)。

上傳 MP4 可使用「媒體工具 → 分段上傳」。支援續傳、取消及自動加入媒體庫，主機相容性見 [分段上傳](docs/CHUNK-UPLOAD.md)。

頁面快取的狀態、排除原因及訪客驗證方式見 [頁面快取與網站速度](docs/PAGE-CACHE.md)。

v4.1.9 新增追蹤總覽、WP-Cron 佇列診斷、唯讀訂單檢查及驗收報告。進階追蹤管理的首次訪問預設、WooCommerce 付款追蹤、Meta CAPI 與開發介面見 [Advanced Tracking Manager](docs/ADVANCED-TRACKING-MANAGER.md)。

後台 Tech Precision 共用呈現架構、驗證與範圍見 [後台外觀](docs/ADMIN-DESIGN.md)。

## v4.0.2 實際交付範圍

新增子 Sitemap 分批人工續查與結果保存（每份最多 500 個網址、每次一個、至少間隔 5 秒），檢查 HTTP、轉址、Canonical、noindex 及本機非公開狀態。原生 Sitemap 引擎不變。SEO 對話框可即時同步列表並顯示字數。

URL Inspection API、重要網址中心、品牌分析、逐頁成效與綜合報告仍屬後續功能，尚未交付。HTTP 診斷不代表 Googlebot 或 Google 索引證據。

## v4.0.5 會員模組交付範圍

保留會員資料、既有短碼與 my-points／vip-tier。加入統一路由刷新生命週期、後台共用頁首與限定範圍樣式、到期優先使用順序，以及預設關閉的數位會員卡。從會員點數與階級 → 數位會員卡啟用，使用 [wu_member_card]；QR 5 分鐘有效，只能由具會員管理權限的人員查驗，不能登入或扣點。

本版不是 Member Loyalty 2.0 全需求交付。交易並發、退款／部分退款冪等、寫入失敗回復的統一交易服務、完整搜尋／會員明細與營運總覽仍待開發。會員卡及樣式尚需正式網站、手機和佈景主題驗證；未宣稱 Checkout Blocks 或所有主機組合完整相容。無資料庫重建或點數清空。回復時停用會員卡並安裝前版；不應回寫舊會員資料覆蓋新版期間的交易。


## v4.0.6 會員中心

會員總覽的數位卡、我的點數、我的會員統一使用限定範圍的自適應樣式；不覆寫佈景的帳戶側欄。會員效期以網站時區儲存的真實日期倒數，支援減少動畫設定。優惠券依 WooCommerce 資料顯示可用／已過期／已使用／失效，只有可用券提供複製，實際適用性仍由結帳判斷。

「查看所有會員等級、升級條件與權益」讀取本站啟用的階級，顯示目前等級與實際優惠；升級進度保留既有合格訂單、鑑賞期規則。單筆門檻的階級不再誤顯示為已無可升級等級。點數頁集中列出餘額、30 天到期提醒、折抵規則及最近 20 筆異動。

數位會員卡改用本機 QR 函式庫正確 API，QR 5 分鐘到期後隱藏，提供重新產生入口及失敗提示。工作人員需先登入具 `manage_woocommerce` 權限的帳號才能查驗。QR 不會登入會員或扣點，停用卡片後既有 Token 亦失效。啟用及操作方式見會員後台「數位會員卡」。詳見 [會員中心操作與驗證](docs/MEMBER-CENTER-4.0.6.md)。

本版聚焦會員中心呈現與 QR 修正，v4.0.5 已列出的交易並發與退款服務重構仍未交付；不重建資料庫、不清空點數。

## v4.0.7

SEO 列表欄位預設關閉，可由全站 SEO 設定啟用，之後在內容列表「顯示項目設定」選擇欄位。既有個人顯示偏好保留。SEO 進階區於同一瀏覽分頁保留展開狀態。會員中心移除重複導覽；會員名單可調整階級並選擇保留效期、指定網站時區日期時間、增減天數、從現在起算、階級預設或永久有效。減少天數可使效期提前到期，資格仍依既有規則計算。永久效期不能直接增減天數。所有修改保留權限及 Nonce 檢查。

## v4.0.8

工具箱新增「開放模組」篩選，至少一個模組已勾選開放時顯示；數量與篩選會依儲存結果更新，儲存失敗仍還原原值。此篩選不授予額外權限。媒體資料夾修正選圖視窗包覆層在沒有 has-load-more 標記時的絕對定位寬度，保留媒體庫頁與原生媒體詳細資訊區。測試涵蓋媒體庫、編輯器／自訂器選圖結構、包覆與直接清單、窄螢幕和資料夾抽屜；實際第三方佈景／編輯器及正式網站仍需上站驗收。
