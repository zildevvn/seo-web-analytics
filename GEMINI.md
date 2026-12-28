---
description: Follow .agents design skills (ui-ux-pro-max, design-system, ui-styling) for all UI layout and styling tasks in this plugin.
---

# UI Layout & Styling Guidelines

Whenever creating, redesigning, or modifying any UI layout, HTML/PHP template, or CSS/SCSS styling in `seo-web-analytics`:

1. **Consult `.agents/skills/` first**:
   - Reference `.agents/skills/ui-ux-pro-max/SKILL.md` (and run `scripts/search.py --design-system` when starting a new page or dashboard view).
   - Reference `.agents/skills/design-system/SKILL.md` for 3-layer CSS token architecture (`Primitive -> Semantic -> Component`).
   - Reference `.agents/skills/ui-styling/SKILL.md` for component styling patterns.
2. **Design & Accessibility Standards**:
   - Use crisp inline SVGs (Lucide/Heroicons) instead of emojis as UI icons.
   - Maintain a minimum 4.5:1 text contrast ratio, visible `:focus-visible` states, and `@media (prefers-reduced-motion: reduce)` support.
   - Ensure responsive behavior across mobile (`375px`), tablet (`768px`), and desktop (`1024px`, `1440px`).

# SEO Action Plan (Tab 04) Engineering Rules

Whenever modifying `SWA_Sync::auto_generate_actions()`, `SWA_Content`, or Tab 04 UI:

1. **Keyword Mapping & Intent Gate**:
   - Never treat a raw GSC Query as a page's primary target keyword by default.
   - Always validate against WP-Admin Focus Keyword (`rank_math_focus_keyword` / `_yoast_wpseo_focuskw`) and Search Intent before recommending on-page/heading optimization.
2. **Strict Metric Scope Separation (`Baseline | Target | Actual`)**:
   - Query-level tasks must measure `Actual` strictly from `(target_query, target_url)` in GSC — never substitute URL-wide `clicks` or `position` to claim a query improved.
3. **Evidence-First Root Cause (4-Part Structure)**:
   - Every task `cause` must separate `Finding`, `Evidence`, `Root Cause` (`[Đã xác minh]` vs `Chưa xác định nguyên nhân`), and `Next Step`.
   - Never present unverified SEO hypotheses as verified root causes.
4. **Deterministic Priority Ranking (from SEOmator `priority.ts`)**:
   - Score urgency with `rule_weight × category_weight × severity (fail=1, warn=0.5, unmeasured=0) × affected_share` and deterministic tie-breakers (`priority DESC`, `rule_weight DESC`, `id ASC`).
   - Treat `unmeasured` checks as weight `0` (never fail or rank unmeasured items as urgent bugs).
5. **Conversion-First SXO & FLOW Win-Stage Prioritization (from `lib/claude-seo` `seo-sxo` & `seo-flow` Win)**:
   - Sort landing pages by Conversion Potential (`key_events`, `transactional`/`commercial` query share, BOFU URL pattern, `sessions`) before allocating P1–P4 task quotas so money/BOFU pages are prioritized over informational blogs.
   - `crawl_url_diagnostics()` must extract live SXO/Conversion signals (`has_above_fold_cta`, `cta_count`, `has_whatsapp_or_chat`, `has_booking_form`, `has_pricing_info`, `has_trust_signals`, `has_commercial_schema`).
   - Detect high-traffic BOFU/commercial pages with `0` Key Events (`P1 [CRO/SXO]` when `curr_sessions >= 30`, `P2 [CRO/SXO]` when `curr_sessions >= 15` or Group `D`) and verify exact conversion blockers (`[Đã xác minh]`) before suggesting fixes.
   - `evaluate_fixed_tasks_report()` must track `url_key_events` alongside clicks/sessions so conversion improvements are measured on `done` tasks, and `evaluate_single_fixed_task()` must enforce a minimum **7-day observation/grace window** (`days_since < 7` -> `is_observing=true`, `verdict='monitoring'`, `score=null`, `can_close=false`, `needs_rework=false`) before pass/fail scoring, and wait until `days_since >= 14` before failing non-regressing tasks (`needs_rework=true`).
6. **Root-Cause-to-Solution Alignment**:
   - Every `[Đã xác minh]` issue reported in `cause` (`verify_root_cause_with_crawl()`, both Gemini 5-key JSON with `solution_steps` and deterministic fallback) MUST have a corresponding concrete fix step in `solution` via `append_verified_crawl_fixes_to_solution()` — covering Technical (`http_status`, `noindex`, `canonical_ok`/`canonical_target`, `html_over_2mb`), On-Page & Meta (`title_len`, `meta_len`, `meta_echoes_title` anti-templated gate, `h1_count`, `h2_count`, `kw_in_title`/`kw_in_h1`, `imgs_missing_alt`, `is_thin_content`, `is_outdated_year`), FAQ/Schema (`missing_faq` via Rank Math FAQ block `titleWrapper: p`, `has_commercial_schema`), Keyword Mapping & Intent (`evaluate_keyword_mapping()`), and all SXO/CRO signals (`has_above_fold_cta`, `has_whatsapp_or_chat`/`has_booking_form`, `has_pricing_info`, `has_trust_signals`), plus `Root Cause` text cross-checks.
   - Refresh `cause` and `solution` on `Sync Now` for both `todo` and stale `in_progress` tasks missing verified root-cause fixes (never overwrite `done` tasks).

# Sync Now & URL Normalization Rules

Whenever modifying `SWA_Sync::sync_site()`, `auto_discover_links()`, `sync_site_queries()`, or `SWA_DB::normalize_url()`:

1. **Strip Tracking Query Parameters on Both URL Storage & Query Sync**:
   - Always normalize ingested GSC/GA4 URLs through `SWA_DB::normalize_url()` / `SWA_DB::strip_tracking_query_params()` before saving to `wp_swa_links` or `wp_swa_queries` (`page_url`).
   - Strip known search/ads/social tracking parameters (`ved`, `ictx`, `usg`, `ei`, `sa`, `opi`, `sca_esv`, `source`, `cd`, `cad`, `uact`, `srsltid`, `gclid`, `gbraid`, `wbraid`, `dclid`, `fbclid`, `msclkid`, `yclid`, `ttclid`, `li_fat_id`, `mc_cid`, `mc_eid`, `_ga`, `_gl`, `ref`, `referrer`, and `utm_*`) while preserving functional query parameters.
   - Ensure `sync_site_links()` removes stale tracking-parameter URL rows and their metrics on `Sync Now` instead of leaving orphaned variants.

# AI Blog Writer (Tab 10) Rules

Whenever modifying `SWA_Blog` or Tab 10 (`10. Tạo Blog AI`):

1. **Duplicate Focus Keyword Guard (Check Before Gemini Call)**:
   - Before calling Gemini API in `SWA_Blog::generate_draft()`, always check whether the target Focus Keyword already exists on the selected domain (`wp_swa_links.primary_keyword` for `$site_id`, plus local `wp_postmeta` or remote WP REST/Bridge check when available).
   - If a matching post/URL already exists, abort immediately without calling Gemini and return an informative error containing the existing URL/post link to prevent Keyword Cannibalization.
2. **Default English Output**:
   - Generate blog content in English by default unless explicitly requested otherwise.
3. **SEO Title & Meta Description Standard**:
   - Always follow `.agents/skills/seo-meta-writer/SKILL.md` when generating or optimizing SEO Titles and Meta Descriptions in `SWA_Blog` (Tab 10) or `SWA_Content` (Low CTR / On-page).
4. **Blog Content Structure Standard**:
   - Always follow `.agents/skills/blog-structure/SKILL.md` in `SWA_Blog::generate_draft()` (3-sentence Overview using `extra_notes` -> `[vm_table_of_content]` shortcode -> `<h4>Quick Facts</h4>` + `<ul>` -> numbered `<h2>` main sections -> numbered `<h2>{N+1}. Frequently Asked Questions</h2>` -> `<!-- wp:rank-math/faq-block {"titleWrapper":"p"} -->` with 5 questions -> numbered `<h2>{N+2}. Conclusion</h2>`).
5. **Blog Content Quality, SEO Analysis & Outlines Standard**:
   - Follow `.agents/skills/seo-brief-analyzer/SKILL.md` for Step 1 ("Phân tích SEO & Dàn ý"): filter non-competitor SERP domains, classify into the 6 blog types (prioritizing Destination Guide rules for `destination_guide`), analyze Search Intent & SERP Format, separate Topic/Depth/Quality gaps, define concrete Information Gain & E-E-A-T signals, enforce Website Relevance & real Internal Link planning, and produce structured per-section `winning_outline` items in Vietnamese (headings/keywords in English).
   - Follow `.agents/skills/blog-content-writer/SKILL.md` (Who/How/Why test, natural keyword usage without forced `%` density, no word-padding, Cross-Page Fact Consistency, eco-friendly rules) and `.agents/skills/blog-outlines/SKILL.md` (classify Focus Keyword into the matching blog type outline before drafting).
6. **Anti-AI Writing Standard (Wikipedia `WP:AISIGNS`)**:
   - All blog/content prompts (`SWA_Blog`, `SWA_Content`) must explicitly forbid Wikipedia `WP:AISIGNS` tells: inflated symbolism (`testament`, `pivotal`, `rich cultural heritage`, `enduring legacy`), AI buzzwords (`delve`, `intricate`, `tapestry`, `underscore`, `landscape`, `foster`, `vibrant`, `bustling`, `nestled`), trailing `-ing` participial tack-ons (`...thereby highlighting...`), negative parallelisms (`It's not just X; it's Y`), mechanical Rule-of-Three triplets, formulaic throat-clearing, and `—`/`–` dashes.


# Actionable Copy-Paste Fix & Solution Rules

Whenever building or modifying any tab, modal, or AI prompt in `seo-web-analytics` that generates SEO/CRO fixes, solutions, or action steps (e.g., Tab 03 Low CTR, Tab 03 Top 10 Push, Tab 04 Action Plan P1–P4):

1. **Scan Actual Page Content Before Suggesting Fixes**:
   - Never ask the user to manually inspect their page to figure out what to edit. Always crawl and extract the live page elements relevant to the fix (`Title`, `Meta Description`, `H1`, actual `H2`/`H3` headings from main content, `JSON-LD` schemas, target paragraphs, or missing sections).
2. **Output Copy-Paste-Ready Deliverables (Not Generic Advice)**:
   - Never stop at vague instructions like `"Tối ưu hóa thẻ H2 bằng cách thêm từ khóa..."` or `"Bổ sung FAQ Schema..."`.
   - AI/solution generators must output **ready-to-paste** content in the webpage's language alongside **Sao chép** (Copy) buttons:
     - **Rewrites (`rewrite`):** Show the exact current element (`H2 hiện tại`, `Title hiện tại`, etc.) paired with the new copy-ready replacement (`H2 mới đề xuất`, `Title mới`, etc.).
     - **Additions (`add`):** Provide the exact new heading/section title AND a ready-to-paste short opening paragraph (1–2 sentences) or valid JSON-LD/Gutenberg snippet.
     - **Internal Links:** Specify the exact source URL, target section/paragraph context, and copy-ready anchor text / sentence.
3. **Fresh Cache Invalidation on New Fix Fields**:
   - When adding a new actionable/copy-ready field to a cached analyzer (e.g., `h2_suggestions`), update the cache validation check so stale cached entries missing the new field automatically re-scan once.
