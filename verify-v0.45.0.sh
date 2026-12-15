#!/usr/bin/env bash
set -Eeuo pipefail
cd "$(dirname "$0")"
[[ "$(tr -d '\r\n' < VERSION)" == '0.45.0' ]] || { echo 'VERSION_MISMATCH'; exit 1; }
for file in app/Voip/*.php app/Http/Controllers/Voip/*.php routes/api.php routes/voip_api.php routes/voip_web.php routes/web.php routes/console.php config/ensha_voip.php database/migrations/2026_11_22_000070_ensha_voip_0450.php tests/Feature/Voip0450Test.php; do
  php -l "$file" >/dev/null
done
php <<'PHP'
<?php
require 'app/Voip/PhoneNumbers.php';
require 'app/Voip/SmartCommands.php';
use App\Voip\PhoneNumbers;
use App\Voip\SmartCommands;
if(!in_array('09123456789',PhoneNumbers::variants('۰۹۱۲۳۴۵۶۷۸۹'),true)) exit(1);
if(!str_contains(SmartCommands::routeTo('201')['commands'],"SetExten ('201')")) exit(1);
try { SmartCommands::routeTo("201');Exit('x"); exit(1); } catch (InvalidArgumentException) {}
if(SmartCommands::playAndExit('ensha-error')['ok']!=='1') exit(1);
echo "VOIP_PURE_PHP_SMOKE_PASS\n";
PHP
if [ -n "${ENSHA_FORBIDDEN_SIP_SECRET:-}" ] && grep -R -l "${ENSHA_FORBIDDEN_SIP_SECRET}" app/Voip app/Http/Controllers/Voip config/ensha_voip.php routes/voip* database/migrations/2026_11_22_000070_ensha_voip_0450.php voip-android-prototype 2>/dev/null; then
  echo 'SIP_SECRET_DETECTED'; exit 1
fi
if [[ -f vendor/autoload.php ]]; then
  php artisan route:list --path=voip >/dev/null
  php artisan test --filter=Voip0450Test
else
  echo 'LARAVEL_TESTS_NOT_RUN_NO_VENDOR'
fi
echo 'VOIP_PACKAGE_VERIFY_PASS'
