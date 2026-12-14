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

# Sync Now & URL Normalization Rules

Whenever modifying `SWA_Sync::sync_site()`, `auto_discover_links()`, `sync_site_queries()`, or `SWA_DB::normalize_url()`:

1. **Strip Tracking Query Parameters on Both URL Storage & Query Sync**:
   - Always normalize ingested GSC/GA4 URLs through `SWA_DB::normalize_url()` / `SWA_DB::strip_tracking_query_params()` before saving to `wp_swa_links` or `wp_swa_queries` (`page_url`).
   - Strip known search/ads/social tracking parameters (`ved`, `ictx`, `usg`, `ei`, `sa`, `opi`, `sca_esv`, `source`, `cd`, `cad`, `uact`, `srsltid`, `gclid`, `gbraid`, `wbraid`, `dclid`, `fbclid`, `msclkid`, `yclid`, `ttclid`, `li_fat_id`, `mc_cid`, `mc_eid`, `_ga`, `_gl`, `ref`, `referrer`, and `utm_*`) while preserving functional query parameters.
   - Ensure `sync_site_links()` removes stale tracking-parameter URL rows and their metrics on `Sync Now` instead of leaving orphaned variants.
