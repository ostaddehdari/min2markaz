<?php
namespace App\Services;

final class IntegrationCatalog
{
    /** Catalog entries intentionally distinguish real adapters from configuration-only presets. */
    public static function all(): array
    {
        $sms=[
            'sms_kavenegar'=>'کاوه‌نگار','sms_ippanel'=>'آی‌پی پنل (IPPanel)','sms_faraz'=>'فراز اس‌ام‌اس','sms_smsir'=>'SMS.ir',
            'sms_payamresan'=>'پیام‌رسان','sms_melipayamak'=>'ملی پیامک','sms_0098'=>'0098 SMS','sms_raygansms'=>'رایگان اس‌ام‌اس',
            'sms_sunwaysms'=>'سان‌وی پیامک','sms_asanak'=>'آسانک','sms_magfa'=>'مگفا','sms_mediana'=>'مدیانا',
            'sms_smsone'=>'SMS One','sms_sabanovin'=>'صبا نوین','sms_ghasedak'=>'قاصدک','sms_novinpayamak'=>'نوین پیامک',
            'sms_twilio'=>'Twilio','sms_vonage'=>'Vonage','sms_messagebird'=>'Bird','sms_plivo'=>'Plivo',
        ];
        $payment=[
            'zarinpal'=>'زرین‌پال','mellat'=>'به‌پرداخت ملت','pasargad'=>'پرداخت الکترونیک پاسارگاد','saman'=>'پرداخت الکترونیک سامان',
            'parsian'=>'تجارت الکترونیک پارسیان','sadad'=>'سداد بانک ملی','sep'=>'سپ پرداخت الکترونیک سامان','behpardakht'=>'به‌پرداخت',
            'zibal'=>'زیبال','idpay'=>'آیدی‌پی','nextpay'=>'نکست‌پی','payping'=>'پی‌پینگ','vandar'=>'وندار',
            'payir'=>'پی‌دات‌آی‌آر','sepordeh'=>'سپرده','stripe'=>'Stripe','paypal'=>'PayPal','square'=>'Square',
        ];
        $ai=[
            'ai_openai'=>'OpenAI','ai_gemini'=>'Google Gemini','ai_claude'=>'Anthropic Claude','ai_openrouter'=>'OpenRouter',
            'ai_gapgpt'=>'GapGPT','ai_custom'=>'OpenAI-compatible (Custom)','whisper'=>'Whisper / STT','ai_azure'=>'Azure OpenAI',
            'ai_groq'=>'Groq','ai_deepseek'=>'DeepSeek','ai_mistral'=>'Mistral','ai_cohere'=>'Cohere','ai_together'=>'Together AI',
            'ai_fireworks'=>'Fireworks AI','ai_fal'=>'fal.ai','ai_runware'=>'Runware','ai_elevenlabs'=>'ElevenLabs',
            'ai_assemblyai'=>'AssemblyAI','ai_deepgram'=>'Deepgram','ai_speechmatics'=>'Speechmatics',
        ];
        $return=[];
        foreach (['sms'=>$sms,'payment'=>$payment,'ai'=>$ai] as $category=>$providers) foreach($providers as $key=>$label) {
            $adapter=match($key){
                'sms_kavenegar'=>'kavenegar','sms_ippanel','sms_faraz'=>'ippanel','zarinpal'=>'zarinpal','mellat'=>'mellat','pasargad'=>'pasargad_dorsa',
                'whisper'=>'whisper','ai_openai','ai_openrouter','ai_gapgpt','ai_custom','ai_groq','ai_deepseek','ai_mistral','ai_together','ai_fireworks'=>'openai_compatible',
                'ai_gemini'=>'gemini','ai_claude'=>'claude',default=>null};
            $return[$key]=['key'=>$key,'label'=>$label,'category'=>$category,'adapter'=>$adapter,'supported'=>$adapter!==null];
        }
        $return['wordpress']=['key'=>'wordpress','label'=>'WordPress / Elementor','category'=>'system','adapter'=>'wordpress','supported'=>true];
        return $return;
    }
    public static function get(string $key): ?array {return self::all()[$key]??null;}
    public static function group(string $category): array {return array_filter(self::all(),fn($p)=>$p['category']===$category);}
}
