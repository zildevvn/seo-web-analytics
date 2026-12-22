---
name: blog-structure
description: Chuẩn cấu trúc 8 phần cho bài viết blog tạo từ Tab 10 (Tạo Blog AI) trong seo-web-analytics, bao gồm Mở bài 3 câu, Shortcode [vm_table_of_content], Quick Facts (h4 + ul li), Nội dung chính đánh số, H2 Frequently Asked Questions, Rank Math FAQ Block (5 câu hỏi, titleWrapper p) và Conclusion.
---

# Chuẩn Cấu Trúc Content Blog (`blog-structure`)

Mọi bài viết blog được sinh bởi **Tab 10 (`10. Tạo Blog AI`)** phải tuân thủ đúng thứ tự 8 phần dưới đây:

## 1. Mở bài (`Overview` — Bắt Buộc Cho Mọi Loại Blog)
- **Đi thẳng vào Từ khóa chính (Focus Keyword) và vấn đề cốt lõi** ngay trong **3 câu đầu tiên** (`~40–65` từ, nằm trong 1 thẻ `<p>`), tối ưu chuẩn **Google AI Overview**:
  - **Câu 1**: Mở trực tiếp bằng **Focus Keyword** (đặt ngay ở vế đầu câu) và trả lời ngay lập tức **Search Intent chính** của khách (định nghĩa, kết luận, giá vé, tuyến đường hoặc thời điểm đẹp).
  - **Câu 2**: Đưa ngay các dữ kiện thực tế cốt lõi từ **Ghi chú thêm cho AI (tùy chọn)** và dữ kiện đã xác minh (vị trí, khoảng cách, thời lượng, chi phí, phương án chính).
  - **Câu 3**: Đưa gợi ý quyết định thực tế cho người đọc (phù hợp với ai, lựa chọn/thời điểm tối ưu hoặc lưu ý quan trọng nhất).
- **Cấm rào đón / mở đầu sáo rỗng**: Tuyệt đối không dùng các câu dẫn chung chung kiểu `"In today's fast-paced world..."`, `"Have you ever wondered..."`, `"If you are planning..."`, `"Whether you are..."`, `"Welcome to..."`, `"Vietnam is known for..."`.

## 2. Block Shortcode Mục lục
- Chèn ngay sau đoạn Mở bài:
```html
<!-- wp:shortcode -->
[vm_table_of_content]
<!-- /wp:shortcode -->
```

## 3. Tiêu đề `Quick Facts`
- Dùng đúng thẻ `<h4>Quick Facts</h4>`.

## 4. Danh sách `Quick Facts`
- Dùng thẻ `<ul><li>...</li></ul>` liệt kê 4–6 thông tin thực tế, súc tích giúp người đọc nắm nhanh toàn bộ bài.

## 5. Phần Content chính đánh số thứ tự
- Các mục chính dùng `<h2>` đánh số thứ tự rõ ràng: `1. ...`, `2. ...`, `3. ...` (kèm `<h3>` đánh số phân cấp theo mục cha: `2.1 ...`, `2.2 ...`, `<p>`, `<ul>`, `<table>` và 2–4 Internal Link thực tế trên site).
- **Quy tắc chống thẻ `<h3>` đơn lẻ**: Chỉ tạo `<h3>` khi trong một `<h2>` có **từ 2 mục con trở lên** (`N.1`, `N.2`, ...). Nếu một `<h2>` chỉ có 1 ý/mục con duy nhất, gộp thẳng nội dung vào dưới thẻ `<h2>` đó, tuyệt đối không tạo lẻ `<h3> N.1`.

## 6. Tiêu đề `Frequently Asked Questions`
- Dùng đúng thẻ `<h2>` và **đánh số thứ tự nối tiếp** ngay sau mục cuối cùng của phần Content chính (ví dụ phần chính kết thúc ở `5.` thì dùng `<h2>6. Frequently Asked Questions</h2>`).

## 7. Block `FAQ by Rank Math`
- Sử dụng Gutenberg block chuẩn của Rank Math (`wp:rank-math/faq-block`):
  - Gồm **5 câu hỏi** sát với nội dung bài viết.
  - Cấu hình **`"titleWrapper":"p"`** (Title Wrapper chọn thẻ `<p>`, dùng `<p class="rank-math-question">` thay vì `<h3>`).
  - Rank Math SEO sẽ tự động sinh `FAQPage` JSON-LD Schema từ block này.

## 8. Phần Kết bài (`Conclusion`)
- Dùng thẻ `<h2>` ở cuối cùng và **đánh số thứ tự nối tiếp** ngay sau mục Frequently Asked Questions (ví dụ `<h2>7. Conclusion</h2>`), kèm đoạn tổng kết ngắn gọn, hữu ích.
