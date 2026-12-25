---
name: blog-outlines
description: Bộ phân loại Focus Keyword (9 loại blog) và khung Outline chuẩn cho từng loại (Destination Guide, Ticket Price, Food Guide, Event Guide, Weather Guide, Activities Guide, Cruise Port Guide & Shore Excursions, Travel Transportation Guide, Marine & Ocean Activities Guide) kèm Quick Facts và quy tắc dữ liệu chuyên biệt.
---

# Phân Loại Focus Keyword & Outline Theo Loại Blog (`blog-outlines`)

> Luôn kết hợp với `blog-structure` (thứ tự 8 phần Gutenberg) và `blog-content-writer` (quy tắc viết, không bịa số liệu, không ép mật độ từ khóa).

## 1. Phân Loại Focus Keyword Trước Khi Viết
Duyệt theo thứ tự ưu tiên từ trên xuống dưới dựa trên **cụm chỉ ý định** trong Focus Keyword (bỏ qua bổ ngữ tháng/năm/địa điểm):

0. **Cruise Port Guide & Shore Excursions**: `cruise port`, `shore excursion`, `shore excursions`, `cruise ship`, `cruise terminal`, `port of call`, `cảng tàu biển`.
1. **Ticket Price**: `ticket`, `tickets`, `ticket price`, `entrance fee`, `entry fee`, `admission`, `buy/book tickets` (hoặc `price`/`cost` đi cùng tên điểm tham quan có bán vé — **không áp dụng** cho vé xe/tàu/phà tuyến di chuyển).
2. **Event Guide**: `festival`, `fireworks`, `parade`, `ceremony`, `event`, `events`, hoặc tên lễ hội/sự kiện (`Tet`, `Lantern Festival`).
3. **Food Guide**: Tên món ăn kèm `where to eat`, `best ... in [city]`, `restaurant`, `street food`, `food guide`, hoặc tên món đặc sản (`Cao Lau`, `Bun Bo Hue`).
4. **Activities Guide**: `things to do`, `what to do`, `activities`, `things to see`, `attractions`, `itinerary`, `1 day / 3 days in`.
5. **Weather Guide**: `weather`, `climate`, `temperature`, `rainy season`, `dry season`, `monsoon`, `best time to visit`, `[place] in [month/season]`, `what to wear`, `what to pack`.
5b. **Travel Transportation Guide**: `how to get from`, `getting from`, `by private car / bus / limousine / train / motorbike / easy rider / ferry / speedboat`, `private car / shuttle bus / taxi / airport transfer from`, `airport transfer`, `bus / train / ferry / speedboat ticket(s)`, `[Origin] to [Destination]` (`from ... to ...` hoặc `[Origin] to [Destination] [mode]`), `cách đi từ`, `xe từ`.
5c. **Marine & Ocean Activities Guide**: `snorkeling`, `snorkelling`, `scuba diving`, `diving`, `freediving`, `kayak/kayaking`, `paddleboarding`, `paddle boarding`, `sup`, `parasailing`, `jet ski/jet skiing`, `flyboarding`, `windsurfing`, `kitesurfing`, `surfing`, `wakeboarding`, `water skiing`, `banana boat`, `snuba`, `island hopping`, `island tour`, `boat tour/trip`, `coral reef`, `seawalker`, `sea walker`, `sea walking`, `squid fishing`, `fishing tour`, `glass-bottom boat`, `catamaran`, `yacht`, `sunset cruise`, `dinner cruise`, `whale watching`, `dolphin watching`, `marine activities`, `ocean activities`, `water sports`, `lặn biển`, `lặn ngắm san hô`, `lặn ống thở`, `đi bộ dưới biển`, `câu mực`, `câu cá biển`, `chèo sup`, `chèo kayak`, `dù bay`, `mô tô nước`, `tour đảo`, `du thuyền`.
6. **Destination Guide (mặc định)**: Chỉ có tên địa điểm hoặc kèm `vietnam`, `travel guide`, `how to get to`, `where to stay`, `is ... worth visiting`.

---

## 2. Khung Outline & Quick Facts Theo 9 Loại Blog

### 2.1 Destination Guide (Hướng dẫn Điểm đến)
- **Search Intent & Website Relevance**: Chủ yếu **Informational** (tìm hiểu điểm đến, vị trí, lịch sử, văn hóa, đặc điểm nổi bật) + **Visit Planning** (thời điểm, cách di chuyển, thời lượng, kinh nghiệm), kết hợp **Commercial Investigation / Transactional** khi phù hợp với dịch vụ/sản phẩm thực tế trên website — không biến mọi Destination Guide thành bài bán tour.
- **Quick Facts (5–7 mục linh hoạt — chỉ giữ trường thực sự hữu ích)**: `Location`, `Destination Type` (Historical Site / Cultural Site / Beach / Nature Reserve / City...), `Highlights`, `Best Time to Visit`, `Recommended Duration`, `Entrance Fee` *(nếu có thu phí)*, `Getting There`.
- **Introduction (`overview_html`)**: Mở trực tiếp bằng Focus Keyword ngay trong câu đầu tiên, viết 3 câu súc tích (`40–65` từ) trả lời thẳng điểm đến là gì, nằm ở đâu, tại sao đáng tham quan và đặc điểm nổi bật (văn hóa/lịch sử/thiên nhiên) để người đọc quyết định ngay có hợp kế hoạch không; tránh mở đầu chung chung hay kể lịch sử dài dòng.
- **GEO, E-E-A-T & Fact Consistency**: H2.1, H2.2 và H2.3 mở đầu bằng đoạn trả lời trực tiếp `40–65` từ có thể hiểu độc lập; nêu rõ thực thể (tên, vị trí, loại hình, bối cảnh lịch sử/văn hóa/danh hiệu di sản nếu có); đồng nhất 100% giá vé, giờ mở cửa, thời lượng, phương tiện giữa Quick Facts, Intro, bảng, thân bài và FAQ (`fact_contradictions = 0`).
- **Các `<h2>` chính đánh số**:
  1. `1. What Is [Destination]?` (giới thiệu là gì, ở đâu, loại hình & đặc điểm nổi bật, bối cảnh lịch sử/văn hóa/tự nhiên, giá trị & ý nghĩa danh hiệu di sản nếu có; mở bằng đoạn GEO 40–65 từ)
  2. `2. What to See and Do at [Destination]` (điểm tham quan/khu vực/trải nghiệm nổi bật: tên, vị trí, đặc điểm, giá trị lịch sử/văn hóa/tự nhiên, trải nghiệm thực tế; sắp xếp theo trình tự tham quan hợp lý; bảng so sánh nếu nhiều điểm; không liệt kê ngoài chủ đề; mở bằng đoạn GEO 40–65 từ)
  3. `3. Best Time to Visit [Destination]` (mùa/tháng đẹp, thời tiết theo mùa, khung giờ phù hợp, lượng khách & điều kiện tự nhiên, giờ chụp ảnh/trải nghiệm đặc biệt, sự kiện/lễ hội theo mùa nếu liên quan; mở bằng đoạn GEO 40–65 từ)
  4. `4. How to Get to [Destination]` (vị trí & khoảng cách từ thành phố/điểm gần nhất, phương tiện thực tế, **bảng so sánh bắt buộc**: `Transport Option | Travel Time | Estimated Cost | Convenience | Best For`, ưu/nhược điểm, khuyến nghị theo ngân sách/thoải mái/linh hoạt; chỉ nhắc tour/dịch vụ liên quan website)
  5. `5. [Destination] Entrance Fee, Opening Hours and Visitor Information` (giá vé theo đối tượng nếu có, khu vực/dịch vụ bao gồm, giờ mở cửa, dịch vụ bổ sung như HDV/xe điện, quy định & lưu ý; nếu miễn phí hoặc không có giờ cố định thì điều chỉnh phù hợp thay vì tự bịa)
  6. `6. How Long Do You Need at [Destination]?` (thời lượng hợp lý, yếu tố ảnh hưởng, gợi ý lịch trình ngắn & đầy đủ, khu vực ưu tiên khi ít thời gian, cách kết hợp địa điểm lân cận)
  7. `7. Practical Tips for Visiting [Destination]` (trang phục & vật dụng, thời tiết/điều kiện tham quan, quy định ứng xử tại di tích/tôn giáo/bảo tồn, chụp ảnh/đi bộ/tiếp cận, kinh nghiệm cho trẻ em/gia đình/người lớn tuổi, nên làm & nên tránh; tuân thủ sinh thái không cho cá ăn / không chạm san hô)
- **FAQ & Conclusion**:
  - `8. Frequently Asked Questions` (Rank Math FAQ Block — chọn **5 câu hỏi** sát nhất từ ~10 gợi ý thực tế trước khi tham quan, trả lời trực tiếp súc tích, không lặp nguyên văn thân bài, thống nhất với Quick Facts).
  - `9. Conclusion` (tóm tắt đặc điểm & giá trị nổi bật, nhắc lại lý do đáng tham quan & đối tượng phù hợp, gợi ý kết hợp lịch trình, CTA tự nhiên tới tour/dịch vụ thực tế trên website; không bổ sung thông tin mới chưa đề cập ở thân bài).

### 2.2 Ticket Price
- **Search Intent & Website Relevance**: Informational (giá vé hiện tại, mức giá theo đối tượng, quyền lợi bao gồm) + Commercial Investigation (so sánh vé cơ bản, combo, buffet, ưu đãi) + Transactional (nơi mua, cách đặt vé). Kiểm tra Keyword Mapping để tránh trùng Search Intent với trang giá vé hiện có trên website; chỉ đưa loại vé/combo thực sự tồn tại.
- **Quick Facts (6 mục)**: `Destination / Attraction`, `Ticket Price` (ghi rõ đơn vị tiền tệ, phân biệt người lớn/trẻ em, không gộp vé cơ bản với combo, ghi rõ điều kiện áp dụng), `Ticket Types`, `Ticket Inclusions`, `Additional Costs`, `Last Updated`. *(Chưa xác minh được giá thì ghi `"cần xác nhận"`, không tự ước tính).*
- **Introduction (`overview_html`)**: Mở đầu bằng Focus Keyword trong câu đầu tiên, trả lời trực tiếp câu hỏi về giá vé trong 3 câu (`40–65` từ): nêu mức giá tham khảo, các loại vé chính, yếu tố làm thay đổi giá và thời điểm cập nhật; không mở đầu dài dòng bằng lịch sử địa điểm.
- **GEO, E-E-A-T & Fact Consistency**: H2.1 trả lời trực tiếp câu hỏi chính về giá vé; H2.2 và H2.3 mở đầu bằng câu trả lời ngắn trích xuất độc lập; phân biệt giá chính thức / đại lý / khuyến mãi / tham khảo; ghi rõ thời điểm, điều kiện & đối tượng ưu đãi; thống nhất 100% giá vé giữa Quick Facts, Overview, bảng giá, thân bài và FAQ (`fact_contradictions = 0`).
- **Các `<h2>` chính đánh số** *(không áp dụng máy móc H2 nào nếu địa điểm không có loại vé/chính sách tương ứng)*:
  1. `1. How Much Is [Destination / Attraction] Ticket?` (trả lời trực tiếp mức giá + bảng `Ticket Type | Price | Eligibility / Conditions`, ghi chú ngày cập nhật & phạm vi áp dụng; chỉ giữ nhóm vé thực tế tồn tại)
  2. `2. What Ticket Types Are Available?` (Standard Admission, Combo, Buffet, Premium/VIP, Night Ticket nếu thực sự có; nêu rõ khác biệt, đối tượng & điều kiện sử dụng)
  3. `3. What Is Included in the Ticket Price?` (dịch vụ/hoạt động/tiện ích bao gồm vs không bao gồm & phụ phí; bảng `Included | Not Included` với thông tin đã xác minh)
  4. `4. Ticket Prices for Different Visitors` (Adult vs Child, Local Residents vs Non-Residents, Senior, Free Admission nếu có; nêu rõ tiêu chí tuổi/chiều cao/giấy tờ/cư trú; không mặc định nơi nào cũng có ưu đãi)
  5. `5. Additional Costs to Consider` (Food & Beverage, Transportation, Optional Activities, Equipment Rental, Parking, Additional Services; phân biệt chi phí bắt buộc vs tùy chọn kèm khoảng giá & mốc cập nhật)
  6. `6. Where and How to Buy Tickets` (Official Website / Counter, Authorized Agents, Online Platforms, On-site; nêu ưu điểm/điều kiện; dẫn internal link tới trang đặt vé của website nếu có; không tự khẳng định kênh nào rẻ nhất nếu thiếu dữ liệu so sánh)
  7. `7. Which Ticket Should You Choose?` (so sánh theo Budget, Included Services, Visit Duration, Travel Group, Convenience; giải thích khi nào vé cơ bản đã đủ vs khi nào nên mua combo)
  8. `8. Important Things to Know Before Buying Tickets` (Ticket Validity, Booking Confirmation, Cancellation/Refund Policy, Date/Time Restrictions, Child Admission Rules, Weather/Operational Conditions — chỉ đưa điều khoản có nguồn xác minh)
- **FAQ & Conclusion**:
  - `9. Frequently Asked Questions` (Rank Math FAQ Block — chọn **5 câu hỏi** sát nhất từ 10 gợi ý thực tế; trả lời ngắn gọn `30–60` từ, trực tiếp, không lặp nguyên văn H2, khớp bảng giá chính).
  - `10. Conclusion` (tóm tắt mức giá vé & lựa chọn quan trọng, nhắc yếu tố cần kiểm tra trước khi mua, dẫn tới trang đặt vé hoặc hướng dẫn liên quan nếu website có).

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
- **Quick Facts (7 mục)**: `Event Name`, `Location`, `Event Type`, `Schedule`, `Duration`, `Ticket Price`, `Best For`.
- **Introduction (`overview_html`)**: Mở trực tiếp bằng Focus Keyword trong câu đầu tiên, viết 3 câu súc tích (`40–65` từ) giải thích sự kiện/chương trình là gì, tổ chức ở đâu, điểm nổi bật nhất và lịch diễn/thời lượng/giá vé nếu quan trọng với Search Intent; không mở đầu chung chung về thành phố hoặc điểm đến.
- **GEO, E-E-A-T, Fact Consistency & Cannibalization**: H2.1, H2.2 và H2.3 mở đầu bằng đoạn trả lời trực tiếp `40–65` từ; nêu rõ tên sự kiện, đơn vị tổ chức, địa điểm và trải nghiệm thực tế của khách; thống nhất 100% lịch diễn, ngày hoạt động, thời lượng, giá vé và quyền lợi giữa Quick Facts, Intro, bảng và FAQ (`fact_contradictions = 0`); tránh Keyword Cannibalization với trang chuyên về giá vé hoặc trang bán vé nếu website đã có.
- **Các `<h2>` chính đánh số**:
  1. `1. What Is [Event / Show Name]?` (mở 40–65w GEO; giới thiệu sự kiện/chương trình, chủ đề/câu chuyện/mục đích, đơn vị tổ chức & địa điểm, điểm khác biệt, giá trị với khách tham dự)
  2. `2. What to Expect at [Event / Show Name]` (mở 40–65w GEO; hoạt động/màn trình diễn nổi bật, trải nghiệm khách tham dự, công nghệ/nghệ thuật đặc biệt nếu có, trình tự các phần chính, thời lượng & điểm nhấn)
  3. `3. [Event / Show Name] Schedule, Location and Duration` (mở 40–65w GEO; địa điểm & cách xác định khu vực, ngày hoạt động & giờ bắt đầu, thời lượng, thời gian nên đến trước, thay đổi lịch trình/điều kiện ảnh hưởng, hướng dẫn di chuyển từ khu du lịch gần nhất)
  4. `4. [Event / Show Name] Ticket Price and Booking Guide` (các loại/hạng vé, **bảng so sánh bắt buộc**: `Ticket Type | Adult Price | Child Price | Included Benefits`, quyền lợi từng vé, điều kiện giá trẻ em, dịch vụ bao gồm & không bao gồm, cách mua online & tại quầy, lưu ý combo/khuyến mãi/điều kiện sử dụng)
  5. `5. Is [Event / Show Name] Worth Attending?` (điểm nổi bật, yếu tố khác biệt, đối tượng phù hợp: gia đình/cặp đôi/nhóm bạn/khách du lịch, hạn chế hoặc điều cần cân nhắc, kết luận giúp quyết định)
  6. `6. How to Plan Your Visit to [Event / Show Name]` (cách di chuyển đến địa điểm, thời gian nên đến & sắp xếp lịch trình, địa điểm/hoạt động kết hợp, lịch trình trước & sau sự kiện, ăn uống, chỗ ngồi, thời tiết & phương tiện trở về)
  7. `7. Practical Tips for Attending [Event / Show Name]` (vật dụng chuẩn bị, quy định vé & lối vào, chụp ảnh & quay video, quy định trẻ em & gia đình, an toàn/thời tiết/thay đổi chương trình, điều nên biết trước khi tham dự)
- **FAQ & Conclusion**:
  - `8. Frequently Asked Questions` (Rank Math FAQ Block — chọn **5 câu hỏi** sát nhất từ ~10 gợi ý theo Search Intent về nội dung sự kiện, lịch diễn, địa điểm, giá vé, thời lượng, cách đặt vé và đối tượng tham dự; ngắn gọn, trực tiếp, không lặp nguyên văn thân bài).
  - `9. Conclusion` (tóm tắt điểm nổi bật, nhắc lại lý do đáng tham dự & đối tượng phù hợp, gợi ý kết hợp lịch trình du lịch, CTA tự nhiên đến dịch vụ hoặc trang đặt vé thực tế của website; không thêm thông tin mới chưa được đề cập trong bài).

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

### 2.7 Cruise Port Guide & Shore Excursions
- **Quick Facts (5 mục)**: `Port name`, `Distance to main city`, `Docking / Tender type`, `Transport options`, `Recommended port-call buffer`.
- **Introduction (`overview_html`)**: Mở trực tiếp bằng Focus Keyword ngay câu đầu tiên, đi thẳng vào vị trí cảng tàu biển, các điểm đến chính từ cảng và yếu tố quyết định cho khách tàu biển (khoảng cách, thời gian di chuyển, phương tiện, thời lượng tàu cập bến) trong 3 câu súc tích (`~40–65` từ) chuẩn AI Overview.
- **Các `<h2>` chính đánh số**:
  1. `1. Where Is [Cruise Port Name] Located?`
     - `<h3>`: `[Cruise Port Name] Location and Overview` (quốc gia/tỉnh thành, loại cảng, neo cầu cảng hay tender boat, khoảng cách tới thành phố lớn gần nhất)
     - `<h3>`: `[Cruise Port Name] vs. [Nearby Cruise Port Name]` (phân biệt các cảng gần/dễ nhầm, vị trí, đường đi, hải trình phù hợp nếu liên quan)
  2. `2. How Far Is [Cruise Port Name] from Popular Destinations?`
     - **Bảng so sánh bắt buộc**: `Destination | Approx. Distance | Estimated Drive Time | Main Attractions`
     - `<h3>`: `[Cruise Port] to [Destination 1 / 2 / 3]` (thêm/bớt theo nhu cầu tìm kiếm thực tế)
  3. `3. Best Things to Do from [Cruise Port Name]`
     - `<h3>`: `Explore [Destination / Attraction 1]`, `Discover [Destination / Attraction 2]`, `Visit [Destination / Attraction 3]`, `Explore Nearby Attractions` (nêu điểm nổi bật, lý do hợp với khách tàu biển, thời gian tham quan ước tính)
  4. `4. How to Choose the Best Shore Excursion from [Cruise Port Name]`
     - `<h3>`: `[Destination 1] or [Destination 2]: Which Should You Choose?`, `Best Shore Excursions for a Short Port Call`, `Best Shore Excursions for a Full-Day Port Call` *(chỉ đưa so sánh & gợi ý thời gian có cơ sở theo lịch trình/tuyến đường thực tế)*
  5. `5. Transportation from [Cruise Port Name]`
     - `<h3>`: `Private Car and Private Shore Excursions`, `Cruise-Line Shore Excursions vs. Private Tours`, `Taxi, Shuttle Bus and Public Transportation` *(chỉ liệt kê phương tiện đã xác nhận có tại cảng)*
  6. `6. Important Tips for Cruise Passengers Visiting [Destination]`
     - `<h3>`: `Plan Around Your Cruise Ship's All-Aboard Time`, `Port Pickup and Meeting Arrangements`, `Currency, Documents and Travel Essentials`, `Weather and Seasonal Considerations`
- **FAQ & Conclusion**:
  - `7. Frequently Asked Questions` (Rank Math FAQ Block — chọn **5 câu hỏi sát nhất** theo search query & khoảng trống thông tin từ bộ gợi ý: vị trí cảng, phân biệt cảng lân cận, khoảng cách tới điểm chính, hoạt động gần cảng, đi 2 điểm trong 1 ngày, shuttle/taxi, đặt private shore excursion, thời gian quay lại tàu, cách di chuyển tốt nhất).
  - `8. Conclusion` (tóm tắt điểm đến/excursion, nhấn mạnh chọn lịch trình theo thời gian tàu cập bến & buffer quay lại tàu, kèm CTA phù hợp khám phá shore excursions / private tours).

### 2.8 Travel Transportation Guide
- **Search Intent & Website Relevance (`seo-content-brief` + `seo-sxo`)**: Xác định đúng intent hỗn hợp (**Informational** về khoảng cách/thời gian/tuyến đường + **Commercial/Comparison** giữa các phương tiện + **Transactional** đặt xe/vé). Chỉ nhấn mạnh phương tiện, dịch vụ đưa đón hoặc điểm dừng tham quan phù hợp với dịch vụ & URL thực tế của website.
- **Quick Facts (5 mục)**: `Route` (`[Origin] to [Destination]`), `Approx. distance` (km/miles), `Travel time` (phân biệt direct journey time vs sightseeing journey time nếu khác biệt đáng kể), `Transport options` (chỉ liệt kê phương tiện thực sự hoạt động trên tuyến), `Est. cost` (ghi rõ khoảng giá, đơn vị tính theo người hay theo xe và mốc `as of [Month Year]`).
- **Introduction (`overview_html`)**: Mở trực tiếp bằng Focus Keyword ngay câu đầu tiên, trả lời thẳng cách di chuyển giữa `[Origin]` và `[Destination]`, nêu các phương tiện chính, khoảng cách, thời gian ước tính và gợi ý theo ngân sách/tiện nghi/tính tiện lợi/nhu cầu tham quan (phân biệt ngắn gọn direct transfer vs sightseeing transfer nếu có sự khác biệt đáng kể) trong 3 câu súc tích (`~40–65` từ) chuẩn AI Overview.
- **Chuẩn GEO, E-E-A-T & `Fact Consistency` (từ `ai-seo` & `claude-seo`)**:
  - **Self-Contained Answer Blocks**: Đầu các `<h2>` trọng tâm (`1.`, `2.`, `3.`) đặt đoạn trả lời trực diện `40–65` từ có thể trích dẫn độc lập (đủ khoảng cách, thời gian, phương tiện hoạt động, phạm vi giá).
  - **Zero Fact Contradictions / No Scope Drift**: Khoảng cách (`km/miles`), thời gian chạy thuần túy vs door-to-door, giá theo người vs theo xe, và phương tiện có hoạt động hay không phải **đồng nhất 100%** giữa Quick Facts, Overview, Bảng so sánh, thân bài, Lịch trình, FAQ và Conclusion.
  - **Nguồn & Mốc cập nhật**: Trích dẫn nguồn đáng tin cậy (hãng vận hành chính thức, đường sắt, mốc khoảng cách đường bộ) kèm mốc `as of [Month Year]` cho giá/lịch trình; thiếu dữ kiện thì ghi `"cần xác nhận"`. Dùng chi tiết vận hành thực tế (điểm đón/trả, hành lý, chặng chuyển tiếp, địa hình/thời tiết) thay vì bịa trải nghiệm `"I/we"`.
- **Meta, Title & Internal Linking (`quality-gates` + `on-page-and-content`)**:
  - `seo_title` (50–60 ký tự, Title Case, Focus Keyword ở nửa đầu, nêu tuyến/lựa chọn/kết quả, giống hệt Post Title H1); `meta_description` (120–155 ký tự, câu chủ động, chứa Focus Keyword, không lặp lại nguyên văn Title, không dùng CTA sáo rỗng).
  - Chèn **2–4 Internal Link thực tế** với anchor text mô tả tự nhiên tới trang hướng dẫn điểm đến (`[Origin]`/`[Destination]`), dịch vụ xe riêng/transfer hoặc tour dừng chân trên tuyến.
- **Các `<h2>` chính đánh số** (các `<h3>` con đánh số phân cấp `1.1`, `1.2`, `2.1`, `2.2`...):
  1. `1. How Far Is [Origin] from [Destination]?` *(mở bằng đoạn GEO 40–65 từ)*
     - `<h3> 1.1 [Origin] to [Destination] Distance and Travel Time` (khoảng cách đường bộ, thời gian trực tiếp, phân biệt thời gian chạy thuần túy vs door-to-door, tuyến chính & địa hình)
     - `<h3> 1.2 Main Departure and Arrival Points` (điểm đón/trả phổ biến: trung tâm, khách sạn, sân bay, ga tàu, bến xe và tác động đến khoảng cách/thời gian)
     - `<h3> 1.3 Factors That Affect Travel Time` (giao thông, thời tiết/mùa, điều kiện đường sá/địa hình, thời gian nghỉ/dừng tham quan, thời gian chờ & chuyển tiếp)
     - `<h3> 1.4 Direct Transfer vs. Sightseeing Journey` (so sánh thời gian đi thẳng vs kết hợp tham quan, các yếu tố phát sinh thời gian; chỉ ước tính khi có cơ sở thực tế)
  2. `2. Best Ways to Get from [Origin] to [Destination]` *(mở bằng đoạn GEO 40–65 từ)*
     - **Bảng so sánh bắt buộc**: `Transport Option | Travel Time | Est. Cost | Comfort | Best For` *(chỉ đưa phương tiện thực sự hoạt động; ghi rõ chặng chuyển tiếp nếu không chạy thẳng; không lấy thời gian 1 chặng đại diện toàn tuyến; ghi rõ đơn vị tính, phạm vi dịch vụ & mốc `as of [Month Year]`; ngay dưới bảng thêm **1–2 câu `Bottom line` verdict** tóm tắt lựa chọn tối ưu theo nhu cầu)*
     - `<h3> 2.1 [Origin] to [Destination] by Private Car` (điểm đón/trả, tổng thời gian door-to-door, giá theo xe/người, loại xe & hành lý, đưa đón thẳng vs kết hợp tham quan, ưu/nhược, đối tượng phù hợp, lưu ý đặt xe)
     - `<h3> 2.2 [Origin] to [Destination] by Bus or Limousine` (bến/điểm đón, chạy thẳng hay chuyển tiếp, tổng thời gian, giá vé & cách đặt, quy định hành lý & tiện nghi, ưu/nhược, đối tượng phù hợp)
     - `<h3> 2.3 [Origin] to [Destination] by Train` (tuyến & ga thực tế, có thẳng hay phải chuyển tiếp, tổng thời gian gồm chờ + chặng nối, hạng vé/giá/cách đặt, ưu/nhược, đối tượng phù hợp)
     - `<h3> 2.4 [Origin] to [Destination] by Motorbike or Easy Rider` (tuyến & thời gian chạy xe, thuê xe vs tour có người lái, bằng lái & pháp lý, đường sá/thời tiết/an toàn, hạn chế hành lý & đối tượng phù hợp)
     - *(Lưu ý: Chỉ triển khai `<h3>` và đánh số liên tục `2.1`, `2.2`... cho phương tiện thực sự có dịch vụ trên tuyến; không tạo nội dung cho phương tiện không hoạt động chỉ vì có trong outline mẫu)*
     - `<h3> 2.x (Tùy chọn) How to Book Transportation from [Origin] to [Destination]` (đơn vị vận hành chính thức/uy tín, thông tin cần xác nhận trước khi đặt, trường hợp nên đặt trước, gợi ý đặt dịch vụ phù hợp website)
  3. `3. Which Route Should You Take?` *(mở bằng đoạn GEO 40–65 từ)*
     - `<h3> 3.1 [Route 1] - The Fastest or Most Direct Route` (đặc điểm tuyến, khoảng cách, thời gian, điều kiện đường, ưu/nhược)
     - `<h3> 3.2 [Route 2] - The Scenic Route` (cảnh quan nổi bật, khoảng cách, thời gian, thời gian phát sinh so với tuyến thẳng, ưu/nhược)
     - `<h3> 3.3 Route Comparison: Distance, Travel Time and Road Conditions` *(bắt buộc có bảng `Route | Approx. Distance | Estimated Travel Time | Road Conditions | Main Advantages` khi có các lựa chọn tuyến thay thế đáng kể; cùng điểm đi/đến, làm rõ có gồm điểm dừng hay không, nêu đoạn vòng/hạn chế giao thông, kèm **1–2 câu `Bottom line` verdict** dưới bảng)*
     - `<h3> 3.4 Which Route Is Best for Your Trip?` (ưu tiên nhanh, tham quan chụp ảnh, thời tiết/đường xấu, gia đình/ít thời gian)
  4. `4. Best Places to Stop Between [Origin] and [Destination]` *(chọn 2–4 điểm dừng thực sự phù hợp Search Intent, sát tuyến & khả thi)*
     - `<h3> 4.1 [Stop 1]`, `<h3> 4.2 [Stop 2]`, `<h3> 4.3 [Stop 3]` (vị trí chính xác so với tuyến chính, điểm nổi bật, thời gian dừng gợi ý, có cần đi vòng không)
     - `<h3> 4.4 Optional Detours and Additional Travel Time` (điểm không nằm trực tiếp trên tuyến chính, quãng đường & thời gian phát sinh khi đi vòng, phù hợp đưa đón thẳng hay tour dài; không giới thiệu điểm ngoài tuyến như điểm dừng thuận tiện ngay trên đường)
  5. `5. Which Is the Best Transportation Option for Your Trip?` *(chỉ giữ nhóm đối tượng thực sự tạo khác biệt lựa chọn trên tuyến; đánh số liên tục `5.1`, `5.2`...; tránh lặp lại khuyến nghị)*
     - `<h3> 5.1 Best Option for Budget Travelers` (tổng chi phí gồm chặng chuyển tiếp, đánh đổi giá/thời gian/tiện lợi)
     - `<h3> 5.2 Best Option for Solo Travelers` (phương tiện công cộng/đi chung, linh hoạt đặt chỗ, hành lý, chặng tiếp theo)
     - `<h3> 5.3 Best Option for Families and Groups` (sức chứa xe, hành lý, thoải mái, linh hoạt, tổng chi phí nhóm)
     - `<h3> 5.4 Best Option for Scenic Travel` (phương tiện & tuyến có trải nghiệm cảnh quan đáng kể)
     - `<h3> 5.5 Best Option for a Quick Transfer` (tổng thời gian door-to-door, tần suất, chuyển tiếp & thời gian chờ)
  6. `6. Suggested [Origin] to [Destination] Travel Itineraries` *(chỉ triển khai khi tuyến đường & thời gian cho phép kết hợp tham quan hợp lý; đánh số liên tục `6.1`, `6.2`...; tổng thời gian phải tính đủ lái xe, tham quan, chuyển tiếp, nghỉ ngơi & khoảng đệm)*
     - `<h3> 6.1 Direct Transfer - [Estimated Duration]` (giờ khởi hành, tuyến chính, nghỉ ngắn, giờ đến dự kiến)
     - `<h3> 6.2 Scenic Transfer - [Estimated Duration]` (giờ khởi hành, tuyến cảnh quan, điểm dừng chính & thời lượng từng điểm, giờ đến dự kiến)
     - `<h3> 6.3 Full-Day Sightseeing Journey` *(chỉ đề xuất khi lịch trình trọn ngày thực tế khả thi; ghi thứ tự, lái xe, tham quan, ăn nghỉ, giờ đến & cảnh báo nếu quá gấp)*
  7. `7. Practical Tips for Traveling from [Origin] to [Destination]` *(đánh số liên tục `7.1`, `7.2`...)*
     - `<h3> 7.1 Best Time to Travel` (giờ khởi hành, mùa, thời tiết/giao thông/đường sá, hạn chế tuyến)
     - `<h3> 7.2 Pickup, Drop-Off and Luggage Arrangements` (điểm đón/trả, sức chứa & giới hạn hành lý, lưu ý hành lý lớn/trẻ em/người cao tuổi)
     - `<h3> 7.3 Booking Transportation in Advance` (khi nào nên đặt trước, thông tin cần xác nhận trước khi thanh toán, lịch/tình trạng chỗ)
     - `<h3> 7.4 Travel Documents, Tickets and Booking Conditions` (giấy tờ cần thiết, xác nhận vé, điều kiện hủy/hoàn/đổi nếu đã xác minh)
     - `<h3> 7.5 Traveling with Children, Elderly Passengers and Extra Luggage` (phương tiện phù hợp, thoải mái/tiếp cận/nghỉ dọc đường, ghế trẻ em/hỗ trợ đặc biệt khi đã xác nhận)
- **FAQ & Conclusion**:
  - `Frequently Asked Questions` (Rank Math FAQ Block — chọn **5 câu hỏi sát nhất** theo search query & khoảng trống SERP từ 10 câu gợi ý: cách đi tốt nhất, khoảng cách, thời gian, có tàu/xe thẳng không, chi phí, xe riêng có đáng không, tuyến đẹp nhất, có dừng tham quan trên đường được không, có nên đặt trước không, cách đi từ ga/sân bay tới điểm đến; trả lời ngắn gọn, trực tiếp, không lặp nguyên văn phần chính, đồng nhất tuyệt đối số liệu với thân bài).
  - `Conclusion` (tóm tắt phương tiện, gợi ý theo ngân sách/tiện nghi/tiện lợi/tham quan, nhấn mạnh tuyến đường/chuyển tiếp/thời gian, thêm CTA dịch vụ vận chuyển/xe riêng/hành trình tham quan đã xác minh; không đưa thêm thông tin mới chưa được kiểm chứng trong bài).

### 2.9 Marine & Ocean Activities Guide
- **Search Intent & Website Relevance (`seo-content-brief` + `seo-sxo`)**: Xác định đúng intent hỗn hợp (**Informational** về trải nghiệm, điểm lặn/chơi, mùa đẹp, tầm nhìn dưới nước, độ phù hợp người mới & an toàn sinh thái + **Commercial/Comparison** giữa các điểm, tour ghép/private charter/tự túc, giá & inclusions + **Transactional** đặt tour). Chỉ đưa địa điểm, hình thức tham gia và dịch vụ thực sự có tại điểm đến và phù hợp với dịch vụ & URL thực tế của website.
- **Quick Facts (5 mục)**: `Activity & Location`, `Best season / months` (nêu rõ mùa biển êm vs mùa gió/mưa ảnh hưởng tầm nhìn), `Duration` (phân biệt thời lượng trên nước vs tổng thời gian tour gồm đưa đón), `Est. price` (ghi rõ khoảng giá USD/VND, đơn vị tính theo người hay theo tàu/nhóm và mốc `as of [Month Year]`), `Beginner suitability` (mức độ phù hợp người mới / người không biết bơi / trẻ em).
- **Introduction (`overview_html`)**: Mở trực tiếp bằng Focus Keyword ngay câu đầu tiên, trả lời thẳng trải nghiệm hoạt động biển/đại dương tại điểm đến (hình thức tham gia chính, mùa đẹp/điều kiện biển, thời lượng & giá tham khảo, và mức độ phù hợp cho người mới) trong 3 câu súc tích (`~40–65` từ) chuẩn AI Overview.
- **Chuẩn GEO, E-E-A-T, Eco-Marine & `Fact Consistency` (từ `ai-seo` & `claude-seo`)**:
  - **Self-Contained Answer Blocks**: Đầu các `<h2>` trọng tâm (`1.`, `2.`, `3.`, `5.`, `6.`) đặt đoạn trả lời trực diện `40–65` từ có thể trích dẫn độc lập.
  - **Zero Fact Contradictions / No Scope Drift**: Tên địa điểm/đảo, mùa đẹp/tháng biển êm, thời lượng trên nước vs tổng thời gian tour (door-to-door), giá theo người vs theo tàu/charter, yêu cầu kỹ năng/độ tuổi tối thiểu và danh sách bao gồm/không bao gồm phải **đồng nhất 100%** giữa Quick Facts, Overview, Bảng so sánh, thân bài, FAQ và Conclusion.
  - **Nguồn, Mốc cập nhật & Chi tiết vận hành**: Trích dẫn nguồn đáng tin cậy (BQL khu bảo tồn biển/vườn quốc gia, đơn vị vận hành tour/trung tâm lặn, dữ liệu khí tượng/thủy văn) kèm mốc `as of [Month Year]` cho giá/phí bảo tồn/lịch tour; thiếu dữ kiện thì ghi `"cần xác nhận"`. Ground E-E-A-T bằng chi tiết vận hành thực tế (điều kiện sóng/tầm nhìn, thiết bị, briefing, bến tàu/điểm đón, phí bảo tồn) thay vì bịa trải nghiệm `"I/we"`.
  - **Eco-Marine Compliance (Bắt buộc)**: Tuyệt đối tuân thủ quy tắc bảo tồn sinh thái biển — **KHÔNG** cho cá ăn (`no fish feeding`), **KHÔNG** chạm/giẫm/đứng lên san hô (`no touching/standing on coral`), dùng kem chống nắng thân thiện rạn san hô (`reef-safe sunscreen`), không xả rác xuống biển.
- **Meta, Title & Internal Linking (`quality-gates` + `on-page-and-content`)**:
  - `seo_title` (50–60 ký tự, Title Case, Focus Keyword ở nửa đầu, giống hệt Post Title H1, không ghi giá cụ thể); `meta_description` (120–155 ký tự, câu chủ động, chứa Focus Keyword, không lặp lại nguyên văn Title, không dùng CTA sáo rỗng).
  - Chèn **2–4 Internal Link thực tế** với anchor text mô tả tự nhiên tới trang hướng dẫn điểm đến, tour đảo/snorkeling/diving hoặc dịch vụ đưa đón cảng/bến tàu liên quan trên website.
- **Các `<h2>` chính đánh số** (các `<h3>` con đánh số phân cấp `1.1`, `1.2`, `2.1`, `2.2`...; chỉ dùng `<h3>` khi `<h2>` có từ 2 mục con trở lên; mỗi `<h3>` dài `90–140` từ):
  1. `1. What Is [Activity] in [Destination]?` *(mở bằng đoạn GEO 40–65 từ)*
     - `<h3> 1.1 How [Activity] Works and What You Experience` (mô tả trải nghiệm thực tế trên/dưới mặt nước, nhịp độ hoạt động, thời lượng trên nước)
     - `<h3> 1.2 What Makes [Destination] Unique for [Activity]` (đặc điểm địa hình biển, rạn san hô/sinh vật biển hoặc cảnh quan ven bờ đặc trưng tại điểm đến)
  2. `2. Best [Activity] Spots in [Destination]` *(mở bằng đoạn GEO 40–65 từ)*
     - **Bảng so sánh bắt buộc** (khi có từ 2 điểm trở lên): `Spot | Location | Highlights | Best For` — kèm **1–2 câu `Bottom line` verdict** ngay dưới bảng tóm tắt điểm phù hợp nhất theo trình độ/nhu cầu.
     - `<h3> 2.1 [Spot 1]`, `<h3> 2.2 [Spot 2]`, `<h3> 2.3 [Spot 3]` *(chỉ đưa địa điểm thực sự liên quan & đang hoạt động; nêu vị trí/khoảng cách từ bờ hoặc bến tàu, độ sâu/điều kiện nước, điểm nổi bật, đối tượng phù hợp & khi nào nên bỏ qua)*
  3. `3. Best Time for [Activity] in [Destination]` *(mở bằng đoạn GEO 40–65 từ)*
     - `<h3> 3.1 Best Months and Seasonal Sea Conditions` (mùa biển êm vs mùa gió/mưa, nhiệt độ nước, sóng & tầm nhìn dưới nước)
     - `<h3> 3.2 Best Time of Day and Operational Factors` (khung giờ đẹp trong ngày theo nắng/thủy triều/đông đúc; yếu tố thời tiết/dòng chảy khiến tour đổi tuyến hoặc hủy)
  4. `4. How to Experience [Activity] in [Destination]`
     - `<h3> 4.1 Guided Group Tour vs. Private Charter` (so sánh lịch trình, điểm đón/bến tàu, tính linh hoạt, phù hợp nhóm/gia đình vs đi lẻ)
     - `<h3> 4.2 Self-Guided / Independent Option (If Permitted)` *(chỉ đưa nếu địa điểm cho phép thuê đồ/tự trải nghiệm an toàn; nêu rõ ranh giới khu vực & giấy phép/phí nếu có)*
     - `<h3> 4.3 Equipment, Briefing and Step-by-Step Process` (thiết bị cung cấp, HDV/safety diver, quy trình từ đón khách -> briefing -> xuống nước -> quay về, yêu cầu kỹ năng/thể lực)
  5. `5. [Destination] [Activity] Tour: Price and Inclusions` *(mở bằng đoạn GEO 40–65 từ)*
     - **Bảng Pricing / Tour Comparison** (khi có nhiều gói/mức giá): `Tour / Option | Duration | Est. Price (USD/VND) | Inclusions | Best For` *(ghi rõ đơn vị tính theo người hay theo tàu, thời lượng trên nước vs tổng thời gian tour, mốc `as of [Month Year]`, kèm **1–2 câu `Bottom line` verdict** dưới bảng)*
     - `<h3> 5.1 Reference Prices and What Affects Cost` (giá tham khảo theo gói, các yếu tố ảnh hưởng chi phí: mùa cao điểm, tàu gỗ vs speedboat, nhóm nhỏ/riêng, phí bảo tồn biển)
     - `<h3> 5.2 What Is Included and Excluded` (thiết bị, HDV, bảo hiểm, ăn trưa/nước, đưa đón khách sạn/cảng, phí bảo tồn biển, chi phí ngoài gói & lưu ý đặt tour)
  6. `6. Is [Activity] Suitable for Beginners?` *(mở bằng đoạn GEO 40–65 từ)*
     - `<h3> 6.1 Skill, Swimming and Fitness Requirements` (yêu cầu biết bơi hay không, áo phao/phao hỗ trợ, giới hạn độ tuổi/sức khỏe nếu liên quan)
     - `<h3> 6.2 Support for First-Timers, Non-Swimmers and Families` (hướng dẫn 1-1, khu nước nông/kín gió, lựa chọn thay thế cho trẻ em hoặc người không xuống nước sâu)
  7. `7. Safety Tips and Practical Information for [Activity]`
     - `<h3> 7.1 Pre-Activity Preparation and What to Pack` (đồ bơi, khăn, reef-safe sunscreen, túi chống nước, thuốc say sóng, tiền mặt VND)
     - `<h3> 7.2 In-Water Safety Rules and Who Should Avoid` (kiểm tra thiết bị, tuân thủ HDV, giữ khoảng cách tàu/chân vịt, dấu hiệu dòng chảy, trường hợp nên hoãn/tránh)
     - `<h3> 7.3 Marine Conservation Rules and Weather Rescheduling` (**quy tắc sinh thái bắt buộc**: KHÔNG cho cá ăn, KHÔNG chạm/đứng lên san hô, giữ khoảng cách sinh vật biển; chính sách đổi ngày/hủy/hoàn tiền khi biển động)
- **FAQ & Conclusion**:
  - `8. Frequently Asked Questions` (Rank Math FAQ Block — chọn **5 câu hỏi sát nhất** theo Search Intent tránh lặp lại nguyên văn phần đã giải thích, xoay quanh giá, thời gian/mùa, địa điểm, độ tuổi, kỹ năng/người không biết bơi và chính sách thời tiết; đồng nhất 100% số liệu với thân bài).
  - `9. Conclusion` (tóm tắt trải nghiệm chính, đối tượng phù hợp, gợi ý hoạt động/tour liên quan, kết thúc bằng CTA tự nhiên phù hợp dịch vụ thực tế của website; không đưa thêm thông tin mới chưa được kiểm chứng trong bài).

## 3. Quy Tắc Linh Hoạt & Chuẩn Mở Bài Chung
- **Introduction (`overview_html`) bắt buộc cho cả 9 loại blog**: Mọi bài viết đều phải mở `overview_html` (đúng 3 câu, `~40–65` từ) bằng cách **đi thẳng vào Focus Keyword ngay câu đầu tiên**, trả lời trực diện Search Intent chính của khách để tối ưu **AI Overview** (không rào đón hay dẫn chuyện chung chung).
- Mục nào không phù hợp với địa điểm hoặc thiếu dữ kiện thì gộp vào mục liền kề hoặc bỏ qua (giữ tối thiểu 5 `<h2>` nội dung chính); không viết thừa cho đủ khung.
- 5 câu hỏi trong Rank Math FAQ Block luôn nối tiếp số thứ tự sau phần nội dung chính (`{N+1}. Frequently Asked Questions`), sau đó là `{N+2}. Conclusion`.

## 4. Quy Tắc Dựng Outline Từ `claude-seo` (`seo-content-brief` & `seo-brief-analyzer`)
- **Lọc Đối Thủ SERP (`excluded-domains`)**: Khi phân tích SERP, loại bỏ Wikipedia, Tripadvisor, Reddit, YouTube, Pinterest, mạng xã hội, Google Maps, `.gov`, `.edu` — chỉ phân tích khoảng trống từ các đối thủ du lịch/blog thực sự.
- **Website Relevance Rule**: Mọi `<h2>`, `<h3>` và câu hỏi FAQ trong outline phải gắn với sản phẩm, tour, vé hoặc dịch vụ mà **website thực sự cung cấp** (dựa trên danh sách URL đang theo dõi). Không sao chép mục của đối thủ nếu website không có dịch vụ đó.
- **Site Structure Coverage Rule**: Với bài Pillar / Hub / Tổng hợp, outline cần đề cập và gợi ý **2–4 Internal Link thực tế** tới các trang con/tour/vé liên quan đang có trên website (không bỏ sót trang trụ cột và không tự bịa URL).
- **Competitive Gap Focus (Topic / Depth / Quality Gaps)**: Phân tách rõ 3 loại khoảng trống của Top SERP (thiếu chủ đề con, viết nông thiếu số liệu thực tế, thông tin cũ/thiếu bảng đối chiếu/thiếu đoạn GEO 40–65 từ) và gắn **Information Gain** cụ thể vào từng mục.
- **Phân bổ Từ khóa trên Heading**: Focus Keyword chính **không cần lặp lại trong mọi `<h2>`/`<h3>`** (chỉ cần xuất hiện tự nhiên ở Title, H1, Slug, Meta, đoạn đầu và 1–2 `<h2>`). Các `<h2>`/`<h3>` con sử dụng **5–8 secondary keywords** và **6–10+ semantic terms** liên quan để mở rộng ngữ nghĩa tự nhiên.
- **Cấu trúc mỗi mục Outline**: Ghi rõ tên `<h2>` (tiếng Anh), mục tiêu nội dung (`purpose_vi` bằng tiếng Việt), định dạng (`format`: GEO, Bảng Logistics/Pricing, H3 khu vực...), gợi ý từ khóa (`keyword_note`), và đánh dấu mục tiêu Featured Snippet / AI Overview (`fs_target`). Xem chi tiết tại `.agents/skills/seo-brief-analyzer/SKILL.md`.
