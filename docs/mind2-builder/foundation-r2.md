# S01-W02–W04 foundation (revision 2)
- New centre_sites and centre_site_credentials tables (additive migrations; no changes to existing centres, appointments, user roles or legacy routes).
- Manager of active centre (or authorized current super_admin) can create site drafts and publish/disable; settings only title/description/primaryColor, slug immutable after creation. Routes are server-authorized and CSRF-protected.
- Public entry: /sites/{slug}; about page under /sites/{slug}/about; old /dashboard remains the management route. New Vite/React assets use manifest, RTL interface, basic loading/retry and same-origin browser API.
- Versioned catalogue: GET /api/v1/mind2/sites/{slug}/catalog (published active sites only; explicit allowed fields).
- Existing Laravel web-session authentication is reused for /sites/{slug}/session, with user membership verified server-side. No WordPress bridge, no client-supplied identity.
- Destination-site credentials: start DNS TXT challenge, verify its ownership, issue or rotate a server-use-only, 90-day catalogue:read token; store only its hash. Revoke available. No trusted data inferred from Origin. Demo centres cannot issue external credentials. User-session federation and scoped booking/write capability remain future works, not this read-only token.
- DNS validation does not connect to arbitrary user-supplied URLs. Production host setup/migrations not performed. For test CI use SQLite, PHP lint, React build and JS tests.
