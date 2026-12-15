<?php

namespace Tests\Feature;

use App\Models\BranchIntegration;
use App\Models\CentreIntegration;
use App\Models\CommerceBookingIntent;
use App\Models\SmsMessage;
use App\Models\TelephonePaymentAttempt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class TelephoneBookingStage02Test extends TelephoneBookingStage01Test
{
    private function holdAndConfigure(): array
    {
        [$centre,$branch,$other,$category,$topic,$counselor,$slot] = $this->fixture();
        $wp = CentreIntegration::where('centre_id',$centre->id)->where('driver','wordpress')->firstOrFail();
        $wp->update(['settings'=>['site_url'=>'https://wordpress.example.test']]);
        $merchant = '11111111-1111-4111-8111-111111111111';
        BranchIntegration::create(['centre_id'=>$centre->id,'branch_id'=>$branch->id,
            'category'=>'payment','driver'=>'zarinpal','is_active'=>true,
            'secret_payload'=>['merchant_id'=>$merchant]]);
        BranchIntegration::create(['centre_id'=>$centre->id,'branch_id'=>$other->id,
            'category'=>'payment','driver'=>'zarinpal','is_active'=>true,
            'secret_payload'=>['merchant_id'=>'22222222-2222-4222-8222-222222222222']]);
        BranchIntegration::create(['centre_id'=>$centre->id,'branch_id'=>$branch->id,
            'category'=>'sms','driver'=>'sms_kavenegar','is_active'=>true,
            'secret_payload'=>['api_key'=>'sms-branch-key'],
            'settings'=>['sender'=>'100001','notify_phone'=>'09123334444']]);
        $base = '/api/v1/centres/'.$centre->id;
        $payload = ['branch_id'=>$branch->id,'category_id'=>$category,'topic_id'=>$topic,
            'counselor_id'=>$counselor->id,'slot_id'=>$slot->id,'wordpress_user_id'=>'wp-stage02-1',
            'first_name'=>'خریدار','last_name'=>'آزمایشی','phone'=>'09121112233'];
        $bookingId = $this->signedPost($base.'/telephone/holds',$payload,'stage02-hold-idempotency-0001')
            ->assertCreated()->json('booking.id');
        return [$centre,$branch,$other,$bookingId,$merchant];
    }

    public function test_payment_uses_only_selected_branch_merchant_and_verified_callback_is_once(): void
    {
        [$centre,$branch,$other,$bookingId,$merchant] = $this->holdAndConfigure();
        $authority = str_repeat('A',36);
        Http::fake([
            'https://api.zarinpal.com/pg/v4/payment/request.json'=>Http::response(['data'=>['code'=>100,'authority'=>$authority]],200),
            'https://api.zarinpal.com/pg/v4/payment/verify.json'=>Http::response(['data'=>['code'=>100,'ref_id'=>987654321]],200),
        ]);
        $base = '/api/v1/centres/'.$centre->id;
        $body = ['booking_id'=>$bookingId,'wordpress_user_id'=>'wp-stage02-1',
            'return_url'=>'https://wordpress.example.test/phone-booking/'];
        $result = $this->signedPost($base.'/telephone/checkout',$body,'stage02-checkout-idempotency-001')
            ->assertOk()->assertJsonPath('status','pending');
        $this->assertSame('https://www.zarinpal.com/pg/StartPay/'.$authority,$result->json('redirect_url'));
        Http::assertSent(fn ($r) => str_contains($r->url(),'payment/request.json') &&
            $r['merchant_id']===$merchant && $r['amount']===500000);
        $attempt = TelephonePaymentAttempt::firstOrFail();
        $this->assertSame($branch->id,(int)$attempt->branch_id);
        $this->get('/telephone/payment-return/'.$attempt->public_id.'?Authority='.$authority.'&Status=OK')
            ->assertRedirect('https://wordpress.example.test/phone-booking/?ensha_phone_receipt='.$bookingId);
        $this->assertSame('paid',$attempt->fresh()->status);
        $this->assertDatabaseHas('commerce_booking_intents',['public_id'=>$bookingId,'status'=>'confirmed']);
        $this->assertDatabaseHas('appointments',['id'=>$attempt->appointment_id,'status'=>'confirmed','payment_status'=>'paid']);
        $this->assertDatabaseCount('payment_transactions',1);
        $this->get('/telephone/payment-return/'.$attempt->public_id.'?Authority='.$authority.'&Status=OK')->assertRedirect();
        Http::assertSentCount(2);
        $this->assertDatabaseCount('payment_transactions',1);
        $receipt = $this->signedGet($base.'/telephone/receipt?booking_id='.$bookingId.'&wordpress_user_id=wp-stage02-1');
        $receipt->assertOk()->assertJsonPath('data.status','paid')->assertJsonPath('data.branch',$branch->name);
        $this->signedGet($base.'/telephone/receipt?booking_id='.$bookingId.'&wordpress_user_id=someone-else')->assertNotFound();
    }

    public function test_forged_callback_does_not_confirm_and_other_return_origin_is_rejected(): void
    {
        [$centre,$branch,$other,$bookingId] = $this->holdAndConfigure();
        $base = '/api/v1/centres/'.$centre->id;
        $this->signedPost($base.'/telephone/checkout',[
            'booking_id'=>$bookingId,'wordpress_user_id'=>'wp-stage02-1',
            'return_url'=>'https://attacker.example.test/'], 'stage02-invalid-origin-001')->assertUnprocessable();
        Http::fake(['https://api.zarinpal.com/pg/v4/payment/request.json'=>Http::response([
            'data'=>['code'=>100,'authority'=>str_repeat('B',36)]],200)]);
        $this->signedPost($base.'/telephone/checkout',[
            'booking_id'=>$bookingId,'wordpress_user_id'=>'wp-stage02-1',
            'return_url'=>'https://wordpress.example.test/phone-booking/'], 'stage02-valid-checkout-001')->assertOk();
        $attempt = TelephonePaymentAttempt::firstOrFail();
        $this->get('/telephone/payment-return/'.$attempt->public_id.'?Authority='.str_repeat('C',36).'&Status=OK')->assertRedirect();
        $this->assertSame('pending',$attempt->fresh()->status);
        $this->assertDatabaseCount('payment_transactions',0);
        Http::assertSentCount(1);
    }

    public function test_verified_payment_after_hold_expiry_is_preserved_for_review_without_new_appointment(): void
    {
        [$centre,$branch,$other,$bookingId] = $this->holdAndConfigure();
        $authority=str_repeat('D',36);
        Http::fake([
            'https://api.zarinpal.com/pg/v4/payment/request.json'=>Http::response(['data'=>['code'=>100,'authority'=>$authority]],200),
            'https://api.zarinpal.com/pg/v4/payment/verify.json'=>Http::response(['data'=>['code'=>100,'ref_id'=>7654321]],200),
        ]);
        $this->signedPost('/api/v1/centres/'.$centre->id.'/telephone/checkout',[
            'booking_id'=>$bookingId,'wordpress_user_id'=>'wp-stage02-1',
            'return_url'=>'https://wordpress.example.test/phone-booking/'],'stage02-late-checkout-001')->assertOk();
        DB::table('commerce_booking_intents')->where('public_id',$bookingId)->update(['expires_at'=>now()->subMinute()]);
        $attempt=TelephonePaymentAttempt::firstOrFail();
        $this->get('/telephone/payment-return/'.$attempt->public_id.'?Authority='.$authority.'&Status=OK')->assertRedirect();
        $this->assertSame('paid_review',$attempt->fresh()->status);
        $this->assertSame('7654321',$attempt->fresh()->bank_reference);
        $this->assertDatabaseCount('payment_transactions',0);
    }

    public function test_sms_uses_branch_credentials_and_does_not_fall_back_to_centre_provider(): void
    {
        [$centre,$branch,$other,$bookingId] = $this->holdAndConfigure();
        $intent=CommerceBookingIntent::where('public_id',$bookingId)->firstOrFail();
        Http::fake(['https://api.kavenegar.com/*'=>Http::response([
            'return'=>['status'=>200],'entries'=>[['messageid'=>123456]]],200)]);
        $message=SmsMessage::create(['centre_id'=>$centre->id,'branch_id'=>$branch->id,
            'appointment_id'=>$intent->appointment_id,'client_id'=>$intent->client_id,
            'phone_number'=>'09121112233','type'=>'telephone_booking_client',
            'body'=>'یادآوری نوبت','status'=>'queued','scheduled_for'=>now(),
            'delivery_driver'=>'sms_kavenegar']);
        app(\App\Services\SmsProviderService::class)->sendDue(10);
        $this->assertSame('sent',$message->fresh()->status);
        Http::assertSent(fn ($request) => str_contains($request->url(),'/sms-branch-key/') &&
            $request['sender']==='100001' && $request['receptor']==='09121112233');
        $missing=SmsMessage::create(['centre_id'=>$centre->id,'branch_id'=>$other->id,
            'appointment_id'=>$intent->appointment_id,'client_id'=>$intent->client_id,
            'phone_number'=>'09121112233','type'=>'telephone_booking_reminder',
            'body'=>'یادآوری دیگر','status'=>'queued','scheduled_for'=>now(),
            'delivery_driver'=>'sms_kavenegar']);
        app(\App\Services\SmsProviderService::class)->sendDue(10);
        $this->assertSame('failed_review',$missing->fresh()->status);
        Http::assertSentCount(1);
    }
}
