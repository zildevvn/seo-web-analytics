---
name: blog-content-writer
description: Quy tắc chuẩn Final viết nội dung blog tiếng Anh (SEO + SXO + GEO + E-E-A-T) cho khách quốc tế du lịch Việt Nam, chắt lọc từ SEO-Content-blog.md và claude-seo (Who/How/Why test, không ép mật độ % từ khóa, không độn chữ, Cross-Page Fact Consistency, Last-Mile Draft Cleanup).
---

# Quy Tắc Viết Content Blog Chuẩn (`blog-content-writer`)

> **Ngôn ngữ output:** Toàn bộ bài viết, tiêu đề, Quick Facts, bảng và FAQ viết bằng **tiếng Anh**, hướng tới khách quốc tế đi du lịch Việt Nam. Meta Title & Meta Description xem skill `seo-meta-writer`; cấu trúc 8 phần Gutenberg xem skill `blog-structure`; phân loại & dàn ý theo loại blog xem skill `blog-outlines`.

## 1. Cổng Chất Lượng Google "Who / How / Why" (từ `claude-seo`)
Trước khi viết, đảm bảo bài viết đạt cả 3 tiêu chí Helpful Content của Google:
- **Why**: Tồn tại để giúp người đọc giải quyết đúng nhu cầu thực tế (lên kế hoạch, tính chi phí, chọn quán/vé, tránh rủi ro), không viết để câu click hay kéo cho đủ số từ.
- **Who**: Thể hiện góc nhìn chuyên môn đáng tin cậy, minh bạch.
- **How**: Dựa trên dữ kiện có kiểm chứng từ brief/nguồn chính thức; không bịa trải nghiệm cá nhân (`"I tried"`, `"we visited"`) nếu brief không cung cấp.

## 2. Phân Tích Search Intent, H1, Slug & Giọng Văn
- **Search Intent & SXO**: Xác định đúng intent (thông tin, so sánh, hướng dẫn chi tiết hay đặt dịch vụ). Đưa ý chính ra sớm, bố cục thoáng, dễ quét trên mobile (`3–4` dòng / `40–70` từ mỗi đoạn `<!-- wp:paragraph -->`).
- **H1 (Post Title)**: Duy nhất 1 `<h1>`, **luôn giống hệt Meta Title** (`50–60` ký tự, Title Case, chứa Focus Keyword ở nửa đầu).
- **Slug**: Chữ thường, ngắn gọn, nối bằng `-`, chứa Focus Keyword, bỏ stop word thừa (VD: `hoi-an-cooking-class`).
- **Giọng văn**: Tự nhiên, chân thật, giàu kinh nghiệm (`visitors often`, `most travelers find`), thay đổi nhịp điệu câu, giải quyết đúng băn khoăn khách quốc tế (thanh toán VND, thời tiết, giờ mở cửa, di chuyển).
- **Bôi đậm Focus Keyword bằng `<b>...</b>` (áp dụng cho mọi loại blog)**: Khi Từ khóa chính (Focus Keyword) xuất hiện trong nội dung đoạn văn (`<p>`, `<li>`) của Mở bài, Thân bài hoặc Kết bài, phải bọc bằng thẻ `<b>...</b>` (không bọc trong thẻ Heading `<h1>`–`<h4>` hoặc thẻ link `<a>`).

## 3. Cụm Từ Cấm, Định Dạng & Quy Tắc Sinh Thái
- **Cụm từ cấm**: `"In today's fast-paced world"`, `"Look no further"`, `"Whether you're a seasoned traveler"`, `"Have you ever wondered"`, `"If you are dreaming..."`, `"In this guide, we will explore..."`, `"In this comprehensive guide..."`, `"Delve into"`, `"In conclusion"`, `"scientifically known as"` (thay bằng `"locally known in Vietnamese as [Name]"`).
- **Dấu câu & Số đếm**: Luôn dùng `-` (cấm `—` và `–`). Dùng chữ số cho đo lường (`20-25 minutes`, `10 meters`, `45 km`).
- **Ngày, Giờ, Tiền tệ**:
  - Ngày: `15 February 2027` (không dùng `15/02`). Giờ: `6:00 AM - 10:00 PM`.
  - Tiền: `[số tiền] VND (approx. $[số] USD)`; khoảng giá: `$25 - $45 USD` (ghi rõ ước tính, không tự bịa tỷ giá).
- **Sinh thái & Du lịch bền vững**: Cấm gợi ý cho cá ăn (`"fish feeding"`) hoặc chạm/đứng lên san hô.
- **Last-Mile Draft Cleanup (từ `claude-seo`)**: Rà soát loại bỏ cụm từ AI sáo rỗng và ký tự ẩn/watermark Unicode trước khi xuất bản.
- **Chống văn phong AI theo Wikipedia (`WP:AISIGNS` — *Signs of AI writing*)**:
  1. **Cấm thổi phồng tầm quan trọng**: Không dùng `"stands/serves as a testament"`, `"pivotal moment"`, `"rich cultural heritage"`, `"enduring legacy"`, `"watershed moment"`, `"beacon of"`, `"plays a vital/significant role"`.
  2. **Cấm từ vựng AI rập khuôn**: Không dùng `delve`, `intricate`, `tapestry`, `underscore`, `landscape`, `foster`, `enhance`, `crucial`, `vibrant`, `bustling`, `nestled`, `embark`, `unveil`.
  3. **Cấm nối đuôi phân từ `-ing`**: Không gắn mệnh đề phân từ thừa cuối câu kiểu *"...thereby highlighting..."*, *"...ensuring an unforgettable experience"*, *"...making it a must-visit..."*.
  4. **Cấm song song phủ định**: Không dùng mẫu *"It's not just X; it's Y"* / *"It is not merely..."*.
  5. **Cấm lạm dụng bộ ba (`Rule of Three`)**: Không liệt kê máy móc 3 tính từ/danh từ liên tiếp ở mọi câu (*"fast, flexible, and secure"*).
  6. **Tránh cấu trúc đối xứng rập khuôn**: Thay đổi độ dài đoạn linh hoạt, bỏ câu dẫn rào trước đón sau.
  7. **Cấm dấu `—` / `–`**: Dùng dấu phẩy, ngoặc đơn hoặc `-`.

## 4. Tối Ưu GEO & Độ Phủ Chủ Đề (Đã Chắt Lọc Theo `claude-seo`)
- **Introduction / Overview chuẩn AI Overview (áp dụng mọi loại blog)**: Đoạn `overview_html` (đúng 3 câu, `~40–65` từ) **bắt buộc đi thẳng vào vấn đề và mở trực tiếp bằng Focus Keyword ngay câu đầu tiên**, trả lời ngay lập tức Search Intent chính của khách (không rào đón bối cảnh, không câu dẫn chung chung kiểu `"If you're planning..."` hay `"Welcome to..."`) để Google AI Overviews, ChatGPT, Perplexity trích dẫn trực tiếp.
- **GEO Citability (không chunking máy móc)**: Tập trung đặt khối trả lời trực diện, rõ ràng (`40–65` từ) ở Overview và các `<h2>` trọng tâm / dạng câu hỏi (đặc biệt trong 30% đầu bài) để AI Overviews, ChatGPT, Perplexity dễ trích dẫn; không ép mọi `<h2>` đều theo một khuôn cứng.
- **Độ dài tham khảo (`Topical Coverage Floor`)**: Ngưỡng tham khảo `1,300–1,500+` từ cho bài chuyên sâu (tối đa `3,000` từ). Nếu chủ đề gọn và ít dữ liệu thực tế (VD: Ticket Price đơn giản), giữ `800–1,200` từ súc tích thay vì độn chữ.
- **Từ khóa tự nhiên (BỎ ép mật độ `%` cứng)**: Đặt Focus Keyword tự nhiên trong Title, H1, câu đầu Overview (ngay vế mở đầu), 1–2 `<h2>` và FAQ; phần thân dùng **biến thể ngữ nghĩa & entity liên quan**, tránh lặp từ khóa máy móc gây Keyword Stuffing.

## 5. Bảng Biểu, Liên Kết & Ảnh
- **Bảng (`<!-- wp:table -->`)**: Đặt ở các `<h2>` thuộc nhóm Logistics, Pricing hoặc Comparison khi có dữ liệu thực tế. Chỉ dùng cột `USD` khi có dữ liệu giá từ brief/nguồn; nếu không có giá thì dùng bảng so sánh định tính (Khu vực / Phù hợp với / Điểm nổi bật / Cách đi).
- **Internal Links**: Chỉ dùng URL thực tế có trên website (2–4 link tự nhiên); không tự đoán URL.
- **Outbound Links**: Ưu tiên link nguồn chính thức (trang điểm tham quan, ban tổ chức, cơ quan khí tượng) hoặc Wikipedia khi cần giải thích lịch sử/khái niệm (`nofollow` cho link đặt vé, đại lý, Google Maps).
- **Ảnh (`wp:image`)**: Chỉ dùng URL ảnh thật được truyền vào; không có ảnh thì bỏ qua block `wp:image`, không dùng URL giả. Alt text 5–12 từ mô tả đúng ảnh.

## 6. Kiểm Chứng Dữ Kiện & `Cross-Page Fact Consistency`
- **Không bịa dữ liệu**: Giá, giờ mở cửa, địa chỉ, khoảng cách, lịch lễ hội, số liệu khí hậu chỉ lấy từ brief hoặc nguồn chính thức; thiếu thì ghi `"cần xác nhận"`, kèm **mốc cập nhật (tháng/năm)** cho thông tin dễ thay đổi.
- **Không gán nhãn tuyệt đối thiếu nguồn**: Không tự viết `"largest"`, `"oldest"`, `"best"`, điểm đánh giá hay lượng khách nếu không có nguồn.
- **Đồng nhất 100% (`fact_contradictions = 0`)**: Giá, giờ, ngày lễ, tên địa điểm phải khớp nhau giữa Overview, Quick Facts, bảng, thân bài, FAQ và Conclusion.

## 7. Chuẩn Chiều Sâu Cho Từng `<h3>` (Chống Viết Sơ Sài 1 Câu)
- **Độ dài tối thiểu mỗi `<h3>`**: `90–140` từ (2–3 đoạn ngắn hoặc 1 đoạn bối cảnh + 2–3 gạch đầu dòng thực chiến); tuyệt đối không viết 1 câu liệt kê chung chung.
- **3 lớp thông tin bắt buộc trong mỗi điểm dừng / phương tiện / tuyến đường**:
  1. **Tình huống thực tế khi tới nơi**: điểm đỗ/đón trả xe, địa hình (dốc/bậc thang/thang máy), cách xử lý hành lý cùng tài xế, thời điểm ánh sáng/sương mù/nắng gắt.
  2. **Kinh nghiệm bản địa & đánh đổi (`Information Gain`)**: thời lượng dừng hợp lý (`30–45 phút` vs `90 phút`), hợp với nhóm khách nào, và **khi nào nên bỏ qua** (ví dụ sát giờ bay/tàu hoặc mưa lớn).
  3. **Chi tiết cụ thể tạo chiều sâu**: tránh mô tả sáo rỗng dễ trùng lặp, không bịa chuyện ngôi thứ nhất (`"I/we"`) hay giá/giờ chưa kiểm chứng.
