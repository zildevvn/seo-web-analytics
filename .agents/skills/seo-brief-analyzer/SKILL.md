---
name: seo-brief-analyzer
description: Quy tắc tổng hợp để thực hiện Bước 1 "Phân tích SEO & Dàn ý" trong Tab 10 (Tạo Blog AI) — hợp nhất seo-content-brief, excluded-domains, keyword-density, seo-content (Who/How/Why + E-E-A-T + GEO) từ lib/claude-seo, các quy tắc kiểm chứng & 6 outline từ lib/SEO-Content-blog.md, và chuẩn cấu trúc của .agents/skills/.
---

# Quy Tắc Phân Tích SEO & Dàn Ý (`seo-brief-analyzer`)

> **Ngôn ngữ hiển thị:** Phần **Phân tích SEO & Dàn ý** (`search_intent`, `reader_needs`, `serp_gaps`, `information_gain`, `verified_facts`, `eeat_signals`, `purpose_vi`) trình bày bằng **tiếng Việt** để biên tập viên dễ duyệt. Các thẻ `<h2>` trong `winning_outline`, `secondary_keywords`, `semantic_terms` và `faq_topics` giữ **tiếng Anh** để bước viết bài bám sát trực tiếp.

---

## 1. Phân Loại Focus Keyword (9 Loại Blog — Thứ Tự Ưu Tiên Cố Định)

Nếu `Ghi chú biên tập` (`extra_notes`) chỉ định rõ `Loại blog: ...` hoặc `Loại bài: ...`, dùng đúng loại đó trước. Ngược lại, chỉ dựa vào **cụm chỉ ý định (intent modifier)** trong Focus Keyword (bỏ qua bổ ngữ tháng/năm/địa điểm), duyệt từ trên xuống, gặp loại đầu tiên khớp thì dừng:

0. **`cruise_port_guide` (Cẩm nang Cảng tàu biển & Shore Excursions)**: `cruise port`, `shore excursion`, `shore excursions`, `cruise ship`, `cruise terminal`, `port of call`, `cảng tàu biển`.
1. **`ticket_price` (Giá vé Địa điểm)**: `ticket`, `tickets`, `ticket price`, `entrance fee`, `entry fee`, `admission`, `buy/book tickets` (hoặc `price`/`cost`/`how much` đi cùng tên điểm tham quan có bán vé — **không áp dụng** cho vé xe/tàu/phà tuyến di chuyển).
2. **`event_guide` (Lễ hội & Sự kiện)**: `festival`, `fireworks`, `parade`, `ceremony`, `lantern`, `event`, `events`, hoặc tên lễ hội/sự kiện (`Tet`, `Lantern Festival`). (`when is` / `dates` chỉ tính khi đi cùng tên lễ hội/sự kiện).
3. **`food_guide` (Cẩm nang Ẩm thực)**: Tên món ăn kèm `where to eat`, `best ... in [city]`, `restaurant`, `street food`, `food guide`, `price`, hoặc tên món đặc sản (`Cao Lau`, `Bun Bo Hue`).
4. **`activities_guide` (Hoạt động & Lịch trình)**: `things to do`, `what to do`, `activities`, `things to see`, `attractions`, `itinerary`, `1 day / 3 days in`.
5. **`weather_guide` (Thời tiết & Mùa đi)**: `weather`, `climate`, `temperature`, `rainy season`, `dry season`, `monsoon`, `typhoon season`, `best time to visit`, `[place] in [month/season]`, `what to wear`, `what to pack`.
5b. **`transportation_guide` (Hướng dẫn Di chuyển / Tuyến đường)**: `how to get from`, `getting from`, `by private car / bus / limousine / train / motorbike / easy rider / ferry / speedboat`, `private car / shuttle bus / taxi / airport transfer from`, `airport transfer`, `bus / train / ferry / speedboat ticket(s)`, `from [Origin] to [Destination]`, `[Origin] to [Destination] [mode]`, `cách đi từ`, `xe từ`.
5c. **`marine_activities_guide` (Hoạt động Biển & Đại dương)**: `snorkeling`, `snorkelling`, `scuba diving`, `diving`, `freediving`, `kayak/kayaking`, `paddleboarding`, `paddle boarding`, `sup`, `parasailing`, `jet ski/jet skiing`, `flyboarding`, `windsurfing`, `kitesurfing`, `surfing`, `wakeboarding`, `water skiing`, `banana boat`, `snuba`, `island hopping`, `island tour`, `boat tour/trip`, `coral reef`, `seawalker`, `sea walker`, `sea walking`, `squid fishing`, `fishing tour`, `glass-bottom boat`, `catamaran`, `yacht`, `sunset cruise`, `dinner cruise`, `whale watching`, `dolphin watching`, `marine activities`, `ocean activities`, `water sports`, `lặn biển`, `lặn ngắm san hô`, `lặn ống thở`, `đi bộ dưới biển`, `câu mực`, `câu cá biển`, `chèo sup`, `chèo kayak`, `dù bay`, `mô tô nước`, `tour đảo`, `du thuyền`.
6. **`destination_guide` (Hướng dẫn Điểm đến — mặc định)**: Tên địa điểm đứng riêng hoặc kèm `vietnam`, `travel guide`, `how to get to`, `where to stay`, `is ... worth visiting` (và khung gần nhất cho các loại khác ngoài `itinerary`).

---

## 2. Phân Tích SERP & Lọc Đối Thủ Thực Sự (`excluded-domains`)

Khi dùng Google Search Grounding để đánh giá Top SERP, **loại bỏ các domain không phải đối thủ cạnh tranh trực tiếp**:
- Bách khoa & tham khảo: `wikipedia.org`, `britannica.com`
- Mạng xã hội & video: `facebook.com`, `instagram.com`, `tiktok.com`, `youtube.com`, `pinterest.com`, `reddit.com`, `quora.com`, `x.com`
- Nền tảng liệt kê / bản đồ / UGC: `maps.google.com`, `tripadvisor.com`, `yelp.com`
- Tên miền nhà nước / học thuật: `.gov`, `.edu`
- Trang tin tức tổng hợp & công cụ SEO

Chỉ phân tích khoảng trống dựa trên các trang **du lịch, tour, điểm đến, blog chuyên ngành** thực sự đang xếp hạng.

---

## 3. Phân Loại Search Intent, SERP Format & Nhu Cầu Đọc

- **Search Intent**: Nêu rõ loại intent (`Informational`, `Commercial`, `Transactional` hoặc `Mixed`) và **SERP Format** Google đang ưu tiên (`Long-form Destination Guide`, `Logistics / Pricing Table`, `Comparison Listicle`, `FAQ`, `AI Overview`).
- **Reader Needs (4–6 nhu cầu cốt lõi)**: Với khách quốc tế đi Việt Nam, luôn rà soát các băn khoăn thực tế:
  - Vị trí & cách di chuyển từ các điểm xuất phát phổ biến (mất bao lâu, phương tiện nào)
  - Thời điểm đẹp nhất & yếu tố thời tiết/mùa
  - Chi phí tham khảo (`USD` kèm `VND` ước tính) & cách thanh toán (tiền mặt VND / thẻ)
  - Trải nghiệm nổi bật theo thời lượng (nửa ngày / 1 ngày) & điểm kết hợp lân cận
  - Chuẩn bị gì (`what to bring / what to wear`) & an toàn / quy tắc sinh thái

---

## 4. Phân Tích 3 Nhóm Khoảng Trống Đối Thủ (`Topic / Depth / Quality Gaps`)

Mỗi bản phân tích phải chỉ ra **3–4 khoảng trống cụ thể** thuộc đủ 3 nhóm từ `seo-content-brief`:
1. **Topic Gaps (Thiếu chủ đề con)**: Đối thủ bỏ sót phần thực tế khách cần (VD: thiếu hướng dẫn di chuyển từ sân bay/trung tâm, thiếu điểm lân cận, thiếu *what to bring / what to wear*, thiếu quy tắc sinh thái biển/đảo).
2. **Depth Gaps (Viết nông/sơ sài)**: Chỉ liệt kê tên địa điểm mà thiếu khoảng cách (`km`), thời lượng (`hours`), mức giá tham khảo, hoặc phân nhóm theo đối tượng (gia đình, cặp đôi, đi một mình).
3. **Quality Gaps (Chất lượng & Trải nghiệm)**: Thông tin lỗi thời không có mốc tháng/năm, thiếu bảng đối chiếu Logistics/Pricing, đoạn văn dài khó đọc trên mobile, thiếu khối trả lời trực diện chuẩn GEO (`40–65` từ) ở đầu mục.

---

## 5. Information Gain & Cổng Chất Lượng `Who / How / Why` + `E-E-A-T`

- **Information Gain (Bắt buộc cụ thể, cấm nói chung chung "chi tiết hơn")**: Phải nêu rõ bài viết sẽ bổ sung giá trị thực tế gì mà Top SERP chưa có (VD: bảng Logistics so sánh 2–3 tuyến đường kèm thời gian & chi phí USD/VND ước tính, dữ kiện cập nhật từ nguồn chính thức, lưu ý thanh toán/mùa đi, hoặc góc nhìn tour/dịch vụ thực tế của website).
- **Tín hiệu E-E-A-T (`eeat_signals`, 3–4 mục)**:
  - **Who / How / Why**: Viết để giúp khách du lịch lên kế hoạch chính xác, không bịa trải nghiệm cá nhân (`"I tried"`, `"we visited"`) nếu brief không có; dùng ngôi khách quan (`visitors often`, `most travelers find`).
  - **Nguồn & Mốc cập nhật**: Trích dẫn nguồn chính thức (Sở Du lịch, BQL khu du lịch, NOAA/khí tượng, Wikipedia), gắn **mốc Tháng/Năm** cho giá, giờ mở cửa, lịch sự kiện.
  - **Minh bạch dữ kiện**: Dữ kiện nào không xác minh được qua Search/Brief thì ghi rõ `"cần xác nhận"`, tuyệt đối không bịa số liệu.

---

## 6. Website Relevance Rule & Kế Hoạch Internal Link

- **Website Relevance Rule**: Mọi `<h2>`, `<h3>` và câu hỏi FAQ đề xuất phải phù hợp với dịch vụ, tour, vé hoặc nội dung thực tế mà website đang cung cấp (dựa trên danh sách URL đang theo dõi). Không sao chép mục của đối thủ nếu site không phục vụ mảng đó.
- **Internal Link Plan (`internal_links`)**: Chọn **2–4 URL thực tế** từ danh sách URL đang theo dõi của website (kèm gợi ý anchor text tự nhiên và lý do liên kết). **Tuyệt đối không tự bịa URL.**

---

## 7. Chiến Lược Từ Khóa (`keyword-density` — Không Ép `%`)

- **Focus Keyword**: Bắt buộc xuất hiện tự nhiên ở **Title & H1 (luôn giống nhau hoàn toàn, Focus Keyword ở nửa đầu)**, **Slug**, **Meta Description**, và **câu đầu tiên của đoạn Overview (`overview_direct_answer` / `overview_html`, đúng 3 câu ~40–65 từ, mở trực tiếp bằng Focus Keyword và trả lời thẳng Search Intent chuẩn AI Overview)**. Chỉ cần xuất hiện tự nhiên ở **1–2 `<h2>`**, không nhồi vào mọi `<h2>`/`<h3>`.
- **Secondary Keywords (5–8 cụm tiếng Anh)**: Phân bổ vào các `<h2>`/`<h3>` và thân bài.
- **Semantic Terms (6–10 thuật ngữ tiếng Anh)**: Bao phủ các khái niệm, địa danh, phương tiện, trải nghiệm liên quan để tăng độ phủ ngữ nghĩa tự nhiên.

---

## 8. Chuẩn `Winning Outline` — Trọng Tâm `Hướng dẫn Điểm đến (Destination Guide)`

Mỗi mục trong `winning_outline` phải chỉ rõ:
- `h2`: Tiêu đề `<h2>` tiếng Anh đánh số (`1. ...`, `2. ...`)
- `purpose_vi`: Mục tiêu & nội dung cần viết (tiếng Việt)
- `format`: Định dạng khối nội dung (`Đoạn GEO 40-65 từ`, `Bảng Logistics`, `Bảng Pricing`, `H3 theo khu vực`, `Danh sách lưu ý`)
- `keyword_note`: Gợi ý đặt Focus Keyword hoặc Secondary Keyword cho mục đó
- `fs_target`: `true` nếu mục tiêu là Featured Snippet / AI Overview citation

### Khung Chuẩn `Destination Guide` (`Hướng dẫn Điểm đến`)
- **Quick Facts (5 mục cố định)**: `Location` · `Best time to go` · `Duration` · `Est. cost` · `How to get there`
- **6 `<h2>` nội dung chính**:
  1. `1. Discover [Place]` — Vị trí (tỉnh/thành, khoảng cách tới mốc quen thuộc), nét đặc trưng, có đáng đi không & hợp với ai. (`GEO 40-65 từ`, `fs_target: true`)
  2. `2. Travel Planning / How to Get to [Place]` — 2–3 điểm xuất phát phổ biến, phương tiện, thời gian (`km`, `hours`), chi phí tham khảo. (**Bắt buộc có Bảng Logistics**: `Route / Distance / Time / Est. Cost (USD)`, `fs_target: true`)
  3. `3. Things to Do in [Place]` — Điểm tham quan & hoạt động nổi bật theo thời lượng (nửa ngày, 1 ngày); tuân thủ quy tắc sinh thái nếu là biển/đảo.
  4. `4. Practical Information` — Thời điểm đẹp, chi phí, lưu trú, ăn uống, giờ mở cửa, thanh toán VND/thẻ, và **1–2 câu `what to bring / what to wear`** (kem chống nắng, giày, tiền mặt VND). (Thêm Bảng Pricing nếu Mục 2 chưa có bảng).
  5. `5. Nearby Destinations` — 2–4 điểm kết hợp kèm khoảng cách/thời gian di chuyển và gợi ý ghép lịch trình.
  6. `6. Safety Tips` — An toàn thực tế theo đặc thù (biển/sông/thác vs núi/phố cổ), lưu ý gia đình/trẻ em, và **quy tắc sinh thái** (cấm cho cá ăn `"fish feeding"`, cấm chạm/đứng lên san hô).
- **Phần nối tiếp bắt buộc (`blog-structure`)**:
  - `{N+1}. Frequently Asked Questions` + Rank Math FAQ Block (`titleWrapper: "p"`, đúng 5 câu hỏi thực tế chưa trả lời hết ở thân bài)
  - `{N+2}. Conclusion` (tóm tắt ngắn gọn, hữu ích)

*(Các loại blog khác: `ticket_price`, `food_guide`, `event_guide`, `weather_guide`, `activities_guide`, `cruise_port_guide`, `transportation_guide`, `marine_activities_guide` áp dụng đúng khung `<h2>`/`<h3>`, quy tắc bảng đối chiếu, `Fact Consistency` và bộ 5 Quick Facts tương ứng trong `blog-outlines/SKILL.md`.)*
