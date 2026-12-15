---
name: blog-structure
description: Chuẩn cấu trúc 8 phần cho bài viết blog tạo từ Tab 10 (Tạo Blog AI) trong seo-web-analytics, bao gồm Mở bài 3 câu, Shortcode [vm_table_of_content], Quick Facts (h4 + ul li), Nội dung chính đánh số, H2 Frequently Asked Questions, Rank Math FAQ Block (5 câu hỏi, titleWrapper p) và Conclusion.
---

# Chuẩn Cấu Trúc Content Blog (`blog-structure`)

Mọi bài viết blog được sinh bởi **Tab 10 (`10. Tạo Blog AI`)** phải tuân thủ đúng thứ tự 8 phần dưới đây:

## 1. Mở bài (`Overview`)
- Đi thẳng vào vấn đề trong **3 câu đầu tiên**, bám sát **Focus Keyword**.
- Tận dụng trực tiếp các dữ kiện cốt lõi từ **Ghi chú thêm cho AI (tùy chọn)** (vị trí, thời điểm đi đẹp, cách di chuyển/tiếp cận, điểm nổi bật hoặc giải pháp cho băn khoăn chính của người đọc).
- Không mở đầu sáo rỗng kiểu `"In today's fast-paced world..."` hay `"Have you ever wondered..."`.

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
- Các mục chính dùng `<h2>` đánh số thứ tự rõ ràng: `1. ...`, `2. ...`, `3. ...` (kèm `<h3>`, `<p>`, `<ul>`, `<table>` và 2–4 Internal Link thực tế trên site).

## 6. Tiêu đề `Frequently Asked Questions`
- Dùng đúng thẻ `<h2>` và **đánh số thứ tự nối tiếp** ngay sau mục cuối cùng của phần Content chính (ví dụ phần chính kết thúc ở `5.` thì dùng `<h2>6. Frequently Asked Questions</h2>`).

## 7. Block `FAQ by Rank Math`
- Sử dụng Gutenberg block chuẩn của Rank Math (`wp:rank-math/faq-block`):
  - Gồm **5 câu hỏi** sát với nội dung bài viết.
  - Cấu hình **`"titleWrapper":"p"`** (Title Wrapper chọn thẻ `<p>`, dùng `<p class="rank-math-question">` thay vì `<h3>`).
  - Rank Math SEO sẽ tự động sinh `FAQPage` JSON-LD Schema từ block này.

## 8. Phần Kết bài (`Conclusion`)
- Dùng thẻ `<h2>` ở cuối cùng và **đánh số thứ tự nối tiếp** ngay sau mục Frequently Asked Questions (ví dụ `<h2>7. Conclusion</h2>`), kèm đoạn tổng kết ngắn gọn, hữu ích.
