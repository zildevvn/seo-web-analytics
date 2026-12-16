---
name: action-plan-audit
description: End-to-end workflow for generating, verifying, and tracking Tab 04 SEO Action Plan (P1-P4) tasks in seo-web-analytics using WP-Admin Focus Keywords, live HTML + SXO/CRO crawl, Gemini 4-part diagnosis, batch internal linking, and post-fix verification.
---

# Tab 04 SEO Action Plan Workflow

1. **Sync & Conversion-First Focus Keyword Grounding**:
   - Pull GSC + GA4 + WP-Admin Focus Keywords (`wp_postmeta` + `wp_termmeta` via Bridge v1.1.0+).
   - Sort landing pages by Conversion Potential (BOFU/commercial/transactional intent, `sessions`, `key_events === 0` gap) before allocating P1–P4 quotas.
   - Gate query tasks (`Top 11-20`, `Top 4-10`, `Content Gap`) through `SWA_Sync::evaluate_keyword_mapping()`.
2. **Root Cause Verification (HTML + SXO/Conversion Crawl + Gemini)**:
   - Crawl target URL (`HTTP status`, `noindex`, `canonical_ok`/`canonical_target`, `html_over_2mb`, `Title/Meta`, `meta_echoes_title`, `H1-H2`, `word_count`/`is_thin_content`, `imgs_missing_alt`, Focus KW presence in Title & H1, `is_outdated_year`, `missing_faq`, plus SXO/CRO signals: `has_above_fold_cta`, `cta_count`, `has_whatsapp_or_chat`, `has_booking_form`, `has_pricing_info`, `has_trust_signals`, `has_commercial_schema`).
   - Flag Zero-Conversion BOFU/Commercial pages (`P1 [CRO/SXO]` / `P2 [CRO/SXO]`) with `[Đã xác minh]` conversion blockers (missing above-the-fold CTA, WhatsApp/Form, pricing clarity, trust/social proof, or commercial schema).
   - Synthesize 4-part `cause` (`Finding`, `Evidence`, `Root Cause`, `Next Step`) + `solution_steps` (Gemini 5-key JSON or deterministic fallback) capped at safe batch limits (`@set_time_limit(120)`), and always sync `solution` via `append_verified_crawl_fixes_to_solution()` so every `[Đã xác minh]` root cause (technical, on-page, meta, FAQ/Schema, Keyword Mapping, SXO/CRO, internal linking, stale years) has a concrete fix step.
3. **Concrete Internal Linking Tasks**:
   - Batch-crawl site link graph (`3 URLs/batch`, `5s timeout` to prevent 503).
   - Pair low-inbound target URLs (`incoming < 3`) with unlinked relevant source URLs, specifying exact Source URL, paragraph/H2 placement, and single-keyword Anchor Text (split comma-separated keywords).
4. **Post-Fix Verification Loop**:
   - On every `Sync Now`, run `evaluate_fixed_tasks_report()` comparing `Baseline` vs `Actual` (including `url_key_events` for conversion tasks) on `done` tasks and classify into `Đạt / Cải thiện`, `Đang theo dõi` (including `Đang chờ dữ liệu` during the minimum 7-day observation warmup), or `Cần kiểm tra lại`.
   - Enforce a 7-day minimum observation window (`days_since < 7`) in `evaluate_single_fixed_task()` (`is_observing=true`, `score=null`, no "Đóng task" / "Quét làm lại" buttons) and a 14-day full evaluation window before failing non-regressing tasks.
