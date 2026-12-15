<?php
namespace App\Services;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Center-scoped text generation for known public API protocols. Never dispatch arbitrary requests. */
final class ActiveAiProvider {
    public function generate(int $centreId,string $prompt): string {
        $i=app(ActiveIntegration::class)->selected($centreId,'ai');
        if(!$i)throw new RuntimeException('هیچ سرویس هوش مصنوعی فعال نیست.');
        $adapter=IntegrationCatalog::get($i->driver)['adapter']??null;
        $key=(string)$i->secret('api_key');$model=(string)data_get($i->settings,'model');
        if(!$key||!$model)throw new RuntimeException('توکن یا مدل سرویس هوش مصنوعی تنظیم نشده است.');
        if($adapter==='openai_compatible'){
            $defaults=['ai_openai'=>'https://api.openai.com/v1/chat/completions','ai_openrouter'=>'https://openrouter.ai/api/v1/chat/completions','ai_groq'=>'https://api.groq.com/openai/v1/chat/completions','ai_deepseek'=>'https://api.deepseek.com/chat/completions','ai_mistral'=>'https://api.mistral.ai/v1/chat/completions'];
            $url=(string)(data_get($i->settings,'endpoint')?:($defaults[$i->driver]??''));
            if(!$url)throw new RuntimeException('برای این ارائه‌دهنده Endpoint معتبر تعیین کنید.');
            $this->assertPublicHttps($url);
            $response=Http::withToken($key)->acceptJson()->withOptions(['allow_redirects'=>false])->timeout(45)->post($url,['model'=>$model,'messages'=>[['role'=>'user','content'=>$prompt]]])->throw();
            return (string)data_get($response->json(),'choices.0.message.content');
        }
        if($adapter==='gemini'){
            $response=Http::withHeaders(['x-goog-api-key'=>$key])->acceptJson()->withOptions(['allow_redirects'=>false])->timeout(45)->post('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($model).':generateContent',['contents'=>[['parts'=>[['text'=>$prompt]]]]])->throw();
            return (string)data_get($response->json(),'candidates.0.content.parts.0.text');
        }
        if($adapter==='claude'){
            $response=Http::withHeaders(['x-api-key'=>$key,'anthropic-version'=>'2023-06-01'])->acceptJson()->withOptions(['allow_redirects'=>false])->timeout(45)->post('https://api.anthropic.com/v1/messages',['model'=>$model,'max_tokens'=>1024,'messages'=>[['role'=>'user','content'=>$prompt]]])->throw();
            return (string)data_get($response->json(),'content.0.text');
        }
        throw new RuntimeException('سرویس فعال برای تولید متن پشتیبانی نمی‌شود.');
    }
    private function assertPublicHttps(string $url): void {
        $p=parse_url($url);$host=strtolower((string)($p['host']??''));
        if(($p['scheme']??'')!=='https'||!$host||isset($p['user'])||isset($p['pass'])||str_ends_with($host,'.local')||$host==='localhost')
            throw new RuntimeException('Endpoint باید HTTPS عمومی و بدون اطلاعات کاربر باشد.');
        $ips=filter_var($host,FILTER_VALIDATE_IP)?[$host]:(gethostbynamel($host)?:[]);
        if(!$ips)throw new RuntimeException('Endpoint قابل شناسایی نیست.');
        foreach($ips as $ip)if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))
            throw new RuntimeException('Endpoint شبکه خصوصی مجاز نیست.');
    }

}
