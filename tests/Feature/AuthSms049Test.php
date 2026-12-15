<?php
namespace Tests\Feature;
use App\Models\{AuthSmsSetting,AuthSmsChallenge,Centre,CentreSmsAccount,CentreSmsPattern,CentreIntegration,Role,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;
final class AuthSms049Test extends TestCase {
    use RefreshDatabase;
    private function enable(bool $registration=true): void {
        $centre=Centre::firstOrFail();
        $a=new CentreSmsAccount(['label'=>'test','driver'=>'sms_ippanel','api_key'=>'fake-private-key','sender'=>'+983000505','is_active'=>true]);$a->centre_id=$centre->id;$a->save();
        $p=new CentreSmsPattern(['account_id'=>$a->id,'label'=>'test','pattern'=>'fake-pattern','variable'=>'code','is_active'=>true]);$p->centre_id=$centre->id;$p->save();
        $s=new AuthSmsSetting(['send_enabled'=>true,'login_enabled'=>true,'registration_enabled'=>$registration,'pattern_id'=>$p->id]);$s->centre_id=$centre->id;$s->save();
    }
    private function account(string $role='secretary',bool $active=true): User {
        $r=Role::where('slug',$role)->firstOrFail();$centre=$r->scope==='global'?null:Centre::firstOrFail()->id;
        $u=User::create(['first_name'=>'Test','last_name'=>'User','name'=>'Test User','phone'=>'09123456789','national_id'=>'1234567891','password'=>'ValidPass123!','role'=>$role,'role_id'=>$r->id,'centre_id'=>$centre,'is_active'=>$active,'status'=>$active?'active':'inactive','must_change_password'=>false,'auth_revision'=>1]);
        $u->roleAssignments()->create(['role_id'=>$r->id,'centre_id'=>$centre]);return $u;
    }
    private function mockSms(): void {Http::fake(['https://edge.ippanel.com/v1/api/send'=>Http::response(['meta'=>['status'=>true],'data'=>['message_outbox_id'=>'fake-123']],200)]);}
    private function code(): string {return (string)Http::recorded()->last()[0]['params']['code'];}
    public function test_disabled_sends_nothing_and_password_still_works(): void {
        Http::fake();$user=$this->account();$this->postJson(route('login.otp.send'),['phone'=>$user->phone])->assertStatus(503);Http::assertNothingSent();
        $this->post(route('login.store'),['phone'=>$user->phone,'password'=>'ValidPass123!'])->assertRedirect();$this->assertAuthenticatedAs($user);
    }
    public function test_pattern_and_existing_user_login(): void {
        $this->enable();$this->mockSms();$user=$this->account();
        $this->get(route('login'))->assertOk()->assertSee('otp-phone-form');
        $this->postJson(route('login.otp.send'),['phone'=>'۰۹۱۲۳۴۵۶۷۸۹'])->assertOk();$code=$this->code();
        Http::assertSent(fn($r)=>$r['sending_type']==='pattern' && $r['recipients']===['+989123456789'] && $r['code']==='fake-pattern' && $r->hasHeader('Authorization','fake-private-key'));
        $this->assertNotSame($code,AuthSmsChallenge::firstOrFail()->digest);$this->assertNotSame('fake-private-key',DB::table('centre_sms_accounts')->value('api_key'));
        $this->postJson(route('login.otp.verify'),['code'=>$code])->assertOk();$this->assertAuthenticatedAs($user);$this->assertDatabaseHas('auth_sms_challenges',['status'=>'consumed','digest'=>null]);
    }
    public function test_attempt_limit_and_resend_throttle(): void {
        $this->enable();$this->mockSms();$this->account();$this->postJson(route('login.otp.send'),['phone'=>'09123456789'])->assertOk();$code=$this->code();
        $this->postJson(route('login.otp.send'),['phone'=>'09123456789'])->assertStatus(429);Http::assertSentCount(1);
        $wrong=$code==='111111'?'222222':'111111';for($i=0;$i<5;$i++)$this->postJson(route('login.otp.verify'),['code'=>$wrong])->assertUnprocessable();
        $this->postJson(route('login.otp.verify'),['code'=>$code])->assertUnprocessable();$this->assertGuest();$this->assertDatabaseHas('auth_sms_challenges',['status'=>'locked','digest'=>null]);
    }
    public function test_expired_code_rejected(): void {
        $this->enable();$this->mockSms();$this->account();$this->postJson(route('login.otp.send'),['phone'=>'09123456789'])->assertOk();$this->travel(6)->minutes();
        $this->postJson(route('login.otp.verify'),['code'=>$this->code()])->assertUnprocessable();$this->assertGuest();
    }
    public function test_new_registration_requires_verified_phone_and_client_role(): void {
        $this->enable();$this->mockSms();$this->get(route('register'))->assertRedirect(route('login'));
        $this->postJson(route('login.otp.send'),['phone'=>'09123456789','centre_id'=>Centre::firstOrFail()->id])->assertOk();$this->postJson(route('login.otp.verify'),['code'=>$this->code()])->assertJson(['redirect'=>route('register')]);$this->assertGuest();
        $this->post(route('register.store'),['first_name'=>'Test','last_name'=>'New','national_id'=>'1234567891','phone'=>'09111111111','role'=>'super_admin'])->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));
        $user=User::where('phone','09123456789')->firstOrFail();$this->assertSame('client',$user->role);$this->assertAuthenticatedAs($user);
    }
    public function test_provider_failure_does_not_create_valid_challenge(): void {
        $this->enable();$this->account();Http::fake(['*'=>Http::response(['meta'=>['status'=>false]],400)]);$this->postJson(route('login.otp.send'),['phone'=>'09123456789'])->assertStatus(503);$this->assertDatabaseHas('auth_sms_challenges',['status'=>'failed','digest'=>null]);$this->assertGuest();
    }
    public function test_manager_owns_centre_settings_and_not_global_settings(): void {
        $manager=$this->account('manager');$other=Centre::create(['name'=>'other','code'=>'other-test','is_active'=>true]);
        $this->actingAs($manager)->get(route('admin.auth-sms.index'))->assertRedirect(route('centres.auth-sms.index',$manager->centre_id));
        $this->put(route('admin.auth-sms.update'),[])->assertForbidden();
        $this->get(route('centres.auth-sms.index',$manager->centre_id))->assertOk();
        $this->get(route('centres.auth-sms.index',$other))->assertForbidden();
        $this->post(route('centres.auth-sms.accounts',$other),[])->assertForbidden();
    }
    public function test_manager_can_save_multiple_accounts_and_patterns_without_exposing_key(): void {
        $manager=$this->account('manager');$c=$manager->centre_id;$this->actingAs($manager);
        foreach(['primary','backup'] as $label)$this->post(route('centres.auth-sms.accounts',$c),['label'=>$label,'driver'=>'sms_ippanel','api_key'=>'never-show-this-key','sender'=>'+983000505','is_active'=>1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('centre_sms_accounts',2);$a=CentreSmsAccount::firstOrFail();
        $this->post(route('centres.auth-sms.patterns',$c),['label'=>'login','account_id'=>$a->id,'pattern'=>'pattern','variable'=>'verifyCode','is_active'=>1])->assertSessionHasNoErrors();
        $this->put(route('centres.auth-sms.update',$c),['pattern_id'=>CentreSmsPattern::firstOrFail()->id,'send_enabled'=>1,'login_enabled'=>1,'registration_enabled'=>1])->assertSessionHasNoErrors();
        $this->assertTrue(AuthSmsSetting::forCentre($c)->resolved()->ready());
        $this->get(route('centres.auth-sms.index',[$c,'tab'=>'accounts']))->assertOk()->assertDontSee('never-show-this-key');
    }
    public function test_multi_centre_user_cannot_use_untrusted_centre_gateway(): void {
        $this->enable();$u=$this->account();$other=Centre::create(['name'=>'other','code'=>'other-test','is_active'=>true]);
        $u->roleAssignments()->create(['role_id'=>$u->role_id,'centre_id'=>$other->id]);Http::fake();
        $this->postJson(route('login.otp.send'),['phone'=>$u->phone,'centre_id'=>$u->centre_id])->assertStatus(503);Http::assertNothingSent();
    }
    public function test_existing_user_cannot_choose_other_centre_gateway(): void {
        $this->enable();$u=$this->account();$other=Centre::create(['name'=>'other','code'=>'other-test','is_active'=>true]);$this->mockSms();
        $this->postJson(route('login.otp.send'),['phone'=>$u->phone,'centre_id'=>$other->id])->assertOk();
        $this->assertDatabaseHas('auth_sms_challenges',['centre_id'=>$u->centre_id,'subject_user_id'=>$u->id]);
    }
    public function test_policy_revision_invalidates_previous_code(): void {
        $this->enable();$u=$this->account();$this->mockSms();$this->postJson(route('login.otp.send'),['phone'=>$u->phone])->assertOk();
        AuthSmsSetting::forCentre($u->centre_id)->increment('revision');$this->postJson(route('login.otp.verify'),['code'=>$this->code()])->assertUnprocessable();$this->assertGuest();
    }
    public function test_default_login_shows_otp_even_before_configuration(): void {
        $this->get(route('login'))->assertOk()->assertSee('otp-phone-form')->assertSee('show-password')->assertSee('id="password-login"',false);
    }
    public function test_existing_centre_integration_activates_login_without_new_key_or_registration(): void {
        $manager=$this->account('manager');$centre=$manager->centre_id;
        $integration=CentreIntegration::create(['centre_id'=>$centre,'driver'=>'sms_ippanel','is_active'=>true,'settings'=>['sender'=>'+983000505','pattern'=>'fake-pattern','variable'=>'code'],'secret_payload'=>['api_key'=>'fake-private-key']]);
        // Configure the new single-path account and selected OTP template.
        $this->actingAs($manager)->post(route('centres.auth-sms.accounts',$centre),['label'=>'legacy','driver'=>$integration->driver,'api_key'=>$integration->secret('api_key'),'sender'=>data_get($integration->settings,'sender'),'is_active'=>1,'is_service_default'=>1])->assertSessionHasNoErrors();
        $this->post(route('centres.auth-sms.patterns',$centre),['label'=>'login','account_id'=>CentreSmsAccount::firstOrFail()->id,'pattern'=>'fake-pattern','variable'=>'code','purpose'=>'otp','is_active'=>1])->assertSessionHasNoErrors();
        $this->put(route('centres.auth-sms.update',$centre),['pattern_id'=>CentreSmsPattern::firstOrFail()->id,'send_enabled'=>1,'login_enabled'=>1])->assertSessionHasNoErrors();
        $policy=AuthSmsSetting::forCentre($centre)->resolved();$this->assertTrue($policy->ready());$this->assertFalse($policy->registration_enabled);
        $this->assertSame('fake-private-key',$policy->api_key);
        $this->get(route('centres.auth-sms.index',[$centre,'tab'=>'otp']))->assertOk()->assertSee('سیاست ورود و ثبت‌نام')->assertDontSee('fake-private-key');
        $this->mockSms();$this->post(route('centres.auth-sms.test-own',$centre))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('auth_sms_challenges',['subject_user_id'=>$manager->id,'status'=>'test_sent','digest'=>null]);
        $this->post(route('logout'));$this->postJson(route('login.otp.send'),['phone'=>$manager->phone])->assertOk();
        $this->postJson(route('login.otp.verify'),['code'=>$this->code()])->assertOk();$this->assertAuthenticatedAs($manager);
    }
    public function test_manager_cannot_change_trusted_global_gateway(): void {
        $manager=$this->account('manager');$this->actingAs($manager)->post(route('centres.auth-sms.trusted',$manager->centre_id),['mode'=>'save','confirm_trust'=>1,'api_key'=>'fake-private-key','sender'=>'+983000505','pattern'=>'fake-pattern','variable'=>'code'])->assertForbidden();
        $this->post(route('centres.auth-sms.trusted',$manager->centre_id),['mode'=>'copy_tested','confirm_trust'=>1])->assertForbidden();
        $this->assertFalse(AuthSmsSetting::current()->ready());
    }
    public function test_super_admin_can_enable_independent_gateway_from_centre_and_login(): void {
        $u=$this->account('super_admin');$centre=Centre::firstOrFail()->id;
        $this->actingAs($u)->get(route('centres.auth-sms.index',[$centre,'tab'=>'accounts']))->assertOk()->assertSee('حساب مستقل مدیر کل');
        $this->post(route('centres.auth-sms.trusted',$centre),['mode'=>'save','api_key'=>'fake-private-key','sender'=>'+983000505','pattern'=>'fake-pattern','variable'=>'code'])->assertSessionHasErrors('confirm_trust');
        $this->post(route('centres.auth-sms.trusted',$centre),['mode'=>'save','confirm_trust'=>1,'api_key'=>'fake-private-key','sender'=>'+983000505','pattern'=>'fake-pattern','variable'=>'code'])->assertSessionHasNoErrors();
        $this->assertTrue(AuthSmsSetting::current()->ready());$this->assertNull(AuthSmsSetting::forCentre($centre));
        $this->mockSms();$this->post(route('centres.auth-sms.test-own',$centre))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('auth_sms_challenges',['subject_user_id'=>$u->id,'centre_id'=>null,'setting_id'=>1,'status'=>'test_sent']);
        $this->post(route('logout'));$this->postJson(route('login.otp.send'),['phone'=>$u->phone])->assertOk();
        $this->postJson(route('login.otp.verify'),['code'=>$this->code()])->assertOk();$this->assertAuthenticatedAs($u);
    }
    public function test_legacy_phone_uses_same_identity_for_send_and_verify(): void {
        $this->enable(false);$this->mockSms();$u=$this->account('manager');
        $u->forceFill(['phone'=>'+۹۸۹۱۲۳۴۵۶۷۸۹'])->save();
        $this->actingAs($u)->get(route('centres.auth-sms.index',[$u->centre_id,'tab'=>'otp']))->assertOk()->assertSee('سیاست ورود و ثبت‌نام');
        $this->post(route('centres.auth-sms.test-own',$u->centre_id))->assertSessionHasNoErrors();
        $this->post(route('logout'));
        $this->postJson(route('login.otp.send'),['phone'=>'09123456789'])->assertOk();
        Http::assertSent(fn($r)=>$r['recipients']===['+989123456789']);
        $this->assertDatabaseHas('auth_sms_challenges',['subject_user_id'=>$u->id,'phone'=>'09123456789','status'=>'sent']);
        $this->postJson(route('login.otp.verify'),['code'=>$this->code()])->assertOk();
        $this->assertAuthenticatedAs($u);
    }
    public function test_ambiguous_legacy_mobile_is_not_authenticated_or_registered(): void {
        $this->enable();$this->mockSms();$u=$this->account();
        $duplicate=$u->replicate(['national_id']);$duplicate->phone='+989123456789';$duplicate->national_id='1234567892';$duplicate->save();
        $this->postJson(route('login.otp.send'),['phone'=>$u->phone,'centre_id'=>$u->centre_id])->assertStatus(503)->assertJsonStructure(['reference']);
        Http::assertNothingSent();$this->assertGuest();
    }
    public function test_identity_collision_after_send_invalidates_challenge(): void {
        $this->enable();$this->mockSms();$u=$this->account();
        $this->postJson(route('login.otp.send'),['phone'=>$u->phone])->assertOk();$code=$this->code();
        $duplicate=$u->replicate(['national_id']);$duplicate->phone='+989123456789';$duplicate->national_id='1234567892';$duplicate->save();
        $this->postJson(route('login.otp.verify'),['code'=>$code])->assertUnprocessable();$this->assertGuest();
    }
    public function test_decision_returns_existing_user_when_public_login_has_no_centre(): void {
        $this->enable(false);$this->mockSms();$user=$this->account('manager');
        $decision=\App\Services\AuthSmsScope::decision($user->phone,null);
        $this->assertSame('centre_ready',$decision['reason']);
        $this->assertSame($user->id,$decision['user']->id);
        $this->assertTrue($decision['settings']->ready());
        $this->postJson(route('login.otp.send'),['phone'=>$user->phone,'centre_id'=>null])->assertOk();
        $this->assertDatabaseHas('auth_sms_challenges',['subject_user_id'=>$user->id,'status'=>'sent']);
        $this->postJson(route('login.otp.verify'),['code'=>$this->code()])->assertOk();
        $this->assertAuthenticatedAs($user);
    }
    public function test_decision_always_returns_user_key_even_when_not_found(): void {
        $this->enable(false);
        $decision=\App\Services\AuthSmsScope::decision('09123456789',Centre::firstOrFail()->id);
        $this->assertArrayHasKey('user',$decision);
        $this->assertNull($decision['user']);
        $this->assertSame('registration_disabled',$decision['reason']);
    }
    public function test_unavailable_login_message_never_refers_user_to_manager(): void {
        Http::fake();$user=$this->account();
        $response=$this->postJson(route('login.otp.send'),['phone'=>$user->phone,'centre_id'=>null]);
        $response->assertStatus(503)->assertJsonStructure(['reference','message','retry_after']);
        $this->assertStringNotContainsString('مدیر',$response->json('message'));
        $this->assertStringNotContainsString($response->json('reference'),$response->json('message'));
        $this->assertNull($response->json('retry_after'));
        Http::assertNothingSent();$this->assertGuest();
        $this->get(route('login'))->assertOk()->assertDontSee('بازنشانی رمز توسط مدیر مرکز');
    }

    public function test_public_rejection_is_visible_only_in_own_diagnostic_and_does_not_send(): void {
        Http::fake();
        $manager=$this->account('manager');
        $response=$this->postJson(route('login.otp.send'),['phone'=>$manager->phone,'centre_id'=>null])->assertStatus(503);
        $entry=\App\Services\AuthOtpDiagnostics::latest($manager->phone);
        $this->assertSame('centre_not_ready',$entry['reason']);
        $this->assertSame('policy',$entry['stage']);
        $this->assertSame($response->json('reference'),$entry['reference']);
        $this->assertNull(\App\Services\AuthOtpDiagnostics::latest('09111111111'));
        $response->assertJsonMissing(['reason'=>'centre_not_ready']);
        Http::assertNothingSent();
        $this->actingAs($manager)->post(route('centres.auth-sms.diagnostic',$manager->centre_id),['diagnostic_phone'=>$manager->phone])->assertOk()->assertSee($entry['reference'])->assertSee('centre_not_ready');
    }
    public function test_own_diagnostic_ignores_arbitrary_phone_query_and_test_does_not_overwrite(): void {
        $this->enable(false); $manager=$this->account('manager'); $this->mockSms();
        \App\Services\AuthOtpDiagnostics::record($manager->phone,'centre_not_ready','policy','aaaabbbbcccc');
        \App\Services\AuthOtpDiagnostics::record('09111111111','inactive','policy','dddd1111aaaa');
        $this->actingAs($manager)->post(route('centres.auth-sms.diagnostic',$manager->centre_id),['diagnostic_phone'=>$manager->phone])->assertOk()->assertSee('aaaabbbbcccc')->assertDontSee('dddd1111aaaa');
        $this->post(route('centres.auth-sms.test-own',$manager->centre_id))->assertSessionHasNoErrors();
        $this->assertSame('aaaabbbbcccc',\App\Services\AuthOtpDiagnostics::latest($manager->phone)['reference']);
    }
    public function test_global_setting_cannot_be_a_centre_owned_row(): void {
        $centre=Centre::firstOrFail();
        DB::table('auth_sms_settings')->where('id',1)->update(['centre_id'=>$centre->id]);
        $this->assertFalse(AuthSmsSetting::current()->exists);
        $this->assertFalse(AuthSmsSetting::current()->ready());
    }

    public function test_centre_test_and_public_login_use_same_provider_payload(): void {
        $this->enable(false);$u=$this->account('manager');$this->mockSms();
        $this->actingAs($u)->post(route('centres.auth-sms.test',$u->centre_id),['phone'=>$u->phone])->assertSessionHasNoErrors();
        $test=Http::recorded()->last()[0];$testRow=AuthSmsChallenge::latest('id')->firstOrFail();
        $this->assertSame('test_sent',$testRow->status);$this->assertNull($testRow->digest);
        $this->assertNull(session('auth_otp_token'));
        $this->post(route('logout'));
        $this->postJson(route('login.otp.send'),['phone'=>$u->phone,'centre_id'=>null])->assertOk();
        $real=Http::recorded()->last()[0];$testPayload=$test->data();$realPayload=$real->data();
        unset($testPayload['params']['code'],$realPayload['params']['code']);
        $this->assertSame($testPayload,$realPayload);
        $this->assertSame($test->url(),$real->url());
        $this->assertSame($test->header('Authorization'),$real->header('Authorization'));
        $this->postJson(route('login.otp.verify'),['code'=>$this->code()])->assertOk();
        $this->assertAuthenticatedAs($u);
    }
    public function test_global_login_can_reuse_current_tested_ippanel_snapshot_only_with_explicit_trust(): void {
        $this->enable(false);$u=$this->account('super_admin');$c=Centre::firstOrFail()->id;
        $this->mockSms();$this->actingAs($u);
        $copy=['mode'=>'copy_tested','confirm_trust'=>1];
        $this->post(route('centres.auth-sms.trusted',$c),$copy)->assertSessionHasErrors('confirm_trust');
        $this->post(route('centres.auth-sms.test',$c),['phone'=>$u->phone])->assertSessionHasNoErrors();
        $test=Http::recorded()->last()[0];
        $this->post(route('centres.auth-sms.trusted',$c),['mode'=>'copy_tested'])->assertSessionHasErrors('confirm_trust');
        $this->post(route('centres.auth-sms.trusted',$c),$copy)->assertSessionHasNoErrors();
        $global=AuthSmsSetting::current();$this->assertTrue($global->ready());
        $this->assertSame('fake-private-key',$global->api_key);
        // Subsequent changes to the centre do not modify global settings.
        $local=AuthSmsSetting::forCentre($c);$local->update(['login_enabled'=>false,'revision'=>$local->revision+1]);
        $this->assertTrue(AuthSmsSetting::current()->ready());
        $this->post(route('logout'));
        $this->postJson(route('login.otp.send'),['phone'=>$u->phone,'centre_id'=>null])->assertOk();
        $real=Http::recorded()->last()[0];$a=$test->data();$b=$real->data();unset($a['params']['code'],$b['params']['code']);
        $this->assertSame($a,$b);$this->assertSame($test->header('Authorization'),$real->header('Authorization'));
        $this->assertDatabaseHas('auth_sms_challenges',['setting_id'=>1,'centre_id'=>null,'subject_user_id'=>$u->id,'status'=>'sent']);
        $this->postJson(route('login.otp.verify'),['code'=>$this->code()])->assertOk();
        $this->assertAuthenticatedAs($u);
    }
    public function test_copy_tested_rejects_stale_test(): void {
        $this->enable(false);$u=$this->account('super_admin');$c=Centre::firstOrFail()->id;$this->mockSms();
        $this->actingAs($u)->post(route('centres.auth-sms.test',$c),['phone'=>$u->phone])->assertSessionHasNoErrors();
        AuthSmsSetting::forCentre($c)->increment('revision');
        $this->post(route('centres.auth-sms.trusted',$c),['mode'=>'copy_tested','confirm_trust'=>1])->assertSessionHasErrors('confirm_trust');
        $this->assertFalse(AuthSmsSetting::current()->ready());
    }

    public function test_super_admin_can_inspect_another_number_from_deployment_without_sending_sms(): void {
        $this->enable(false);$u=$this->account('super_admin');Http::fake();
        $phone='09111111111';
        \App\Services\AuthOtpDiagnostics::record($phone,'registration_disabled','policy','abcdef123456');
        $this->actingAs($u)->get(route('admin.deployment.otp-diagnostic'))->assertOk()->assertSee('diagnostic_phone');
        $this->post(route('admin.deployment.otp-diagnostic'),['diagnostic_phone'=>$phone])
            ->assertOk()->assertSee('abcdef123456')->assertSee('registration_disabled')->assertDontSee('fake-private-key');
        Http::assertNothingSent();
    }
    public function test_centre_diagnostic_shows_own_number_and_hides_unrelated_number(): void {
        $this->enable(false);$u=$this->account('manager');Http::fake();$centre=$u->centre_id;
        \App\Services\AuthOtpDiagnostics::record($u->phone,'sent','session_save','aaaabbbbcccc');
        \App\Services\AuthOtpDiagnostics::record('09111111111','global_not_ready','policy','dddd1111aaaa');
        $this->actingAs($u)->post(route('centres.auth-sms.diagnostic',$centre),['diagnostic_phone'=>$u->phone])
            ->assertOk()->assertSee('aaaabbbbcccc')->assertDontSee('fake-private-key');
        $this->post(route('centres.auth-sms.diagnostic',$centre),['diagnostic_phone'=>'09111111111'])
            ->assertOk()->assertDontSee('dddd1111aaaa')->assertDontSee('global_not_ready');
        $this->post(route('admin.deployment.otp-diagnostic'),['diagnostic_phone'=>'09111111111'])->assertForbidden();
        $other=Centre::create(['name'=>'other','code'=>'diagnostic-other','is_active'=>true]);
        $this->post(route('centres.auth-sms.diagnostic',$other),['diagnostic_phone'=>$u->phone])->assertForbidden();
        Http::assertNothingSent();
    }
    public function test_new_sms_hub_hides_duplicate_and_policy_diagnostics(): void {
        $u=$this->account('manager');$c=$u->centre_id;$this->actingAs($u);
        $this->get(route('centres.integrations.index',[$c,'tab'=>'sms']))->assertRedirect(route('centres.auth-sms.index',[$c,'tab'=>'accounts']));
        $this->get(route('centres.auth-sms.index',[$c,'tab'=>'accounts']))->assertOk()->assertSee('حساب جدید')->assertDontSee('وارد کردن اتصال موجود مرکز');
        $this->get(route('centres.auth-sms.index',[$c,'tab'=>'otp']))->assertOk()->assertSee('سیاست ورود و ثبت‌نام')->assertDontSee('آزمایش اتصال مرکز')->assertDontSee('وضعیت واقعی ورود حساب من');
        $this->get(route('centres.auth-sms.index',[$c,'tab'=>'queue']))->assertRedirect(route('centres.auth-sms.index',[$c,'tab'=>'report']));
    }
    public function test_account_test_sends_real_pattern_without_auth_challenge(): void {
        $this->enable(false);$u=$this->account('manager');$this->mockSms();$a=CentreSmsAccount::firstOrFail();
        $this->actingAs($u)->post(route('centres.auth-sms.accounts.test',[$u->centre_id,$a->id]),['phone'=>$u->phone])->assertSessionHasNoErrors();
        Http::assertSent(fn($r)=>$r['sending_type']==='pattern' && $r['code']==='fake-pattern');
        $this->assertDatabaseCount('auth_sms_challenges',0);
        $this->assertDatabaseHas('sms_messages',['type'=>'account_test','status'=>'sent','attempts'=>1]);
        $this->assertDatabaseHas('centre_sms_accounts',['id'=>$a->id,'last_test_status'=>'sent']);
    }
    public function test_service_template_and_report_use_centre_scope(): void {
        $this->enable(false);$u=$this->account('manager');$this->mockSms();$a=CentreSmsAccount::firstOrFail();
        $this->actingAs($u)->post(route('centres.auth-sms.patterns',$u->centre_id),['label'=>'reminder','account_id'=>$a->id,'pattern'=>'reminder-template','variable'=>'message','purpose'=>'appointment_reminder','is_active'=>1])->assertSessionHasNoErrors();
        $m=\App\Models\SmsMessage::create(['centre_id'=>$u->centre_id,'type'=>'appointment_reminder','phone_number'=>'09111111111','status'=>'queued','body'=>'appointment text','scheduled_for'=>now()]);
        app(\App\Services\SmsProviderService::class)->sendDue();
        Http::assertSent(fn($r)=>$r['code']==='reminder-template' && $r['params']['message']==='appointment text');
        $this->assertSame('sent',$m->fresh()->status);
        $other=Centre::create(['name'=>'other','code'=>'report-other','is_active'=>true]);
        \App\Models\SmsMessage::create(['centre_id'=>$other->id,'type'=>'appointment_reminder','phone_number'=>'09222222222','body'=>'other','status'=>'sent','attempts'=>1]);
        $this->get(route('centres.auth-sms.index',[$u->centre_id,'tab'=>'report','status'=>'sent']))->assertOk()->assertSee('09111111111')->assertDontSee('09222222222');
        $this->get(route('centres.auth-sms.index',[$u->centre_id,'tab'=>'report','status'=>'failed']))->assertOk()->assertDontSee('09111111111');
        $this->delete(route('centres.auth-sms.accounts.delete',[$other,$a->id]))->assertForbidden();
    }
}
