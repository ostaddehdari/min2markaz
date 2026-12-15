<?php

namespace Tests\Feature;

use App\Models\AppointmentSlot;
use App\Models\Centre;
use App\Models\CentreIntegration;
use App\Models\ExternalIdentity;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class P1S06W01SecureWordPressBridgeTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private string $secret = 'wordpress-bridge-test-secret-with-32-characters';

    public function test_wordpress_connector_signs_requests_without_exposing_the_secret_header_or_setting_value(): void
    {
        $plugin = file_get_contents(base_path('integrations/wordpress/ensha-booking.php'));

        $this->assertStringContainsString('X-Ensha-Signature', $plugin);
        $this->assertStringContainsString('X-Ensha-Idempotency-Key', $plugin);
        $this->assertStringContainsString('data-idempotency', $plugin);
        $this->assertStringNotContainsString("'X-Ensha-Key'=>", $plugin);
        $this->assertStringNotContainsString('value="<?php echo esc_attr(get_option(\'ensha_booking_api_key\'))', $plugin);
    }

    public function test_unsigned_expired_tampered_and_replayed_requests_are_rejected(): void
    {
        [$centre] = $this->fixture();
        $uri = '/api/v1/centres/'.$centre->id.'/availability?to='.now()->addDays(2)->toDateString().'&from='.now()->addDay()->toDateString();

        $this->getJson($uri)->assertUnauthorized();

        $expired = $this->signedHeaders('GET', $uri, '', now()->subMinutes(10)->timestamp, Str::random(32));
        $this->getJson($uri, $expired)->assertUnauthorized();

        $nonce = Str::random(32);
        $headers = $this->signedHeaders('GET', $uri, '', now()->timestamp, $nonce);
        $tampered = $headers;
        $tampered['X-Ensha-Signature'] = str_repeat('0', 64);
        $this->getJson($uri, $tampered)->assertUnauthorized();

        $this->getJson($uri, $headers)->assertOk();
        $this->getJson($uri, $headers)->assertStatus(409);
        $this->assertDatabaseCount('wordpress_request_nonces', 1);
    }

    public function test_booking_is_idempotent_and_same_key_cannot_be_reused_for_other_payload(): void
    {
        [$centre, $slot] = $this->fixture();
        $uri = '/api/v1/centres/'.$centre->id.'/appointments';
        $idempotencyKey = Str::random(32);
        $payload = [
            'slot_id' => $slot->id,
            'wordpress_user_id' => 'wp-user-1001',
            'first_name' => 'مراجع',
            'last_name' => 'وردپرس',
            'phone' => '09121112233',
            'email' => 'wp-user@example.test',
            'notes' => 'رزرو امضاشده',
        ];
        $body = http_build_query($payload, '', '&');

        $first = $this->signedCall('POST', $uri, $body, $idempotencyKey);
        $first->assertCreated();

        $second = $this->signedCall('POST', $uri, $body, $idempotencyKey);
        $second->assertCreated()->assertHeader('X-Ensha-Idempotent-Replay', 'true');
        $this->assertSame($first->json(), $second->json());
        $this->assertDatabaseCount('appointments', 1);

        $changed = http_build_query([...$payload, 'notes' => 'بدنه متفاوت'], '', '&');
        $this->signedCall('POST', $uri, $changed, $idempotencyKey)->assertStatus(409);
        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_mutating_request_requires_idempotency_key(): void
    {
        [$centre, $slot] = $this->fixture();
        $uri = '/api/v1/centres/'.$centre->id.'/appointments';
        $body = http_build_query([
            'slot_id' => $slot->id,
            'wordpress_user_id' => 'wp-user-1002',
            'first_name' => 'کاربر',
            'last_name' => 'بدون کلید',
            'phone' => '09121112234',
        ], '', '&');

        $this->signedCall('POST', $uri, $body)->assertStatus(422);
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_portal_lists_reschedules_and_cancels_only_the_linked_clients_appointments(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        [$centre, $source] = $this->fixture();
        $bookingBody = http_build_query([
            'slot_id' => $source->id,
            'wordpress_user_id' => 'wp-portal-owner',
            'first_name' => 'مالک',
            'last_name' => 'نوبت',
            'phone' => '09121112235',
            'email' => 'portal-owner@example.test',
        ], '', '&');
        $booked = $this->signedCall('POST', '/api/v1/centres/'.$centre->id.'/appointments', $bookingBody, Str::random(32));
        $booked->assertCreated();
        $publicId = (string) $booked->json('appointment_id');

        $listUri = '/api/v1/centres/'.$centre->id.'/portal/appointments?'.http_build_query([
            'wordpress_user_id' => 'wp-portal-owner',
        ], '', '&', PHP_QUERY_RFC3986);
        $headers = $this->signedHeaders('GET', $listUri, '', now()->timestamp, Str::random(32));
        $this->getJson($listUri, $headers)
            ->assertOk()
            ->assertJsonPath('data.0.id', $publicId)
            ->assertJsonPath('data.0.can_cancel', true)
            ->assertJsonPath('data.0.can_reschedule', true);

        $target = $source->replicate();
        $target->starts_at = $source->starts_at->copy()->addHours(2);
        $target->ends_at = $source->ends_at->copy()->addHours(2);
        $target->booked_count = 0;
        $target->status = 'available';
        $target->save();

        $rescheduleBody = http_build_query([
            'wordpress_user_id' => 'wp-portal-owner',
            'slot_id' => $target->id,
            'reason' => 'انتخاب زمان بهتر',
        ], '', '&');
        $this->signedCall('POST', '/api/v1/centres/'.$centre->id.'/portal/appointments/'.$publicId.'/reschedule', $rescheduleBody, Str::random(32))
            ->assertOk()
            ->assertJsonPath('appointment.start', $target->starts_at->toIso8601String());
        $this->assertDatabaseHas('appointments', ['public_id' => $publicId, 'slot_id' => $target->id]);
        $this->assertSame(0, $source->fresh()->booked_count);
        $this->assertSame(1, $target->fresh()->booked_count);

        $otherBody = http_build_query([
            'wordpress_user_id' => 'wp-other-user',
            'reason' => 'تلاش برای لغو نوبت دیگری',
        ], '', '&');
        $this->signedCall('POST', '/api/v1/centres/'.$centre->id.'/portal/appointments/'.$publicId.'/cancel', $otherBody, Str::random(32))
            ->assertNotFound();

        $cancelBody = http_build_query([
            'wordpress_user_id' => 'wp-portal-owner',
            'reason' => 'انصراف مراجع',
        ], '', '&');
        $idempotencyKey = Str::random(32);
        $first = $this->signedCall('POST', '/api/v1/centres/'.$centre->id.'/portal/appointments/'.$publicId.'/cancel', $cancelBody, $idempotencyKey);
        $first->assertOk()->assertJsonPath('appointment.status', 'cancelled');
        $this->signedCall('POST', '/api/v1/centres/'.$centre->id.'/portal/appointments/'.$publicId.'/cancel', $cancelBody, $idempotencyKey)
            ->assertOk()->assertHeader('X-Ensha-Idempotent-Replay', 'true');
        $this->assertSame(0, $target->fresh()->booked_count);
        $this->assertDatabaseHas('appointments', ['public_id' => $publicId, 'status' => 'cancelled']);
    }

    public function test_portal_intake_is_scoped_upserted_and_exposed_by_elementor_widgets(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        [$centre, $slot] = $this->fixture();
        $bookingBody = http_build_query([
            'slot_id' => $slot->id,
            'wordpress_user_id' => 'wp-intake-owner',
            'first_name' => 'مراجع',
            'last_name' => 'پذیرش',
            'phone' => '09121112236',
        ], '', '&');
        $this->signedCall('POST', '/api/v1/centres/'.$centre->id.'/appointments', $bookingBody, Str::random(32))->assertCreated();
        $clientId = ExternalIdentity::query()->where('external_id', 'wp-intake-owner')->value('client_id');

        $draftBody = http_build_query([
            'wordpress_user_id' => 'wp-intake-owner',
            'status' => 'draft',
            'referral_source' => 'معرفی دوستان',
            'preferred_contact' => 'sms',
            'presenting_concern' => 'نیاز به راهنمایی اولیه',
            'emergency_name' => 'همراه مراجع',
            'emergency_phone' => '09120000000',
        ], '', '&');
        $this->signedCall('POST', '/api/v1/centres/'.$centre->id.'/portal/intake', $draftBody, Str::random(32))
            ->assertOk()->assertJsonPath('data.status', 'draft');

        $completeBody = http_build_query([
            'wordpress_user_id' => 'wp-intake-owner',
            'status' => 'complete',
            'referral_source' => 'معرفی دوستان',
            'preferred_contact' => 'sms',
            'presenting_concern' => 'نیاز به راهنمایی تکمیل‌شده',
            'medical_notes' => 'حساسیت دارویی گزارش نشده است',
            'emergency_name' => 'همراه مراجع',
            'emergency_phone' => '09120000000',
        ], '', '&');
        $this->signedCall('POST', '/api/v1/centres/'.$centre->id.'/portal/intake', $completeBody, Str::random(32))
            ->assertOk()->assertJsonPath('data.status', 'complete');
        $this->assertDatabaseCount('client_intakes', 1);
        $this->assertDatabaseHas('client_intakes', [
            'client_id' => $clientId,
            'intake_number' => 'WP-PORTAL-'.$clientId,
            'status' => 'complete',
        ]);
        $this->assertDatabaseHas('emergency_contacts', [
            'client_id' => $clientId,
            'full_name' => 'همراه مراجع',
            'phone' => '09120000000',
            'notes' => 'ثبت توسط مراجع در پرتال WordPress',
        ]);

        $showUri = '/api/v1/centres/'.$centre->id.'/portal/intake?'.http_build_query([
            'wordpress_user_id' => 'wp-intake-owner',
        ], '', '&', PHP_QUERY_RFC3986);
        $headers = $this->signedHeaders('GET', $showUri, '', now()->timestamp, Str::random(32));
        $this->getJson($showUri, $headers)
            ->assertOk()
            ->assertJsonPath('data.preferred_contact', 'sms')
            ->assertJsonPath('data.presenting_concern', 'نیاز به راهنمایی تکمیل‌شده');

        $plugin = file_get_contents(base_path('integrations/wordpress/ensha-booking.php'));
        $this->assertStringContainsString("add_shortcode('ensha_appointments'", $plugin);
        $this->assertStringContainsString("add_shortcode('ensha_intake'", $plugin);
        $this->assertStringContainsString("add_action('elementor/widgets/register'", $plugin);
        $this->assertStringContainsString('Ensha_Appointments_Elementor_Widget', $plugin);
        $this->assertStringContainsString('Ensha_Intake_Elementor_Widget', $plugin);
    }

    public function test_woocommerce_credit_grant_is_idempotent_and_visible_in_the_client_portal(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        [$centre, $slot] = $this->fixture();
        $uri = '/api/v1/centres/'.$centre->id.'/commerce/credits';
        $payload = [
            'wordpress_user_id' => 'wp-credit-owner',
            'first_name' => 'خریدار',
            'last_name' => 'اعتبار',
            'phone' => '09121112237',
            'email' => 'credit-owner@example.test',
            'order_id' => 'WC-4101',
            'order_item_id' => 'ITEM-9',
            'product_id' => 91,
            'product_name' => 'بسته سه جلسه مشاوره',
            'topic_id' => $slot->topic_id,
            'units' => 3,
            'expiry_days' => 90,
        ];
        $body = http_build_query($payload, '', '&');

        $first = $this->signedCall('POST', $uri, $body, 'wc-credit-4101-item-9');
        $first->assertCreated()
            ->assertJsonPath('credit.granted_units', 3)
            ->assertJsonPath('credit.available_units', 3);
        $creditId = (string) $first->json('credit.id');

        $this->signedCall('POST', $uri, $body, 'wc-credit-4101-item-9')
            ->assertCreated()
            ->assertHeader('X-Ensha-Idempotent-Replay', 'true')
            ->assertJsonPath('credit.id', $creditId);
        $this->signedCall('POST', $uri, $body, 'wc-credit-4101-item-9-retry')
            ->assertCreated()
            ->assertJsonPath('credit.id', $creditId);

        $this->assertDatabaseCount('service_credit_accounts', 1);
        $this->assertDatabaseCount('service_credit_entries', 1);
        $this->assertDatabaseHas('service_credit_accounts', [
            'public_id' => $creditId,
            'granted_units' => 3,
            'consumed_units' => 0,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('service_credit_entries', [
            'type' => 'grant',
            'signed_units' => 3,
            'idempotency_key' => 'wc-credit-4101-item-9',
        ]);

        $changedBody = http_build_query([...$payload, 'units' => 4], '', '&');
        $this->signedCall('POST', $uri, $changedBody, 'wc-credit-4101-item-9-changed')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('external_reference');
        $this->assertDatabaseCount('service_credit_accounts', 1);

        $balanceUri = '/api/v1/centres/'.$centre->id.'/portal/credits?'.http_build_query([
            'wordpress_user_id' => 'wp-credit-owner',
        ], '', '&', PHP_QUERY_RFC3986);
        $headers = $this->signedHeaders('GET', $balanceUri, '', now()->timestamp, Str::random(32));
        $this->getJson($balanceUri, $headers)
            ->assertOk()
            ->assertJsonPath('total_available', 3)
            ->assertJsonPath('data.0.id', $creditId)
            ->assertJsonPath('data.0.available_units', 3)
            ->assertJsonPath('data.0.topic.id', $slot->topic_id);
    }

    public function test_wordpress_plugin_contains_woocommerce_credit_hooks_and_portal_widget(): void
    {
        $plugin = file_get_contents(base_path('integrations/wordpress/ensha-booking.php'));

        $this->assertStringContainsString('Version: 0.33.0', $plugin);
        $this->assertStringContainsString("add_action('woocommerce_payment_complete'", $plugin);
        $this->assertStringContainsString("add_action('woocommerce_order_status_completed'", $plugin);
        $this->assertStringContainsString("'_ensha_credit_units'", $plugin);
        $this->assertStringContainsString("'_ensha_topic_id'", $plugin);
        $this->assertStringContainsString("add_shortcode('ensha_credits'", $plugin);
        $this->assertStringContainsString('Ensha_Credits_Elementor_Widget', $plugin);
        $this->assertStringContainsString("'wc-credit-'.hash('sha256', \$order->get_id().':'.\$item_id)", $plugin);
        $this->assertStringContainsString("add_shortcode('ensha_counselors'", $plugin);
        $this->assertStringContainsString("add_shortcode('ensha_tests'", $plugin);
        $this->assertStringContainsString("add_shortcode('ensha_my_tests'", $plugin);
        $this->assertStringContainsString('_ensha_booking_intent_id', $plugin);
        $this->assertStringContainsString('_ensha_assessment_id', $plugin);
    }

    private function signedCall(string $method, string $uri, string $body, ?string $idempotencyKey = null)
    {
        $headers = $this->signedHeaders($method, $uri, $body, now()->timestamp, Str::random(32));
        if ($idempotencyKey !== null) {
            $headers['X-Ensha-Idempotency-Key'] = $idempotencyKey;
        }

        $server = ['CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_ACCEPT' => 'application/json'];
        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }

        parse_str($body, $parameters);

        return $this->call($method, $uri, $parameters, [], [], $server, $body);
    }

    private function signedHeaders(string $method, string $uri, string $body, int $timestamp, string $nonce): array
    {
        $parts = parse_url($uri);
        parse_str($parts['query'] ?? '', $query);
        $canonical = implode("\n", [
            strtoupper($method),
            $parts['path'],
            http_build_query($this->sortQuery($query), '', '&', PHP_QUERY_RFC3986),
            (string) $timestamp,
            $nonce,
            hash('sha256', $body),
        ]);

        return [
            'X-Ensha-Timestamp' => (string) $timestamp,
            'X-Ensha-Nonce' => $nonce,
            'X-Ensha-Signature' => hash_hmac('sha256', $canonical, $this->secret),
        ];
    }

    private function sortQuery(array $query): array
    {
        ksort($query);
        foreach ($query as $key => $value) {
            if (is_array($value)) {
                $query[$key] = $this->sortQuery($value);
            }
        }

        return $query;
    }

    private function fixture(): array
    {
        config(['appointments.lock_store' => 'array']);
        $centre = Centre::query()->where('code', 'ENSHA-MAIN')->firstOrFail();
        CentreIntegration::query()->updateOrCreate(
            ['centre_id' => $centre->id, 'driver' => 'wordpress'],
            ['is_active' => true, 'settings' => [], 'secret_payload' => ['api_key' => $this->secret]],
        );

        $managerRole = Role::query()->where('slug', 'manager')->firstOrFail();
        $manager = User::query()->create([
            'first_name' => 'مدیر', 'last_name' => 'پل', 'name' => 'مدیر پل',
            'phone' => '09120006101', 'password' => 'ValidPass123!', 'role' => 'manager',
            'role_id' => $managerRole->id, 'centre_id' => $centre->id,
            'status' => 'active', 'is_active' => true, 'must_change_password' => false,
        ]);
        $manager->roleAssignments()->create(['role_id' => $managerRole->id, 'centre_id' => $centre->id]);

        $counselorRole = Role::query()->where('slug', 'counselor')->firstOrFail();
        $counselor = User::query()->create([
            'first_name' => 'مشاور', 'last_name' => 'پل', 'name' => 'مشاور پل',
            'phone' => '09120006102', 'password' => 'ValidPass123!', 'role' => 'counselor',
            'role_id' => $counselorRole->id, 'centre_id' => $centre->id,
            'status' => 'active', 'is_active' => true, 'must_change_password' => false,
        ]);
        $counselor->roleAssignments()->create(['role_id' => $counselorRole->id, 'centre_id' => $centre->id]);

        $categoryId = DB::table('service_categories')->insertGetId([
            'centre_id' => $centre->id, 'name' => 'خدمات پل', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $topicId = DB::table('service_topics')->insertGetId([
            'category_id' => $categoryId, 'name' => 'مشاوره پل', 'minimum_minutes' => 15,
            'session_minutes' => 45, 'break_minutes' => 0, 'capacity' => 1,
            'requires_room' => false, 'is_active' => true, 'price' => 500000,
            'color' => '#3366ff', 'allowed_modes' => json_encode(['online']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('counselor_topics')->insert([
            'user_id' => $counselor->id, 'topic_id' => $topicId, 'centre_id' => $centre->id, 'is_active' => true,
        ]);
        $start = now()->addDays(2)->startOfHour();
        DB::table('counselor_shifts')->insert([
            'user_id' => $counselor->id, 'centre_id' => $centre->id, 'weekday' => $start->dayOfWeek,
            'starts_at' => '00:00:00', 'ends_at' => '23:59:59', 'hourly_pay' => 0,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $slot = AppointmentSlot::query()->create([
            'centre_id' => $centre->id, 'topic_id' => $topicId, 'counselor_id' => $counselor->id,
            'slot_date' => $start->toDateString(), 'starts_at' => $start,
            'ends_at' => $start->copy()->addMinutes(45), 'mode' => 'online',
            'capacity' => 1, 'booked_count' => 0, 'status' => 'available',
        ]);

        return [$centre, $slot];
    }
}
