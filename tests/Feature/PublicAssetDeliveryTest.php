<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicAssetDeliveryTest extends TestCase
{
    public function test_login_styles_and_javascript_are_delivered_when_web_server_forwards_them_to_laravel(): void
    {
        $this->get('/assets/vendors/keenicons/styles.bundle.css')
            ->assertOk()
            ->assertHeader('content-type', 'text/css; charset=UTF-8')
            ->assertHeader('x-content-type-options', 'nosniff');
        $this->get('/assets/css/styles.css')->assertOk()->assertHeader('content-type', 'text/css; charset=UTF-8');
        $this->get('/assets/css/core.bundle.css')->assertOk()->assertHeader('content-type', 'text/css; charset=UTF-8');
        $this->get('/css/ensha.css')->assertOk()->assertHeader('content-type', 'text/css; charset=UTF-8');
        $this->get('/js/ensha.js')->assertOk()->assertHeader('content-type', 'application/javascript; charset=UTF-8');
        $this->get('/favicon.ico')->assertOk()->assertHeader('content-type', 'image/x-icon');
    }

    public function test_calendar_library_is_delivered_from_public_assets_and_the_exact_legacy_url(): void
    {
        foreach (['/assets/vendors/daypilot/daypilot-javascript.min.js?v=0.35.1','/vendor/daypilot/daypilot-javascript.min.js'] as $url) {
            $this->get($url)->assertOk()
                ->assertHeader('content-type','application/javascript; charset=UTF-8')
                ->assertHeader('x-content-type-options','nosniff');
        }
        $this->get('/vendor/autoload.php')->assertNotFound();
        $this->get('/vendor/daypilot/../../autoload.php')->assertNotFound();
    }

    public function test_only_existing_allowlisted_public_files_are_delivered(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/public-test.png', 'PNG');

        $this->get('/storage/avatars/public-test.png')
            ->assertOk()
            ->assertHeader('content-type', 'image/png');
        $this->get('/css/missing.css')->assertNotFound();
        $this->get('/css/forbidden.php')->assertNotFound();
        $this->get('/assets/%2e%2e/.env')->assertNotFound();
    }
}
