#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
for file in app/Voip/*.php app/Http/Controllers/Voip/*.php routes/voip_web.php routes/voip_api.php routes/console.php database/migrations/2026_11_22_000071_ensha_voip_multiline_0460.php tests/Feature/Voip0460Test.php; do
  php -l "$file" >/dev/null
done
php -d zend.assertions=1 -d assert.exception=1 -r '
require "app/Voip/VoipWebhookGuard.php";
require "app/Voip/SmartCommands.php";
use App\Voip\VoipWebhookGuard as G;
use App\Voip\SmartCommands as C;
assert(G::ipAllowed("203.0.113.10", "203.0.113.0/24"));
assert(!G::ipAllowed("203.0.114.1", "203.0.113.0/24"));
assert(!G::validList("0.0.0.0/0"));
assert(str_contains(C::routeTo("1")["commands"], "SetExten"));
'
echo "STATIC_VOIP_046_OK"
echo "Laravel integration tests were NOT run."
echo "Run them only in an ISOLATED testing environment with a disposable DB, never on production:"
echo "  APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test --filter=Voip0460Test"
