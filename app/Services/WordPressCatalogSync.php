<?php
namespace App\Services;
use App\Models\CentreIntegration;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
class WordPressCatalogSync {
 public function sync(int $centre):array {
  $i=CentreIntegration::where('centre_id',$centre)->where('driver','wordpress')->where('is_active',true)->first();$root=rtrim($i?->settings['endpoint']??'','/');$key=$i?->secret('api_key');abort_unless($root&&$key,422,'در تنظیمات اتصال WordPress، نشانی ریشه سایت وردپرس و کلید API را وارد کنید.');
  abort_unless(in_array(parse_url($root,PHP_URL_SCHEME),['http','https'],true),422,'نشانی ریشه WordPress باید HTTP یا HTTPS باشد.');
  $url=$root.'/wp-json/ensha/v1/catalog-sync';$path=parse_url($url,PHP_URL_PATH);$body=json_encode(['centre_id'=>$centre,'products'=>app(AssessmentCatalog::class)->products($centre)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);$time=(string)time();$nonce=Str::random(32);$signature=hash_hmac('sha256',implode("\n",['POST',$path,$time,$nonce,hash('sha256',$body)]),$key);
  $res=Http::timeout(35)->withHeaders(['X-Ensha-Timestamp'=>$time,'X-Ensha-Nonce'=>$nonce,'X-Ensha-Signature'=>$signature])->withBody($body,'application/json')->post($url);
  if(!$res->successful())throw \Illuminate\Validation\ValidationException::withMessages(['wordpress'=>'تنظیم ذخیره شد؛ همگام‌سازی WordPress ناموفق بود (HTTP '.$res->status().'). '.mb_substr((string)$res->json('message'),0,300)]);
  return $res->json()??[];
 }
}
