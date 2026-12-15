<?php
namespace Tests\Feature;
use App\Models\AppointmentSlot;
use App\Models\Centre;
use App\Models\CentreBranch;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Services\AppointmentBookingService;
use App\Services\JalaliDate;
use App\Services\CounselorWorkingTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class SecretaryCalendarAvailabilityTest extends TestCase
{
 use RefreshDatabase;
 protected $seed=true;
 public function test_secretary_sidebar_is_collapsed_and_dashboard_has_only_the_two_requested_shortcuts():void
 {
  [$centre]=$this->fixture();$secretary=$this->user('secretary',$centre,'09127774199');
  $response=$this->actingAs($secretary)->get(route('dashboard'))->assertOk();
  $dom=new \DOMDocument();@$dom->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());$xpath=new \DOMXPath($dom);
  $this->assertStringContainsString('kt-sidebar-collapse',$xpath->query('//body')->item(0)->getAttribute('class'));
  $sidebar=$xpath->query('//*[@id="sidebar"]')->item(0)->textContent;
  foreach(['تعرفه و دستمزد','صندوق و دریافت‌ها','مراجعین و پرونده‌ها','کارکنان مرکز','تقویم نوبت‌ها','حضور و غیاب'] as $label)$this->assertStringNotContainsString($label,$sidebar);
  $links=$xpath->query('//*[@data-secretary-shortcuts]/a');$this->assertCount(2,$links);
  $this->assertSame('تقویم منشی',trim($links->item(0)->textContent));$this->assertSame('حضور کارکنان',trim($links->item(1)->textContent));
 }
 public function test_grid_windows_exclude_leave_and_unavailable_exceptions_in_branch_timezone():void
 {
  [$centre,$manager,$branch,$c,$client,$topic,$date]=$this->fixture();
  $from=Carbon::parse($date.' 10:00:00',$branch->effectiveTimezone())->timezone(config('app.timezone'));$to=$from->copy()->addMinutes(30);
  DB::table('counselor_leaves')->insert(['centre_id'=>$centre->id,'user_id'=>$c->id,'starts_at'=>$from,'ends_at'=>$to,'reason'=>'approved','created_at'=>now(),'updated_at'=>now()]);
  DB::table('schedule_exceptions')->insert(['centre_id'=>$centre->id,'branch_id'=>$branch->id,'user_id'=>$c->id,'exception_date'=>$date,'starts_at'=>'11:00:00','ends_at'=>'11:30:00','type'=>'unavailable','created_by'=>$manager->id,'created_at'=>now(),'updated_at'=>now()]);
  $response=$this->actingAs($manager)->getJson(route('appointments.calendar.api.availability',['branch_id'=>$branch->id,'start'=>$date,'end'=>Carbon::parse($date)->addDay()->toDateString(),'counselor_id'=>$c->id,'topic_id'=>$topic,'mode'=>'phone']))->assertOk();
  $response->assertJsonPath('timezone','Europe/London')->assertJsonCount(3,'resources.0.windows')
   ->assertJsonPath('resources.0.windows.0.start',$date.'T09:00:00')->assertJsonPath('resources.0.windows.0.end',$date.'T10:00:00')
   ->assertJsonPath('resources.0.windows.1.start',$date.'T10:30:00')->assertJsonPath('resources.0.windows.1.end',$date.'T11:00:00')
   ->assertJsonPath('resources.0.windows.2.start',$date.'T11:30:00')->assertJsonPath('resources.0.windows.2.end',$date.'T12:00:00');
 }
 public function test_forged_booking_before_shift_or_across_shift_end_is_rejected_without_creating_records():void
 {
  [$centre,$m,$branch,$c,$client,$topic,$date]=$this->fixture();$base=['branch_id'=>$branch->id,'counselor_id'=>$c->id,'topic_id'=>$topic,'appointment_date'=>$date,'duration_minutes'=>45,'mode'=>'phone','client_id'=>$client->id];
  $before=DB::table('appointments')->count();$slots=DB::table('appointment_slots')->count();
  foreach(['08:00','11:45'] as $time)$this->actingAs($m)->postJson(route('appointments.calendar.api.store'),[...$base,'start_time'=>$time])->assertStatus(409)->assertJsonValidationErrors('slot_id');
  $this->assertSame($before,DB::table('appointments')->count());$this->assertSame($slots,DB::table('appointment_slots')->count());
  $this->postJson(route('appointments.calendar.api.availability.check'),[...$base,'start_time'=>'11:45'])->assertStatus(422);
  $this->postJson(route('appointments.calendar.api.availability.check'),[...$base,'start_time'=>'09:00'])->assertOk()->assertJsonPath('bookable',true);
  $this->assertSame($before,DB::table('appointments')->count());
  $this->postJson(route('appointments.calendar.api.store'),[...$base,'start_time'=>'09:00'])->assertCreated();
 }
 public function test_closed_day_and_day_without_shift_return_no_free_windows():void
 {
  [$centre,$m,$branch,$c,$client,$topic,$date]=$this->fixture();
  DB::table('centre_closures')->insert(['centre_id'=>$centre->id,'starts_on'=>$date,'ends_on'=>$date,'reason'=>'closed','created_at'=>now(),'updated_at'=>now()]);
  $this->actingAs($m)->getJson(route('appointments.calendar.api.availability',['branch_id'=>$branch->id,'start'=>$date,'end'=>Carbon::parse($date)->addDay()->toDateString(),'counselor_id'=>$c->id]))->assertOk()->assertJsonCount(0,'resources.0.windows');
  $next=Carbon::parse($date)->addDay();$this->getJson(route('appointments.calendar.api.availability',['branch_id'=>$branch->id,'start'=>$next->toDateString(),'end'=>$next->copy()->addDay()->toDateString(),'counselor_id'=>$c->id]))->assertOk()->assertJsonCount(0,'resources.0.windows');
 }
 public function test_intervals_use_half_open_edges_without_spanning_a_gap():void
 {
  $this->assertSame([[540,600],[630,720]],CounselorWorkingTime::subtract([[540,720]],[[600,630]]));
  $this->assertSame([[540,720]],CounselorWorkingTime::subtract([[540,720]],[[720,780]]));
 }
    private function fixture(): array
    {
        config(['appointments.lock_store' => 'array']);
        DB::table('official_holidays')->delete();
        DB::table('centre_closures')->delete();
        $centre = Centre::where('code', 'ENSHA-MAIN')->firstOrFail();
        $centre->update(['timezone' => 'Asia/Tehran']);
        $branch = CentreBranch::create([
            'centre_id' => $centre->id, 'name' => 'شعبه لندن', 'code' => 'LONDON',
            'timezone' => 'Europe/London', 'is_default' => false, 'is_active' => true,
        ]);
        $manager = $this->user('manager', $centre, '09127774101');
        $counselor = $this->user('counselor', $centre, '09127774102');
        $clientUser = $this->user('client', $centre, '09127774103');
        $client = Client::create(['user_id' => $clientUser->id, 'centre_id' => $centre->id, 'client_code' => 'CL-W341', 'status' => 'active']);
        $categoryId = DB::table('service_categories')->insertGetId(['centre_id' => $centre->id, 'name' => 'Calendar-W341', 'created_at' => now(), 'updated_at' => now()]);
        $topicId = DB::table('service_topics')->insertGetId([
            'category_id' => $categoryId, 'name' => 'جلسه منطقه زمانی', 'minimum_minutes' => 15,
            'session_minutes' => 60, 'break_minutes' => 0, 'capacity' => 1, 'requires_room' => false,
            'is_active' => true, 'price' => 900000, 'color' => '#2563eb',
            'allowed_modes' => json_encode(['phone']), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('counselor_topics')->insert(['user_id' => $counselor->id, 'topic_id' => $topicId, 'centre_id' => $centre->id, 'is_active' => true]);
        $localDate = Carbon::now('Europe/London')->addDays(15)->toDateString();
        $weekday = Carbon::parse($localDate, 'Europe/London')->dayOfWeek;
        DB::table('counselor_shifts')->insert([
            'user_id' => $counselor->id, 'centre_id' => $centre->id, 'branch_id' => $branch->id,
            'weekday' => $weekday, 'starts_at' => '09:00:00', 'ends_at' => '12:00:00',
            'hourly_pay' => 0, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$centre, $manager, $branch, $counselor, $client, $topicId, $localDate];
    }

    private function user(string $slug, Centre $centre, string $phone): User
    {
        $role = Role::where('slug', $slug)->firstOrFail();
        $user = User::create([
            'first_name' => 'کاربر', 'last_name' => $role->name, 'name' => 'کاربر '.$role->name,
            'phone' => $phone, 'password' => 'ValidPass123!', 'role' => $slug, 'role_id' => $role->id,
            'centre_id' => $centre->id, 'is_active' => true, 'status' => 'active', 'must_change_password' => false,
        ]);
        $user->roleAssignments()->create(['role_id' => $role->id, 'centre_id' => $centre->id, 'branch_id' => null]);

        return $user;
    }
}
