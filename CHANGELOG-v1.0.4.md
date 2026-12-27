# Mind2Markaz 1.0.4 — editor server error hotfix

- Fixed an undefined Blade variable: builderTitle was interpolated in the title
  element before the PHP block that initialized it.
- Initialize the title and build manifest before rendering any HTML.
- Preserve the 1.0.3 editor enhancer, menu, design options, standalone runtime
  and all previous content. No dependency or migration changes.
- Deploy via /admin/deployment using a complete staging source directory.
