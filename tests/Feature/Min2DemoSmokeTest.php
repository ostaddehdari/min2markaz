<?php
namespace Tests\Feature;
use App\Models\{DemoRequest,Centre,Role,User,Client,Appointment};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class Min2DemoSmokeTest extends TestCase {
 use RefreshDatabase;
 public function test_workflow():void {
  $this->get('/')->assertOk()->assertSee('مغز دوم');
  $this->post(route('demo.store'),['name'=>'Test Applicant','phone'=>'09120000991','centre_name'=>'Test Centre'])->assertRedirect();
  $d=DemoRequest::firstOrFail();
  $this->assertSame('pending',$d->status);
  $role=Role::where('slug','super_admin')->firstOrFail();
  $admin=User::create(['first_name'=>'Test','last_name'=>'Admin','name'=>'Test Admin','phone'=>'09120000992','password'=>'TestOnlyPass123!','role'=>'super_admin','role_id'=>$role->id,'is_active'=>true,'status'=>'active','must_change_password'=>false]);
  $admin->roleAssignments()->create(['role_id'=>$role->id,'centre_id'=>null]);
  $this->actingAs($admin)->get(route('admin.demo-requests.index'))->assertOk();
  $this->post(route('admin.demo-requests.provision',$d))->assertRedirect()->assertSessionHas('demo_credentials');
  $cred=session('demo_credentials');$d->refresh();
  $this->assertTrue((bool)$d->centre->is_demo);
  $this->assertSame(6,Client::where('centre_id',$d->centre_id)->count());
  $this->assertSame(6,Appointment::where('centre_id',$d->centre_id)->count());
  $this->post(route('admin.demo-requests.provision',$d))->assertStatus(409);
  $this->post(route('logout'));
  $this->post(route('login.store'),['phone'=>$cred['phone'],'password'=>$cred['password']])->assertSessionHasNoErrors()->assertRedirect();
  $this->assertAuthenticatedAs($d->demoUser);
  $this->get(route('dashboard'))->assertOk();
  $this->get(route('admin.demo-requests.index'))->assertForbidden();
  $this->post(route('demo.store'),['name'=>'Test','phone'=>'09120000993','centre_name'=>'Test'])->assertForbidden();
  $this->post(route('logout'))->assertRedirect();
  $this->actingAs($admin)->post(route('admin.demo-requests.close',$d))->assertRedirect(route('admin.demo-requests.index'))->assertSessionHas('success');
  $this->assertFalse((bool)$d->fresh()->centre->is_active);
 }
}
