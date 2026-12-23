# S01-W01: مبنای واقعی پروژه
- Source: ostaddehdari/min2markaz main @ 4c6720337fef9fcf0b62ac775af116c0a61cf4e5 (1279 tree entries).
- Parent comparison: ostaddehdari/ensha main @ 0dfd1bce5602987684422791507beb9b8833763f (609 tree entries). Fork source identifies itself as based on Ensha 0.50.11; parent main is a comparison snapshot, not a claim of exact fork point.
- composer.json: PHP ^8.3, Laravel ^13.17.
- `routes/web.php`: authenticated GET /dashboard is the managerial DashboardController@index. Preserve route name/dashboard login compatibility until safe cutover. Existing /my-services, receipts and assessment workspace cover a portion of client workflows.
- User, UserRoleCentre, Centre and Client already exist; Client belongs to user and centre. UserRoleCentre contains user/role/centre/branch; do not duplicate identity tables before inspecting migrations and constraints.
- Reusable backend controllers include WordPressApiController, WordPressMarketplaceController, TelephoneBookingCatalogController, TelephonePaymentController, AssessmentWorkspaceController, AssessmentReportController, ClientPortalController and SelfProfileController.
- Existing /api/v1/centres/{centre} routes are protected by wordpress.bridge. Do not expose shared bridge credentials or accept asserted WordPress identity in browser.
- DemoRequestController provisions an is_demo centre, branch and synthetic users/appointments inside a transaction; extend it with a site template and unique slug, never clone private rows.
- DirectAdmin workflow builds a zip with PHP lint and composer vendor. It does not prove deployment. README documents a hostname spelling different from the requested production hostname. Confirm actual host, document root, backups and runner before installation.
