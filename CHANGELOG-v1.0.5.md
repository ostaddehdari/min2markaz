# Mind2 v1.0.5 — Studio and public runtime
- Fix the global identity script's recursive DOM MutationObserver. React owns brand rendering. Fetches time out after 15 seconds, and render errors have a recovery screen.
- Native RTL visual editor: direct selection, compact toolbar, element/settings tabs, floating navigator, grid/flex rows and canvas size controls.
- Responsive multi-row header and footer presets, menu gaps/padding, mobile/tablet drawer, sticky controls, shape separators, background and grouped typography/style/motion controls.
- 39 registered widget types, including native slider, gallery, tabs, counter, progress, chart, table and icon widgets. Existing unsupported integrations remain placeholders.
- Theme builder, 12-document design-only demo, AI JSON pack, safe draft import with duplicate check (sequential, not atomic).
- 30 optional local library catalog entries; administrator uploads matching trusted single-file CSS/JS distributions, center manager chooses global/page scope. No third-party distributions bundled; external font/dependency files may require self-contained distribution. Arbitrary custom JS is deliberately only executed by the exported standalone runtime, not on shared origin.
- No new migration, Composer dependency or DB schema change. Existing designs and data are preserved; demo import is opt-in.
- Standalone export carries the updated public runtime and installed selected library files. No live-host test was performed.
