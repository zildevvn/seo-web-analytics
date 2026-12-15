<?php
/**
 * AI Blog Writer & WordPress Auto-Publisher (Gemini AI + Local / Remote WP REST / Bridge).
 *
 * @package SEO_Web_Analytics
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWA_Blog {

	/**
	 * Generate a complete SEO-ready blog draft from a Focus Keyword using Gemini AI.
	 *
	 * @param int    $site_id       Tracked site ID.
	 * @param string $focus_keyword Target Focus Keyword.
	 * @param array  $options       { language, tone, length, extra_notes }.
	 * @return array|WP_Error
	 */
	public static function generate_draft( int $site_id, string $focus_keyword, array $options = array() ) {
		$focus_keyword = trim( $focus_keyword );
		if ( '' === $focus_keyword ) {
			return new WP_Error( 'swa_missing_kw', 'Vui lòng nhập Focus Keyword trước khi tạo bài.' );
		}

		// Guard: check if this Focus Keyword / post already exists on the selected domain before calling Gemini.
		$existing = self::find_existing_post_by_keyword( $site_id, $focus_keyword );
		if ( ! empty( $existing ) ) {
			$ex_url   = (string) ( $existing['url'] ?? '' );
			$ex_title = (string) ( $existing['title'] ?? $ex_url );
			return new WP_Error(
				'swa_duplicate_kw',
				"Từ khóa chính '{$focus_keyword}' đã có bài viết trên domain này ({$ex_title}: {$ex_url}). Hệ thống không tạo thêm để tránh trùng lặp (Keyword Cannibalization)."
			);
		}

		$gemini_key = trim( (string) get_option( 'swa_gemini_api_key', '' ) );
		if ( '' === $gemini_key ) {
			return new WP_Error( 'swa_missing_gemini', 'Chưa cấu hình Google Gemini API Key trong mục Cài đặt.' );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 90 );
		}

		$lang        = sanitize_text_field( (string) ( $options['language'] ?? 'vi' ) );
		$tone        = sanitize_text_field( (string) ( $options['tone'] ?? 'Chuyên gia du lịch địa phương, đáng tin cậy' ) );
		$length      = sanitize_text_field( (string) ( $options['length'] ?? 'medium' ) );
		$extra_notes = sanitize_textarea_field( (string) ( $options['extra_notes'] ?? '' ) );

		$word_target = '1300-1600 words';
		if ( 'short' === $length ) {
			$word_target = '750-950 words';
		} elseif ( 'long' === $length ) {
			$word_target = '1900-2300 words';
		}

		$lang_label      = 'English';
		$curr_year       = gmdate( 'Y' );
		$curr_month_year = gmdate( 'F Y' );
		$domain_url      = $site_id > 0 ? (string) get_post_meta( $site_id, '_swa_domain_url', true ) : home_url();
		$brand_name      = $site_id > 0 ? (string) get_the_title( $site_id ) : get_bloginfo( 'name' );

		// Gather up to 15 existing tracked URLs on this site for real internal link suggestions & Website Relevance Rule.
		$internal_links_ctx = array();
		$allowed_urls       = array();
		if ( $site_id > 0 ) {
			$links = SWA_DB::get_site_links( $site_id );
			foreach ( array_slice( $links, 0, 15 ) as $lk ) {
				$lk_arr = is_object( $lk ) ? get_object_vars( $lk ) : (array) $lk;
				$u      = (string) ( $lk_arr['url'] ?? '' );
				if ( '' !== $u ) {
					$allowed_urls[]       = $u;
					$kw_hint              = ! empty( $lk_arr['primary_keyword'] ) ? " (KW: {$lk_arr['primary_keyword']})" : '';
					$internal_links_ctx[] = $u . $kw_hint;
				}
			}
		}

		$il_block = ! empty( $internal_links_ctx )
			? "REAL INTERNAL URLS ON THIS WEBSITE (pick 2-4 relevant URLs to link naturally inside the article; NEVER invent fake URLs):\n- " . implode( "\n- ", $internal_links_ctx )
			: 'Do NOT invent fake internal URLs.';

		// STEP 1: Deterministic blog_type classification (per SEO-Content-blog.md 7.0) + Live SERP & Search Intent Analysis.
		$detected_type = self::classify_blog_type( $focus_keyword, $extra_notes );
		$raw_brief     = self::analyze_serp_and_brief(
			$focus_keyword,
			$brand_name,
			$domain_url,
			$extra_notes,
			$gemini_key,
			$internal_links_ctx,
			$length,
			$detected_type
		);
		$brief         = self::normalize_brief( $raw_brief, $allowed_urls, $detected_type );
		$brief_ctx = '';
		if ( ! empty( $brief ) ) {
			$outline_lines = array();
			foreach ( (array) ( $brief['winning_outline'] ?? array() ) as $item ) {
				if ( is_array( $item ) ) {
					$line = (string) ( $item['h2'] ?? '' );
					$meta = array();
					if ( ! empty( $item['format'] ) ) {
						$meta[] = 'Format: ' . $item['format'];
					}
					if ( ! empty( $item['keyword_note'] ) ) {
						$meta[] = 'KW: ' . $item['keyword_note'];
					}
					if ( ! empty( $item['fs_target'] ) ) {
						$meta[] = 'GEO/FS Target (40-65w direct answer)';
					}
					if ( ! empty( $item['purpose_vi'] ) ) {
						$meta[] = $item['purpose_vi'];
					}
					if ( '' !== $line ) {
						$outline_lines[] = $line . ( ! empty( $meta ) ? ' [' . implode( ' | ', $meta ) . ']' : '' );
					}
				} elseif ( is_string( $item ) && '' !== trim( $item ) ) {
					$outline_lines[] = trim( $item );
				}
			}

			$il_plan_lines = array();
			foreach ( (array) ( $brief['internal_links'] ?? array() ) as $il ) {
				if ( ! empty( $il['url'] ) ) {
					$il_plan_lines[] = $il['url'] . ( ! empty( $il['anchor'] ) ? " (anchor: \"{$il['anchor']}\")" : '' );
				}
			}

			$brief_ctx = "PRE-WRITING SEO BRIEF & WINNING OUTLINE (FOLLOW THIS STRICTLY SO THE ARTICLE IS COHESIVE):\n"
				. '- Detected Blog Type: ' . ( $brief['blog_type'] ?? $detected_type ) . "\n"
				. '- Quick Facts Required Keys (5 items): ' . implode( ', ', (array) ( $brief['quick_facts_keys'] ?? array() ) ) . "\n"
				. ( ! empty( $brief['h1_suggestion'] ) ? '- Suggested H1: ' . $brief['h1_suggestion'] . "\n" : '' )
				. ( ! empty( $brief['slug_suggestion'] ) ? '- Suggested Slug: ' . $brief['slug_suggestion'] . "\n" : '' )
				. ( ! empty( $brief['target_word_count'] ) ? '- Brief Target Word Count: ' . $brief['target_word_count'] . "\n" : '' )
				. ( ! empty( $brief['search_intent'] ) ? '- Search Intent: ' . $brief['search_intent'] . "\n" : '' )
				. ( ! empty( $brief['serp_format'] ) ? '- SERP Format Rewarded: ' . $brief['serp_format'] . "\n" : '' )
				. '- Reader Needs (What travelers want to know): ' . implode( '; ', (array) ( $brief['reader_needs'] ?? array() ) ) . "\n"
				. '- SERP Competitor Gaps to Fill: ' . implode( '; ', (array) ( $brief['serp_gaps'] ?? array() ) ) . "\n"
				. '- Information Gain (Unique Value): ' . ( $brief['information_gain'] ?? '' ) . "\n"
				. '- Secondary Keywords (use naturally across H2/H3 & body): ' . implode( ', ', (array) ( $brief['secondary_keywords'] ?? array() ) ) . "\n"
				. ( ! empty( $brief['semantic_terms'] ) ? '- Semantic Terms (use naturally for topical depth): ' . implode( ', ', (array) $brief['semantic_terms'] ) . "\n" : '' )
				. '- Verified Facts from Search: ' . implode( '; ', (array) ( $brief['verified_facts'] ?? array() ) ) . "\n"
				. ( ! empty( $brief['eeat_signals'] ) ? '- E-E-A-T Trust Signals: ' . implode( '; ', (array) $brief['eeat_signals'] ) . "\n" : '' )
				. ( ! empty( $il_plan_lines ) ? '- Planned Real Internal Links: ' . implode( '; ', $il_plan_lines ) . "\n" : '' )
				. ( ! empty( $brief['faq_topics'] ) ? '- Suggested FAQ Topics (use 5 relevant questions): ' . implode( '; ', (array) $brief['faq_topics'] ) . "\n" : '' )
				. "- Winning Outline (follow these exact numbered H2 sections in order):\n  "
				. implode( "\n  ", $outline_lines ) . "\n\n";
		}

		// STEP 2: Write the complete 8-part blog article strictly following the Brief & Outline.
		$prompt = "You are a senior SEO Content Strategist & Copywriter.\n"
			. "Write a cohesive, publish-ready, high-converting blog post in English targeting international travelers visiting Vietnam.\n\n"
			. "TARGET FOCUS KEYWORD: {$focus_keyword}\n"
			. "WEBSITE / BRAND: {$brand_name} ({$domain_url})\n"
			. "LANGUAGE: {$lang_label}\n"
			. "TONE: {$tone}\n"
			. "TARGET LENGTH: {$word_target} (topical coverage guideline; do NOT pad fluff if data is concise)\n"
			. "CURRENT DATE / YEAR: {$curr_month_year} ({$curr_year})\n"
			. ( '' !== $extra_notes ? "EXTRA BRIEF / NOTES: {$extra_notes}\n" : '' )
			. "\n{$brief_ctx}{$il_block}\n\n"
			. "STRICT SEO & 8-PART BLOG STRUCTURE RULES:\n"
			. "1. `seo_title` MUST be 50-60 characters, Title Case, Focus Keyword in the first half, max 1 separator (`:` or `-`), use `and` instead of `&`, NO `—` or `–`, NO emojis/quotes, NO specific prices, only include year ({$curr_year}) for ticket_price or year-sensitive guides, and NOT identical to `title` (H1).\n"
			. "2. `meta_description` MUST be 120-155 characters (1-2 concise sentences), include Focus Keyword naturally once, active voice, NO quotes, NO unverified superlatives (`best`, `cheapest`, `#1`, `must-visit`, `ultimate` unless in Focus Keyword), MUST NOT open by repeating `seo_title` verbatim, and MUST NOT end with stock CTAs like 'Try it free now' or 'Learn more now'.\n"
			. "3. Put Focus Keyword naturally in `title` (H1), `slug`, `overview_html`, and 1-2 `<h2>` headings; use secondary & semantic keywords naturally across the rest (NO forced keyword stuffing).\n"
			. "4. `overview_html`: MUST be a single `<p>...</p>` of EXACTLY 3 concise sentences going straight to the point, tightly aligned with the Focus Keyword and directly using key facts from EXTRA BRIEF / NOTES and Verified Facts.\n"
			. "5. `quick_facts`: Array of 5 short factual bullet strings matching the Quick Facts Required Keys above (e.g. `Location: ...`, `Best time to go: ...`).\n"
			. "6. `main_sections_html`: Main body following the Winning Outline above with numbered `<h2>` headings (`<h2>1. ...</h2>`, `<h2>2. ...</h2>`, etc.), a 40-65 word direct GEO summary answer at the start of key `<h2>` sections, smooth transitions between sections, short mobile-friendly `<p>` (3-4 lines), `<h3>`, `<ul><li>`, at least 1 `<table>` for Logistics/Pricing/Comparison where helpful (for Destination Guide, place a Logistics table in Section 2), and 2-4 real internal links. Do NOT include `<h1>`, Quick Facts, FAQ, or Conclusion inside `main_sections_html`.\n"
			. "7. ANTI-AI WRITING RULES (Wikipedia WP:AISIGNS): Write like a grounded human travel editor. STRICTLY FORBIDDEN: (a) inflated symbolism ('stands as a testament', 'pivotal moment', 'rich cultural heritage', 'enduring legacy', 'beacon of', 'plays a vital role'); (b) AI buzzwords ('delve', 'intricate', 'tapestry', 'underscore', 'landscape', 'foster', 'enhance', 'crucial', 'vibrant', 'bustling', 'nestled', 'embark', 'unveil'); (c) trailing '-ing' participial tack-ons ('...thereby highlighting...', '...ensuring an unforgettable experience'); (d) negative parallelisms ('It's not just X; it's Y', 'not merely'); (e) mechanical Rule-of-Three adjective triplets; (f) clichés ('In today's fast-paced world', 'Look no further', 'In conclusion') and `—`/`–` (always use `-`). Vary paragraph lengths naturally, follow eco-friendly rules (never suggest fish feeding or touching/standing on coral), and never fabricate first-person anecdotes ('I tried', 'we visited') or unverified prices/hours.\n"
			. "8. `faq_items`: Array of EXACTLY 5 relevant `{ \"question\": \"...?\", \"answer\": \"...\" }` objects addressing remaining reader doubts.\n"
			. "9. `conclusion_html`: Concise `<p>...</p>` wrap-up for the Conclusion section.\n"
			. "10. Output ONLY valid JSON with these exact keys:\n"
			. "{\n"
			. "  \"title\": \"Article H1 title\",\n"
			. "  \"seo_title\": \"SEO Title 50-60 chars\",\n"
			. "  \"meta_description\": \"Meta description 120-155 chars\",\n"
			. "  \"slug\": \"url-friendly-slug\",\n"
			. "  \"excerpt\": \"2-sentence post excerpt\",\n"
			. "  \"overview_html\": \"<p>3 direct sentences...</p>\",\n"
			. "  \"quick_facts\": [\"Fact 1\", \"Fact 2\", \"Fact 3\", \"Fact 4\", \"Fact 5\"],\n"
			. "  \"main_sections_html\": \"<h2>1. ...</h2><p>...</p>...\",\n"
			. "  \"faq_items\": [{\"question\": \"...?\", \"answer\": \"...\"}],\n"
			. "  \"conclusion_html\": \"<p>...</p>\"\n"
			. '}';

		$gem_res = self::call_gemini_json( $prompt, $gemini_key, false, 0.6 );
		if ( is_wp_error( $gem_res ) ) {
			return $gem_res;
		}

		$parsed         = $gem_res['data'];
		$used_model     = $gem_res['model'];
		$has_structured = is_array( $parsed ) && ! empty( $parsed['title'] ) && ( ! empty( $parsed['main_sections_html'] ) || ! empty( $parsed['content_html'] ) );
		if ( ! $has_structured ) {
			return new WP_Error( 'swa_gemini_parse', 'Gemini trả về dữ liệu không hợp lệ. Vui lòng thử lại.' );
		}

		$assembled_html = self::assemble_gutenberg_content( $parsed );

		return array(
			'focus_keyword'    => $focus_keyword,
			'model_used'       => $used_model,
			'brief'            => $brief,
			'title'            => sanitize_text_field( (string) $parsed['title'] ),
			'seo_title'        => sanitize_text_field( (string) ( $parsed['seo_title'] ?? $parsed['title'] ) ),
			'meta_description' => sanitize_text_field( (string) ( $parsed['meta_description'] ?? '' ) ),
			'slug'             => sanitize_title( (string) ( $parsed['slug'] ?? $focus_keyword ) ),
			'excerpt'          => sanitize_textarea_field( (string) ( $parsed['excerpt'] ?? '' ) ),
			'content_html'     => $assembled_html,
		);
	}

	/**
	 * Deterministic Focus Keyword & editorial notes classifier (6 blog types, priority 1 -> 6 per SEO-Content-blog.md 7.0).
	 */
	public static function classify_blog_type( string $focus_keyword, string $extra_notes = '' ): string {
		$notes_lc = mb_strtolower( trim( $extra_notes ) );
		if ( '' !== $notes_lc ) {
			if ( preg_match( '/(?:loại\s*(?:bài|blog)|blog[_\s]*type)\s*[:=]\s*([^\n,;]+)/iu', $notes_lc, $m ) ) {
				$hint = trim( $m[1] );
				$map  = array(
					'ticket_price'      => array( 'ticket_price', 'ticket price', 'giá vé' ),
					'event_guide'       => array( 'event_guide', 'event guide', 'lễ hội', 'sự kiện' ),
					'food_guide'        => array( 'food_guide', 'food guide', 'ẩm thực', 'món ăn' ),
					'activities_guide'  => array( 'activities_guide', 'activities guide', 'hoạt động', 'lịch trình' ),
					'weather_guide'     => array( 'weather_guide', 'weather guide', 'thời tiết', 'mùa đi' ),
					'destination_guide' => array( 'destination_guide', 'destination guide', 'hướng dẫn điểm đến', 'điểm đến' ),
				);
				foreach ( $map as $type => $aliases ) {
					foreach ( $aliases as $alias ) {
						if ( str_contains( $hint, $alias ) ) {
							return $type;
						}
					}
				}
			}
		}

		$kw = ' ' . mb_strtolower( trim( $focus_keyword ) ) . ' ';

		// 1. Ticket Price.
		if ( preg_match( '/\b(tickets?|ticket\s+price|entrance\s+fee|entry\s+fee|admission|(?:buy|book)\s+tickets?)\b/u', $kw )
			|| str_contains( $kw, 'giá vé' )
		) {
			return 'ticket_price';
		}
		if ( preg_match( '/\b(price|cost|how\s+much)\b/u', $kw )
			&& ! preg_match( '/\b(food|dish|pho|banh\s*mi|bun\s*bo|cao\s*lau|restaurant|tour|tours|car|motorbike|hotel|stay|travel|trip)\b/u', $kw )
		) {
			return 'ticket_price';
		}

		// 2. Event Guide.
		if ( preg_match( '/\b(festival|fireworks|parade|ceremony|lantern|events?|tet)\b/u', $kw )
			|| str_contains( $kw, 'lễ hội' )
			|| str_contains( $kw, 'sự kiện' )
		) {
			return 'event_guide';
		}

		// 3. Food Guide.
		if ( preg_match( '/\b(where\s+to\s+eat|restaurants?|street\s+food|food\s+guide|must[\s\-]try|banh\s*mi|bun\s*bo|cao\s*lau|mi\s*quang|com\s*tam|goi\s*cuon|pho)\b/u', $kw )
			|| str_contains( $kw, 'ăn ở đâu' )
			|| str_contains( $kw, 'quán' )
		) {
			return 'food_guide';
		}

		// 4. Activities Guide.
		if ( preg_match( '/\b(things\s+to\s+do|what\s+to\s+do|activities|things\s+to\s+see|attractions|itinerary|\d+\s*days?\s+in)\b/u', $kw )
			|| str_contains( $kw, 'hoạt động' )
			|| str_contains( $kw, 'làm gì' )
		) {
			return 'activities_guide';
		}

		// 5. Weather Guide.
		if ( preg_match( '/\b(weather|climate|temperature|rainy\s+season|dry\s+season|monsoon|typhoon|best\s+(?:time|month)\s+to\s+visit|what\s+to\s+(?:wear|pack))\b/u', $kw )
			|| preg_match( '/\bin\s+(january|february|march|april|may|june|july|august|september|october|november|december|spring|summer|autumn|fall|winter)\b/u', $kw )
			|| str_contains( $kw, 'thời tiết' )
			|| str_contains( $kw, 'khí hậu' )
			|| str_contains( $kw, 'mùa mưa' )
		) {
			return 'weather_guide';
		}

		// 6. Destination Guide (default).
		return 'destination_guide';
	}

	/**
	 * Return the exact H2 outline template & special rules for a classified blog type.
	 */
	private static function get_outline_template_for_type( string $blog_type ): string {
		$templates = array(
			'destination_guide' => "1. Discover [Place] (location, province/city, distance to familiar hub, key highlights, is it worth visiting & who it suits; open with 40-65w GEO answer)\n"
				. "2. Travel Planning / How to Get to [Place] (2-3 common starting points, transport modes, distance/time, est. cost; MUST include Logistics Table: Route / Distance / Time / Est. Cost USD)\n"
				. "3. Things to Do in [Place] (top sights & activities by half-day / full-day duration; eco-friendly rules if marine/island)\n"
				. "4. Practical Information (best time, costs, stay, dining, opening hours, VND cash/card, plus 1-2 sentences on what to bring / what to wear; include Pricing table if Section 2 has no table)\n"
				. "5. Nearby Destinations (2-4 combinable places with distance/time & itinerary pairing tips)\n"
				. "6. Safety Tips (terrain-specific safety: sea/river vs mountain/old town, family/kids tips, eco-friendly rules: NO fish feeding, NO touching/standing on coral)",
			'ticket_price'      => "1. [Place] Ticket Price (Pricing Table: Ticket / Adult / Child / Notes + verified month/year)\n"
				. "2. Ticket Types\n"
				. "3. What's Included\n"
				. "4. Children and Group Policy (height/age thresholds)\n"
				. "5. Buffet and Add-ons (only if venue offers combo/buffet)\n"
				. "6. How to Book Tickets\n"
				. "7. How to Get There",
			'food_guide'        => "1. What Is [Dish]? (include 'locally known in Vietnamese as [Name]')\n"
				. "2. Why [Dish] Is Special\n"
				. "3. Best Places to Eat [Dish] in [City] (3-5 active spots + Comparison Table: Restaurant / Address / Price / Hours / Tourist-friendly)\n"
				. "4. Which Restaurant Is Best for Tourists? (English menu, payment, hygiene, spice level)\n"
				. "5. Map and How to Get There\n"
				. "6. What to Expect When You Eat [Dish]",
			'event_guide'       => "1. About [Event] and Its Meaning\n"
				. "2. When Is [Event] in [Year]? (distinguish official dates vs annual recurrence; note lunar calendar if applicable)\n"
				. "3. Where to Experience [Event]\n"
				. "4. Main Activities and Highlights\n"
				. "5. Costs and Best Time to Join (Pricing table if applicable)\n"
				. "6. Getting There, Safety and Etiquette",
			'weather_guide'     => "1. Understanding [Place] Weather\n"
				. "2. [Place] Weather by Month (12-month table: Month / Avg Temp °C-°F / Rainfall mm / Conditions / Suitability)\n"
				. "3. Best Time to Visit [Place]\n"
				. "4. [Place] Rainy Season\n"
				. "5. [Place] Weather in [Month]\n"
				. "6. What to Wear and Pack for [Place]\n"
				. "7. Things to Do in [Place] During the Rainy Season",
			'activities_guide'  => "1. Overview of [Place]\n"
				. "2. Top Attractions in [Place] (group H3 by area)\n"
				. "3. Outdoor Activities and Nature Experiences (include Best Activities by Season)\n"
				. "4. Local Culture, Food and Nightlife\n"
				. "5. Popular Tours and Experiences by Traveler Type\n"
				. "6. Costs, Tickets and Getting Around (Pricing/Logistics table)\n"
				. "7. Suggested Itineraries (1-3 days grouped logically by area)",
		);

		return $templates[ $blog_type ] ?? $templates['destination_guide'];
	}

	/**
	 * Step 1: Analyze live SERP (Google Search Grounding), Search Intent, Reader Needs, Gaps, E-E-A-T & Winning Outline.
	 */
	private static function analyze_serp_and_brief(
		string $focus_keyword,
		string $brand_name,
		string $domain_url,
		string $extra_notes,
		string $gemini_key,
		array $internal_links_ctx = array(),
		string $length = 'medium',
		string $detected_type = 'destination_guide'
	): array {
		$curr_month_year  = gmdate( 'F Y' );
		$outline_template = self::get_outline_template_for_type( $detected_type );
		$il_ctx_text      = ! empty( $internal_links_ctx )
			? "REAL SITE URLS (Website Relevance & Internal Linking — only pick from this list, NEVER invent URLs):\n- " . implode( "\n- ", $internal_links_ctx ) . "\n"
			: "REAL SITE URLS: None provided (return empty `internal_links` array).\n";

		$prompt = "You are an expert SEO Strategist following `.agents/skills/seo-brief-analyzer/SKILL.md` and `.agents/skills/blog-outlines/SKILL.md`.\n"
			. "Use Google Search to analyze the live SERP and international traveler search needs for the Focus Keyword below.\n\n"
			. "FOCUS KEYWORD: {$focus_keyword}\n"
			. "CLASSIFIED BLOG TYPE (FIXED): {$detected_type}\n"
			. "WEBSITE / BRAND: {$brand_name} ({$domain_url})\n"
			. "TARGET DEPTH: {$length}\n"
			. "CURRENT DATE: {$curr_month_year}\n"
			. ( '' !== $extra_notes ? "EDITORIAL NOTES: {$extra_notes}\n" : '' )
			. $il_ctx_text
			. "\nMANDATORY OUTLINE TEMPLATE FOR `{$detected_type}`:\n{$outline_template}\n"
			. "\nTASKS:\n"
			. "1. Keep `blog_type` as `{$detected_type}`.\n"
			. "2. Filter SERP competitors: ignore non-competitors (Wikipedia, Britannica, Tripadvisor, Yelp, Reddit, Quora, YouTube, Pinterest, Facebook, Instagram, TikTok, X, Google Maps, .gov, .edu, news aggregators). Analyze only real travel/tour/blog competitors.\n"
			. "3. `h1_suggestion` (ENGLISH): Compelling H1 containing the Focus Keyword naturally (NOT identical to SEO title).\n"
			. "4. `slug_suggestion` (ENGLISH): Short lowercase hyphenated URL slug containing Focus Keyword.\n"
			. "5. `target_word_count` (VIETNAMESE, e.g. `~1,500 - 1,800 từ (cạnh tranh Top SERP)`): Recommended word count based on SERP depth and `{$length}`.\n"
			. "6. `search_intent` (in VIETNAMESE): Ý định tìm kiếm thực tế (Informational/Commercial/Transactional/Mixed) và đối tượng khách quốc tế.\n"
			. "7. `serp_format` (in VIETNAMESE): Định dạng SERP được Google ưu tiên (VD: Hướng dẫn điểm đến chuyên sâu + Bảng Logistics/Chi phí + FAQ).\n"
			. "8. `reader_needs` (4-6 items in VIETNAMESE): Những gì khách du lịch quốc tế thực sự cần biết (di chuyển, thời điểm, chi phí USD/VND, lưu trú/ăn uống, lưu ý thực tế).\n"
			. "9. `serp_gaps` (3-4 items in VIETNAMESE): Phân tách rõ `[Topic Gap]`, `[Depth Gap]`, `[Quality Gap]` của các đối thủ Top SERP.\n"
			. "10. `information_gain` (in VIETNAMESE): Điểm khác biệt giá trị cao cụ thể (không nói chung chung 'chi tiết hơn' — nêu rõ bảng đối chiếu, dữ kiện cập nhật, kinh nghiệm thực tế hoặc góc nhìn phù hợp website).\n"
			. "11. `secondary_keywords` (5-8 terms in ENGLISH) and `semantic_terms` (6-10 terms in ENGLISH) for natural H2/H3 & body coverage (NO forced keyword density %).\n"
			. "12. `verified_facts` (4-6 items in VIETNAMESE): Dữ kiện thực tế xác minh từ Search (vị trí, khoảng cách, mùa đi, điểm tham quan; không bịa giá nếu không có nguồn).\n"
			. "13. `eeat_signals` (3-4 items in VIETNAMESE): Tín hiệu tin cậy cần có (nguồn chính thức, mốc cập nhật {$curr_month_year}, tuân thủ Who/How/Why không bịa trải nghiệm cá nhân, quy tắc sinh thái nếu là biển/đảo).\n"
			. "14. `internal_links`: 2-4 `{ \"url\": \"...\", \"anchor\": \"...\", \"reason\": \"...\" }` chosen STRICTLY from REAL SITE URLS above (or `[]` if none).\n"
			. "15. `winning_outline`: 5-7 structured H2 objects strictly following the MANDATORY OUTLINE TEMPLATE above. Each item MUST have:\n"
			. "    - `h2`: Numbered English H2 (`1. ...`)\n"
			. "    - `purpose_vi`: Short Vietnamese note on what to cover & Website Relevance\n"
			. "    - `format`: Content format in Vietnamese (e.g. `Đoạn GEO 40-65 từ + Đoạn ngắn`, `Bảng Logistics (Route/Distance/Time/Est. Cost USD)`, `H3 theo trải nghiệm + Danh sách`)\n"
			. "    - `keyword_note`: Vietnamese guidance on Focus/Secondary keyword placement\n"
			. "    - `fs_target`: boolean (`true` for Featured Snippet / GEO direct-answer sections)\n"
			. "16. `faq_topics`: 5 concise English FAQ questions addressing remaining traveler doubts not fully answered in the body.\n\n"
			. "Return ONLY valid JSON with these exact keys:\n"
			. "{\n"
			. "  \"blog_type\": \"{$detected_type}\",\n"
			. "  \"h1_suggestion\": \"...\",\n"
			. "  \"slug_suggestion\": \"...\",\n"
			. "  \"target_word_count\": \"...\",\n"
			. "  \"search_intent\": \"...\",\n"
			. "  \"serp_format\": \"...\",\n"
			. "  \"reader_needs\": [\"...\"],\n"
			. "  \"serp_gaps\": [\"[Topic Gap] ...\", \"[Depth Gap] ...\", \"[Quality Gap] ...\"],\n"
			. "  \"information_gain\": \"...\",\n"
			. "  \"secondary_keywords\": [\"...\"],\n"
			. "  \"semantic_terms\": [\"...\"],\n"
			. "  \"verified_facts\": [\"...\"],\n"
			. "  \"eeat_signals\": [\"...\"],\n"
			. "  \"internal_links\": [{\"url\": \"...\", \"anchor\": \"...\", \"reason\": \"...\"}],\n"
			. "  \"winning_outline\": [{\"h2\": \"1. ...\", \"purpose_vi\": \"...\", \"format\": \"...\", \"keyword_note\": \"...\", \"fs_target\": true}],\n"
			. "  \"faq_topics\": [\"...?\"]\n"
			. '}';

		$res = self::call_gemini_json( $prompt, $gemini_key, true, 0.3 );
		if ( is_wp_error( $res ) ) {
			// Fallback without search grounding if grounding endpoint rejects or times out.
			$res = self::call_gemini_json( $prompt, $gemini_key, false, 0.35 );
		}
		if ( is_wp_error( $res ) || ! is_array( $res['data'] ?? null ) ) {
			return array();
		}

		return $res['data'];
	}

	/**
	 * Normalize & validate Step 1 brief output (enforce allowed blog_type, Quick Facts keys, and anti-hallucination on internal URLs).
	 */
	private static function normalize_brief( array $raw, array $allowed_urls, string $forced_type = '' ): array {
		if ( empty( $raw ) ) {
			return array();
		}

		$quick_facts_map = array(
			'destination_guide' => array( 'Location', 'Best time to go', 'Duration', 'Est. cost', 'How to get there' ),
			'ticket_price'      => array( 'Location', 'Opening hours', 'Adult ticket (USD/VND)', 'Recommended duration', 'How to get there' ),
			'food_guide'        => array( 'Origin', 'Typical price', 'Best time to eat', 'Top area to try it', 'Dietary notes' ),
			'event_guide'       => array( 'Event name', 'Dates / Typical timing', 'Location', 'Cost to join', 'Best time to attend' ),
			'weather_guide'     => array( 'Climate type', 'Best months to visit', 'Rainy season', 'Temperature range (°C/°F)', 'Weather risks' ),
			'activities_guide'  => array( 'Location', 'Best time to go', 'Recommended stay', 'Est. daily budget', 'Getting around' ),
		);

		$blog_type = '' !== $forced_type ? sanitize_key( $forced_type ) : sanitize_key( (string) ( $raw['blog_type'] ?? 'destination_guide' ) );
		if ( ! isset( $quick_facts_map[ $blog_type ] ) ) {
			$blog_type = 'destination_guide';
		}

		$clean_str_list = static function ( $arr, int $limit = 10 ): array {
			if ( ! is_array( $arr ) ) {
				return array();
			}
			$out = array();
			foreach ( array_slice( $arr, 0, $limit ) as $v ) {
				$s = trim( sanitize_text_field( (string) $v ) );
				if ( '' !== $s ) {
					$out[] = $s;
				}
			}
			return $out;
		};

		$normalize_url_key = static function ( string $url ): string {
			$url = trim( $url );
			if ( '' === $url ) {
				return '';
			}
			$parts = wp_parse_url( $url );
			if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
				return untrailingslashit( strtolower( $url ) );
			}
			$host = preg_replace( '/^www\./i', '', strtolower( $parts['host'] ) );
			$path = isset( $parts['path'] ) ? untrailingslashit( $parts['path'] ) : '';
			$qry  = isset( $parts['query'] ) && '' !== $parts['query'] ? '?' . $parts['query'] : '';
			return $host . $path . $qry;
		};

		$allowed_lookup = array();
		foreach ( $allowed_urls as $au ) {
			$k = $normalize_url_key( (string) $au );
			if ( '' !== $k ) {
				$allowed_lookup[ $k ] = (string) $au;
			}
		}

		$internal_links = array();
		$seen_il        = array();
		if ( is_array( $raw['internal_links'] ?? null ) && ! empty( $allowed_lookup ) ) {
			foreach ( array_slice( $raw['internal_links'], 0, 5 ) as $il ) {
				if ( ! is_array( $il ) ) {
					continue;
				}
				$k = $normalize_url_key( (string) ( $il['url'] ?? '' ) );
				if ( '' !== $k && isset( $allowed_lookup[ $k ] ) && ! isset( $seen_il[ $k ] ) ) {
					$seen_il[ $k ]    = true;
					$internal_links[] = array(
						'url'    => esc_url_raw( $allowed_lookup[ $k ] ),
						'anchor' => sanitize_text_field( (string) ( $il['anchor'] ?? '' ) ),
						'reason' => sanitize_text_field( (string) ( $il['reason'] ?? '' ) ),
					);
				}
			}
		}

		$winning_outline = array();
		if ( is_array( $raw['winning_outline'] ?? null ) ) {
			foreach ( array_slice( $raw['winning_outline'], 0, 9 ) as $item ) {
				if ( is_array( $item ) ) {
					$h2 = trim( sanitize_text_field( (string) ( $item['h2'] ?? '' ) ) );
					if ( '' === $h2 ) {
						continue;
					}
					$winning_outline[] = array(
						'h2'           => $h2,
						'purpose_vi'   => sanitize_text_field( (string) ( $item['purpose_vi'] ?? '' ) ),
						'format'       => sanitize_text_field( (string) ( $item['format'] ?? '' ) ),
						'keyword_note' => sanitize_text_field( (string) ( $item['keyword_note'] ?? '' ) ),
						'fs_target'    => ! empty( $item['fs_target'] ),
					);
				} elseif ( is_string( $item ) && '' !== trim( $item ) ) {
					$winning_outline[] = trim( sanitize_text_field( $item ) );
				}
			}
		}

		return array(
			'blog_type'          => $blog_type,
			'quick_facts_keys'   => $quick_facts_map[ $blog_type ],
			'h1_suggestion'      => sanitize_text_field( (string) ( $raw['h1_suggestion'] ?? '' ) ),
			'slug_suggestion'    => sanitize_title( (string) ( $raw['slug_suggestion'] ?? '' ) ),
			'target_word_count'  => sanitize_text_field( (string) ( $raw['target_word_count'] ?? '' ) ),
			'search_intent'      => sanitize_text_field( (string) ( $raw['search_intent'] ?? '' ) ),
			'serp_format'        => sanitize_text_field( (string) ( $raw['serp_format'] ?? '' ) ),
			'reader_needs'       => $clean_str_list( $raw['reader_needs'] ?? array(), 8 ),
			'serp_gaps'          => $clean_str_list( $raw['serp_gaps'] ?? array(), 6 ),
			'information_gain'   => sanitize_text_field( (string) ( $raw['information_gain'] ?? '' ) ),
			'secondary_keywords' => $clean_str_list( $raw['secondary_keywords'] ?? array(), 10 ),
			'semantic_terms'     => $clean_str_list( $raw['semantic_terms'] ?? array(), 12 ),
			'verified_facts'     => $clean_str_list( $raw['verified_facts'] ?? array(), 8 ),
			'eeat_signals'       => $clean_str_list( $raw['eeat_signals'] ?? array(), 6 ),
			'internal_links'     => $internal_links,
			'winning_outline'    => $winning_outline,
			'faq_topics'         => $clean_str_list( $raw['faq_topics'] ?? array(), 5 ),
		);
	}

	/**
	 * Call Gemini API with automatic retry (2s) and fallback models, returning decoded JSON payload.
	 *
	 * @return array{data:array,model:string}|WP_Error
	 */
	private static function call_gemini_json(
		string $prompt,
		string $gemini_key,
		bool $use_search_grounding = false,
		float $temperature = 0.5
	) {
		$models_to_try = array(
			array( 'model' => 'gemini-3.5-flash-lite', 'wait' => 2 ),
			array( 'model' => 'gemini-3.5-flash-lite', 'wait' => 0 ),
			array( 'model' => 'gemini-2.5-flash', 'wait' => 0 ),
			array( 'model' => 'gemini-3-flash-preview', 'wait' => 0 ),
		);

		$last_err = '';
		foreach ( $models_to_try as $attempt ) {
			$model   = $attempt['model'];
			$payload = array(
				'contents'         => array( array( 'parts' => array( array( 'text' => $prompt ) ) ) ),
				'generationConfig' => array( 'temperature' => $temperature ),
			);
			if ( $use_search_grounding ) {
				$payload['tools'] = array( array( 'google_search' => new stdClass() ) );
			} else {
				$payload['generationConfig']['responseMimeType'] = 'application/json';
			}

			$endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent?key=' . rawurlencode( $gemini_key );
			$resp     = wp_remote_post(
				$endpoint,
				array(
					'timeout' => 55,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode( $payload ),
				)
			);

			if ( is_wp_error( $resp ) ) {
				$last_err = 'Lỗi kết nối Gemini API: ' . $resp->get_error_message();
				if ( $attempt['wait'] > 0 ) {
					sleep( $attempt['wait'] );
				}
				continue;
			}

			$code    = (int) wp_remote_retrieve_response_code( $resp );
			$decoded = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
			if ( 200 === $code && is_array( $decoded ) ) {
				$raw_txt = (string) ( $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '' );
				$parsed  = json_decode( $raw_txt, true );
				if ( ! is_array( $parsed ) && preg_match( '/\{.*\}/s', $raw_txt, $jm ) ) {
					$parsed = json_decode( $jm[0], true );
				}
				if ( is_array( $parsed ) ) {
					return array(
						'data'  => $parsed,
						'model' => $model,
					);
				}
				$last_err = 'Gemini trả về JSON không hợp lệ.';
				continue;
			}

			$msg      = $decoded['error']['message'] ?? "HTTP {$code}";
			$last_err = 'Gemini API trả về lỗi: ' . $msg;

			if ( in_array( $code, array( 400, 404, 429, 500, 502, 503, 504 ), true ) ) {
				if ( $attempt['wait'] > 0 ) {
					sleep( $attempt['wait'] );
				}
				continue;
			}

			return new WP_Error( 'swa_gemini_api', $last_err );
		}

		return new WP_Error( 'swa_gemini_api', '' !== $last_err ? $last_err : 'Gemini API đang quá tải. Vui lòng thử lại sau ít giây.' );
	}

	/**
	 * Assemble the 8-part blog structure with native Gutenberg Shortcode & Rank Math FAQ Block (titleWrapper: p).
	 */
	private static function assemble_gutenberg_content( array $parsed ): string {
		if ( empty( $parsed['main_sections_html'] ) && ! empty( $parsed['content_html'] ) ) {
			return wp_kses_post( (string) $parsed['content_html'] );
		}

		$blocks = array();

		// 1. Overview (3 direct sentences).
		$overview = trim( wp_kses_post( (string) ( $parsed['overview_html'] ?? '' ) ) );
		if ( '' !== $overview ) {
			$blocks[] = $overview;
		}

		// 2. Table of Contents Shortcode block.
		$blocks[] = "<!-- wp:shortcode -->\n[vm_table_of_content]\n<!-- /wp:shortcode -->";

		// 3 & 4. Quick Facts (<h4> + <ul><li>).
		$facts = is_array( $parsed['quick_facts'] ?? null ) ? array_filter( array_map( 'sanitize_text_field', $parsed['quick_facts'] ) ) : array();
		if ( ! empty( $facts ) ) {
			$blocks[] = "<!-- wp:heading {\"level\":4} -->\n<h4 class=\"wp-block-heading\">Quick Facts</h4>\n<!-- /wp:heading -->";
			$li_html  = implode( "\n", array_map( static fn( $f ) => '<li>' . esc_html( $f ) . '</li>', $facts ) );
			$blocks[] = "<!-- wp:list -->\n<ul class=\"wp-block-list\">\n{$li_html}\n</ul>\n<!-- /wp:list -->";
		}

		// 5. Main numbered content sections.
		$main_html = trim( wp_kses_post( (string) ( $parsed['main_sections_html'] ?? '' ) ) );
		$next_num  = 1;
		if ( '' !== $main_html ) {
			$blocks[] = $main_html;
			if ( preg_match_all( '/<h2[^>]*>\s*(\d+)\s*[\.\):\-]/i', $main_html, $hm ) && ! empty( $hm[1] ) ) {
				$nums     = array_map( 'intval', $hm[1] );
				$next_num = max( $nums ) + 1;
			} else {
				$h2_count = preg_match_all( '/<h2[^>]*>/i', $main_html );
				$next_num = ( $h2_count ? (int) $h2_count : 0 ) + 1;
			}
		}

		// 6 & 7. Numbered H2 Frequently Asked Questions + Rank Math FAQ Block (5 questions, titleWrapper: p).
		$faq_items = is_array( $parsed['faq_items'] ?? null ) ? array_slice( $parsed['faq_items'], 0, 5 ) : array();
		if ( ! empty( $faq_items ) ) {
			$faq_heading = $next_num . '. Frequently Asked Questions';
			++$next_num;
			$blocks[] = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html( $faq_heading ) . "</h2>\n<!-- /wp:heading -->";

			$rm_questions = array();
			$rm_items_html = '';
			foreach ( $faq_items as $idx => $fq ) {
				$q_txt = trim( sanitize_text_field( (string) ( $fq['question'] ?? '' ) ) );
				$a_txt = trim( wp_kses_post( (string) ( $fq['answer'] ?? '' ) ) );
				if ( '' === $q_txt || '' === $a_txt ) {
					continue;
				}
				$qid            = 'faq-question-' . substr( md5( $q_txt . '|' . $idx ), 0, 12 );
				$rm_questions[] = array(
					'id'      => $qid,
					'title'   => $q_txt,
					'content' => $a_txt,
					'visible' => true,
				);
				$rm_items_html .= '<div class="rank-math-faq-item"><p class="rank-math-question">' . esc_html( $q_txt ) . '</p><div class="rank-math-answer">' . $a_txt . '</div></div>';
			}

			if ( ! empty( $rm_questions ) ) {
				$rm_attrs = wp_json_encode(
					array(
						'titleWrapper' => 'p',
						'questions'    => $rm_questions,
					),
					JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
				);
				$blocks[] = "<!-- wp:rank-math/faq-block {$rm_attrs} -->\n<div class=\"wp-block-rank-math-faq-block\">{$rm_items_html}</div>\n<!-- /wp:rank-math/faq-block -->";
			}
		}

		// 8. Numbered Conclusion.
		$conclusion = trim( wp_kses_post( (string) ( $parsed['conclusion_html'] ?? '' ) ) );
		if ( '' !== $conclusion ) {
			$conc_heading = $next_num . '. Conclusion';
			$blocks[]     = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html( $conc_heading ) . "</h2>\n<!-- /wp:heading -->";
			$blocks[]     = $conclusion;
		}

		return implode( "\n\n", $blocks );
	}

	/**
	 * Publish or save draft post to the target WordPress site (local or external via Bridge / WP REST API).
	 *
	 * @param int   $site_id Target tracked site ID.
	 * @param array $payload Post data.
	 * @return array|WP_Error
	 */
	public static function publish_post( int $site_id, array $payload ) {
		$title        = trim( sanitize_text_field( (string) ( $payload['title'] ?? '' ) ) );
		$content_html = (string) ( $payload['content_html'] ?? '' );
		$slug         = sanitize_title( (string) ( $payload['slug'] ?? $title ) );
		$excerpt      = sanitize_textarea_field( (string) ( $payload['excerpt'] ?? '' ) );
		$status       = ( 'publish' === ( $payload['status'] ?? 'draft' ) ) ? 'publish' : 'draft';
		$focus_kw     = trim( sanitize_text_field( (string) ( $payload['focus_keyword'] ?? '' ) ) );
		$seo_title    = trim( sanitize_text_field( (string) ( $payload['seo_title'] ?? '' ) ) );
		$meta_desc    = trim( sanitize_text_field( (string) ( $payload['meta_description'] ?? '' ) ) );

		if ( '' === $title || '' === trim( wp_strip_all_tags( $content_html ) ) ) {
			return new WP_Error( 'swa_empty_post', 'Tiêu đề và nội dung bài viết không được để trống.' );
		}

		$domain_url = $site_id > 0 ? untrailingslashit( (string) get_post_meta( $site_id, '_swa_domain_url', true ) ) : untrailingslashit( home_url() );
		$target_h   = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( $domain_url, PHP_URL_HOST ) ) );
		$local_h    = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );

		// 1. Local WordPress site: insert directly via wp_insert_post + Rank Math / Yoast post_meta.
		if ( $site_id <= 0 || '' === $target_h || $target_h === $local_h ) {
			$post_id = wp_insert_post(
				array(
					'post_type'    => 'post',
					'post_status'  => $status,
					'post_title'   => $title,
					'post_name'    => $slug,
					'post_content' => $content_html,
					'post_excerpt' => $excerpt,
				),
				true
			);

			if ( is_wp_error( $post_id ) ) {
				return $post_id;
			}

			self::save_seo_meta_local( (int) $post_id, $focus_kw, $seo_title, $meta_desc );

			return array(
				'mode'      => 'local',
				'post_id'   => (int) $post_id,
				'status'    => $status,
				'view_url'  => get_permalink( (int) $post_id ),
				'edit_url'  => get_edit_post_link( (int) $post_id, 'raw' ),
				'seo_saved' => true,
				'message'   => ( 'publish' === $status ? 'Đã đăng bài lên WordPress nội bộ' : 'Đã lưu bản nháp trên WordPress nội bộ' ) . ' (đã điền sẵn Rank Math / Yoast).',
			);
		}

		// 2. External WordPress site: require WP-Admin user + Application Password.
		$wp_user = trim( (string) get_post_meta( $site_id, '_swa_wp_user', true ) );
		$wp_pass = trim( (string) get_post_meta( $site_id, '_swa_wp_app_pass', true ) );
		if ( '' === $wp_user || '' === $wp_pass ) {
			return new WP_Error(
				'swa_missing_wp_auth',
				'Domain này chưa cấu hình WP-Admin Username & Application Password. Vui lòng vào Quản lý Domain -> Sửa domain để nhập thông tin kết nối.'
			);
		}

		$auth_header = 'Basic ' . base64_encode( $wp_user . ':' . $wp_pass );

		// 2a. Try SWA Bridge v1.2.0+ endpoint first (supports Rank Math & Yoast meta directly).
		$bridge_ep   = $domain_url . '/wp-json/swa-bridge/v1/publish-post';
		$bridge_resp = wp_remote_post(
			$bridge_ep,
			array(
				'timeout'   => 25,
				'sslverify' => false,
				'headers'   => array(
					'Authorization' => $auth_header,
					'Content-Type'  => 'application/json',
				),
				'body'      => wp_json_encode(
					array(
						'title'            => $title,
						'slug'             => $slug,
						'content'          => $content_html,
						'excerpt'          => $excerpt,
						'status'           => $status,
						'focus_keyword'    => $focus_kw,
						'seo_title'        => $seo_title,
						'meta_description' => $meta_desc,
					)
				),
			)
		);

		if ( ! is_wp_error( $bridge_resp ) && in_array( (int) wp_remote_retrieve_response_code( $bridge_resp ), array( 200, 201 ), true ) ) {
			$bdata = json_decode( (string) wp_remote_retrieve_body( $bridge_resp ), true );
			if ( is_array( $bdata ) && ! empty( $bdata['post_id'] ) ) {
				return array(
					'mode'      => 'bridge',
					'post_id'   => (int) $bdata['post_id'],
					'status'    => $status,
					'view_url'  => (string) ( $bdata['view_url'] ?? '' ),
					'edit_url'  => (string) ( $bdata['edit_url'] ?? '' ),
					'seo_saved' => true,
					'message'   => ( 'publish' === $status ? 'Đã đăng bài lên ' : 'Đã lưu bản nháp trên ' ) . $target_h . ' qua SWA Bridge (đã lưu đủ Rank Math / Yoast).',
				);
			}
		}

		// 2b. Fallback to standard WP REST API (/wp-json/wp/v2/posts).
		$rest_ep   = $domain_url . '/wp-json/wp/v2/posts';
		$rest_resp = wp_remote_post(
			$rest_ep,
			array(
				'timeout'   => 25,
				'sslverify' => false,
				'headers'   => array(
					'Authorization' => $auth_header,
					'Content-Type'  => 'application/json',
				),
				'body'      => wp_json_encode(
					array(
						'title'   => $title,
						'slug'    => $slug,
						'content' => $content_html,
						'excerpt' => $excerpt,
						'status'  => $status,
					)
				),
			)
		);

		if ( is_wp_error( $rest_resp ) ) {
			return new WP_Error( 'swa_rest_err', 'Không thể kết nối tới ' . $target_h . ': ' . $rest_resp->get_error_message() );
		}

		$rcode = (int) wp_remote_retrieve_response_code( $rest_resp );
		$rdata = json_decode( (string) wp_remote_retrieve_body( $rest_resp ), true );
		if ( ! in_array( $rcode, array( 200, 201 ), true ) || empty( $rdata['id'] ) ) {
			$rmsg = $rdata['message'] ?? "HTTP {$rcode}";
			return new WP_Error( 'swa_rest_fail', 'Đăng bài thất bại trên ' . $target_h . ': ' . $rmsg );
		}

		$pid = (int) $rdata['id'];
		return array(
			'mode'      => 'wp_rest',
			'post_id'   => $pid,
			'status'    => $status,
			'view_url'  => (string) ( $rdata['link'] ?? '' ),
			'edit_url'  => $domain_url . '/wp-admin/post.php?post=' . $pid . '&action=edit',
			'seo_saved' => false,
			'message'   => ( 'publish' === $status ? 'Đã đăng bài lên ' : 'Đã lưu nháp trên ' ) . $target_h . ' qua WP REST API (cần cập nhật SWA Bridge v1.2.0 trên site đích để tự điền Rank Math/Yoast).',
		);
	}

	/**
	 * Check whether a post/URL targeting the given Focus Keyword already exists on the domain.
	 *
	 * @return array{url:string,title:string,source:string}|null
	 */
	public static function find_existing_post_by_keyword( int $site_id, string $focus_keyword ): ?array {
		$target_kw   = mb_strtolower( trim( $focus_keyword ) );
		$target_slug = sanitize_title( $focus_keyword );
		if ( '' === $target_kw ) {
			return null;
		}

		// 1. Check tracked site links (synced from WP-Admin Focus Keywords & URLs).
		if ( $site_id > 0 ) {
			$links = SWA_DB::get_site_links( $site_id );
			foreach ( $links as $lk ) {
				$lk_arr  = is_object( $lk ) ? get_object_vars( $lk ) : (array) $lk;
				$url     = (string) ( $lk_arr['url'] ?? '' );
				$raw_kw  = (string) ( $lk_arr['primary_keyword'] ?? '' );
				$path    = trim( (string) ( $lk_arr['path'] ?? '' ), '/' );
				$parts   = array_filter( array_map( static fn( $s ) => mb_strtolower( trim( $s ) ), explode( ',', $raw_kw ) ) );

				if ( in_array( $target_kw, $parts, true ) ) {
					return array(
						'url'    => $url,
						'title'  => '' !== $raw_kw ? "Focus KW: {$raw_kw}" : $url,
						'source' => 'swa_links_kw',
					);
				}
				if ( '' !== $target_slug && '' !== $path && ( $path === $target_slug || str_ends_with( $path, '/' . $target_slug ) ) ) {
					return array(
						'url'    => $url,
						'title'  => '/' . $path,
						'source' => 'swa_links_slug',
					);
				}
			}
		}

		$domain_url = $site_id > 0 ? untrailingslashit( (string) get_post_meta( $site_id, '_swa_domain_url', true ) ) : untrailingslashit( home_url() );
		$target_h   = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( $domain_url, PHP_URL_HOST ) ) );
		$local_h    = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );

		// 2. Local WordPress database check (publish, draft, pending).
		if ( $site_id <= 0 || '' === $target_h || $target_h === $local_h ) {
			global $wpdb;
			$like = '%' . $wpdb->esc_like( $target_kw ) . '%';
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.ID, p.post_title, p.post_name, pm.meta_value
					 FROM {$wpdb->posts} p
					 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
					 WHERE p.post_type IN ('post','page')
					   AND p.post_status IN ('publish','draft','pending','future')
					   AND pm.meta_key IN ('rank_math_focus_keyword','_yoast_wpseo_focuskw')
					   AND LOWER(pm.meta_value) LIKE %s
					 LIMIT 20",
					$like
				),
				ARRAY_A
			);
			foreach ( is_array( $rows ) ? $rows : array() as $r ) {
				$parts = array_filter( array_map( static fn( $s ) => mb_strtolower( trim( $s ) ), explode( ',', (string) $r['meta_value'] ) ) );
				if ( in_array( $target_kw, $parts, true ) ) {
					return array(
						'url'    => get_permalink( (int) $r['ID'] ) ?: get_edit_post_link( (int) $r['ID'], 'raw' ),
						'title'  => (string) $r['post_title'],
						'source' => 'local_wp',
					);
				}
			}
			if ( '' !== $target_slug ) {
				$by_slug = get_page_by_path( $target_slug, OBJECT, array( 'post', 'page' ) );
				if ( $by_slug && in_array( $by_slug->post_status, array( 'publish', 'draft', 'pending', 'future' ), true ) ) {
					return array(
						'url'    => get_permalink( $by_slug->ID ) ?: get_edit_post_link( $by_slug->ID, 'raw' ),
						'title'  => $by_slug->post_title,
						'source' => 'local_slug',
					);
				}
			}
			return null;
		}

		// 3. External WordPress site quick slug check via WP REST API.
		if ( '' !== $target_slug && '' !== $domain_url ) {
			$wp_user = trim( (string) get_post_meta( $site_id, '_swa_wp_user', true ) );
			$wp_pass = trim( (string) get_post_meta( $site_id, '_swa_wp_app_pass', true ) );
			$headers = ( '' !== $wp_user && '' !== $wp_pass )
				? array( 'Authorization' => 'Basic ' . base64_encode( $wp_user . ':' . $wp_pass ) )
				: array();
			$resp    = wp_remote_get(
				$domain_url . '/wp-json/wp/v2/posts?slug=' . rawurlencode( $target_slug ) . '&_fields=id,link,title',
				array(
					'timeout'   => 6,
					'sslverify' => false,
					'headers'   => $headers,
				)
			);
			if ( ! is_wp_error( $resp ) && 200 === (int) wp_remote_retrieve_response_code( $resp ) ) {
				$items = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
				if ( is_array( $items ) && ! empty( $items[0]['link'] ) ) {
					return array(
						'url'    => (string) $items[0]['link'],
						'title'  => wp_strip_all_tags( (string) ( $items[0]['title']['rendered'] ?? $items[0]['link'] ) ),
						'source' => 'remote_rest_slug',
					);
				}
			}
		}

		return null;
	}

	/**
	 * Persist Rank Math & Yoast SEO metadata on a local post.
	 */
	private static function save_seo_meta_local( int $post_id, string $focus_kw, string $seo_title, string $meta_desc ): void {
		if ( '' !== $focus_kw ) {
			update_post_meta( $post_id, 'rank_math_focus_keyword', $focus_kw );
			update_post_meta( $post_id, '_yoast_wpseo_focuskw', $focus_kw );
		}
		if ( '' !== $seo_title ) {
			update_post_meta( $post_id, 'rank_math_title', $seo_title );
			update_post_meta( $post_id, '_yoast_wpseo_title', $seo_title );
		}
		if ( '' !== $meta_desc ) {
			update_post_meta( $post_id, 'rank_math_description', $meta_desc );
			update_post_meta( $post_id, '_yoast_wpseo_metadesc', $meta_desc );
		}
	}
}
