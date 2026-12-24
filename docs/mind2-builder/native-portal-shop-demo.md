# Native portal, assessment shop and demo
- Centre site paths: `/sites/{slug}/account`, `/shop`, `/account/tests/{assignment}`, and `/account/reports/{report}`.
- The existing OTP/password identity and existing client role are authoritative. New native client records are linked to the authenticated account and center, never a submitted ID. Signed assignment links expire after 24h and require the assigned account.
- Appointments use existing booking/reschedule services. Paid bookings and holds with a payment attempt require staff review. Manager inbox: `/centres/{centre}/portal-inbox`.
- Assessment purchases are priced from the published catalogue, IRR only, verified using the default branch Zarinpal integration. The order records a server-generated product snapshot and encrypted merchant snapshot. A verified payment that cannot be fulfilled is kept in paid_review for staff review; no fabricated refund or second charge.
- Demo sites are published on the shared server, expire after 14 days, and can be extended by the deployment administrator. Synthetic data is never a real payment or outbound notification. The demo manager can edit its own builder documents but cannot use integrations.
- No independent Laravel ZIP export in this stage: planned for the next work. No live bank transaction is used by CI.
