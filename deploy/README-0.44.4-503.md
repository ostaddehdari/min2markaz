# 0.44.4 — fix web deployment self-503

- Web-triggered deploy, migrate and rollback no longer execute `artisan down`, which previously made their own HTTP request unavailable and could strand the site in maintenance mode after a PHP worker timeout.
- CLI deployments retain the previous maintenance-mode behavior.
- Existing backup / rollback / audit / access-control paths remain unchanged.
- This does **not** fix unrelated PHP timeout, PHP-FPM failures, or maintenance mode already active from an earlier failed deploy.

## If the website is already returning 503

Via DirectAdmin File Manager, back up then remove **only** the Laravel maintenance state file `storage/framework/down` if present. Do not delete `.env`, `storage`, or unrelated cache files. If no `down` file exists, check PHP-FPM and Laravel logs before redeploying.

## Deploy safely

Take a full backup. Use the host file manager / Git source transfer to publish 0.44.4 if the HTTP deployment page is unavailable. A long backup or migration request can still hit host timeouts. Confirm VERSION, health checks and migration count after installation.
