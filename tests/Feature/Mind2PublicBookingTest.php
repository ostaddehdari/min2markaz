<?php
namespace Tests\Feature;
use App\Models\{BranchIntegration,Client,Role,User,TelephonePaymentAttempt};
use Illuminate\Support\Facades\{DB,Http};
class Mind2PublicBookingTest extends TelephoneBookingStage01Test {
 private function nativeUser($centre,$phone):User{
  $role=Role::where('slug','client')->firstOrFail();
  $u=User::create(['first_name'=>'Client','last_name'=>'Test','name'=>'Client Test','phone'=>$phone,'password'=>'Testing*Password123','role'=>'client','role_id'=>$role->id,'centre_id'=>$centre->id,'status'=>'active','is_active'=>true,'must_change_password'=>false]);
  $u->roleAssignments()->create(['centre_id'=>$centre->id,'role_id'=>$role->id]);
  Client::create(['centre_id'=>$centre->id,'user_id'=>$u->id,'client_code'=>'M2-'.$phone,'status'=>'active','created_by'=>$u->id]);return $u;
 }
 public function test_public_catalogue_profile_scope_and_real_native_booking_payment():void{
  [$centre,$branch,$other,$category,$topic,$counselor,$slot]=$this->fixture();
  $site=$centre->sites()->create(['slug'=>'native-booking','status'=>'published','published_at'=>now(),'settings'=>['title'=>'Native site']]);
  $sibling=$centre->sites()->create(['slug'=>'another-booking','status'=>'published','published_at'=>now(),'settings'=>['title'=>'Other']]);
  $base='/sites/'.$site->slug;$u=$this->nativeUser($centre,'09120003201');$v=$this->nativeUser($centre,'09120003202');
  BranchIntegration::create(['centre_id'=>$centre->id,'branch_id'=>$branch->id,'category'=>'payment','driver'=>'zarinpal','is_active'=>true,'secret_payload'=>['merchant_id'=>'11111111-1111-4111-8111-111111111111']]);
  $this->getJson($base.'/data/counselors?topic='.$topic.'&mode=phone')->assertOk()->assertJsonPath('data.0.id',$counselor->id)->assertJsonMissingPath('data.0.phone');
  $this->getJson($base.'/data/counselors?topic='.$topic.'&branch='.$other->id)->assertOk()->assertJsonCount(0,'data');
  $this->getJson($base.'/data/counselors/'.$counselor->id)->assertOk()->assertJsonPath('id',$counselor->id)->assertJsonMissingPath('email');
  $this->get($base.'/services/'.$topic)->assertOk();$this->get($base.'/services/999999')->assertNotFound();
  $this->get($base.'/counselors/'.$counselor->id)->assertOk();
  $d=['branch_id'=>$branch->id,'topic_id'=>$topic,'counselor_id'=>$counselor->id,'mode'=>'phone'];$date=$slot->slot_date->toDateString();
  $this->getJson($base.'/booking/slots?'.http_build_query($d+['from'=>$date,'to'=>$date]))->assertOk()->assertJsonPath('data.0.id',$slot->id);
  $this->postJson($base.'/booking/hold',$d+['slot_id'=>$slot->id])->assertUnauthorized();
  $this->actingAs($u);
  $hold=$this->postJson($base.'/booking/hold',$d+['slot_id'=>$slot->id])->assertCreated()->assertJsonPath('status','pending')->assertJsonPath('amount',500000);$id=$hold->json('id');
  $this->postJson($base.'/booking/hold',$d+['slot_id'=>$slot->id])->assertCreated()->assertJsonPath('id',$id);
  $this->assertSame(1,$slot->fresh()->booked_count);
  $this->getJson('/sites/'.$sibling->slug.'/booking/'.$id.'/receipt')->assertNotFound();
  $this->actingAs($v)->getJson($base.'/booking/'.$id.'/receipt')->assertNotFound();
  $this->postJson($base.'/booking/hold',$d+['slot_id'=>$slot->id])->assertUnprocessable();
  $this->actingAs($u);config(['app.url'=>'https://mind2.example.test']);
  $authority=str_repeat('Z',36);
  Http::fake(['https://api.zarinpal.com/pg/v4/payment/request.json'=>Http::response(['data'=>['code'=>100,'authority'=>$authority]],200),'https://api.zarinpal.com/pg/v4/payment/verify.json'=>Http::response(['data'=>['code'=>100,'ref_id'=>12345678]],200)]);
  $this->postJson($base.'/booking/'.$id.'/checkout')->assertOk()->assertJsonPath('redirect_url','https://www.zarinpal.com/pg/StartPay/'.$authority);
  $attempt=TelephonePaymentAttempt::where('intent_id',\App\Models\CommerceBookingIntent::where('public_id',$id)->value('id'))->firstOrFail();
  $callback='/telephone/payment-return/'.$attempt->public_id.'?Authority='.$authority.'&Status=OK';
  $this->get($callback)->assertRedirect('https://mind2.example.test'.$base.'/book?ensha_phone_receipt='.$id);
  $this->get($callback)->assertRedirect();
  $this->assertDatabaseCount('payment_transactions',1);Http::assertSentCount(2);
  $this->getJson($base.'/booking/'.$id.'/receipt')->assertOk()->assertJsonPath('status','paid')->assertJsonPath('appointmentStatus','confirmed')->assertJsonPath('reference','12345678');
  $counselor->staffProfile()->update(['is_public'=>false]);
  $this->getJson($base.'/data/counselors/'.$counselor->id)->assertNotFound();
 }
}
