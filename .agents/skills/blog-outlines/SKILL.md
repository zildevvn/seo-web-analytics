---
name: blog-outlines
description: Bộ phân loại Focus Keyword (6 loại blog) và khung Outline chuẩn cho từng loại (Destination Guide, Ticket Price, Food Guide, Event Guide, Weather Guide, Activities Guide) kèm Quick Facts và quy tắc dữ liệu chuyên biệt.
---

# Phân Loại Focus Keyword & Outline Theo Loại Blog (`blog-outlines`)

> Luôn kết hợp với `blog-structure` (thứ tự 8 phần Gutenberg) và `blog-content-writer` (quy tắc viết, không bịa số liệu, không ép mật độ từ khóa).

## 1. Phân Loại Focus Keyword Trước Khi Viết
Duyệt theo thứ tự ưu tiên từ trên xuống dưới dựa trên **cụm chỉ ý định** trong Focus Keyword (bỏ qua bổ ngữ tháng/năm/địa điểm):

1. **Ticket Price**: `ticket`, `tickets`, `ticket price`, `entrance fee`, `entry fee`, `admission`, `buy/book tickets` (hoặc `price`/`cost` đi cùng tên điểm tham quan có bán vé).
2. **Event Guide**: `festival`, `fireworks`, `parade`, `ceremony`, `event`, `events`, hoặc tên lễ hội/sự kiện (`Tet`, `Lantern Festival`).
3. **Food Guide**: Tên món ăn kèm `where to eat`, `best ... in [city]`, `restaurant`, `street food`, `food guide`, hoặc tên món đặc sản (`Cao Lau`, `Bun Bo Hue`).
4. **Activities Guide**: `things to do`, `what to do`, `activities`, `things to see`, `attractions`, `itinerary`, `1 day / 3 days in`.
5. **Weather Guide**: `weather`, `climate`, `temperature`, `rainy season`, `dry season`, `monsoon`, `best time to visit`, `[place] in [month/season]`, `what to wear`, `what to pack`.
6. **Destination Guide (mặc định)**: Chỉ có tên địa điểm hoặc kèm `vietnam`, `travel guide`, `how to get to`, `where to stay`, `is ... worth visiting`.

---

## 2. Khung Outline & Quick Facts Theo 6 Loại Blog

### 2.1 Destination Guide (Hướng dẫn Điểm đến)
- **Quick Facts (5 mục)**: `Location`, `Best time to go`, `Duration`, `Est. cost`, `How to get there`.
- **Các `<h2>` chính đánh số**:
  1. `1. Discover [Place]` (vị trí tỉnh/thành, khoảng cách mốc quen thuộc, nét đặc trưng, có đáng đi không & hợp với ai; mở bằng đoạn GEO 40–65 từ)
  2. `2. Travel Planning / How to Get to [Place]` (2–3 điểm xuất phát phổ biến, phương tiện, thời gian, **bảng Logistics**: Route / Distance / Time / Est. Cost (USD))
  3. `3. Things to Do in [Place]` (điểm tham quan & trải nghiệm theo thời lượng nửa ngày / 1 ngày; tuân thủ sinh thái nếu có biển/đảo)
  4. `4. Practical Information` (thời điểm đẹp, chi phí, lưu trú, ăn uống, giờ mở cửa, thanh toán VND/thẻ, kèm 1–2 câu **what to bring / what to wear**)
  5. `5. Nearby Destinations` (2–4 điểm kết hợp kèm khoảng cách/thời gian và gợi ý ghép lịch trình)
  6. `6. Safety Tips` (an toàn theo đặc thù địa hình: biển/sông/thác vs núi/phố cổ, gia đình/trẻ em, tuân thủ sinh thái không cho cá ăn / không chạm san hô)

### 2.2 Ticket Price
- **Quick Facts (5 mục)**: `Location`, `Opening hours`, `Adult ticket (USD/VND)`, `Recommended duration`, `How to get there`.
- **Các `<h2>` chính đánh số**:
  1. `1. [Place] Ticket Price` (kèm bảng Pricing: Ticket / Adult / Child / Notes & mốc cập nhật)
  2. `2. Ticket Types`
  3. `3. What's Included`
  4. `4. Children and Group Policy` (mốc chiều cao/tuổi)
  5. `5. Buffet and Add-ons` *(chỉ thêm nếu địa điểm có combo buffet)*
  6. `6. How to Book Tickets`
  7. `7. How to Get There`

### 2.3 Food Guide
- **Quick Facts (5 mục)**: `Origin`, `Typical price`, `Best time to eat`, `Top area to try it`, `Dietary notes`.
- **Các `<h2>` chính đánh số**:
  1. `1. What Is [Dish]?` (kèm `locally known in Vietnamese as [Name]`)
  2. `2. Why [Dish] Is Special`
  3. `3. Best Places to Eat [Dish] in [City]` (3–5 quán, kèm bảng Comparison: Restaurant / Address / Price / Hours / Tourist-friendly)
  4. `4. Which Restaurant Is Best for Tourists?` (menu tiếng Anh, thanh toán, vệ sinh, độ cay)
  5. `5. Map and How to Get There`
  6. `6. What to Expect When You Eat [Dish]`
- **Lưu ý dữ liệu**: Chỉ dùng quán còn hoạt động; địa chỉ đầy đủ, giờ mở cửa & giá riêng từng quán từ brief/nguồn; thiếu thì ghi `"cần xác nhận"`.

### 2.4 Event Guide
- **Quick Facts (5 mục)**: `Event name`, `Dates` (hoặc `Typical timing`), `Location`, `Cost to join`, `Best time to attend`.
- **Các `<h2>` chính đánh số**:
  1. `1. About [Event] and Its Meaning`
  2. `2. When Is [Event] in [Year]?` (phân biệt rõ "đã công bố chính thức" vs "thường niên"; ghi chú lịch âm nếu có)
  3. `3. Where to Experience [Event]`
  4. `4. Main Activities and Highlights`
  5. `5. Costs and Best Time to Join` (bảng Pricing nếu có chi phí)
  6. `6. Getting There, Safety and Etiquette`
  7. `7. Special Events and Official Schedule` *(chỉ thêm khi có lịch chính thức)*

### 2.5 Weather Guide
- **Quick Facts (5 mục)**: `Climate type`, `Best months to visit`, `Rainy season`, `Temperature range (°C/°F)`, `Weather risks`.
- **Các `<h2>` chính đánh số**:
  1. `1. Understanding [Place] Weather`
  2. `2. [Place] Weather by Month` (bảng 12 tháng: Month / Avg Temp (°C/°F) / Rainfall (mm) / Conditions / Suitability — thiếu số liệu thì dùng bảng định tính, không tự bịa số)
  3. `3. Best Time to Visit [Place]`
  4. `4. [Place] Rainy Season`
  5. `5. [Place] Weather in [Month]` (lấy tháng từ keyword/brief; mặc định `December`)
  6. `6. What to Wear and Pack for [Place]`
  7. `7. Things to Do in [Place] During the Rainy Season`

### 2.6 Activities Guide
- **Quick Facts (5 mục)**: `Location`, `Best time to go`, `Recommended stay`, `Est. daily budget`, `Getting around`.
- **Các `<h2>` chính đánh số**:
  1. `1. Overview of [Place]`
  2. `2. Top Attractions in [Place]` (chia `<h3>` theo khu vực)
  3. `3. Outdoor Activities and Nature Experiences` (kèm `Best Activities by Season`)
  4. `4. Local Culture, Food and Nightlife`
  5. `5. Popular Tours and Experiences by Traveler Type`
  6. `6. Costs, Tickets and Getting Around` (bảng Pricing/Logistics)
  7. `7. Suggested Itineraries` (1–3 ngày, sắp xếp hợp lý theo khu vực)

## 3. Quy Tắc Linh Hoạt Khi Áp Dụng
- Mục nào không phù hợp với địa điểm hoặc thiếu dữ kiện thì gộp vào mục liền kề hoặc bỏ qua (giữ tối thiểu 5 `<h2>` nội dung chính); không viết thừa cho đủ khung.
- 5 câu hỏi trong Rank Math FAQ Block luôn nối tiếp số thứ tự sau phần nội dung chính (`{N+1}. Frequently Asked Questions`), sau đó là `{N+2}. Conclusion`.

## 4. Quy Tắc Dựng Outline Từ `claude-seo` (`seo-content-brief` & `seo-brief-analyzer`)
- **Lọc Đối Thủ SERP (`excluded-domains`)**: Khi phân tích SERP, loại bỏ Wikipedia, Tripadvisor, Reddit, YouTube, Pinterest, mạng xã hội, Google Maps, `.gov`, `.edu` — chỉ phân tích khoảng trống từ các đối thủ du lịch/blog thực sự.
- **Website Relevance Rule**: Mọi `<h2>`, `<h3>` và câu hỏi FAQ trong outline phải gắn với sản phẩm, tour, vé hoặc dịch vụ mà **website thực sự cung cấp** (dựa trên danh sách URL đang theo dõi). Không sao chép mục của đối thủ nếu website không có dịch vụ đó.
- **Site Structure Coverage Rule**: Với bài Pillar / Hub / Tổng hợp, outline cần đề cập và gợi ý **2–4 Internal Link thực tế** tới các trang con/tour/vé liên quan đang có trên website (không bỏ sót trang trụ cột và không tự bịa URL).
- **Competitive Gap Focus (Topic / Depth / Quality Gaps)**: Phân tách rõ 3 loại khoảng trống của Top SERP (thiếu chủ đề con, viết nông thiếu số liệu thực tế, thông tin cũ/thiếu bảng đối chiếu/thiếu đoạn GEO 40–65 từ) và gắn **Information Gain** cụ thể vào từng mục.
- **Phân bổ Từ khóa trên Heading**: Focus Keyword chính **không cần lặp lại trong mọi `<h2>`/`<h3>`** (chỉ cần xuất hiện tự nhiên ở Title, H1, Slug, Meta, đoạn đầu và 1–2 `<h2>`). Các `<h2>`/`<h3>` con sử dụng **5–8 secondary keywords** và **6–10+ semantic terms** liên quan để mở rộng ngữ nghĩa tự nhiên.
- **Cấu trúc mỗi mục Outline**: Ghi rõ tên `<h2>` (tiếng Anh), mục tiêu nội dung (`purpose_vi` bằng tiếng Việt), định dạng (`format`: GEO, Bảng Logistics/Pricing, H3 khu vực...), gợi ý từ khóa (`keyword_note`), và đánh dấu mục tiêu Featured Snippet / AI Overview (`fs_target`). Xem chi tiết tại `.agents/skills/seo-brief-analyzer/SKILL.md`.
