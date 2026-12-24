# Mind2 site builder — revision 2, S01-W05 through S02-W03

This native Laravel + React builder is additive to the counselling platform. It does not replace the existing dashboard, appointment, telephone or payment engines.

## Access and lifecycle

1. Create/publish a centre site through the existing authenticated centre-site endpoints. The site manager can open `/centres/{centreId}/sites/{siteId}/builder`. The administrative ID is not the public slug.
2. Create a page (use slug `home` to replace the default home, `about` for the about route, or another slug for `/sites/{siteSlug}/p/{pageSlug}`), header or footer. Select the element in the layer tree or canvas, edit its properties, add/move blocks with the palette and drag/drop, and use undo/redo.
3. Save creates an immutable numbered revision. Publish explicitly selects the saved revision; later edits are private until republished. Restore copies an existing revision to a new draft (does not silently republish). Archive removes public visibility. The database retains archived names and revisions.
4. Header/footer root rows contain columns; columns contain permitted widgets. Display includes/excludes home/about/custom pages; exclusion wins and greater priority wins, with slug tie-break. Sticky and sticky-mobile are separate. Tablet/mobile overrides and visibility share the same renderer and breakpoints (768/1024 px).
5. Upload PNG/JPEG/WebP/GIF (5 MB max); no SVG or external media path. The private file is scoped to its site and becomes available publicly only when referenced by a published revision of a public site.

## Shared runtime and import

- `resources/mind2-builder/core/registry.json` is the version-1 allowlist shared between PHP validation and the React inspector/runtime. URL, color, numeric, enum, tree, node count/depth, version and media constraints are enforced. Text is rendered as text, not arbitrary HTML or JavaScript.
- `core/import.mjs` reads the actual Woact page and layout examples, validates the original envelope then translates supported fields to the native schema. Unsupported WordPress-specific integrations and CSS/shape effects are deliberately not copied. The two source examples are test fixtures.
- `frontend/runtime.jsx` is shared by editor and public entry points; the public catalogue and authenticated connection return published design documents and media identifiers only. A same-origin proxy/media adapter will be needed in the later independent Laravel package. This stage does not generate a downloadable Laravel installation.
- Menu items in this iteration are editable label/URL lists in the menu widget, with mobile drawer. Global hierarchical menu management is later scope. Commerce, booking, counsellors, examinations and newsletter widgets have explicit unavailable states until the corresponding native integration; no fake bookings or payments.
- Frontend bundle needs `npm ci && npm run build`; Laravel migration must be applied in the target environment. Existing routes remain intact. No live host configured or deployed by this change.

## Tests

`npm test`, `npm run build`, `node tests/js/mind2-browser-smoke.mjs`, `node tests/js/mind2-builder-browser-smoke.mjs`, and `php artisan test --filter='Mind2(SiteFoundation|Builder)Test'`. Browser tests use a deterministic mock API and the production JS/CSS assets; Laravel feature tests exercise real persistence, tenant authorization, public visibility and media storage.
