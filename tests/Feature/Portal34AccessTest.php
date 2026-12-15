<?php
namespace Tests\Feature;
use App\Models\Appointment;
use App\Models\AppointmentSlot;
use App\Models\Centre;
use App\Models\Client;
use App\Models\Role;
use App\Models\SessionReportTemplate;
use App\Models\ProfileField;
use App\Models\User;
use App\Models\Permission;
use App\Models\Assessment;
use App\Models\AssessmentAssignment;
use App\Services\AppointmentBookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
class Portal34AccessTest extends TestCase {
 use RefreshDatabase;
 protected $seed=true;
 public function test_private_fields_never_leave_counselor_portal_even_with_direct_permission():void {
  config(['appointments.lock_store'=>'array']);[$c,$m,$client,$slot]=$this->fixture();
  $client->user->update(['national_id'=>'0041234567']);
  $a=app(AppointmentBookingService::class)->book($slot->id,$client->id,null,$m->id);
  $phone=ProfileField::create(['role'=>'client','label'=>'تلفن همراه','key'=>'contact_phone','field_type'=>'text','is_active'=>true,'sort_order'=>1]);
  $job=ProfileField::create(['role'=>'client','label'=>'شغل','key'=>'occupation','field_type'=>'text','is_active'=>true,'sort_order'=>2]);
  $client->user->profileValues()->create(['profile_field_id'=>$phone->id,'value'=>'09125554433']);
  $client->user->profileValues()->create(['profile_field_id'=>$job->id,'value'=>'پزشک']);
  $c->directPermissions()->attach(Permission::where('slug','payments.view')->firstOrFail());
  $response=$this->actingAs($c)->get(route('counselor.clients.show',$a));
  $response->assertOk()->assertSee('پزشک')->assertDontSee('0041234567')->assertDontSee('09125554433')->assertDontSee($client->user->phone);
  $this->get(route('clients.show',$client))->assertForbidden();
  $other=$this->makeUser('counselor',$slot->centre_id,'09126663999');
  $this->actingAs($other)->get(route('counselor.clients.show',$a))->assertNotFound();
  $this->assertEquals(0,Appointment::visibleTo($other)->count());
 }
 public function test_test_results_require_explicit_manager_grant_and_revocation_takes_effect():void {
  config(['appointments.lock_store'=>'array']);[$c,$m,$client,$slot]=$this->fixture();$a=app(AppointmentBookingService::class)->book($slot->id,$client->id,null,$m->id);
  $test=Assessment::create(['public_id'=>(string)Str::uuid(),'centre_id'=>$slot->centre_id,'code'=>'ACCESS34','title'=>'آزمون خصوصی مدیر','status'=>'draft','created_by'=>$m->id]);
  $version=$test->versions()->create(['version_number'=>1,'status'=>'draft','created_by'=>$m->id]);
  $assignment=AssessmentAssignment::create(['public_id'=>(string)Str::uuid(),'centre_id'=>$slot->centre_id,'assessment_id'=>$test->id,'assessment_version_id'=>$version->id,'client_id'=>$client->id,'external_reference'=>'portal34-access','external_reference_hash'=>hash('sha256','portal34-access'),'source'=>'manual','status'=>'submitted','score'=>15,'result_label'=>'نتیجه مجاز']);
  $this->actingAs($c)->get(route('counselor.clients.show',$a))->assertDontSee('آزمون خصوصی مدیر');
  $this->get(route('assessment-insights.counselor',[$a,$assignment]))->assertNotFound();
  $this->actingAs($m)->post(route('clients.test-access.save',$client),['assignment_id'=>$assignment->id,'counselor_ids'=>[$c->id]])->assertRedirect();
  $this->actingAs($c)->get(route('counselor.clients.show',$a))->assertSee('آزمون خصوصی مدیر')->assertSee('نتیجه مجاز');
  $this->get(route('counselor.tests.show',[$a,$assignment]))->assertOk()->assertSee('نتیجه مجاز');
  $this->get(route('assessment-insights.counselor',[$a,$assignment]))->assertOk()->assertSee('در انتظار');
  $this->actingAs($m)->post(route('clients.test-access.save',$client),['assignment_id'=>$assignment->id])->assertRedirect();
  $this->actingAs($c)->get(route('counselor.clients.show',$a))->assertDontSee('آزمون خصوصی مدیر');
  $this->get(route('counselor.tests.show',[$a,$assignment]))->assertNotFound();
  $this->get(route('assessment-insights.counselor',[$a,$assignment]))->assertNotFound();
 }
 public function test_only_own_center_manager_or_secretary_may_approve_leave_once():void {
  [$c,$m,$client,$slot]=$this->fixture();$start=now()->addDays(5)->setTime(9,0);$end=$start->copy()->addHours(2);
  $this->actingAs($c)->post(route('counselor.leave'),['starts_at'=>$start->format('Y-m-d H:i:s'),'ends_at'=>$end->format('Y-m-d H:i:s'),'reason'=>'مرخصی آزمایشی'])->assertRedirect();
  $id=DB::table('counselor_leave_requests')->where('counselor_id',$c->id)->value('id');
  $this->post(route('counselor.leave.review',$id),['decision'=>'approved'])->assertForbidden();
  $this->actingAs($m)->post(route('counselor.leave.review',$id),['decision'=>'approved'])->assertRedirect();
  $this->assertDatabaseHas('counselor_leaves',['user_id'=>$c->id,'centre_id'=>$slot->centre_id]);
  $before=DB::table('counselor_leaves')->count();$this->post(route('counselor.leave.review',$id),['decision'=>'approved'])->assertSessionHasErrors('decision');$this->assertSame($before,DB::table('counselor_leaves')->count());
 }
 public function test_admin_center_view_preserves_account_and_returns_to_global_dashboard():void {
  [$c,$m,$client,$slot]=$this->fixture();$admin=User::where('role','super_admin')->firstOrFail();$admin->update(['must_change_password'=>false]);
  $this->actingAs($admin)->post(route('admin.centre.enter',$slot->centre_id))->assertRedirect(route('dashboard'));
  $this->get(route('dashboard'))->assertOk();$this->assertDatabaseHas('users',['id'=>$admin->id,'role'=>'super_admin']);
  $this->post(route('admin.centre.exit'))->assertRedirect(route('dashboard'));$this->get(route('admin.financial.index'))->assertOk();
 }
    private function fixture(): array
    {
        $centre = Centre::where('code', 'ENSHA-MAIN')->firstOrFail();
        $manager = $this->makeUser('manager', $centre->id, '09126663101');
        $counselor = $this->makeUser('counselor', $centre->id, '09126663102');
        $clientUser = $this->makeUser('client', $centre->id, '09126663103');
        $client = Client::create(['user_id' => $clientUser->id, 'centre_id' => $centre->id, 'client_code' => 'CL-S34', 'status' => 'active']);
        $category = DB::table('service_categories')->insertGetId(['centre_id' => $centre->id, 'name' => 'Stage34', 'created_at' => now(), 'updated_at' => now()]);
        $topic = DB::table('service_topics')->insertGetId([
            'category_id' => $category, 'name' => 'گزارش بالینی', 'minimum_minutes' => 30, 'session_minutes' => 60,
            'break_minutes' => 0, 'capacity' => 1, 'requires_room' => false, 'is_active' => true, 'price' => 500000,
            'color' => '#5577dd', 'allowed_modes' => json_encode(['in_person']), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('counselor_topics')->insert(['user_id' => $counselor->id, 'topic_id' => $topic, 'centre_id' => $centre->id, 'is_active' => true]);
        $start = now()->addHour()->startOfMinute();
        DB::table('counselor_shifts')->insert([
            'user_id' => $counselor->id, 'centre_id' => $centre->id, 'weekday' => $start->dayOfWeek,
            'starts_at' => '00:00:00', 'ends_at' => '23:59:59', 'hourly_pay' => 0, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $slot = AppointmentSlot::create([
            'centre_id' => $centre->id, 'topic_id' => $topic, 'counselor_id' => $counselor->id,
            'slot_date' => $start->toDateString(), 'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes(45),
            'mode' => 'in_person', 'capacity' => 1, 'booked_count' => 0, 'status' => 'available',
        ]);
        return [$counselor, $manager, $client, $slot];
    }

    private function makeUser(string $roleSlug, int $centreId, string $phone): User
    {
        $role = Role::where('slug', $roleSlug)->firstOrFail();
        $user = User::create([
            'first_name' => 'کاربر', 'last_name' => $role->name, 'name' => 'کاربر '.$role->name,
            'phone' => $phone, 'password' => 'ValidPass123!', 'role' => $roleSlug, 'role_id' => $role->id,
            'centre_id' => $centreId, 'is_active' => true, 'status' => 'active', 'must_change_password' => false,
        ]);
        $user->roleAssignments()->create(['role_id' => $role->id, 'centre_id' => $centreId]);
        return $user;
    }
}
