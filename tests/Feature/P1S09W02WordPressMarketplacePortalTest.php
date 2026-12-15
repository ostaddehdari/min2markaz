<?php

namespace Tests\Feature;

use App\Models\AppointmentSlot;
use App\Models\Assessment;
use App\Models\Centre;
use App\Models\CentreIntegration;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class P1S09W02WordPressMarketplacePortalTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private string $secret = 'wordpress-marketplace-test-secret-32-chars';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['appointments.lock_store' => 'array']);
    }

    public function test_public_counselor_directory_exposes_marketing_profile_without_internal_notes(): void
    {
        [$centre, , $counselor] = $this->fixture();
        $counselor->staffProfile()->create([
            'public_slug' => 'dr-safe', 'public_title' => 'مشاور خانواده', 'short_bio' => 'معرفی عمومی',
            'biography' => 'زندگی‌نامه عمومی', 'internal_notes' => 'محرمانه و غیرقابل نمایش',
            'languages' => ['فارسی'], 'audiences' => ['بزرگسال'], 'session_modes' => ['آنلاین'],
            'is_public' => true, 'is_featured' => true, 'public_sort_order' => 1,
        ]);

        $list = '/api/v1/centres/'.$centre->id.'/counselors?featured=1&limit=10';
        $this->signedGet($list)->assertOk()->assertJsonPath('data.0.slug', 'dr-safe')->assertJsonPath('data.0.featured', true);
        $detail = $this->signedGet('/api/v1/centres/'.$centre->id.'/counselors/dr-safe');
        $detail->assertOk()->assertJsonPath('data.biography', 'زندگی‌نامه عمومی');
        $this->assertStringNotContainsString('محرمانه', $detail->getContent());
        $this->assertArrayNotHasKey('internal_notes', $detail->json('data'));
    }

    public function test_paid_booking_is_reserved_then_confirmed_without_requiring_a_cash_register(): void
    {
        [$centre, $slot] = $this->fixture();
        $uri = '/api/v1/centres/'.$centre->id.'/commerce/bookings';
        $payload = ['slot_id' => $slot->id, 'wordpress_user_id' => 'wp-paid-1', 'first_name' => 'خریدار', 'last_name' => 'نوبت', 'phone' => '09121111111'];
        $created = $this->signedPost($uri, $payload, 'create-booking-intent-0000000001');
        $created->assertCreated()->assertJsonPath('booking.status', 'pending')->assertJsonPath('booking.amount', 500000);
        $intent = $created->json('booking.id');
        $this->assertSame(1, $slot->fresh()->booked_count);
        $this->assertDatabaseHas('appointments', ['status' => 'pending', 'payment_status' => 'unpaid']);

        $confirm = ['wordpress_user_id' => 'wp-paid-1', 'order_id' => 'WC-9001', 'payment_method' => 'zarinpal', 'payment_reference' => 'AUTH-1'];
        $this->signedPost('/api/v1/centres/'.$centre->id.'/commerce/bookings/'.$intent.'/confirm', $confirm, 'confirm-booking-intent-00000001')
            ->assertOk()->assertJsonPath('booking.status', 'confirmed');
        $this->assertDatabaseHas('appointments', ['status' => 'confirmed', 'payment_status' => 'paid', 'paid_amount' => 500000]);
        $this->assertDatabaseHas('payment_transactions', ['method' => 'online', 'amount' => 500000, 'cash_register_session_id' => null]);
        $this->assertDatabaseCount('payment_transactions', 1);

        $this->signedPost('/api/v1/centres/'.$centre->id.'/commerce/bookings/'.$intent.'/confirm', $confirm, 'confirm-booking-intent-00000002')
            ->assertOk()->assertJsonPath('booking.status', 'confirmed');
        $this->assertDatabaseCount('payment_transactions', 1);
    }

    public function test_a_new_checkout_releases_expired_holds_from_other_customers(): void
    {
        [$centre, $slot] = $this->fixture();
        $uri = '/api/v1/centres/'.$centre->id.'/commerce/bookings';
        $first = $this->signedPost($uri, ['slot_id' => $slot->id, 'wordpress_user_id' => 'wp-expired', 'first_name' => 'اول', 'last_name' => 'منقضی', 'phone' => '09121111112'], 'create-expired-intent-000000001');
        $first->assertCreated();
        DB::table('commerce_booking_intents')->where('public_id', $first->json('booking.id'))->update(['expires_at' => now()->subMinute()]);

        $second = $this->signedPost($uri, ['slot_id' => $slot->id, 'wordpress_user_id' => 'wp-next', 'first_name' => 'دوم', 'last_name' => 'جدید', 'phone' => '09121111113'], 'create-next-intent-00000000001');
        $second->assertCreated()->assertJsonPath('booking.status', 'pending');
        $this->assertDatabaseHas('commerce_booking_intents', ['public_id' => $first->json('booking.id'), 'status' => 'cancelled']);
        $this->assertSame(1, $slot->fresh()->booked_count);
    }

    public function test_paid_assessment_access_hides_answer_key_and_scores_a_submission_once(): void
    {
        [$centre] = $this->fixture();
        $assessment = $this->publishedAssessment($centre);
        $grant = ['wordpress_user_id' => 'wp-test-1', 'first_name' => 'مراجع', 'last_name' => 'آزمون', 'phone' => '09122222222',
            'assessment_id' => $assessment->public_id, 'order_id' => 'WC-TEST-1', 'order_item_id' => 'ITEM-1', 'expiry_days' => 30];
        $response = $this->signedPost('/api/v1/centres/'.$centre->id.'/commerce/assessments', $grant, 'grant-test-access-000000000001');
        $response->assertCreated()->assertJsonPath('assignment.status', 'not_started');
        $assignment = $response->json('assignment.id');

        $showUri = '/api/v1/centres/'.$centre->id.'/portal/assessments/'.$assignment.'?'.http_build_query(['wordpress_user_id' => 'wp-test-1'], '', '&', PHP_QUERY_RFC3986);
        $show = $this->signedGet($showUri);
        $show->assertOk()->assertJsonPath('data.sections.0.questions.0.options.1.label', 'زیاد');
        $this->assertStringNotContainsString('"score"', json_encode($show->json('data.sections'), JSON_UNESCAPED_UNICODE));
        $questionId = $show->json('data.sections.0.questions.0.id');
        $optionValue = $show->json('data.sections.0.questions.0.options.1.value');

        $submit = ['wordpress_user_id' => 'wp-test-1', 'answers' => [$questionId => [$optionValue]]];
        $this->signedPost('/api/v1/centres/'.$centre->id.'/portal/assessments/'.$assignment.'/submit', $submit, 'submit-paid-test-000000000001')
            ->assertOk()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.score', 4)->assertJsonPath('data.result_label', 'نیازمند پیگیری');
        $this->signedPost('/api/v1/centres/'.$centre->id.'/portal/assessments/'.$assignment.'/submit', $submit, 'submit-paid-test-000000000002')->assertUnprocessable();
        $this->assertDatabaseCount('assessment_responses', 1);
    }

    public function test_v033_reversed_group_scoring_does_not_expose_the_key_to_the_participant(): void
    {
        [$centre]=$this->fixture();$assessment=$this->publishedAssessment($centre);$version=$assessment->currentVersion;
        $question=$version->sections()->firstOrFail()->questions()->firstOrFail();
        $question->update(['settings'=>['reverse_score'=>true,'score_group'=>'گروه ۱','internal_key'=>'secret-key']]);
        $version->update(['interpretation_rules'=>[['min'=>0,'max'=>4,'label'=>'نتیجه کل'],['min'=>0,'max'=>4,'label'=>'نتیجه گروه','group'=>'گروه ۱']]]);
        $grant=['wordpress_user_id'=>'reverse-user','first_name'=>'مراجع','last_name'=>'نمونه','phone'=>'09123333333','assessment_id'=>$assessment->public_id,'order_id'=>'ORDER-R','order_item_id'=>'ITEM-R'];
        $assignment=$this->signedPost('/api/v1/centres/'.$centre->id.'/commerce/assessments',$grant,'grant-reverse-test-00000000001')->assertCreated()->json('assignment.id');
        $uri='/api/v1/centres/'.$centre->id.'/portal/assessments/'.$assignment;
        $show=$this->signedGet($uri.'?wordpress_user_id=reverse-user')->assertOk();
        $this->assertSame([],$show->json('data.sections.0.questions.0.settings'));
        $this->assertStringNotContainsString('secret-key',$show->getContent());
        $this->signedPost($uri.'/submit',['wordpress_user_id'=>'reverse-user','answers'=>[$question->public_id=>['low']]],'submit-reverse-test-0000000001')
            ->assertOk()->assertJsonPath('data.score',4)->assertJsonPath('data.result.groups.0.score',4)->assertJsonPath('data.result.groups.0.label','نتیجه گروه');
    }

    private function publishedAssessment(Centre $centre): Assessment
    {
        $manager = User::query()->where('centre_id', $centre->id)->where('role', 'manager')->firstOrFail();
        $assessment = Assessment::create(['public_id' => (string) Str::uuid(), 'centre_id' => $centre->id, 'code' => 'PAID-1', 'title' => 'آزمون نمونه', 'category' => 'سلامت روان', 'description' => 'توضیح عمومی', 'status' => 'published', 'created_by' => $manager->id]);
        $version = $assessment->versions()->create(['version_number' => 1, 'status' => 'published', 'estimated_minutes' => 5, 'scoring_method' => 'sum', 'minimum_score' => 0, 'maximum_score' => 4, 'interpretation_rules' => [['min' => 0, 'max' => 1, 'label' => 'عادی'], ['min' => 2, 'max' => 4, 'label' => 'نیازمند پیگیری']], 'published_at' => now(), 'published_by' => $manager->id, 'created_by' => $manager->id]);
        $section = $version->sections()->create(['title' => 'بخش اول', 'sort_order' => 10]);
        $question = $section->questions()->create(['public_id' => (string) Str::uuid(), 'prompt' => 'میزان نگرانی؟', 'type' => 'single_choice', 'is_required' => true, 'weight' => 2, 'sort_order' => 10]);
        $question->options()->createMany([['label' => 'کم', 'value' => 'low', 'score' => 0, 'sort_order' => 10], ['label' => 'زیاد', 'value' => 'high', 'score' => 2, 'sort_order' => 20]]);
        $assessment->update(['current_version_id' => $version->id]);

        return $assessment->fresh();
    }

    private function fixture(): array
    {
        $centre = Centre::query()->where('code', 'ENSHA-MAIN')->firstOrFail();
        CentreIntegration::updateOrCreate(['centre_id' => $centre->id, 'driver' => 'wordpress'], ['is_active' => true, 'settings' => [], 'secret_payload' => ['api_key' => $this->secret]]);
        $managerRole = Role::where('slug', 'manager')->firstOrFail();
        $manager = User::create(['first_name' => 'مدیر', 'last_name' => 'بازار', 'name' => 'مدیر بازار', 'phone' => '09120007101', 'password' => 'ValidPass123!', 'role' => 'manager', 'role_id' => $managerRole->id, 'centre_id' => $centre->id, 'status' => 'active', 'is_active' => true]);
        $manager->roleAssignments()->create(['role_id' => $managerRole->id, 'centre_id' => $centre->id]);
        $role = Role::where('slug', 'counselor')->firstOrFail();
        $counselor = User::create(['first_name' => 'مشاور', 'last_name' => 'بازار', 'name' => 'مشاور بازار', 'phone' => '09120007102', 'password' => 'ValidPass123!', 'role' => 'counselor', 'role_id' => $role->id, 'centre_id' => $centre->id, 'status' => 'active', 'is_active' => true]);
        $counselor->roleAssignments()->create(['role_id' => $role->id, 'centre_id' => $centre->id]);
        $category = DB::table('service_categories')->insertGetId(['centre_id' => $centre->id, 'name' => 'خدمات بازار', 'created_at' => now(), 'updated_at' => now()]);
        $topic = DB::table('service_topics')->insertGetId(['category_id' => $category, 'name' => 'مشاوره بازار', 'minimum_minutes' => 15, 'session_minutes' => 45, 'break_minutes' => 0, 'capacity' => 1, 'requires_room' => false, 'is_active' => true, 'price' => 500000, 'color' => '#0f766e', 'allowed_modes' => json_encode(['online']), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('counselor_topics')->insert(['user_id' => $counselor->id, 'topic_id' => $topic, 'centre_id' => $centre->id, 'is_active' => true]);
        $start = now()->addDays(2)->startOfHour();
        DB::table('counselor_shifts')->insert(['user_id' => $counselor->id, 'centre_id' => $centre->id, 'weekday' => $start->dayOfWeek, 'starts_at' => '00:00:00', 'ends_at' => '23:59:59', 'hourly_pay' => 0, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $slot = AppointmentSlot::create(['centre_id' => $centre->id, 'topic_id' => $topic, 'counselor_id' => $counselor->id, 'slot_date' => $start->toDateString(), 'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes(45), 'mode' => 'online', 'capacity' => 1, 'booked_count' => 0, 'status' => 'available']);

        return [$centre, $slot, $counselor];
    }

    private function signedGet(string $uri)
    {
        $headers = $this->signedHeaders('GET', $uri, '');

        return $this->getJson($uri, $headers);
    }

    private function signedPost(string $uri, array $payload, string $key)
    {
        $body = http_build_query($payload, '', '&');
        $headers = $this->signedHeaders('POST', $uri, $body);
        $headers['X-Ensha-Idempotency-Key'] = $key;
        $server = ['CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_ACCEPT' => 'application/json'];
        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return $this->call('POST', $uri, $payload, [], [], $server, $body);
    }

    private function signedHeaders(string $method, string $uri, string $body): array
    {
        $parts = parse_url($uri);
        parse_str($parts['query'] ?? '', $query);
        ksort($query);
        $timestamp = now()->timestamp;
        $nonce = Str::random(32);
        $canonical = implode("\n", [strtoupper($method), $parts['path'], http_build_query($query, '', '&', PHP_QUERY_RFC3986), (string) $timestamp, $nonce, hash('sha256', $body)]);

        return ['X-Ensha-Timestamp' => (string) $timestamp, 'X-Ensha-Nonce' => $nonce, 'X-Ensha-Signature' => hash_hmac('sha256', $canonical, $this->secret)];
    }
}
