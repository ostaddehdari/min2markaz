<?php
/** Isolated transport-contract test; no credentials, network or Laravel runtime needed. */
namespace App\Models {
    class AuthSmsSetting {
        public function __construct(public string $driver,public string $api_key,public ?string $sender,public string $pattern,public string $variable){}
        public function ready():bool{return \App\Services\AuthSmsService::validConfiguration($this->driver,$this->api_key,$this->sender,$this->pattern,$this->variable);}
    }
}
namespace Illuminate\Support\Facades {
    class Http {
        public static array $calls=[];
        public static array $answer=[];
        public static int $status=200;
        public static function acceptJson(){return new FakeClient;}
    }
    class FakeClient {
        private array $headers=[];
        private string $format='json';
        public function connectTimeout($v){return $this;} public function timeout($v){return $this;} public function withOptions($v){return $this;}
        public function withHeaders($v){$this->headers=$v;return $this;} public function asJson(){$this->format='json';return $this;}public function asForm(){$this->format='form';return $this;}
        public function post($url,$body){Http::$calls[]=[$url,$body,$this->headers,$this->format];return new FakeResponse;}
    }
    class FakeResponse {public function successful(){return Http::$status>=200&&Http::$status<300;}public function json(){return Http::$answer;}}
}
namespace {
    use App\Models\AuthSmsSetting;
    use App\Services\AuthSmsService;
    use Illuminate\Support\Facades\Http;
    function filled($value){return $value!==null && $value!=='';}
    function data_get($value,$path){foreach(explode('.',$path) as $key){if(!is_array($value)||!array_key_exists($key,$value))return null;$value=$value[$key];}return $value;}
    function check($condition,$message){if(!$condition)throw new \RuntimeException($message);}
    require __DIR__.'/../app/Services/AuthSmsService.php';
    $svc=new AuthSmsService;
    foreach(['sms_ippanel','sms_faraz'] as $driver){
        Http::$answer=['meta'=>['status'=>true],'data'=>['message_outbox_ids'=>[987]]];
        check($svc->send(new AuthSmsSetting($driver,'fake','983000505','test-pattern','verifyCode'),'09123456789','123456')==='987','wrong IPPanel message id');
        [$url,$body,$headers,$format]=end(Http::$calls);
        check($url==='https://edge.ippanel.com/v1/api/send'&&$body===['sending_type'=>'pattern','from_number'=>'+983000505','code'=>'test-pattern','recipients'=>['+989123456789'],'params'=>['verifyCode'=>'123456']]&&$headers['Authorization']==='fake','incorrect IPPanel/Faraz body');
        echo "PASS $driver\n";
    }
    Http::$answer=['return'=>['status'=>200],'entries'=>[['messageid'=>345]]];
    check($svc->send(new AuthSmsSetting('sms_kavenegar','fake',null,'login','token'),'09123456789','123456')==='345','incorrect Kavenegar response');
    [$url,$body,$headers,$format]=end(Http::$calls);check($url==='https://api.kavenegar.com/v1/fake/verify/lookup.json'&&$body===['receptor'=>'09123456789','template'=>'login','token'=>'123456']&&$format==='form','incorrect Kavenegar body');echo "PASS sms_kavenegar\n";
    Http::$answer=['status'=>1,'data'=>['messageId'=>678]];
    check($svc->send(new AuthSmsSetting('sms_smsir','fake',null,'1234','Code'),'09123456789','123456')==='678','incorrect SMS.ir response');
    [$url,$body,$headers,$format]=end(Http::$calls);check($url==='https://api.sms.ir/v1/send/verify'&&$body===['mobile'=>'09123456789','templateId'=>1234,'parameters'=>[['name'=>'Code','value'=>'123456']]]&&$headers['X-API-KEY']==='fake','incorrect SMS.ir body');echo "PASS sms_smsir\n";
    $n=count(Http::$calls);try{$svc->send(new AuthSmsSetting('sms_0098','fake',null,'a','code'),'09123456789','123456');throw new \LogicException('unsupported provider sent');}catch(\RuntimeException $e){check(count(Http::$calls)===$n,'unsupported request sent');}echo "PASS unsupported blocked\n";
    Http::$answer=['status'=>0];try{$svc->send(new AuthSmsSetting('sms_smsir','fake',null,'1234','Code'),'09123456789','123456');throw new \LogicException('provider failure accepted');}catch(\RuntimeException $e){check(!str_contains($e->getMessage(),'123456'),'raw OTP exposed');}echo "PASS provider rejection\n";
}
