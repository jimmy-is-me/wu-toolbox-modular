# v4.4.4 連續游標

自訂網站鼠標（`wu-custom-cursor`）在輸入欄位、textarea、select 與 contenteditable 上，現在維持相同的小點與圓環。取代 v4.4.3 切換原生欄位游標的行為，避免跨欄位時感覺中斷。原有顏色、28px 外環、42px 互動外環及跟隨速度保持不變。

只隱藏滑鼠指標，不隱藏文字插入點、不改動欄位資料，不攔截點擊、文字選取、鍵盤與選值事件。對具有 inline cursor 樣式的欄位暫時隱藏原生指標，離開或失焦後還原原有值及 important 優先權。後台只在預覽區生效，預覽新增下拉欄位。

瀏覽器或作業系統繪製的原生下拉選項面板、檔案／顏色選擇器不屬於網頁 DOM，自訂圖層無法覆蓋其內部。欄位本體維持自訂游標，關閉系統面板並移回頁面後恢復。iframe／embed／object、觸控、不支援 popover、全螢幕與視窗失焦仍使用安全回退，避免停留凍結的圖層或隱藏系統指標。

不需重新儲存設定，升級後請清除頁面及 CDN 快取。v4.4.3 已發布，本次遞增為 v4.4.4，不覆蓋既有 Release。

自動化驗證包含 input、textarea、select、contenteditable 的自訂游標連續性、實際輸入與文字選取、選值、inline cursor 還原、後台預覽範圍與調色，以及原有 transform／zoom、觸控、失焦、減少動態效果和 iframe 回退。使用 `node tests/interface-browser.js` 與 `node tests/admin-design-ui.js` 執行。正式站不同主題及作業系統原生選擇器仍需升級後確認；本次未修改正式站。
