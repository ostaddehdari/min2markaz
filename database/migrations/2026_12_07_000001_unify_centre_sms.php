<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use App\Models\{CentreIntegration,CentreSmsAccount,CentreSmsPattern};
use App\Services\{AuthSmsService,IntegrationCatalog};
return new class extends Migration {
    public function up(): void {
        Schema::table('centre_sms_accounts',function(Blueprint $t){
            $t->boolean('is_service_default')->default(false);
            $t->string('last_test_status',20)->nullable();
            $t->timestamp('last_test_at')->nullable();
        });
        Schema::table('centre_sms_patterns',fn(Blueprint $t)=>$t->string('purpose',64)->default('otp')->index());
        Schema::table('auth_sms_challenges',function(Blueprint $t){
            $t->string('delivery_status',20)->default('queued');
            $t->unsignedSmallInteger('send_attempts')->default(0);
        });
        DB::table('auth_sms_challenges')->update([
            'delivery_status'=>DB::raw("CASE WHEN status = 'sending' THEN 'queued' WHEN status IN ('sent','verified','consumed','locked','expired','test_sent') OR provider_id IS NOT NULL THEN 'sent' WHEN status = 'cancelled' THEN 'cancelled' ELSE 'failed' END"),
            'send_attempts'=>DB::raw("CASE WHEN status = 'sending' THEN 0 ELSE 1 END"),
        ]);
        // Preserve existing OTP credentials and migrate legacy centre SMS connections automatically.
        DB::transaction(function(){
            CentreIntegration::whereIn('driver',array_keys(IntegrationCatalog::group('sms')))->orderBy('id')->each(function($i){
                $key=$i->secret('api_key'); $sender=data_get($i->settings,'sender');
                $a=CentreSmsAccount::where('centre_id',$i->centre_id)->where('driver',$i->driver)->get()
                    ->first(fn($a)=>$a->api_key===$key && (string)$a->sender===(string)$sender);
                if(!$a){
                    $a=new CentreSmsAccount; $a->centre_id=$i->centre_id;
                    $a->fill(['label'=>IntegrationCatalog::get($i->driver)['label'].' - خدمات','driver'=>$i->driver,'api_key'=>$key,'sender'=>$sender,'is_active'=>false]);
                }
                if($i->is_active && filled($key) && in_array($i->driver,['sms_ippanel','sms_faraz','sms_kavenegar'],true)){
                    CentreSmsAccount::where('centre_id',$i->centre_id)->when($a->exists,fn($q)=>$q->where('id','!=',$a->id))->update(['is_service_default'=>false]);
                    $a->is_active=true; $a->is_service_default=true;
                }
                $a->save();
                $pattern=data_get($i->settings,'pattern');$variable=data_get($i->settings,'variable')?:($i->driver==='sms_kavenegar'?'token':'code');
                if(filled($pattern) && !CentreSmsPattern::where('account_id',$a->id)->where('pattern',$pattern)->where('variable',$variable)->exists()){
                    $p=new CentreSmsPattern; $p->centre_id=$i->centre_id;
                    $p->fill(['account_id'=>$a->id,'label'=>'قالب قبلی اتصال','pattern'=>$pattern,'variable'=>$variable,'purpose'=>'otp','is_active'=>false]);$p->save();
                }
                // Keep the old record for rollback, but never use its outdated credentials in the new UI.
            });
        });
    }
    public function down(): void {
        Schema::table('auth_sms_challenges',fn(Blueprint $t)=>$t->dropColumn(['delivery_status','send_attempts']));
        Schema::table('centre_sms_patterns',function(Blueprint $t){$t->dropIndex(['purpose']);$t->dropColumn('purpose');});
        Schema::table('centre_sms_accounts',fn(Blueprint $t)=>$t->dropColumn(['is_service_default','last_test_status','last_test_at']));
    }
};
