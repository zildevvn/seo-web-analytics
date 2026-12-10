# SEO Web Analytics (WordPress Plugin)

Plugin WordPress giúp quản lý nhiều website/domain và danh sách URL mục tiêu, kết nối trực tiếp với **Google Search Console (GSC)** và **Google Analytics 4 (GA4)** thông qua **Google Service Account (JSON Key)** để phân tích hiệu suất SEO theo mô hình **Executive Overview** và **Landing Page Performance (Nhóm A–E)**.

---

## 1. Kiến trúc hệ thống (Hybrid Architecture)

- **Custom Post Type (`seo_site`)**: Quản lý từng website / dự án (`GA4 Property ID`, `GSC Site URL`, tùy chọn Service Account JSON riêng, và ô nhập hàng loạt URL con).
- **Custom Database Tables (`$wpdb`)**:
  - `wp_swa_links`: Lưu danh sách các URL mục tiêu theo từng `site_id` (tự động chuẩn hoá URL, khử trùng lặp, hoặc tự động quét Top URLs từ GSC/GA4 nếu chưa nhập).
  - `wp_swa_metrics`: Cache dữ liệu GSC + GA4 theo từng ngày & từng URL (giúp tải biểu đồ, so sánh kỳ trước và lọc phân nhóm nhanh, không bị giới hạn quota Google API).
  - `wp_swa_queries`: Cache tối đa 2,000 cặp Query–URL hàng đầu từ GSC theo kỳ (Hiện tại vs Kỳ trước) kèm phân loại Search Intent và phát hiện Keyword Cannibalization.
  - `wp_swa_actions`: Lưu danh sách nhiệm vụ SEO Action Plan (P1–P4) kèm snapshot chỉ số ban đầu (`baseline_json`) để đối chiếu Before → Nay.
- **Pure PHP Google JWT Auth**: Tự ký JWT `RS256` bằng `openssl_sign` và giao tiếp qua WordPress HTTP API (`wp_remote_post`) — **không cần cài Composer/vendor**, không xung đột thư viện với các plugin khác.

---

## 2. Hướng dẫn tạo Google Service Account & cấp quyền

1. Truy cập [Google Cloud Console](https://console.cloud.google.com/) và tạo (hoặc chọn) một Project.
2. Vào **APIs & Services → Library**, bật 2 API sau:
   - **Google Search Console API**
   - **Google Analytics Data API**
3. Vào **IAM & Admin → Service Accounts → Create Service Account**, đặt tên (ví dụ `   `) và tạo.
4. Vào tab **Keys → Add Key → Create new key → JSON** để tải file `.json` về máy.
5. Copy địa chỉ `client_email` trong file JSON (dạng `xxx@project-id.iam.gserviceaccount.com`) và cấp quyền **Viewer (Người xem)**:
   - **Trong Google Analytics 4**: `Admin → Property Access Management → Add users` → dán email, chọn quyền **Viewer**.
   - **Trong Google Search Console**: `Settings → Users and permissions → Add user` → dán email, chọn quyền **Restricted** hoặc **Full**.

---

## 3. Cài đặt & Sử dụng

1. Copy thư mục `seo-web-analytics` vào `wp-content/plugins/` và kích hoạt plugin trong **Plugins**.
2. Vào **SEO Analytics → Settings**:
   - Dán toàn bộ nội dung file JSON của Service Account vào ô cấu hình.
   - Bấm **Lưu cấu hình**, sau đó bấm **Test Connection** để xác nhận lấy OAuth2 Token thành công.
3. Vào **SEO Analytics → Tracked Domains → Add New Domain**:
   - Nhập tên Website, **Domain URL gốc**, **GA4 Property ID** (chỉ nhập dãy số), **GSC Site URL** (ví dụ `https://example.com/` hoặc `sc-domain:example.com`).
   - Dán danh sách các URL cần theo dõi vào ô **Danh sách URL cần theo dõi** (mỗi dòng 1 URL hoặc đường dẫn tương đối).
   - Bấm **Publish / Update**.
4. Vào **SEO Analytics → Dashboard**:
   - Chọn Domain và khoảng thời gian (`7d`, `28d`, `90d`), bấm **Sync Now** để kéo dữ liệu GSC + GA4.
   - **Tab 01. Executive Overview**: Thẻ KPIs 3 tầng (GSC + GA4) kèm `%` và số lượng tăng/giảm tuyệt đối, biểu đồ xu hướng đa trục và thanh phân bổ hiệu suất URL (A–E).
   - **Tab 02. Landing Page Performance**: Phân nhóm tự động **A–E**, so sánh kỳ trước, biểu đồ xu hướng từng URL và nút **Queries** nhảy thẳng sang bộ từ khóa của URL đó.
   - **Tab 03. Search Query Intelligence**: Top 2,000 cặp Query–URL, lọc theo 6 nhóm vị trí + phát hiện **Trùng từ khóa (Cannibalization)** + phân loại **Search Intent** tiếng Việt.
   - **Tab 04. SEO Opportunities**: Tổng hợp 4 khối cơ hội (*Cơ hội lên Trang 1*, *Hiển thị cao / CTR thấp*, *Xung đột từ khóa*, *Trang đang suy giảm*).
   - **Tab 05. SEO Action Plan (P1–P4)**: Tự động tổng hợp danh sách nhiệm vụ 9 trường theo mức độ ưu tiên `P1`–`P4`, theo dõi trạng thái (`Cần làm`, `Đang triển khai`, `Hoàn thành`) và đối chiếu kết quả `Before → Nay`.
   - **Tab 06. Hành vi & Chuyển đổi (GA4)**: Trả lời 6 câu hỏi hành vi (Mobile vs Desktop, Trang rời đi nhanh, Hidden Gems, Top trang chuyển đổi, Sự kiện CTA/WhatsApp/Call/Form).
   - **Tab 07. Content & Topical Authority**: Tự động gom nhóm Topic Clusters theo cấu trúc URL và quét On-page Audit (HTTP, Word Count/Thin Content, Title, Meta Desc, H1-H3, Semantic Coverage, Internal Links In/Out, E-E-A-T, CTA, Schema).
   - **Tab 08. Technical SEO & Nhật ký**: Kiểm tra `robots.txt`, `sitemap.xml`, Core Web Vitals (`LCP`, `INP`, `CLS` qua PageSpeed Insights API), Redirect Chains (`301/302`), Canonical, Meta Robots (`noindex`), Structured Data `@type`, GSC URL Inspection API và Nhật ký mốc thay đổi kỹ thuật / Google Algorithm.
   - **Tab 09. AI Search & GEO (Phase 1 & Phase 2)**:
     - *GEO Phase 1*: Đo AI Referral Traffic từ GA4 (`chatgpt`, `perplexity`, `claude`, `gemini`, `copilot`), kiểm tra AI Crawlability (`GPTBot`, `OAI-SearchBot`, `ClaudeBot`, `PerplexityBot`, `Google-Extended`), `/llms.txt` và quét toàn bộ URL bằng Batch AJAX để chấm điểm GEO Content Optimization (0–100).
     - *GEO Phase 2*: Nhập bộ Prompt mục tiêu → gọi **Gemini API (Google Search Grounding)** hoặc **Perplexity Sonar API** để đo **Brand Mention Rate (%)**, **Domain Citation Rate (%)**, xếp hạng nguồn trích dẫn và tự động đẩy cơ hội vào Tab 05.
     - *GEO Phase 3*: **AI Content Optimizer** (`Tối ưu AI` trên từng URL) tự động đọc nội dung trang + Top GSC Queries và sinh sẵn Direct Answer, Bảng/List HTML, FAQ + JSON-LD Schema, Title/H2 chuẩn GEO kèm nút Copy 1-click và tạo mẫu `/llms.txt`.

---

## 4. Quy tắc phân nhóm Landing Page (A–E)

| Nhóm | Tên nhóm | Tiêu chí phân loại tự động |
| :--- | :--- | :--- |
| **A** | Đang tăng trưởng | Clicks, Impressions và Organic Sessions cùng tăng tích cực so với kỳ trước. |
| **B** | Có tiềm năng | Impressions >= 100, vị trí trung bình 5–20 nhưng CTR < 2.5% (cơ hội tối ưu Title/Meta). |
| **C** | Đang suy giảm | Clicks hoặc Organic Sessions giảm >= 15% so với kỳ trước. |
| **D** | Traffic kém chất lượng | Có >= 10 Organic Sessions nhưng Engagement Rate < 35% và chưa tạo Key Events. |
| **E** | Không hiệu suất | Impressions < 50, Clicks <= 2 và Organic Sessions <= 2. |

---

## 5. Lộ trình phát triển (Roadmap)

- **Phase 1 (Core – Hoàn thành)**: CPT Domain, Custom Tables (`swa_links`, `swa_metrics`), Service Account Auth, Sync Engine + WP-Cron, Executive Overview & Landing Page Performance (Nhóm A–E).
- **Phase 2 (Hoàn thành)**: Search Query Intelligence (6 nhóm vị trí, Search Intent: Navigational/Transactional/Commercial/Informational, phát hiện Keyword Cannibalization), Tab SEO Opportunities (Page 2 Quick Wins, Low CTR, Cannibalization, Declining URLs).
- **Phase 3 (Hoàn thành)**: SEO Action Plan (Tab 05 quản lý task P1–P4 gắn với URL/Query, tạo nhanh 1-click từ Tab 02/04 và đối chiếu chỉ số Before → Nay).
# seo-web-analytics
