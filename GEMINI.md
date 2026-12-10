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
