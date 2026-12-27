# Mind2Markaz 1.0.3

## Builder UX
- Elementor-inspired dark top toolbar and right-side two-tab Elements/Settings panel.
- Removed persistent document list and layer list from the visual editing surface.
- Added contextual right-click menu and Navigator modal with select, duplicate, delete and sibling reorder actions using the existing versioned document API.
- Moved JSON import/export shortcuts to the top toolbar.

## Centre site settings
- Added non-migrating `site` settings to the existing versioned site-design-options JSON record.
- Centre display name, description, logo media, custom font (WOFF2/WOFF/TTF), CSS and JavaScript uploads/snippets.
- Public and standalone runtimes apply saved identity, logo, font, CSS and custom JS; preview does not execute custom JavaScript.
- Logo media is included in published-media access and standalone export.

## WordPress-like menu editor
- Added centre-scoped menu catalog API for published pages, public counselors, service categories and topics.
- Added menu list cards and catalog-backed add-to-menu controls.
- Existing nested parent hierarchy, primary-menu selection, drag ordering and server validation retained.

## Compatibility and safety
- No database migration, destructive seed, reinstall, parent `.env`, parent `vendor`, database or customer data included. The packaged standalone runtime template retains its own production dependencies.
- Existing menu and settings records are upgraded in memory with defaults; persisted settings are saved in the existing JSON row.
- `VERSION`, React build marker and standalone runtime-template marker set to 1.0.3.
