# v4.4.3 游標與 AI 品牌資訊卡

## 自訂網站鼠標

入口為 WU Toolbox → 自訂網站鼠標（`wu-custom-cursor`）。原有開關、`wutm_custom_cursor_options` 與三個顏色設定保留。小點仍為 8px 即時定位，外環縮為 28px，互動時 42px；外環時間差插值的時間常數由 85ms 降至 42ms，尺寸／顏色過渡降至 180ms。停止移動後追上目標並停止動畫。小點增加細邊線，改善淺色背景辨識。

進入輸入欄位、textarea、contenteditable 及選單時，隱藏自訂圖層並明確恢復相應的原生游標。避免主題的 `cursor:none` 覆寫使欄位游標消失。離開後還原欄位原有 inline cursor 值及 important 優先權。後台僅在預覽區啟用自訂游標，其他管理欄位不受影響；預覽新增文字輸入測試。

保留 popover top layer、transform／zoom、重新進入視窗定位、觸控、全螢幕、失焦、不支援 popover 和減少動態效果的回退。瀏覽器／作業系統決定原生文字游標的實際造型及顏色。

## AI 品牌資訊卡

入口為 WU Toolbox → AI 名片設定（`wu-ai-card`）。短代碼 `[wu_ai_card]`、獨立卡片網址與全站浮動開關保留。版面採用白底、珊瑚至粉紅漸層裝飾區、圓角服務卡片、膠囊按鈕及深色分享區。獨立頁最大寬度 600px，浮動卡片最大寬度 420px，手機依畫面收縮。

新增「Launch 鈷藍」配色供新安裝預設使用。既有站點保留已儲存的配色，想使用鈷藍按鈕可在設定選擇 Launch 鈷藍並儲存。保留深色模式、頭像、品牌資料、區塊順序與連結、內容卡片、複製品牌資料、QR Code、Escape 關閉與焦點管理。不加入展示範例中的虛構產品、程式碼、社群或退訂連結，不載入遠端字型。

更新後請清除頁面及 CDN 快取。未啟用的模組不載入相應前台資源。

## 驗證

`tests/interface-browser.js` 測試游標尺寸、輸入欄位 `cursor:none!important` 回退與還原、預覽調色、後台預覽範圍、動態按鈕、transform／zoom、觸控、失焦、不支援 popover、減少動態效果與動畫幀限制。

`tests/ai-card-fixture.php policy` 驗證舊設定與功能保留、停用後資源不載入。`tests/ai-card-browser.js` 驗證 1280／768／390／320px、浮動卡片、複製內容、QR Code、Escape 關閉與深色模式。測試使用 Chrome；正式站主題、第三方游標外掛與不同作業系統的原生游標仍需升級後確認。本次不修改正式站。
