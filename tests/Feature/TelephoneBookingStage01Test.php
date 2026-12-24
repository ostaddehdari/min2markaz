<?php

namespace Tests\Feature;

use App\Models\AppointmentSlot;
use App\Models\Centre;
use App\Models\CentreBranch;
use App\Models\CentreIntegration;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TelephoneBookingStage01Test extends TestCase
{
    use RefreshDatabase;
    protected $seed = true;
    private string $secret = 'telephone-stage01-test-secret-long-enough';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['appointments.lock_store' => 'array']);
    }

    public function test_catalog_is_branch_scoped_and_only_exposes_telephone_topics_and_active_slots(): void
    {
        [$centre, $a, $b, $cat, $topic, $counselor, $slot] = $this->fixture();
        $base = '/api/v1/centres/'.$centre->id.'/telephone';
        $this->signedGet($base.'/branches')->assertOk()->assertJsonCount(2, 'data');
        $this->signedGet($base.'/categories?branch_id='.$a->id)->assertOk()
            ->assertJsonPath('data.0.id', $cat)->assertJsonPath('data.0.topics.0.id', $topic);
        $this->signedGet($base.'/categories?branch_id='.$b->id)->assertOk()->assertJsonCount(0, 'data');
        $this->signedGet($base.'/counselors?branch_id='.$a->id.'&topic_id='.$topic)->assertOk()
            ->assertJsonPath('data.0.id', $counselor->id);
        $this->signedGet($base.'/counselors?branch_id='.$b->id.'&topic_id='.$topic)->assertOk()->assertJsonCount(0, 'data');
        $dates = 'branch_id='.$a->id.'&category_id='.$cat.'&topic_id='.$topic.'&counselor_id='.$counselor->id
            .'&from='.$slot->slot_date->toDateString().'&to='.$slot->slot_date->toDateString();
        $this->signedGet($base.'/availability?'.$dates)->assertOk()
            ->assertJsonPath('data.0.id', $slot->id)->assertJsonPath('data.0.amount', 500000);
        $this->signedGet($base.'/availability?'.str_replace('branch_id='.$a->id, 'branch_id='.$b->id, $dates))
            ->assertNotFound();
        $slot->update(['status' => 'blocked']);
        $this->signedGet($base.'/availability?'.$dates)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_catalog_materializes_phone_slots_from_weekly_shift_only_once(): void
    {
        [$centre, $branch, , $cat, $topic, $counselor, $slot] = $this->fixture();
        $date = $slot->slot_date->toDateString();
        $slot->delete();
        $uri = '/api/v1/centres/'.$centre->id.'/telephone/availability?branch_id='.$branch->id
            .'&category_id='.$cat.'&topic_id='.$topic.'&counselor_id='.$counselor->id
            .'&from='.$date.'&to='.$date;

        $first = $this->signedGet($uri)->assertOk()->assertJsonCount(1, 'data');
        $createdId = $first->json('data.0.id');
        $this->assertSame('phone', AppointmentSlot::findOrFail($createdId)->mode);
        $this->signedGet($uri)->assertOk()->assertJsonPath('data.0.id', $createdId)
            ->assertJsonCount(1, 'data');
        $this->assertSame(1, AppointmentSlot::where('centre_id', $centre->id)
            ->where('topic_id', $topic)->where('counselor_id', $counselor->id)
            ->whereDate('slot_date', $date)->count());
    }

    public function test_hold_is_idempotent_short_lived_and_cannot_be_confirmed_by_woocommerce_endpoint(): void
    {
        [$centre, $branch, , $cat, $topic, $counselor, $slot] = $this->fixture();
        $base = '/api/v1/centres/'.$centre->id;
        $payload = ['branch_id'=>$branch->id, 'category_id'=>$cat, 'topic_id'=>$topic,
            'counselor_id'=>$counselor->id, 'slot_id'=>$slot->id, 'wordpress_user_id'=>'wp-phone-1',
            'first_name'=>'مراجع', 'last_name'=>'تلفنی', 'phone'=>'09121112233'];
        $uri = $base.'/telephone/holds';
        $first = $this->signedPost($uri, $payload, 'telephone-stage-one-test-0001')
            ->assertCreated()->assertJsonPath('booking.status', 'pending');
        $id = $first->json('booking.id');
        $this->signedPost($uri, $payload, 'telephone-stage-one-test-0001')
            ->assertCreated()->assertJsonPath('booking.id', $id);
        $this->assertDatabaseCount('commerce_booking_intents', 1);
        $this->assertSame(1, $slot->fresh()->booked_count);
        $expires=\App\Models\CommerceBookingIntent::where('public_id',$id)->firstOrFail()->expires_at;
        // Current engine policy is 20 minutes; retain a strict upper and lower bound.
        $this->assertTrue(now()->addMinutes(19)->lt($expires));
        $this->assertTrue(now()->addMinutes(21)->gt($expires));
        $this->signedPost($base.'/commerce/bookings/'.$id.'/confirm',
            ['wordpress_user_id'=>'wp-phone-1','order_id'=>'FAKE-PAID'], 'telephone-fake-payment-0001')
            ->assertStatus(409);
        $this->assertDatabaseCount('payment_transactions', 0);
    }

    protected function fixture(): array
    {
        $centre = Centre::where('code', 'ENSHA-MAIN')->firstOrFail();
        CentreIntegration::updateOrCreate(['centre_id'=>$centre->id,'driver'=>'wordpress'],
            ['is_active'=>true,'settings'=>[],'secret_payload'=>['api_key'=>$this->secret]]);
        $a = CentreBranch::where('centre_id', $centre->id)->where('is_default', true)->firstOrFail();
        $b = CentreBranch::create(['centre_id'=>$centre->id, 'name'=>'شعبه دوم آزمون',
            'code'=>'SECOND-TEST', 'is_active'=>true, 'is_default'=>false, 'timezone'=>'Asia/Tehran']);
        $managerRole = Role::where('slug','manager')->firstOrFail();
        $manager = $this->newUser($centre, $managerRole, 'مدیر تست', '09129998801');
        $manager->roleAssignments()->create(['role_id'=>$managerRole->id,'centre_id'=>$centre->id,'branch_id'=>$a->id]);
        $role = Role::where('slug','counselor')->firstOrFail();
        $counselor = $this->newUser($centre, $role, 'مشاور تست', '09129998802');
        $counselor->roleAssignments()->create(['role_id'=>$role->id,'centre_id'=>$centre->id,'branch_id'=>$a->id]);
        $counselor->staffProfile()->create(['public_slug'=>'phone-stage01', 'public_title'=>'مشاور تلفنی',
            'session_modes'=>['phone'],'is_public'=>true, 'is_featured'=>false]);
        $cat = DB::table('service_categories')->insertGetId(['centre_id'=>$centre->id,
            'name'=>'دسته تلفنی آزمون','created_at'=>now(),'updated_at'=>now()]);
        $topic = DB::table('service_topics')->insertGetId(['category_id'=>$cat,'name'=>'خدمت تلفنی آزمون',
            'minimum_minutes'=>15,'session_minutes'=>45,'break_minutes'=>0,'capacity'=>1,'requires_room'=>false,
            'is_active'=>true,'price'=>500000,'color'=>'#0f766e','allowed_modes'=>json_encode(['phone']),
            'created_at'=>now(),'updated_at'=>now()]);
        DB::table('counselor_topics')->insert(['user_id'=>$counselor->id,'topic_id'=>$topic,
            'centre_id'=>$centre->id,'is_active'=>true]);
        $start = now()->addDays(3)->setTime(10, 0);
        DB::table('counselor_shifts')->insert(['user_id'=>$counselor->id,'centre_id'=>$centre->id,
            'branch_id'=>$a->id,'weekday'=>$start->dayOfWeek,'starts_at'=>'10:00:00','ends_at'=>'10:45:00',
            'hourly_pay'=>0,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        $slot = AppointmentSlot::create(['centre_id'=>$centre->id,'branch_id'=>$a->id,
            'topic_id'=>$topic,'counselor_id'=>$counselor->id,'slot_date'=>$start->toDateString(),
            'starts_at'=>$start,'ends_at'=>$start->copy()->addMinutes(45),'mode'=>'phone',
            'capacity'=>1,'booked_count'=>0,'status'=>'available']);
        return [$centre,$a,$b,$cat,$topic,$counselor,$slot];
    }

    private function newUser(Centre $centre, Role $role, string $name, string $phone): User
    {
        return User::create(['first_name'=>$name,'last_name'=>'آزمایشی','name'=>$name,
            'phone'=>$phone,'password'=>'ValidPass123!','role'=>$role->slug,'role_id'=>$role->id,
            'centre_id'=>$centre->id,'status'=>'active','is_active'=>true]);
    }

    protected function signedGet(string $uri)
    {
        return $this->getJson($uri, $this->headers('GET', $uri, ''));
    }

    protected function signedPost(string $uri, array $payload, string $key)
    {
        $body = http_build_query($payload, '', '&');
        $headers = $this->headers('POST', $uri, $body);
        $headers['X-Ensha-Idempotency-Key'] = $key;
        $server = ['CONTENT_TYPE'=>'application/x-www-form-urlencoded','HTTP_ACCEPT'=>'application/json'];
        foreach ($headers as $name=>$value) $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        return $this->call('POST', $uri, $payload, [], [], $server, $body);
    }

    private function headers(string $method, string $uri, string $body): array
    {
        $parts = parse_url($uri); parse_str($parts['query'] ?? '', $query); ksort($query);
        $timestamp = (string) now()->timestamp; $nonce = Str::random(32);
        $canonical = implode("\n", [$method, $parts['path'],
            http_build_query($query, '', '&', PHP_QUERY_RFC3986), $timestamp, $nonce, hash('sha256',$body)]);
        return ['X-Ensha-Timestamp'=>$timestamp, 'X-Ensha-Nonce'=>$nonce,
            'X-Ensha-Signature'=>hash_hmac('sha256',$canonical,$this->secret)];
    }
}
