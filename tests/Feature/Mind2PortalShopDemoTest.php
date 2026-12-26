<?php
namespace Tests\Feature;
use App\Models\{Assessment,AssessmentAssignment,BranchIntegration,Centre,CentreBranch,Client,Mind2AssessmentOrder,Role,User};
use App\Services\Mind2\DemoSiteProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;
class Mind2PortalShopDemoTest extends TestCase {
 use RefreshDatabase;
 private function centre($code,$demo=false){
  $c=Centre::create(['name'=>$code,'code'=>$code,'timezone'=>'Asia/Tehran','is_active'=>true]);$c->forceFill(['is_demo'=>$demo])->save();return $c;
 }
 private function user($centre,$phone,$roleSlug='client',$demo=false){
  $role=Role::where('slug',$roleSlug)->firstOrFail();
  $u=User::create(['name'=>'Test '.$phone,'first_name'=>'Test','last_name'=>'Client','phone'=>$phone,'password'=>'Testing*Password123','role'=>$roleSlug,'role_id'=>$role->id,'centre_id'=>$centre->id,'is_active'=>true,'status'=>'active','must_change_password'=>false,'metadata'=>['demo_account'=>$demo]]);
  $u->roleAssignments()->create(['role_id'=>$role->id,'centre_id'=>$centre->id]);return $u;
 }
 private function site($centre,$slug){return $centre->sites()->create(['slug'=>$slug,'status'=>'published','published_at'=>now(),'settings'=>['title'=>$slug]]);}
 private function product($centre,$manager,$price=0){
  $a=Assessment::create(['centre_id'=>$centre->id,'public_id'=>(string)Str::uuid(),'code'=>(string)Str::uuid(),'title'=>'Native test','status'=>'published','sale_price'=>$price,'currency'=>'IRR','sale_enabled'=>true,'commerce_configured'=>true,'created_by'=>$manager->id]);
  $v=$a->versions()->create(['version_number'=>1,'status'=>'published','scoring_method'=>'sum','minimum_score'=>0,'maximum_score'=>1,'created_by'=>$manager->id,'published_at'=>now()]);
  $sec=$v->sections()->create(['title'=>'Questions','sort_order'=>1]);$q=$sec->questions()->create(['public_id'=>(string)Str::uuid(),'prompt'=>'Question','type'=>'single_choice','is_required'=>true,'weight'=>1]);
  $q->options()->create(['label'=>'Yes','value'=>'yes','score'=>1]);$a->update(['current_version_id'=>$v->id]);return [$a,$q];
 }
 public function test_native_portal_is_owned_and_registration_creates_only_own_record():void{
  $c=$this->centre('PORTAL');$s=$this->site($c,'portal-test');$other=$this->site($this->centre('OTHER'),'other-portal');$base='/sites/'.$s->slug;
  $u=$this->user($c,'09120003401');$v=$this->user($c,'09120003402');
  $this->get($base.'/account/sign-in')->assertRedirect(route('login'));$this->assertSame($base.'/account',session('url.intended'));
  $this->getJson($base.'/account/data')->assertUnauthorized();
  $this->actingAs($u)->getJson($base.'/account/data')->assertOk()->assertJsonPath('profile.phone',$u->phone);
  $this->getJson('/sites/'.$other->slug.'/account/data')->assertForbidden();
  $this->postJson($base.'/account/profile',['preferred_contact'=>'sms'])->assertOk();
  $this->postJson($base.'/account/intake',['status'=>'complete','presenting_concern'=>'Test intake'])->assertOk();
  $this->postJson($base.'/account/message',['body'=>'Test message'])->assertOk();
  $this->getJson($base.'/account/data')->assertJsonPath('messages.0.body','Test message')->assertJsonPath('intake.presenting_concern','Test intake');
  $this->actingAs($v)->getJson($base.'/account/data')->assertOk()->assertJsonCount(0,'messages')->assertJsonPath('intake',null);
  $this->get('/centres/'.$c->id.'/portal-inbox')->assertForbidden();
  $m=$this->user($c,'09120003406','manager');$this->actingAs($m)->get('/centres/'.$c->id.'/portal-inbox')->assertOk()->assertSee('Test message');
 }
 public function test_catalog_checkout_callback_owner_and_assessment_final_submission():void{
  $c=$this->centre('SHOP');$s=$this->site($c,'shop-test');$base='/sites/'.$s->slug;
  $manager=$this->user($c,'09120003403','manager');$u=$this->user($c,'09120003404');$other=$this->user($c,'09120003405');
  [$a,$q]=$this->product($c,$manager,500000);
  $branch=CentreBranch::create(['centre_id'=>$c->id,'name'=>'Main','code'=>'MAIN','timezone'=>'Asia/Tehran','is_active'=>true,'is_default'=>true]);
  BranchIntegration::create(['centre_id'=>$c->id,'branch_id'=>$branch->id,'category'=>'payment','driver'=>'zarinpal','is_active'=>true,'secret_payload'=>['merchant_id'=>'11111111-1111-4111-8111-111111111111']]);
  $this->getJson($base.'/data/shop')->assertOk()->assertJsonPath('data.0.id',$a->public_id);
  $this->getJson($base.'/data/shop/'.$a->public_id)->assertOk()->assertJsonPath('price',500000);
  config(['app.url'=>'https://mind2.example.test']);$authority=str_repeat('Z',36);
  Http::fake(['https://api.zarinpal.com/pg/v4/payment/request.json'=>Http::response(['data'=>['code'=>100,'authority'=>$authority]],200),'https://api.zarinpal.com/pg/v4/payment/verify.json'=>Http::response(['data'=>['code'=>100,'ref_id'=>12345678]],200)]);
  $d=['items'=>[$a->public_id],'key'=>(string)Str::uuid(),'amount'=>1];
  $id=$this->actingAs($u)->postJson($base.'/shop/checkout',$d)->assertCreated()->assertJsonPath('amount',500000)->assertJsonPath('status','pending')->json('id');
  $this->postJson($base.'/shop/checkout',$d)->assertOk()->assertJsonPath('id',$id);
  $this->get('/assessment-shop/payment-return/'.$id.'?Status=OK&Authority=bad')->assertNotFound();
  $callback='/assessment-shop/payment-return/'.$id.'?Status=OK&Authority='.$authority;
  $this->get($callback)->assertRedirect();$this->get($callback)->assertRedirect();Http::assertSentCount(2);
  $this->getJson($base.'/shop/orders/'.$id)->assertOk()->assertJsonPath('status','paid')->assertJsonPath('reference','12345678');
  $assignment=AssessmentAssignment::where('centre_id',$c->id)->where('assessment_id',$a->id)->firstOrFail();
  $link=$this->getJson($base.'/account/tests/'.$assignment->public_id.'/link')->assertOk()->json('url');
  $test=$base.'/account/tests/'.$assignment->public_id;
  $this->get($link)->assertRedirect();$this->getJson($test.'/data')->assertOk()->assertJsonMissingPath('score')->assertJsonPath('sections.0.questions.0.id',$q->public_id);
  $this->actingAs($other)->getJson($test.'/data')->assertNotFound();
  $this->get($link)->assertNotFound();$this->getJson($base.'/shop/orders/'.$id)->assertNotFound();
  $this->actingAs($u)->postJson($test.'/save',['answers'=>[$q->public_id=>['yes']]])->assertOk()->assertJsonPath('status','in_progress');
  $this->getJson($test.'/data')->assertJsonPath('sections.0.questions.0.answer.0','yes');
  $this->postJson($test.'/submit',['answers'=>[$q->public_id=>['yes']]])->assertOk()->assertJsonPath('status','submitted');
  $this->postJson($test.'/submit',['answers'=>[]])->assertOk()->assertJsonPath('status','submitted');
  $this->assertDatabaseCount('mind2_assessment_orders',1);
  $doc=\App\Models\AssessmentReportDocument::create(['public_id'=>(string)Str::uuid(),'centre_id'=>$c->id,'title'=>'Published result','snapshot'=>['title'=>'Published result','score'=>1],'checksum'=>str_repeat('a',64),'created_by'=>$manager->id]);
  $delivery=\App\Models\AssessmentDelivery::create(['public_id'=>(string)Str::uuid(),'centre_id'=>$c->id,'client_id'=>$assignment->client_id,'assignment_id'=>$assignment->id,'delivery_key'=>'assignment:'.$assignment->id,'status'=>'ready','document_id'=>$doc->id]);
  $report=$base.'/account/reports/'.$delivery->public_id.'/data';$this->getJson($report)->assertOk()->assertJsonPath('snapshot.score',1);$this->actingAs($other)->getJson($report)->assertNotFound();
 }
 public function test_demo_provisions_editable_documents_synthetic_orders_and_expires():void{
  $c=$this->centre('DEMO-NATIVE',true);$m=$this->user($c,'00012345678','manager',true);$u=$this->user($c,'00012345679','client',true);
  Client::create(['centre_id'=>$c->id,'user_id'=>$u->id,'client_code'=>'SYNTHETIC','status'=>'active','created_by'=>$m->id]);
  $s=app(DemoSiteProvisioner::class)->provision($c,$m);$base='/sites/'.$s->slug;
  $this->assertSame(4,$s->documents()->count());$this->assertSame($s->id,app(DemoSiteProvisioner::class)->provision($c,$m)->id);
  $this->assertDatabaseHas('mind2_assessment_orders',['site_id'=>$s->id,'status'=>'demo_paid']);
  $this->get($base)->assertOk();$this->getJson($base.'/data/shop')->assertOk()->assertJsonCount(1,'data');
  $this->actingAs($u)->postJson($base.'/shop/checkout',['items'=>[]])->assertForbidden();
  $s->update(['demo_expires_at'=>now()->subMinute()]);
  $this->app['auth']->logout();$this->get($base)->assertNotFound();
 }
 public function test_admin_demo_provisions_and_renews_without_external_services():void{
  $role=Role::where('slug','super_admin')->firstOrFail();
  $admin=User::create(['name'=>'Deployment admin','first_name'=>'Deployment','last_name'=>'Admin','phone'=>'09120003407','password'=>'Testing*Password123','role'=>'super_admin','role_id'=>$role->id,'is_active'=>true,'status'=>'active','must_change_password'=>false]);
  $admin->roleAssignments()->create(['role_id'=>$role->id,'centre_id'=>null]);$this->actingAs($admin);Http::fake();
  $d=\App\Models\DemoRequest::create(['name'=>'Demo requester','phone'=>'09120003408','centre_name'=>'Demo business']);
  $this->post('/admin/demo-requests/'.$d->id.'/provision')->assertRedirect(route('admin.demo-requests.index'));
  $d->refresh();$this->assertSame('ready',$d->status);$site=$d->centre->sites()->firstOrFail();$this->assertSame(4,$site->documents()->count());
  $this->assertSame(6,Client::where('centre_id',$d->centre_id)->count());$this->assertSame(6,Mind2AssessmentOrder::where('site_id',$site->id)->count());
  $this->assertDatabaseMissing('sms_messages',['centre_id'=>$d->centre_id]);Http::assertNothingSent();
  $site->update(['demo_expires_at'=>now()->subDay()]);$this->get('/sites/'.$site->slug)->assertNotFound();
  $this->post('/admin/demo-requests/'.$d->id.'/renew',['days'=>14])->assertRedirect();$this->get('/sites/'.$site->slug)->assertOk();
  $this->post('/admin/demo-requests/'.$d->id.'/close')->assertRedirect();$this->get('/sites/'.$site->slug)->assertNotFound();
 }
 public function test_external_shop_callback_and_test_submission():void{
  $c=$this->centre('EXTERNAL-SHOP');$s=$this->site($c,'external-shop');$manager=$this->user($c,'09120003409','manager');$u=$this->user($c,'09120003410');
  [$a,$q]=$this->product($c,$manager,500000);$branch=CentreBranch::create(['centre_id'=>$c->id,'name'=>'Main','code'=>'MAIN','timezone'=>'Asia/Tehran','is_active'=>true,'is_default'=>true]);
  BranchIntegration::create(['centre_id'=>$c->id,'branch_id'=>$branch->id,'category'=>'payment','driver'=>'zarinpal','is_active'=>true,'secret_payload'=>['merchant_id'=>'11111111-1111-4111-8111-111111111111']]);
  $token=str_repeat('a',64);$grant=str_repeat('b',64);$s->credential()->create(['domain'=>'clinic.example.test','verified_at'=>now(),'token_hash'=>hash('sha256',$token),'token_expires_at'=>now()->addDay()]);
  \Illuminate\Support\Facades\DB::table('mind2_external_grants')->insert(['centre_site_id'=>$s->id,'user_id'=>$u->id,'site_hash'=>hash('sha256',$token),'request_hash'=>hash('sha256','shop-request'),'state'=>str_repeat('c',64),'challenge'=>str_repeat('d',64),'access_hash'=>hash('sha256',$grant),'expires_at'=>now()->addHour(),'created_at'=>now(),'updated_at'=>now()]);
  $headers=['Authorization'=>'Bearer '.$token,'X-Mind2-Domain'=>'clinic.example.test','X-Mind2-Client-Token'=>$grant];$base='/api/v1/mind2/sites/external-shop/external';
  config(['app.url'=>'https://mind2.example.test']);$authority=str_repeat('Z',36);
  Http::fake(['https://api.zarinpal.com/pg/v4/payment/request.json'=>Http::response(['data'=>['code'=>100,'authority'=>$authority]],200),'https://api.zarinpal.com/pg/v4/payment/verify.json'=>Http::response(['data'=>['code'=>100,'ref_id'=>12345678]],200)]);
  $id=$this->postJson($base.'/shop/checkout',['items'=>[$a->public_id],'key'=>(string)Str::uuid()],$headers)->assertCreated()->json('id');
  $this->get('/assessment-shop/payment-return/'.$id.'?Status=OK&Authority='.$authority)->assertRedirect('https://clinic.example.test/shop?receipt='.$id);
  $this->getJson($base.'/shop/orders/'.$id,$headers)->assertOk()->assertJsonPath('status','paid');
  $assignment=AssessmentAssignment::where('centre_id',$c->id)->where('assessment_id',$a->id)->firstOrFail();$test=$base.'/account/tests/'.$assignment->public_id;
  $this->getJson($test.'/data',$headers)->assertOk()->assertJsonPath('sections.0.questions.0.id',$q->public_id);
  $this->postJson($test.'/save',['answers'=>[$q->public_id=>['yes']]],$headers)->assertOk();
  $this->postJson($test.'/submit',['answers'=>[$q->public_id=>['yes']]],$headers)->assertOk()->assertJsonPath('status','submitted');Http::assertSentCount(2);
 }

 public function test_tarannom_fresh_install_builds_owned_demo_and_safe_executable_tests():void {
  \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-12-26 19:00:00','Asia/Tehran'));
  try {
   Http::fake();
   $install=app(\App\Services\FreshInstallProvisioner::class)->provision('Demo Admin','09121112233','Temp*pass8','Synthetic!2026Only');
   $admin=$install['admin'];$site=$install['site'];$centre=$site->centre;
   $this->assertTrue($admin->isSuperAdmin());$this->assertTrue($admin->must_change_password);
   $this->assertTrue(\Illuminate\Support\Facades\Hash::check('Temp*pass8',$admin->password));
   $this->assertSame('tarannom-behesht',$site->slug);$this->assertTrue((bool)$centre->is_demo);
   $this->assertSame(8,User::where('centre_id',$centre->id)->count());
   $this->assertSame(4,User::where('centre_id',$centre->id)->where('role','counselor')->count());
   $this->assertSame(2,Client::where('centre_id',$centre->id)->count());
   $this->assertDatabaseCount('counselor_topics',16);
   $this->assertSame(14,$site->documents()->whereNotNull('published_revision_id')->count());
   $this->assertCount(14,app(\App\Services\Mind2\DesignLibrary::class)->published($site)['documents']);
   $this->assertCount(2,app(\App\Services\Mind2\SiteDesignOptions::class)->published($site)['menus']);
   $this->assertSame(8,\App\Models\Appointment::where('centre_id',$centre->id)->count());
   $this->assertSame(2,Assessment::where('centre_id',$centre->id)->count());
   $this->assertSame(4,AssessmentAssignment::where('centre_id',$centre->id)->count());
   $this->assertSame(4,Mind2AssessmentOrder::where('centre_id',$centre->id)->where('status','demo_paid')->count());
   $base='/sites/'.$site->slug;
   $this->get($base)->assertOk();$this->get($base.'/p/contact')->assertOk();
   $this->getJson($base.'/data/counselors')->assertOk()->assertJsonCount(4,'data');
   $this->getJson($base.'/data/shop')->assertOk()->assertJsonCount(2,'data');
   $u=User::where('phone','09120000006')->firstOrFail();
   $v=User::where('phone','09120000007')->firstOrFail();
   $this->assertSame('demo_password_only',\App\Services\AuthSmsScope::decision($u->phone)['reason']);
   foreach ([$u,$v] as $clientUser) {
    $client=$clientUser->client;
    $this->assertSame(4,$client->appointments()->count());
    $this->assertSame(4,$client->appointments()->distinct()->count('topic_id'));
    foreach($client->appointments as $appointment){$this->assertTrue($appointment->starts_at->isFuture());$this->assertSame('2027-01-01',$appointment->starts_at->copy()->endOfWeek(\Illuminate\Support\Carbon::FRIDAY)->toDateString());}
    $this->actingAs($clientUser)->getJson($base.'/account/data')->assertOk()->assertJsonCount(4,'appointments')->assertJsonCount(2,'tests');
    foreach($client->assessmentAssignments as $assignment){
     $test=$base.'/account/tests/'.$assignment->public_id;
     $data=$this->getJson($test.'/data')->assertOk()->json();
     $answers=[];foreach($data['sections'] as $section)foreach($section['questions'] as $q)$answers[$q['id']]=['3'];
     $this->assertContains(count($answers),[10,12]);
     $this->postJson($test.'/save',['answers'=>$answers])->assertOk()->assertJsonPath('status','in_progress');
     $this->postJson($test.'/submit',['answers'=>$answers])->assertOk()->assertJsonPath('status','submitted');
     $this->postJson($test.'/upload',[])->assertForbidden();
     $this->actingAs($clientUser->id===$u->id?$v:$u)->getJson($test.'/data')->assertNotFound();
     $this->actingAs($clientUser);
    }
    $this->postJson($base.'/shop/checkout',['items'=>[]])->assertForbidden();
   }
   $this->assertDatabaseMissing('sms_messages',['centre_id'=>$centre->id]);Http::assertNothingSent();
   // Manager can open the actual builder, and admin can export the same design.
   $manager=User::where('phone','09120000000')->firstOrFail();
   $this->actingAs($manager)->get('/centres/'.$centre->id.'/sites/'.$site->id.'/builder')->assertOk();
   if(is_file(storage_path('app/private/mind2-standalone-template.zip'))){
    config(['app.url'=>'https://markaz.example.test']);
    $zip=app(\App\Services\Mind2\SiteExport::class)->build($site);
    $z=new \ZipArchive; $this->assertTrue($z->open($zip)===true);
    $data=json_decode($z->getFromName('site.json'),true);
    $this->assertSame('tarannom-behesht',$data['slug']);$this->assertCount(14,$data['design']['documents']);
    $this->assertFalse($z->getFromName('.env'));$z->close();unlink($zip);
   }
  } finally {\Illuminate\Support\Carbon::setTestNow();}
 }
}
