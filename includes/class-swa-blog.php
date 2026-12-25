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

		// STEP 1: Use explicitly selected blog_type if provided, otherwise run deterministic classification + Live SERP & Search Intent Analysis.
		$allowed_types = array( 'destination_guide', 'ticket_price', 'food_guide', 'event_guide', 'weather_guide', 'activities_guide', 'cruise_port_guide', 'transportation_guide', 'marine_activities_guide' );
		$forced_type   = sanitize_key( (string) ( $options['blog_type'] ?? '' ) );
		$detected_type = ( '' !== $forced_type && in_array( $forced_type, $allowed_types, true ) )
			? $forced_type
			: self::classify_blog_type( $focus_keyword, $extra_notes );

		$is_deep_multi_h3 = in_array( $detected_type, array( 'destination_guide', 'ticket_price', 'event_guide', 'transportation_guide', 'cruise_port_guide', 'activities_guide', 'marine_activities_guide' ), true );
		$word_target      = $is_deep_multi_h3 ? '1800-2400 words' : '1300-1600 words';
		if ( 'short' === $length ) {
			$word_target = $is_deep_multi_h3 ? '1000-1300 words' : '750-950 words';
		} elseif ( 'long' === $length ) {
			$word_target = $is_deep_multi_h3 ? '2400-3000 words' : '1900-2300 words';
		}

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
				. ( ! empty( $brief['overview_direct_answer'] ) ? '- AI-Overview Direct Answer Target (use as foundation for overview_html): ' . $brief['overview_direct_answer'] . "\n" : '' )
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

		$is_transport_guide = 'transportation_guide' === ( $brief['blog_type'] ?? $detected_type );
		$is_marine_guide    = 'marine_activities_guide' === ( $brief['blog_type'] ?? $detected_type );
		$transport_rules    = $is_transport_guide
			? "\nTRANSPORTATION GUIDE QUALITY & GEO RULES (from lib/claude-seo & lib/.agents/skills):\n"
			. "- Self-contained 40-65 word GEO answer block at the start of H2 Sections 1, 2, and 3 (distance, travel time, operating modes, cost unit/scope).\n"
			. "- Follow every Comparison Table (Section 2 & Section 3) with a concise 1-2 sentence `Bottom line:` verdict and include `as of {$curr_month_year}` on fares/schedules.\n"
			. "- ZERO fact contradictions or scope drift (`fact_contradictions = 0`): distance, pure transit vs door-to-door time, per-person vs per-vehicle cost, and operating modes MUST match 100% across Quick Facts, Overview, Tables, Body, Itineraries, FAQ, and Conclusion.\n"
			. "- Ground E-E-A-T in real operational details (pickup/drop-off points, luggage limits, transfer legs, terrain/weather) without fabricating first-person anecdotes; link 2-4 real site URLs (destination guides, private transfers, or en-route stops/tours) using descriptive anchor text.\n"
			: '';
		$is_destination_guide = ( 'destination_guide' === ( $brief['blog_type'] ?? $detected_type ) );
		$destination_rules    = $is_destination_guide
			? "DESTINATION GUIDE SPECIAL RULES (2.1):\n"
			. "- Match the Focus Keyword's true Search Intent (primarily Informational + Visit Planning; only weave in Commercial/Transactional tour mentions where the site actually offers relevant services — do NOT turn every destination guide into a hard tour sales pitch).\n"
			. "- Self-contained 40-65 word GEO direct-answer openers MUST start H2 1 (`What Is...`), H2 2 (`What to See and Do...`), and H2 3 (`Best Time to Visit...`).\n"
			. "- In H2 1, clearly establish historical, cultural, or natural context (and significance of any UNESCO/heritage status if applicable).\n"
			. "- In H2 4 (`How to Get to...`), MUST include the Comparison Table: `Transport Option | Travel Time | Estimated Cost | Convenience | Best For` (with `as of {$curr_month_year}` and pros/cons by budget, comfort & flexibility).\n"
			. "- In H2 5 (`Entrance Fee, Opening Hours and Visitor Information`), adapt naturally if the site is free or has no fixed opening hours instead of inventing ticket tiers.\n"
			. "- ZERO fact contradictions (`fact_contradictions = 0`) across Quick Facts, Overview, Tables, Body, FAQ, and Conclusion.\n"
			: '';
		$is_ticket_price = ( 'ticket_price' === ( $brief['blog_type'] ?? $detected_type ) );
		$ticket_rules    = $is_ticket_price
			? "TICKET PRICE GUIDE SPECIAL RULES (2.2):\n"
			. "- H2 1 (`How Much Is... Ticket?`) MUST open with a direct answer on ticket price and include the Pricing Table: `Ticket Type | Price | Eligibility / Conditions` (only real existing visitor tiers; state currency, adult vs child distinction, and `as of {$curr_month_year}`).\n"
			. "- H2 2 (`What Ticket Types Are Available?`) and H2 3 (`What Is Included in the Ticket Price?`) MUST open with concise 40-65 word self-contained GEO answers; H2 3 should include `Included | Not Included` table with verified benefits only.\n"
			. "- Never mix base admission price with combo/buffet prices; clearly distinguish official, agency, promotional, and reference prices; mark unverified prices as needs confirmation rather than guessing.\n"
			. "- Do NOT assume senior/local resident discounts exist unless verified; skip inapplicable H2s naturally rather than padding.\n"
			. "- ZERO fact contradictions (`fact_contradictions = 0`): prices, currency, eligibility, inclusions, and validity MUST match 100% across Quick Facts, Overview, Tables, Body, FAQ, and Conclusion.\n"
			: '';
		$is_event_guide = ( 'event_guide' === ( $brief['blog_type'] ?? $detected_type ) );
		$event_rules    = $is_event_guide
			? "EVENT GUIDE SPECIAL RULES (2.4):\n"
			. "- Self-contained 40-65 word GEO direct-answer openers MUST start H2 1 (`What Is...`), H2 2 (`What to Expect...`), and H2 3 (`Schedule, Location and Duration`).\n"
			. "- Clearly establish event/show name, organizer/operator, venue, and what attendees actually experience (NO fabricated first-person reviews or unverified testimonials).\n"
			. "- In H2 4 (`Ticket Price and Booking Guide`), MUST include Comparison Table: `Ticket Type | Adult Price | Child Price | Included Benefits` (with `as of {$curr_month_year}`; adapt cleanly if the event is free/public-access).\n"
			. "- Avoid Keyword Cannibalization with dedicated ticket-price or booking pages if the site already has one (link to it naturally as an internal link instead).\n"
			. "- ZERO fact contradictions (`fact_contradictions = 0`): schedule, dates, duration, ticket prices, and benefits MUST match 100% across Quick Facts, Overview, Tables, Body, FAQ, and Conclusion.\n"
			: '';
		$marine_rules       = $is_marine_guide
			? "\nMARINE & OCEAN ACTIVITIES QUALITY, GEO & ECO RULES (from lib/claude-seo & lib/.agents/skills):\n"
			. "- Self-contained 40-65 word GEO answer block at the start of H2 Sections 1, 2, 3, 5, and 6 (activity overview, top spots, best season/visibility, tour price scope, beginner suitability).\n"
			. "- Follow every Comparison/Pricing Table (Section 2 Spot Table & Section 5 Pricing Table) with a concise 1-2 sentence `Bottom line:` verdict and include `as of {$curr_month_year}` on tour prices, marine park fees, and schedules.\n"
			. "- ZERO fact contradictions or scope drift (`fact_contradictions = 0`): spot names, best months/sea conditions, pure in-water duration vs total door-to-door tour duration, per-person vs per-boat/charter pricing, age/swimming requirements, and inclusions/exclusions MUST match 100% across Quick Facts, Overview, Tables, Body, FAQ, and Conclusion.\n"
			. "- Ground E-E-A-T in real operational details (sea/visibility conditions, briefing & safety gear, boat departure piers, marine conservation fees, weather reschedule/refund rules) without fabricating first-person anecdotes; link 2-4 real site URLs (destination guides, island/marine tours, or pier/port transfers) using descriptive anchor text.\n"
			. "- STRICT ECO-MARINE COMPLIANCE: Explicitly state NO fish feeding, NO touching or standing on coral reefs, recommend reef-safe sunscreen, and zero plastic litter.\n"
			: '';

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
			. "1. `seo_title` and `title` (Post Title / H1) MUST be IDENTICAL (exact same string): 50-60 characters, Title Case, Focus Keyword in the first half, max 1 separator (`:` or `-`), use `and` instead of `&`, NO `—` or `–`, NO emojis/quotes, NO specific prices, and only include year ({$curr_year}) for ticket_price or year-sensitive guides.\n"
			. "2. `meta_description` MUST be 120-155 characters (1-2 concise sentences), MUST contain the EXACT contiguous phrase `{$focus_keyword}` (case-insensitive; NEVER reorder, split, or paraphrase words inside `{$focus_keyword}` so Rank Math always detects it), active voice, NO quotes, NO unverified superlatives (`best`, `cheapest`, `#1`, `must-visit`, `ultimate` unless in Focus Keyword), MUST NOT open by repeating `seo_title` verbatim, and MUST NOT end with stock CTAs like 'Try it free now' or 'Learn more now'.\n"
			. "3. Put Focus Keyword naturally in `title` (H1), `slug`, the VERY FIRST SENTENCE of `overview_html`, and 1-2 `<h2>` headings; use secondary & semantic keywords naturally across the rest (NO forced keyword stuffing). Whenever the exact Focus Keyword appears in body paragraphs (`<p>` or `<li>` inside `overview_html`, `main_sections_html`, or `conclusion_html`), wrap it in `<b>...</b>` tags (do NOT wrap inside `<h2>`/`<h3>`/`<h4>` headings or `<a>` links).\n"
			. "4. `overview_html` (CRITICAL FOR AI OVERVIEW & SEARCH INTENT — ALL BLOG TYPES): MUST be a single `<p>...</p>` of EXACTLY 3 concise sentences (~40-65 words total) that goes straight to the point with ZERO generic throat-clearing or fluff. Sentence 1 MUST open directly on the Focus Keyword (place it in the opening clause/first words) and immediately deliver the direct, self-contained answer to the reader's primary Search Intent (core definition, verdict, price, route, or timing). Sentence 2 MUST provide the key concrete facts from EXTRA BRIEF / NOTES and Verified Facts (location, distance, duration, cost, or main options). Sentence 3 MUST give actionable traveler guidance or decision criteria (who it suits, best timing/choice, or essential practical tip). If the brief's `overview_direct_answer` does not open directly on `{$focus_keyword}`, rewrite it so it does. FORBIDDEN in `overview_html`: scene-setting openers ('In today's...', 'Have you ever...', 'If you are planning...', 'Whether you are...', 'Welcome to...', 'Vietnam is known for...', 'When visiting...', 'Are you looking for...').\n"
			. "5. `quick_facts`: Array of 5 short factual bullet strings matching the Quick Facts Required Keys above (e.g. `Location: ...`, `Best time to go: ...`).\n"
			. "6. `main_sections_html`: Main body following the Winning Outline above with numbered `<h2>` headings (`<h2>1. ...</h2>`, `<h2>2. ...</h2>`, etc.) and hierarchically numbered `<h3>` subheadings inside each section N (`<h3>N.1 ...</h3>`, `<h3>N.2 ...</h3>`, e.g., inside `<h2>2. ...</h2>` use `<h3>2.1 ...</h3>`, `<h3>2.2 ...</h3>`). CRITICAL HEADING RULE: Only use `<h3>` when an `<h2>` section has 2 or more sub-topics; if an `<h2>` section has only 1 sub-topic, merge that content directly under the `<h2>` and NEVER output a lone `<h3>N.1`! Include a 40-65 word direct GEO summary answer at the start of key `<h2>` sections, smooth transitions between sections, short mobile-friendly `<p>` (3-4 lines), `<ul><li>`, at least 1 `<table>` for Logistics/Pricing/Comparison where helpful (for Destination Guide, place a Logistics table in Section 2), and 2-4 real internal links. Do NOT include `<h1>`, Quick Facts, FAQ, or Conclusion inside `main_sections_html`.\n"
			. "6b. H3 DEPTH & PRACTICAL STORYTELLING (NO 1-SENTENCE STUBS): Every `<h3>` subsection MUST be 90-140 words (2-3 focused paragraphs, or 1 concise narrative paragraph + 2-3 concrete bullet tips). NEVER write generic 1-sentence descriptions like 'offers a perfect spot to stretch your legs'. For every stop, route, or transport mode, include: (i) real situational context on arrival (exact drop-off/parking logistics, terrain/stairs/elevator access, luggage handling with the driver, morning mist vs midday glare); (ii) expert local insight & trade-offs (realistic stop duration, best timing, who it suits, and WHEN TO SKIP IT if tight on time or in bad weather); (iii) vivid, grounded sensory details without fabricating first-person stories ('I/we') or unverified prices.\n"
			. "7. ANTI-AI WRITING RULES (Wikipedia WP:AISIGNS): Write like a grounded human travel editor. STRICTLY FORBIDDEN: (a) inflated symbolism ('stands as a testament', 'pivotal moment', 'rich cultural heritage', 'enduring legacy', 'beacon of', 'plays a vital role'); (b) AI buzzwords ('delve', 'intricate', 'tapestry', 'underscore', 'landscape', 'foster', 'enhance', 'crucial', 'vibrant', 'bustling', 'nestled', 'embark', 'unveil'); (c) trailing '-ing' participial tack-ons ('...thereby highlighting...', '...ensuring an unforgettable experience'); (d) negative parallelisms ('It's not just X; it's Y', 'not merely'); (e) mechanical Rule-of-Three adjective triplets; (f) clichés ('In today's fast-paced world', 'Look no further', 'In conclusion') and `—`/`–` (always use `-`). Vary paragraph lengths naturally, follow eco-friendly rules (never suggest fish feeding or touching/standing on coral), and never fabricate first-person anecdotes ('I tried', 'we visited') or unverified prices/hours.\n"
			. "8. `faq_items`: Array of EXACTLY 5 relevant `{ \"question\": \"...?\", \"answer\": \"...\" }` objects addressing remaining reader doubts" . ( ( $is_transport_guide || $is_marine_guide || $is_destination_guide || $is_event_guide || $is_ticket_price ) ? ' (concise direct answers ~30-60 words that do NOT repeat H2 sections verbatim and match Quick Facts & main pricing table 100%)' : '' ) . ".\n"
			. "9. `conclusion_html`: Concise `<p>...</p>` wrap-up for the Conclusion section" . ( 'cruise_port_guide' === ( $brief['blog_type'] ?? $detected_type ) ? " (summarize main destinations/excursions, reinforce choosing itinerary by port time & return-to-ship buffer, and include a relevant CTA to explore available shore excursions or private tours)" : ( $is_transport_guide ? " (summarize main transportation options, recommend best choice by budget/comfort/convenience/sightseeing, reinforce route/transfer/time tips, include a relevant CTA for verified transport/private car/sightseeing transfers, and introduce NO new unverified facts)" : ( $is_marine_guide ? " (summarize the main marine experience, ideal traveler profile, seasonal/safety takeaway, related tours/activities, end with a natural CTA matching actual site services, and introduce NO new unverified facts)" : ( $is_destination_guide ? " (summarize key highlights & value, reinforce why it is worth visiting & who it suits, suggest itinerary pairing if relevant, include a natural CTA to actual site tours/services, and introduce NO new unverified facts)" : ( $is_event_guide ? " (summarize event highlights, reinforce why it is worth attending & who it suits, suggest pairing with a travel itinerary if relevant, include a natural CTA to actual site booking/service pages, and introduce NO new unverified facts)" : ( $is_ticket_price ? " (summarize ticket prices & key options, remind readers what to check before buying, and link naturally to actual site booking/guide pages without adding new unverified facts)" : '' ) ) ) ) ) ) . ".\n"
			. $destination_rules
			. $ticket_rules
			. $event_rules
			. $transport_rules
			. $marine_rules
			. "10. Output ONLY valid JSON with these exact keys:\n"
			. "{\n"
			. "  \"title\": \"Article H1 title\",\n"
			. "  \"seo_title\": \"SEO Title 50-60 chars\",\n"
			. "  \"meta_description\": \"Meta description 120-155 chars\",\n"
			. "  \"slug\": \"url-friendly-slug\",\n"
			. "  \"excerpt\": \"2-sentence post excerpt\",\n"
			. "  \"overview_html\": \"<p>Focus Keyword + direct AI-Overview answer in 3 concise sentences...</p>\",\n"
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

		if ( '' === trim( wp_strip_all_tags( (string) ( $parsed['overview_html'] ?? '' ) ) ) && ! empty( $brief['overview_direct_answer'] ) ) {
			$parsed['overview_html'] = '<p>' . esc_html( $brief['overview_direct_answer'] ) . '</p>';
		}

		$final_title = sanitize_text_field( (string) ( '' !== trim( (string) ( $parsed['seo_title'] ?? '' ) ) ? $parsed['seo_title'] : $parsed['title'] ) );
		$parsed['title']     = $final_title;
		$parsed['seo_title'] = $final_title;

		$assembled_html = self::assemble_gutenberg_content( $parsed, $focus_keyword );

		$final_meta_desc = self::ensure_focus_keyword_in_meta_desc(
			sanitize_text_field( (string) ( $parsed['meta_description'] ?? '' ) ),
			$focus_keyword
		);

		return array(
			'focus_keyword'    => $focus_keyword,
			'model_used'       => $used_model,
			'brief'            => $brief,
			'title'            => $final_title,
			'seo_title'        => $final_title,
			'meta_description' => $final_meta_desc,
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
					'ticket_price'            => array( 'ticket_price', 'ticket price', 'giá vé' ),
					'event_guide'             => array( 'event_guide', 'event guide', 'lễ hội', 'sự kiện' ),
					'food_guide'              => array( 'food_guide', 'food guide', 'ẩm thực', 'món ăn' ),
					'marine_activities_guide' => array( 'marine_activities_guide', 'marine & ocean', 'marine activities', 'ocean activities', 'hoạt động biển', 'hoạt động đại dương', 'biển đảo', 'tour đảo', 'snorkeling', 'diving', 'lặn biển', 'lặn ống thở', 'san hô' ),
					'activities_guide'        => array( 'activities_guide', 'activities guide', 'hoạt động', 'lịch trình' ),
					'weather_guide'           => array( 'weather_guide', 'weather guide', 'thời tiết', 'mùa đi' ),
					'cruise_port_guide'       => array( 'cruise_port_guide', 'cruise port guide', 'shore excursions', 'cruise port' ),
					'transportation_guide'    => array( 'transportation_guide', 'transportation guide', 'travel transportation', 'di chuyển', 'xe riêng', 'limousine', 'transfer', 'route' ),
					'destination_guide'       => array( 'destination_guide', 'destination guide', 'hướng dẫn điểm đến', 'điểm đến' ),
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

		$kw                  = ' ' . mb_strtolower( trim( $focus_keyword ) ) . ' ';
		$is_transport_intent = (bool) preg_match( '/\b(how\s+to\s+get\s+from|getting\s+from|by\s+(?:private\s+)?(?:car|taxi|bus|limousine|sleeper\s+bus|train|motorbike|easy\s+rider|ferry|speedboat|minivan)|(?:private\s+car|shuttle\s+bus|sleeper\s+bus|taxi|airport\s+transfer|ferry|speedboat|train|bus|limousine|minivan|transfer)\s+(?:from|tickets?|price|cost|fare)|(?:bus|train|ferry|speedboat|shuttle)\s+tickets?|airport\s+transfer)\b/u', $kw )
			|| (bool) preg_match( '/\bfrom\s+[\p{L}\p{N}\s\-\']+\s+to\s+[\p{L}\p{N}\s\-\']+/u', $kw )
			|| (bool) preg_match( '/\b[\p{L}\p{N}\-\']+(?:\s+[\p{L}\p{N}\-\']+){0,3}\s+to\s+[\p{L}\p{N}\-\']+(?:\s+[\p{L}\p{N}\-\']+){0,3}\s+(?:private\s+car|car|taxi|bus|limousine|sleeper\s+bus|shuttle\s+bus|train|motorbike|easy\s+rider|ferry|speedboat|minivan|transfer)\b/u', $kw )
			|| str_contains( $kw, 'cách đi từ' )
			|| str_contains( $kw, 'xe từ' );
		$is_marine_intent    = (bool) preg_match( '/\b(snorkeling|snorkelling|scuba\s+diving|free[\s\-]?diving|diving|kayak(?:ing)?|paddle\s*board(?:ing)?|\bsup\b|parasailing|jet\s*ski(?:ing)?|flyboard(?:ing)?|windsurfing|kitesurfing|kite\s+surfing|surfing|wakeboard(?:ing)?|water\s*ski(?:ing)?|banana\s+boat|snuba|island\s+hopping|island\s+tours?|boat\s+(?:tours?|trips?)|coral\s+reef|seawalker|sea\s+walk(?:er|ing)?|squid\s+fishing|fishing\s+tours?|glass[\s\-]+bottom\s+boat|catamaran|yacht|sunset\s+cruise|dinner\s+cruise|whale\s+watching|dolphin\s+watching|marine\s+(?:activities|life|park)|ocean\s+activities|water\s+sports)\b/u', $kw )
			|| str_contains( $kw, 'lặn biển' )
			|| str_contains( $kw, 'lặn ngắm san hô' )
			|| str_contains( $kw, 'lặn san hô' )
			|| str_contains( $kw, 'lặn ống thở' )
			|| str_contains( $kw, 'đi bộ dưới biển' )
			|| str_contains( $kw, 'câu mực' )
			|| str_contains( $kw, 'câu cá biển' )
			|| str_contains( $kw, 'tour câu cá' )
			|| str_contains( $kw, 'chèo sup' )
			|| str_contains( $kw, 'chèo kayak' )
			|| str_contains( $kw, 'dù bay' )
			|| str_contains( $kw, 'mô tô nước' )
			|| str_contains( $kw, 'tour đảo' )
			|| str_contains( $kw, 'du thuyền' );

		// 0. Cruise Port Guide & Shore Excursions.
		if ( preg_match( '/\b(cruise\s+port|shore\s+excursions?|cruise\s+ship|cruise\s+terminal|port\s+of\s+call)\b/u', $kw )
			|| str_contains( $kw, 'cảng tàu biển' )
		) {
			return 'cruise_port_guide';
		}

		// 1. Ticket Price (do not hijack transportation/route or marine activity price/ticket queries).
		if ( ! $is_transport_intent && ! $is_marine_intent && (
			preg_match( '/\b(tickets?|ticket\s+price|entrance\s+fee|entry\s+fee|admission|(?:buy|book)\s+tickets?)\b/u', $kw )
			|| str_contains( $kw, 'giá vé' )
		) ) {
			return 'ticket_price';
		}
		if ( ! $is_transport_intent
			&& ! $is_marine_intent
			&& preg_match( '/\b(price|cost|how\s+much)\b/u', $kw )
			&& ! preg_match( '/\b(food|dish|pho|banh\s*mi|bun\s*bo|cao\s*lau|restaurant|tour|tours|car|taxi|bus|limousine|train|ferry|speedboat|shuttle|minivan|transfer|motorbike|hotel|stay|travel|trip)\b/u', $kw )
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

		// 4. Activities Guide (do not hijack marine/ocean activity queries).
		if ( ! $is_marine_intent && (
			preg_match( '/\b(things\s+to\s+do|what\s+to\s+do|activities|things\s+to\s+see|attractions|itinerary|\d+\s*days?\s+in)\b/u', $kw )
			|| str_contains( $kw, 'hoạt động' )
			|| str_contains( $kw, 'làm gì' )
		) ) {
			return 'activities_guide';
		}

		// 5. Weather Guide (do not hijack seasonal marine activity queries like "snorkeling in phu quoc in december").
		if ( ! $is_marine_intent && (
			preg_match( '/\b(weather|climate|temperature|rainy\s+season|dry\s+season|monsoon|typhoon|best\s+(?:time|month)\s+to\s+visit|what\s+to\s+(?:wear|pack))\b/u', $kw )
			|| preg_match( '/\bin\s+(january|february|march|april|may|june|july|august|september|october|november|december|spring|summer|autumn|fall|winter)\b/u', $kw )
			|| str_contains( $kw, 'thời tiết' )
			|| str_contains( $kw, 'khí hậu' )
			|| str_contains( $kw, 'mùa mưa' )
		) ) {
			return 'weather_guide';
		}

		// 5b. Travel Transportation Guide.
		if ( $is_transport_intent ) {
			return 'transportation_guide';
		}

		// 5c. Marine & Ocean Activities Guide.
		if ( $is_marine_intent ) {
			return 'marine_activities_guide';
		}

		// 6. Destination Guide (default).
		return 'destination_guide';
	}

	/**
	 * Return the exact H2 outline template & special rules for a classified blog type.
	 */
	private static function get_outline_template_for_type( string $blog_type ): string {
		$templates = array(
			'destination_guide' => "1. What Is [Destination]? (open with 40-65w GEO answer; location, destination type, standout features, historical/cultural/natural context, heritage title significance if applicable)\n"
				. "2. What to See and Do at [Destination] (open with 40-65w GEO answer; top sights/areas/experiences in logical visiting sequence with name, location, highlights, cultural/historical/natural value, and visitor activities; add Comparison Table if multiple spots need choosing; stay strictly on-topic)\n"
				. "3. Best Time to Visit [Destination] (open with 40-65w GEO answer; best months/season, seasonal weather effects, ideal time of day, crowd & natural conditions, photography timing, seasonal festivals if relevant)\n"
				. "4. How to Get to [Destination] (location & distance from nearest hub/city; MUST include Comparison Table: Transport Option | Travel Time | Estimated Cost | Convenience | Best For; pros/cons & recommendations by budget, comfort & flexibility)\n"
				. "5. [Destination] Entrance Fee, Opening Hours and Visitor Information (ticket prices by visitor type if applicable, what's included, opening hours, add-on services like guides/electric carts, visitor rules; adapt cleanly if free or no fixed hours)\n"
				. "6. How Long Do You Need at [Destination]? (recommended duration, time factors, short vs full itinerary options, priority areas when short on time, pairing with nearby attractions)\n"
				. "7. Practical Tips for Visiting [Destination] (dress code & what to pack, weather/site conditions, etiquette at historical/religious/protected sites, photography/walking/accessibility, family/kids/elderly tips, dos & don'ts; eco-rules: NO fish feeding, NO touching/standing on coral)",
			'ticket_price'      => "1. How Much Is [Destination / Attraction] Ticket? (direct price answer; Pricing Table: Ticket Type | Price | Eligibility / Conditions with only real existing tiers, currency, and updated date/scope)\n"
				. "2. What Ticket Types Are Available? (open with 40-65w GEO answer; cover only real tiers such as Standard Admission, Combo, Buffet, Premium/VIP, Night Ticket with differences & eligibility)\n"
				. "3. What Is Included in the Ticket Price? (open with 40-65w GEO answer; verified inclusions, facility access, exclusions & potential surcharges; include `Included | Not Included` table)\n"
				. "4. Ticket Prices for Different Visitors (Adult vs Child, Local Residents vs Non-Residents, Senior Discounts, Free Admission only where verified; specify age/height/ID/residency criteria)\n"
				. "5. Additional Costs to Consider (Food & Beverage, Transportation, Optional Activities, Equipment Rental, Parking, Additional Services; distinguish mandatory vs optional costs with price ranges & date)\n"
				. "6. Where and How to Buy Tickets (Official Website/Counter, Authorized Agents, Online Platforms, On-site; pros & buying conditions; link to site booking page if offered; never claim cheapest without proof)\n"
				. "7. Which Ticket Should You Choose? (compare by Budget, Included Services, Visit Duration, Travel Group, Convenience; clarify when standard ticket suffices vs when combo makes sense)\n"
				. "8. Important Things to Know Before Buying Tickets (Ticket Validity, Booking Confirmation, Cancellation/Refund Policy, Date/Time Restrictions, Child Admission Rules, Weather/Operational Conditions — verified terms only)",
			'food_guide'        => "1. What Is [Dish]? (include 'locally known in Vietnamese as [Name]')\n"
				. "2. Why [Dish] Is Special\n"
				. "3. Best Places to Eat [Dish] in [City] (3-5 active spots + Comparison Table: Restaurant / Address / Price / Hours / Tourist-friendly)\n"
				. "4. Which Restaurant Is Best for Tourists? (English menu, payment, hygiene, spice level)\n"
				. "5. Map and How to Get There\n"
				. "6. What to Expect When You Eat [Dish]",
			'event_guide'       => "1. What Is [Event / Show Name]? (open with 40-65w GEO answer; theme/story/purpose, organizer & venue, what sets it apart, value for attendees)\n"
				. "2. What to Expect at [Event / Show Name] (open with 40-65w GEO answer; standout performances/activities, attendee experience, special tech/art elements if any, sequence of main segments, duration & key highlights)\n"
				. "3. [Event / Show Name] Schedule, Location and Duration (open with 40-65w GEO answer; exact venue & area directions, operating days & start time, duration, recommended arrival buffer, schedule-change/weather factors, directions from nearest tourist hubs)\n"
				. "4. [Event / Show Name] Ticket Price and Booking Guide (ticket tiers; MUST include Comparison Table: Ticket Type | Adult Price | Child Price | Included Benefits; tier perks, child-price rules, inclusions/exclusions, online vs box-office booking, combo/promo & usage terms; adapt cleanly if free)\n"
				. "5. Is [Event / Show Name] Worth Attending? (standout strengths, differentiators, ideal audience: families/couples/friends/tourists, limitations/trade-offs, clear decision verdict)\n"
				. "6. How to Plan Your Visit to [Event / Show Name] (getting there, arrival timing & schedule planning, combinable nearby attractions/activities, pre/post-event itinerary, dining, seating, weather & return transport)\n"
				. "7. Practical Tips for Attending [Event / Show Name] (what to bring, ticket & entry rules, photo/video rules, kids & family rules, safety/weather/schedule-change policies, essential pre-visit tips)",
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
			'cruise_port_guide' => "1. Where Is [Cruise Port Name] Located?\n"
				. "   - H3: [Cruise Port Name] Location and Overview (country, province/city, port type, terminal dock vs tender boat, distance to nearest major city)\n"
				. "   - H3: [Cruise Port Name] vs. [Nearby Cruise Port Name] (compare locations, access routes, cruise itineraries where relevant)\n"
				. "2. How Far Is [Cruise Port Name] from Popular Destinations? (MUST include Comparison Table: Destination | Approx. Distance | Estimated Drive Time | Main Attractions; plus H3: [Cruise Port] to [Destination 1/2/3] based on actual demand)\n"
				. "3. Best Things to Do from [Cruise Port Name]\n"
				. "   - H3: Explore [Destination / Attraction 1], Discover [Destination / Attraction 2], Visit [Destination / Attraction 3], Explore Nearby Attractions (highlights, suitability for cruise passengers, approx. time needed)\n"
				. "4. How to Choose the Best Shore Excursion from [Cruise Port Name]\n"
				. "   - H3: [Destination 1] or [Destination 2]: Which Should You Choose?, Best Shore Excursions for a Short Port Call, Best Shore Excursions for a Full-Day Port Call (only include comparisons/time recommendations supported by actual port schedules & routes)\n"
				. "5. Transportation from [Cruise Port Name]\n"
				. "   - H3: Private Car and Private Shore Excursions, Cruise-Line Shore Excursions vs. Private Tours, Taxi, Shuttle Bus and Public Transportation (only include confirmed available transport methods)\n"
				. "6. Important Tips for Cruise Passengers Visiting [Destination]\n"
				. "   - H3: Plan Around Your Cruise Ship's All-Aboard Time, Port Pickup and Meeting Arrangements, Currency, Documents and Travel Essentials, Weather and Seasonal Considerations",
			'transportation_guide' => "1. How Far Is [Origin] from [Destination]? (lead with 40-65w self-contained GEO answer block; maintain 100% fact consistency across all sections)\n"
				. "   - H3 1.1: [Origin] to [Destination] Distance and Travel Time (road distance, direct travel time, pure transit vs door-to-door time, main route & terrain)\n"
				. "   - H3 1.2: Main Departure and Arrival Points (city center, hotels, airports, train/bus stations and how pickup/drop-off points change distance/time)\n"
				. "   - H3 1.3: Factors That Affect Travel Time (traffic, seasonal weather, road/terrain conditions, rest/sightseeing stops, waiting & transfer times)\n"
				. "   - H3 1.4: Direct Transfer vs. Sightseeing Journey (compare direct vs sightseeing times; only estimate when supported by real route/schedule)\n"
				. "2. Best Ways to Get from [Origin] to [Destination] (lead with 40-65w GEO answer block; MUST include Comparison Table: Transport Option | Travel Time | Est. Cost | Comfort | Best For — list ONLY operating options, note required transfers, never use one leg's time for the whole journey, specify per-person vs per-vehicle pricing, scope & 'as of [Month Year]', followed by a 1-2 sentence Bottom line verdict)\n"
				. "   - H3 2.1/2.2/2.3/2.4 ONLY for options that actually operate on this route (number sequentially): [Origin] to [Destination] by Private Car; ... by Bus or Limousine; ... by Train; ... by Motorbike or Easy Rider; plus optional H3 2.x: How to Book Transportation from [Origin] to [Destination]\n"
				. "3. Which Route Should You Take? (lead with 40-65w GEO answer block)\n"
				. "   - H3 3.1: [Route 1] - The Fastest or Most Direct Route; H3 3.2: [Route 2] - The Scenic Route; H3 3.3: Route Comparison: Distance, Travel Time and Road Conditions (MUST include table Route | Approx. Distance | Estimated Travel Time | Road Conditions | Main Advantages when meaningful route alternatives exist, followed by a 1-2 sentence Bottom line verdict); H3 3.4: Which Route Is Best for Your Trip?\n"
				. "4. Best Places to Stop Between [Origin] and [Destination] (2-4 practical stops along route)\n"
				. "   - H3 4.1/4.2/4.3: [Stop 1], [Stop 2], [Stop 3] (exact position vs main route, highlights, suggested duration, whether detour is needed); plus H3 4.4: Optional Detours and Additional Travel Time (never present off-route sites as convenient on-route stops)\n"
				. "5. Which Is the Best Transportation Option for Your Trip? (keep ONLY segments that create real differences on this route; number sequentially 5.1, 5.2...; avoid repeating recommendations)\n"
				. "   - H3 5.1: Best Option for Budget Travelers; H3 5.2: Best Option for Solo Travelers; H3 5.3: Best Option for Families and Groups; H3 5.4: Best Option for Scenic Travel; H3 5.5: Best Option for a Quick Transfer\n"
				. "6. Suggested [Origin] to [Destination] Travel Itineraries (INCLUDE ONLY when route & duration make sightseeing practical; number sequentially 6.1, 6.2...; account for full driving, sightseeing, transfer, meal/rest & buffer times)\n"
				. "   - H3 6.1: Direct Transfer - [Estimated Duration]; H3 6.2: Scenic Transfer - [Estimated Duration]; H3 6.3: Full-Day Sightseeing Journey (only if realistically feasible)\n"
				. "7. Practical Tips for Traveling from [Origin] to [Destination] (number sequentially 7.1, 7.2...)\n"
				. "   - H3 7.1: Best Time to Travel; H3 7.2: Pickup, Drop-Off and Luggage Arrangements; H3 7.3: Booking Transportation in Advance; H3 7.4: Travel Documents, Tickets and Booking Conditions; H3 7.5: Traveling with Children, Elderly Passengers and Extra Luggage",
			'marine_activities_guide' => "1. What Is [Activity] in [Destination]? (lead with 40-65w self-contained GEO answer block; maintain 100% fact consistency across all sections)\n"
				. "   - H3 1.1: How [Activity] Works and What You Experience (real on-water/underwater experience, pace, pure water duration)\n"
				. "   - H3 1.2: What Makes [Destination] Unique for [Activity] (coastal geography, coral reefs/marine life, or shoreline scenery)\n"
				. "2. Best [Activity] Spots in [Destination] (lead with 40-65w GEO answer block; MUST include Comparison Table: Spot | Location | Highlights | Best For when 2+ spots exist, followed by a 1-2 sentence Bottom line verdict)\n"
				. "   - H3 2.1/2.2/2.3 (only for genuinely active & relevant spots, numbered sequentially): [Spot 1], [Spot 2], [Spot 3] (location/distance from shore or pier, depth/water conditions, highlights, who it suits & when to skip)\n"
				. "3. Best Time for [Activity] in [Destination] (lead with 40-65w GEO answer block)\n"
				. "   - H3 3.1: Best Months and Seasonal Sea Conditions (calm dry season vs windy/monsoon months, water temp, swell & underwater visibility)\n"
				. "   - H3 3.2: Best Time of Day and Operational Factors (sunlight/tide/crowd windows; weather or current conditions that alter routes or cancel trips)\n"
				. "4. How to Experience [Activity] in [Destination]\n"
				. "   - H3 4.1: Guided Group Tour vs. Private Charter (itinerary, pier/pickup logistics, flexibility, solo/couple vs family/group fit)\n"
				. "   - H3 4.2: Self-Guided / Independent Option (include ONLY if safe independent rental/access is permitted; specify zone boundaries & permits/fees)\n"
				. "   - H3 4.3: Equipment, Briefing and Step-by-Step Process (provided gear, guide/safety diver ratio, pickup -> briefing -> water time -> return, skill/fitness requirements)\n"
				. "5. [Destination] [Activity] Tour: Price and Inclusions (lead with 40-65w GEO answer block; include Pricing Table: Tour / Option | Duration | Est. Price (USD/VND) | Inclusions | Best For — specify per-person vs per-boat/charter, water time vs total tour duration, and 'as of [Month Year]', followed by a 1-2 sentence Bottom line verdict)\n"
				. "   - H3 5.1: Reference Prices and What Affects Cost (package tiers, peak season, wooden boat vs speedboat, private charter, marine conservation fees)\n"
				. "   - H3 5.2: What Is Included and Excluded (gear, guide, insurance, lunch/water, hotel/pier transfers, marine park fees, tips/extras & booking tips)\n"
				. "6. Is [Activity] Suitable for Beginners? (lead with 40-65w GEO answer block)\n"
				. "   - H3 6.1: Skill, Swimming and Fitness Requirements (swimming ability, life jackets/flotation, age/health limits if applicable)\n"
				. "   - H3 6.2: Support for First-Timers, Non-Swimmers and Families (1-on-1 guide support, shallow/sheltered bays, alternatives for kids or non-swimmers)\n"
				. "7. Safety Tips and Practical Information for [Activity]\n"
				. "   - H3 7.1: Pre-Activity Preparation and What to Pack (swimwear, towel, reef-safe sunscreen, dry bag, seasickness meds, VND cash)\n"
				. "   - H3 7.2: In-Water Safety Rules and Who Should Avoid (gear check, guide instructions, boat/propeller clearance, current signs, medical/weather precautions)\n"
				. "   - H3 7.3: Marine Conservation Rules and Weather Rescheduling (STRICT eco-rules: NO fish feeding, NO touching/standing on coral, keep distance from marine life; weather reschedule/refund policy)",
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
		$curr_month_year     = gmdate( 'F Y' );
		$outline_template    = self::get_outline_template_for_type( $detected_type );
		$transport_brief_ctx = 'transportation_guide' === $detected_type
			? "TRANSPORTATION BRIEF FOCUS: Verify exact road/sea distance (km/miles), pure transit vs door-to-door time, ONLY operating transport modes (note any required transfers), per-person vs per-vehicle fare scope, and practical route alternatives in `verified_facts` so Step 2 has zero fact contradictions.\n"
			: '';
		$marine_brief_ctx    = 'marine_activities_guide' === $detected_type
			? "MARINE & OCEAN ACTIVITIES BRIEF FOCUS: Verify active spot locations, seasonal sea/visibility conditions (calm months vs monsoon/wind), pure in-water duration vs total door-to-door tour duration, per-person vs per-boat/charter price scope, age/swimming/beginner requirements, marine park/conservation fees, and weather reschedule rules in `verified_facts` so Step 2 has zero fact contradictions.\n"
			: '';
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
			. $transport_brief_ctx
			. $marine_brief_ctx
			. "\nMANDATORY OUTLINE TEMPLATE FOR `{$detected_type}`:\n{$outline_template}\n"
			. "\nTASKS:\n"
			. "1. Keep `blog_type` as `{$detected_type}`.\n"
			. "2. Filter SERP competitors: ignore non-competitors (Wikipedia, Britannica, Tripadvisor, Yelp, Reddit, Quora, YouTube, Pinterest, Facebook, Instagram, TikTok, X, Google Maps, .gov, .edu, news aggregators). Analyze only real travel/tour/blog competitors.\n"
			. "3. `h1_suggestion` (ENGLISH): Compelling 50-60 char Title Case heading containing Focus Keyword in the first half (identical to SEO Title).\n"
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
			. "16. `faq_topics`: 5 concise English FAQ questions addressing remaining traveler doubts not fully answered in the body.\n"
			. "17. `overview_direct_answer` (ENGLISH, ~40-65 words, EXACTLY 3 concise sentences, ALL BLOG TYPES): Write a direct, AI-Overview-ready answer with ZERO generic intro fluff. Sentence 1 MUST open directly on the Focus Keyword (`{$focus_keyword}`) in the opening words/clause and immediately deliver the direct answer to the primary Search Intent (definition, verdict, price, route, or timing). Sentence 2 MUST provide key concrete facts from Verified Facts & Editorial Notes (location, distance, duration, cost, or main options). Sentence 3 MUST give actionable traveler guidance or decision criteria. FORBIDDEN openers: 'In today's...', 'Have you ever...', 'If you are planning...', 'Whether you are...', 'Welcome to...', 'Vietnam is known for...', 'When visiting...', 'Are you looking for...'.\n\n"
			. "Return ONLY valid JSON with these exact keys:\n"
			. "{\n"
			. "  \"blog_type\": \"{$detected_type}\",\n"
			. "  \"h1_suggestion\": \"...\",\n"
			. "  \"slug_suggestion\": \"...\",\n"
			. "  \"target_word_count\": \"...\",\n"
			. "  \"search_intent\": \"...\",\n"
			. "  \"serp_format\": \"...\",\n"
			. "  \"overview_direct_answer\": \"...\",\n"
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
			'destination_guide' => array( 'Location', 'Destination Type', 'Highlights', 'Best Time to Visit', 'Recommended Duration', 'Entrance Fee', 'Getting There' ),
			'ticket_price'      => array( 'Destination / Attraction', 'Ticket Price', 'Ticket Types', 'Ticket Inclusions', 'Additional Costs', 'Last Updated' ),
			'food_guide'        => array( 'Origin', 'Typical price', 'Best time to eat', 'Top area to try it', 'Dietary notes' ),
			'event_guide'       => array( 'Event Name', 'Location', 'Event Type', 'Schedule', 'Duration', 'Ticket Price', 'Best For' ),
			'weather_guide'     => array( 'Climate type', 'Best months to visit', 'Rainy season', 'Temperature range (°C/°F)', 'Weather risks' ),
			'activities_guide'  => array( 'Location', 'Best time to go', 'Recommended stay', 'Est. daily budget', 'Getting around' ),
			'cruise_port_guide'       => array( 'Port name', 'Distance to main city', 'Docking / Tender type', 'Transport options', 'Recommended port-call buffer' ),
			'transportation_guide'    => array( 'Route', 'Approx. distance', 'Travel time', 'Transport options', 'Est. cost' ),
			'marine_activities_guide' => array( 'Activity & Location', 'Best season / months', 'Duration', 'Est. price', 'Beginner suitability' ),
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
			'search_intent'          => sanitize_text_field( (string) ( $raw['search_intent'] ?? '' ) ),
			'serp_format'            => sanitize_text_field( (string) ( $raw['serp_format'] ?? '' ) ),
			'overview_direct_answer' => sanitize_text_field( (string) ( $raw['overview_direct_answer'] ?? '' ) ),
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
		$models      = SWA_GEO::get_gemini_models();
		$total_count = count( $models );
		$last_err    = '';
		foreach ( $models as $idx => $model ) {
			$wait       = ( $idx < $total_count - 1 ) ? 1 : 0;
			$gen_config = array();
			if ( 'gemini-3.6-flash' !== $model ) {
				$gen_config['temperature'] = $temperature;
			}
			$payload = array(
				'contents' => array( array( 'parts' => array( array( 'text' => $prompt ) ) ) ),
			);
			if ( $use_search_grounding ) {
				$payload['tools'] = array( array( 'google_search' => new stdClass() ) );
			} else {
				$gen_config['responseMimeType'] = 'application/json';
			}
			if ( ! empty( $gen_config ) ) {
				$payload['generationConfig'] = $gen_config;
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
				if ( $wait > 0 ) {
					sleep( $wait );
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
				if ( $wait > 0 ) {
					sleep( $wait );
				}
				continue;
			}

			$msg      = $decoded['error']['message'] ?? "HTTP {$code}";
			$last_err = 'Gemini API trả về lỗi: ' . $msg;

			if ( in_array( $code, array( 401, 403 ), true ) || preg_match( '/api[\s_-]?key|permission|unauthorized|unauthenticated/i', (string) $msg ) ) {
				return new WP_Error( 'swa_gemini_api', $last_err );
			}

			if ( in_array( $code, array( 400, 404, 429, 500, 502, 503, 504 ), true ) ) {
				if ( $wait > 0 ) {
					sleep( $wait );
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
	private static function assemble_gutenberg_content( array $parsed, string $focus_keyword = '' ): string {
		if ( empty( $parsed['main_sections_html'] ) && ! empty( $parsed['content_html'] ) ) {
			return self::bold_focus_keyword_in_html( wp_kses_post( (string) $parsed['content_html'] ), $focus_keyword );
		}

		$blocks = array();

		// 1. Overview (3 direct sentences).
		$overview = trim( wp_kses_post( (string) ( $parsed['overview_html'] ?? '' ) ) );
		if ( '' !== $overview ) {
			if ( ! preg_match( '/^\s*<p\b/i', $overview ) ) {
				$overview = '<p>' . $overview . '</p>';
			}
			$blocks[] = self::bold_focus_keyword_in_html( $overview, $focus_keyword );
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

		// 5. Main numbered content sections (enforce hierarchical H3 numbering: 2.1, 2.2 under H2 2. & bold Focus Keyword).
		$main_html = trim( wp_kses_post( (string) ( $parsed['main_sections_html'] ?? '' ) ) );
		$next_num  = 1;
		if ( '' !== $main_html ) {
			$main_html = self::number_hierarchical_headings( $main_html );
			$main_html = self::bold_focus_keyword_in_html( $main_html, $focus_keyword );
			$blocks[]  = $main_html;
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
			$blocks[]     = self::bold_focus_keyword_in_html( $conclusion, $focus_keyword );
		}

		return implode( "\n\n", $blocks );
	}

	/**
	 * Ensure <h3> inside numbered <h2> section N is numbered hierarchically as N.1, N.2, N.3,
	 * and collapse any lone single <h3> inside an <h2> section into a bold paragraph so there is never an orphan N.1.
	 */
	private static function number_hierarchical_headings( string $html ): string {
		$chunks     = preg_split( '/(<h2\b[^>]*>.*?<\/h2>)/is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $chunks ) || count( $chunks ) <= 1 ) {
			return $html;
		}

		$out        = '';
		$current_h2 = 0;

		foreach ( $chunks as $chunk ) {
			if ( preg_match( '/^<h2\b[^>]*>(.*?)<\/h2>$/is', $chunk, $hm ) ) {
				$plain = trim( wp_strip_all_tags( $hm[1] ) );
				if ( preg_match( '/^\s*(\d+)\s*[\.\):\-]/u', $plain, $nm ) ) {
					$current_h2 = (int) $nm[1];
				} else {
					++$current_h2;
				}
				$out .= $chunk;
				continue;
			}

			if ( $current_h2 <= 0 ) {
				$out .= $chunk;
				continue;
			}

			$h3_count = preg_match_all( '/<h3\b[^>]*>.*?<\/h3>/is', $chunk );
			if ( 1 === $h3_count ) {
				// Collapse lone H3 into a bold paragraph (without N.1 numbering) to prevent orphan N.1 headings.
				$out .= (string) preg_replace_callback(
					'/<h3\b[^>]*>(.*?)<\/h3>/is',
					static function ( array $m ): string {
						$clean = trim( (string) preg_replace( '/^\s*(?:\d+(?:\.\d+)+\s*[\.\):\-]?\s*|\d+\s*[\.\):\-]\s*)/u', '', ltrim( $m[1] ) ) );
						return '' !== $clean ? '<p><strong>' . $clean . '</strong></p>' : '';
					},
					$chunk
				);
			} elseif ( $h3_count >= 2 ) {
				$h3_index = 0;
				$out     .= (string) preg_replace_callback(
					'/<h3([^>]*)>(.*?)<\/h3>/is',
					static function ( array $m ) use ( $current_h2, &$h3_index ): string {
						++$h3_index;
						$attrs       = $m[1];
						$clean_inner = preg_replace( '/^\s*(?:\d+(?:\.\d+)+\s*[\.\):\-]?\s*|\d+\s*[\.\):\-]\s*)/u', '', ltrim( $m[2] ) );
						$prefix      = $current_h2 . '.' . $h3_index . ' ';
						return "<h3{$attrs}>{$prefix}{$clean_inner}</h3>";
					},
					$chunk
				);
			} else {
				$out .= $chunk;
			}
		}

		return $out;
	}

	/**
	 * Wrap occurrences of the Focus Keyword in <b>...</b> inside body HTML,
	 * safely skipping HTML attributes, headings (H1-H4), links (<a>), table headers (<th>), and existing <b>/<strong> tags.
	 */
	private static function bold_focus_keyword_in_html( string $html, string $focus_keyword ): string {
		$kw = trim( preg_replace( '/\s+/u', ' ', $focus_keyword ) );
		if ( '' === $kw || '' === trim( $html ) ) {
			return $html;
		}

		$tokens = preg_split( '/(<[^>]+>)/is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $tokens ) ) {
			return $html;
		}

		$skip_tags  = array( 'h1', 'h2', 'h3', 'h4', 'a', 'b', 'strong', 'th', 'script', 'style' );
		$skip_depth = 0;
		$pattern    = '/(?<![\p{L}\p{N}])(' . preg_quote( $kw, '/' ) . ')(?![\p{L}\p{N}])/iu';
		$out        = '';

		foreach ( $tokens as $tok ) {
			if ( '' === $tok ) {
				continue;
			}
			if ( '<' === $tok[0] && '>' === substr( $tok, -1 ) ) {
				if ( preg_match( '/^<\s*([a-z0-9]+)\b(?![^>]*\/\s*>)/i', $tok, $om ) ) {
					if ( in_array( strtolower( $om[1] ), $skip_tags, true ) ) {
						++$skip_depth;
					}
				} elseif ( preg_match( '/^<\s*\/\s*([a-z0-9]+)\s*>$/i', $tok, $cm ) ) {
					if ( in_array( strtolower( $cm[1] ), $skip_tags, true ) && $skip_depth > 0 ) {
						--$skip_depth;
					}
				}
				$out .= $tok;
				continue;
			}

			if ( $skip_depth > 0 ) {
				$out .= $tok;
				continue;
			}

			$out .= (string) preg_replace( $pattern, '<b>$1</b>', $tok );
		}

		return $out;
	}

	/**
	 * Ensure the exact contiguous Focus Keyword phrase appears in Meta Description (<= 155 chars)
	 * so Rank Math never reports "Focus Keyword not found in your SEO Meta Description."
	 */
	public static function ensure_focus_keyword_in_meta_desc( string $meta_desc, string $focus_keyword ): string {
		$meta = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $meta_desc ) ) );
		$kw   = trim( preg_replace( '/\s+/u', ' ', $focus_keyword ) );
		if ( '' === $kw ) {
			return mb_substr( $meta, 0, 155 );
		}

		$fk_cap = mb_strtoupper( mb_substr( $kw, 0, 1 ) ) . mb_substr( $kw, 1 );
		if ( '' === $meta ) {
			$fallback = $fk_cap . ': Check practical routes, updated prices, key highlights, and essential planning tips before your trip.';
			if ( mb_strlen( $fallback ) > 155 ) {
				$fallback = rtrim( (string) preg_replace( '/\s+\S*$/u', '', mb_substr( $fallback, 0, 154 ) ), '.,;:- ' ) . '.';
			}
			return $fallback;
		}

		$pos = mb_stripos( $meta, $kw );
		if ( false !== $pos ) {
			if ( mb_strlen( $meta ) <= 155 ) {
				return $meta;
			}
			// If keyword is within the first 155 chars, trim cleanly at word boundary after it.
			if ( $pos + mb_strlen( $kw ) <= 154 ) {
				$cut = rtrim( (string) preg_replace( '/\s+\S*$/u', '', mb_substr( $meta, 0, 154 ) ), '.,;:- ' );
				if ( mb_strlen( $cut ) >= $pos + mb_strlen( $kw ) ) {
					return $cut . '.';
				}
			}
		}

		// Prepend exact Focus Keyword cleanly and trim to <= 155 chars at word boundary.
		$meta_lc = mb_strtolower( mb_substr( $meta, 0, 1 ) ) . mb_substr( $meta, 1 );
		$sep     = false !== mb_strpos( $meta, ':' ) ? ' - ' : ': ';
		$joined  = $fk_cap . $sep . $meta_lc;
		if ( mb_strlen( $joined ) <= 155 ) {
			return $joined;
		}

		$cut = rtrim( (string) preg_replace( '/\s+\S*$/u', '', mb_substr( $joined, 0, 154 ) ), '.,;:- ' );
		return $cut . '.';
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
