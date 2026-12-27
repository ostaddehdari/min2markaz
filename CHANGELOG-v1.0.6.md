# 1.0.6 — Reusable controls and item-based content
- Twelve structured repeaters: slider, social, gallery, FAQ, tabs, testimonials, services, menus, icon list, chart, table, price list. Independent stable IDs, add/edit/clone/remove/reorder. Optional itemsData; legacy strings remain valid and untouched.
- Reusable typography, spacing, color, range, background, state and responsive controls. Distinct compact RTL studio; grouped palette, Flex/Grid structure chooser and clickable canvas selection.
- Structured values, nested media references and safe URLs validated in JS and PHP. Standalone bundle refreshed; no migration or seed.
- AI JSON: use the registry's itemsData field definition and its fields. Each item must have a unique id; use only declared keys. An explicit empty array is different from absent itemsData (legacy content). Published documents remain unchanged until the manager saves and publishes.
