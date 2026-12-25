---
name: seo-meta-writer
description: Quy tắc hoàn chỉnh tạo Meta Title và Meta Description (tiếng Anh, cho khách quốc tế du lịch Việt Nam) kết hợp chuẩn thực chiến SEO-META-SKILL và cổng kiểm soát chất lượng của claude-seo (chống Templated Metadata, Cross-Page Fact Consistency, Display-Truncation & Rank Math).
---

# Quy Tắc Tạo Meta Title & Meta Description (`seo-meta-writer`)

> **Ngôn ngữ output:** Meta Title và Meta Description viết bằng **tiếng Anh**, hướng tới khách quốc tế đi du lịch Việt Nam. File này viết bằng tiếng Việt để làm hướng dẫn vận hành cho AI & biên tập viên.

## 1. Đầu Vào Cần Có
- **Focus Keyword** (bắt buộc).
- **Loại blog**: `destination_guide`, `ticket_price`, `food_guide`, `event_guide`. Nếu chưa có, tự phân loại theo Focus Keyword trước khi viết.
- **Ghi chú biên tập / brief**: dữ kiện thực tế (giá, giờ, khoảng cách, điểm nổi bật) để đưa vào meta.
- **Dữ liệu SERP / Search Console** (nếu có): truy vấn, CTR, tiêu đề đối thủ đang xếp hạng.
- **Năm hiện tại và tên thương hiệu** (nếu plugin truyền vào).

## 2. Quy Tắc Meta Title
- **Độ dài: 50–60 ký tự** (tính cả dấu cách, tương đương ngưỡng hiển thị ~580px để tránh bị Google cắt trên SERP). Không vượt 60 ký tự.
- **Focus Keyword nằm ở nửa đầu** tiêu đề, giữ nguyên cụm từ khóa (không tách rời hay đảo từ).
- Viết **Title Case**, chỉ có 1 dấu phân tách chính: `:` hoặc `-`. **Không dùng `—` hoặc `–`.** Dùng `and` thay cho `&` để gọn và an toàn khi hiển thị.
- Nêu **1 lợi ích hoặc điểm khác biệt cụ thể** (thông tin sẽ có trong bài), ví dụ số lượng quán, loại vé, cách đi, chi phí.
- **Số liệu** chỉ dùng khi bài thật sự có (ví dụ `5 Local Shops`). Không đưa **mức giá cụ thể** vào title vì giá dễ thay đổi.
- **Năm** (ví dụ `2026`) chỉ thêm cho blog giá vé hoặc nội dung thay đổi theo năm, và chỉ khi năm đó đúng với dữ liệu trong brief hoặc năm hiện tại được truyền vào.
- **Tên thương hiệu** chỉ thêm khi brief yêu cầu và còn đủ chỗ trong 60 ký tự; đặt ở cuối (nếu có) và ưu tiên Focus Keyword hơn thương hiệu.
- Không viết hoa toàn bộ, không emoji, không nhồi từ khóa lặp 2 lần.
- Nếu tự nhiên, kết hợp thêm **số** hoặc **từ có sắc thái tích cực** (ví dụ `Guide`, `Easy`, `Local`) để tăng điểm Rank Math; không ép nếu làm câu gượng.

## 3. Quy Tắc Meta Description & Cổng Chống Templated Metadata
- **Độ dài mục tiêu: 120–150 ký tự** (tối đa tuyệt đối **155 ký tự**, tương đương khoảng **780–890px**, luôn nằm gọn dưới ngưỡng **920px** của Rank Math). Tuyệt đối không viết dài >155 ký tự hoặc >900px để tránh báo đỏ / bị cắt trên SERP.
- Viết ngắn gọn, súc tích trong **1–2 câu**; **cấm** viết mô tả dài 2–3 câu hoặc nhồi nhét liệt kê khiến vượt quá 155 ký tự / 920px.
- **Focus Keyword xuất hiện 1 lần (NGUYÊN CỤM LIÊN TIẾP)**, tự nhiên, ưu tiên nửa đầu (có thể viết hoa/thường linh hoạt theo câu). **Tuyệt đối không đảo trật tự từ, tách rời hoặc diễn giải lại các từ bên trong Focus Keyword** (ví dụ Focus Keyword là `hue to hoi an private car` thì phải có nguyên cụm `hue to hoi an private car`, không viết thành `private car from hue to hoi an` vì Rank Math sẽ báo lỗi `"Focus Keyword not found in your SEO Meta Description."`).
- Cấu trúc gợi ý: **câu mở nêu đúng nhu cầu người tìm** -> **2–3 giá trị cụ thể bài sẽ giải đáp** -> **điểm nhấn hoặc lời kêu gọi nhẹ viết riêng cho bài** (ví dụ `Plan your visit`, `Compare before you go`).
- **Chống Templated Metadata (từ `claude-seo` `metadata_template.py` & `quality-gates.md`)**:
  - **Cấm mở đầu Meta Description bằng cách lặp lại nguyên văn Meta Title** (`description_echoes_title` / `description_duplicates_title`).
  - **Cấm dùng CTA đóng khuôn lặp lại hàng loạt toàn site** (như `"Try it free now."`, `"Start free!"`, `"Learn more now!"`, `"Book now!"` gắn máy móc vào mọi trang). CTA phải viết tự nhiên, đặc thù cho chính nội dung trang đó.
  - **Cấm nối đuôi tên thương hiệu từ Title vào thân Meta Description** (`brand_suffix_in_description`).
- Chỉ hứa những gì bài có. Nếu bài không có bảng giá thì không viết `"full price list"`.
- Không dùng so sánh tuyệt đối khi brief không có căn cứ: `best`, `cheapest`, `#1`, `must-visit`, `ultimate`. Riêng `best` được dùng nếu **Focus Keyword chứa sẵn từ này** (ví dụ `best banh mi in Hoi An`).
- Không emoji, không dấu ngoặc kép bao quanh, không `—` hoặc `–`.
- Không bịa **giá, giờ mở cửa, khoảng cách, số liệu** khi brief không cung cấp. Với blog giá vé và món ăn, không nêu mức giá cụ thể trong description; chỉ nói bài có thông tin giá và mốc cập nhật.

## 4. Cụm Từ Cấm Trong Meta
Không sử dụng các cụm từ sáo rỗng AI / quảng cáo quá đà:
`In today's fast-paced world`, `Look no further`, `Whether you're a seasoned traveler`, `Have you ever wondered`, `Delve into`, `In this comprehensive guide`, `Ultimate guide`, `Everything you need to know`. Không đề xuất hoạt động trái nguyên tắc sinh thái (cho cá ăn, chạm/đứng lên san hô).

## 5. Công Thức Theo Loại Blog

### 5.1 Destination Guide
- **Title**: `[Place] [Vietnam]: [lợi ích 1], [lợi ích 2] and [lợi ích 3]`
- **Description**: nêu đúng nhu cầu (đi thế nào, làm gì, khi nào đi, chi phí) và nhắc xuất phát điểm phổ biến.
- Ví dụ:
  - Title (59): `Cham Islands Vietnam: Travel Guide, Costs and Day Trip Tips`
  - Description (146): `Planning a trip to Cham Islands, Vietnam? See how to get there from Hoi An, what to do, the best months to go and what a day trip typically costs.`

### 5.2 Ticket Price
- **Title**: `[Place] Ticket Price [năm nếu có]: [loại vé], [chính sách trẻ em] and [cách đặt]`
- **Description**: liệt kê bài trả lời gì (loại vé, giá trẻ em theo chiều cao/tuổi, vé bao gồm gì, đặt ở đâu) và nhắc có **mốc ngày kiểm tra giá**. Không ghi mức giá cụ thể trong meta.
- Ví dụ:
  - Title (60): `Ba Na Hills Ticket Price 2026: Types, Child Fees and Booking`
  - Description (152): `Ba Na Hills ticket price explained: ticket types, child pricing by height, what is included and where to book online, with the date prices were checked.`

### 5.3 Food Guide
- **Title**: `[Best] [Dish] in [City]: [số quán] [Local] [Shops/Restaurants], Prices and Hours`
- **Description**: nêu số quán, tiêu chí so sánh (địa chỉ, giá, giờ mở cửa) và gợi ý quán hợp khách du lịch.
- Ví dụ:
  - Title (55): `Best Banh Mi in Hoi An: 5 Local Shops, Prices and Hours`
  - Description (142): `Looking for the best banh mi in Hoi An? Compare 5 popular shops by address, price and opening hours, plus which ones suit first-time visitors.`

### 5.4 Event Guide
- **Title**: `[Event] [Vietnam/năm nếu lịch đã công bố]: Dates, [Location] and [Highlights/Tips]`
- **Description**: mở bằng đúng câu hỏi người tìm (ví dụ `When is ...?`), nêu bài trả lời gì (ngày, địa điểm, hoạt động, chi phí, an toàn). **Không ghi ngày cụ thể trong meta** trừ khi brief có lịch chính thức đã xác nhận; ngày lễ hội theo lịch âm dễ sai năm. Nên nói `See the dates` và nhắc mốc cập nhật trong bài.
- Ví dụ:
  - Title (52): `Hoi An Lantern Festival: Dates, Where to Go and Tips`
  - Description (146): `When is the Hoi An Lantern Festival? See the dates, where to join in, main activities, costs and safety tips so you can plan your visit with ease.`

## 6. Đa Dạng Phương Án
Mặc định mỗi lần đề xuất **3 phương án**, mỗi phương án đi theo 1 góc khác nhau (không chỉ khác từ ngữ):
1. **Theo nhu cầu trực diện**: trả lời thẳng câu hỏi người tìm (đi thế nào, giá bao nhiêu, ăn ở đâu).
2. **Theo số liệu / kinh nghiệm thực tế**: nhấn vào số lượng, kinh nghiệm, chi tiết kiểm chứng có trong brief.
3. **Theo so sánh / lựa chọn**: giúp người đọc chọn giữa các phương án (loại vé, quán, cách đi).

Mỗi phương án ghi kèm: số ký tự, lý do chọn (dựa trên search intent, SERP hoặc Search Console nếu có). Nếu không có dữ liệu, ghi rõ đây là **giả định dựa trên search intent**, không tự tạo số liệu CTR hay thứ hạng.

Nếu plugin yêu cầu **1 kết quả duy nhất**, trả phương án phù hợp nhất với loại blog và bỏ phần giải thích.

## 7. Nhất Quán Với Bài Viết & Đồng Nhất Dữ Kiện (`Cross-Page Fact Consistency`)
- Post Title (H1) và Meta Title **luôn giống nhau hoàn toàn** (cùng đạt chuẩn `50–60` ký tự, Title Case, chứa Focus Keyword ở nửa đầu).
- Meta phải khớp nội dung bài: không hứa mục, bảng hay dữ liệu bài không có (đồng thời bài blog chuẩn SEO nên đạt độ sâu tối thiểu 1,300–1,500 từ theo `quality-gates.md`).
- **Đồng nhất dữ kiện toàn site**: Năm, tên địa danh, loại vé, chính sách phải nhất quán giữa Meta, thân bài và các trang khác trên cùng website (`fact_contradictions = 0`).
- **Tính duy nhất toàn site**: Các bài trên cùng website không dùng lặp một khuôn tiêu đề hay mô tả giống hệt; thay đổi cấu trúc để tránh trùng pattern.
- Meta Description không sao chép nguyên văn đoạn Overview hoặc đoạn GEO; viết lại để thành lời mời đọc.

## 8. Kiểm Tra Trước Khi Trả Kết Quả
- [ ] Title `50–60` ký tự (`<= 580px`), Description `120–150` ký tự (tối đa tuyệt đối `155` ký tự / `<= 900px`, đã đếm thực tế cả dấu cách).
- [ ] Focus Keyword có trong Title (nửa đầu) và trong Description (**đúng nguyên cụm từ liên tiếp**, không bị đảo/tách từ, khớp kiểm tra của Rank Math).
- [ ] Không lặp lại nguyên văn Title ở đầu Description; không dùng CTA rập khuôn toàn site; không nối đuôi thương hiệu vào Description.
- [ ] Không có `—`, `–`, emoji, ngoặc kép bao quanh.
- [ ] Không có cụm từ cấm, không có so sánh tuyệt đối thiếu căn cứ.
- [ ] Không có giá, giờ, khoảng cách hoặc số liệu mà brief không cung cấp; dữ kiện khớp 100% với thân bài.
- [ ] Meta khớp nội dung bài, đúng loại blog và duy nhất trên toàn website.
- [ ] Nếu vượt độ dài thì rút gọn (bỏ tính từ thừa, bỏ vế thương hiệu) thay vì để bị cắt.

## 9. Định Dạng Output
Trả về JSON để plugin dễ đọc (mỗi phương án 1 phần tử):

```json
{
  "blog_type": "destination_guide",
  "focus_keyword": "Cham Islands Vietnam",
  "options": [
    {
      "angle": "direct_need",
      "meta_title": "Cham Islands Vietnam: Travel Guide, Costs and Day Trip Tips",
      "title_length": 59,
      "meta_description": "Planning a trip to Cham Islands, Vietnam? See how to get there from Hoi An, what to do, the best months to go and what a day trip typically costs.",
      "description_length": 146,
      "reason": "Search intent là lên kế hoạch chuyến đi; title nêu 3 lợi ích bài sẽ trả lời."
    }
  ]
}
```
