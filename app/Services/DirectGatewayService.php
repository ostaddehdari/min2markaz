<?php
namespace App\Services;
use App\Models\{DirectPaymentLink,CentreIntegration,GlobalIntegration};
use Illuminate\Support\Facades\Http;
use RuntimeException;
class DirectGatewayService {
 private function integration(DirectPaymentLink $link): CentreIntegration|GlobalIntegration {return (app(\App\Services\ActiveIntegration::class)->forDriver((int)$link->centre_id,$link->gateway) ?? throw new RuntimeException('درگاه انتخاب‌شده برای این مرکز فعال نیست.'));}
 private function soap(CentreIntegration|GlobalIntegration $i): \SoapClient {if(!class_exists(\SoapClient::class))throw new RuntimeException('افزونه SOAP برای درگاه ملت فعال نیست.');return new \SoapClient('https://bpm.shaparak.ir/pgwchannel/services/pgw?wsdl',['exceptions'=>true,'connection_timeout'=>20,'cache_wsdl'=>WSDL_CACHE_MEMORY,'stream_context'=>stream_context_create(['http'=>['timeout'=>25]])]);}
 private function credentials(CentreIntegration|GlobalIntegration $i): array { $c=['terminalId'=>$i->secret('terminal_id'),'userName'=>$i->secret('username'),'userPassword'=>$i->secret('password')];foreach($c as $v)if(!filled($v))throw new RuntimeException('اطلاعات پذیرندگی ملت کامل نیست.');return $c; }
 private function pasargadToken(CentreIntegration|GlobalIntegration $i): string {
    foreach(['terminal_id','username','password'] as $key)if(!filled($i->secret($key)))throw new RuntimeException('اطلاعات پذیرندگی درسا پاسارگاد کامل نیست.');
    $j=Http::acceptJson()->timeout(20)->post('https://pep.shaparak.ir/dorsa1/token/getToken',[
        'username'=>$i->secret('username'),'password'=>$i->secret('password'),
    ])->throw()->json();
    if((int)data_get($j,'resultCode')!==0||!filled(data_get($j,'token')))throw new RuntimeException('دریافت توکن پاسارگاد ناموفق بود.');
    return (string)data_get($j,'token');
 }
 public function request(DirectPaymentLink $l): array {
    $i=$this->integration($l);$callback=route('direct-payments.callback',$l);
    if($l->gateway==='zarinpal'){
        $merchant=$i->secret('merchant_id');if(!filled($merchant))throw new RuntimeException('Merchant ID تنظیم نشده است.');
        $j=Http::acceptJson()->timeout(25)->post('https://payment.zarinpal.com/pg/v4/payment/request.json',['merchant_id'=>$merchant,'amount'=>(int)$l->amount_rial,'currency'=>'IRR','description'=>'پرداخت نوبت '.$l->appointment->appointment_number,'callback_url'=>$callback])->throw()->json();
        if((int)data_get($j,'data.code')!==100)throw new RuntimeException('درگاه درخواست را نپذیرفت؛ کد '.data_get($j,'errors.code','نامشخص'));
        $authority=(string)data_get($j,'data.authority');if(!preg_match('/^[A-Za-z0-9]{20,200}$/',$authority))throw new RuntimeException('شناسه درگاه معتبر نیست.');return ['authority'=>$authority,'url'=>'https://payment.zarinpal.com/pg/StartPay/'.$authority,'method'=>'GET'];
    }
    if($l->gateway==='pasargad') {
        $token=$this->pasargadToken($i);
        $invoiceDate=app(JalaliDate::class)->format(now('Asia/Tehran'),'-');
        $j=Http::withToken($token)->acceptJson()->timeout(25)->post('https://pep.shaparak.ir/dorsa1/api/payment/purchase',[
            'amount'=>(int)$l->amount_rial,'invoice'=>(string)$l->id,'invoiceDate'=>$invoiceDate,
            'serviceCode'=>8,'serviceType'=>'PURCHASE','callbackApi'=>$callback,
            'terminalNumber'=>(int)$i->secret('terminal_id'),
        ])->throw()->json();
        if((int)data_get($j,'resultCode')!==0)throw new RuntimeException('پاسارگاد درخواست پرداخت را نپذیرفت.');
        $authority=(string)data_get($j,'data.urlId');
        if(!preg_match('/^[A-Za-z0-9]{20,200}$/',$authority))throw new RuntimeException('شناسه پاسارگاد معتبر نیست.');
        return ['authority'=>$authority,'url'=>'https://pep.shaparak.ir/dorsa1/'.$authority,'method'=>'GET'];
    }
    $parameters=$this->credentials($i)+['orderId'=>$l->id,'amount'=>(int)$l->amount_rial,'localDate'=>now('Asia/Tehran')->format('Ymd'),'localTime'=>now('Asia/Tehran')->format('His'),'additionalData'=>'Ensha '.$l->public_id,'callBackUrl'=>$callback,'payerId'=>0];
    $result=$this->soap($i)->bpPayRequest($parameters);$parts=explode(',',(string)$result->return);if(($parts[0]??'')!=='0'||!preg_match('/^[A-Za-z0-9]{8,200}$/',$parts[1]??''))throw new RuntimeException('درخواست ملت ناموفق؛ کد '.($parts[0]??'نامشخص'));
    return ['authority'=>$parts[1],'url'=>'https://bpm.shaparak.ir/pgwchannel/startpay.mellat','method'=>'POST'];
 }
 public function verify(DirectPaymentLink $l,array $callback): string {
    $i=$this->integration($l);
    if($l->gateway==='zarinpal'){
        if(($callback['Status']??'')!=='OK'||!hash_equals((string)$l->authority,(string)($callback['Authority']??'')))throw new RuntimeException('پرداخت لغو شده یا شناسه بازگشت معتبر نیست.');
        $j=Http::acceptJson()->timeout(25)->post('https://payment.zarinpal.com/pg/v4/payment/verify.json',['merchant_id'=>$i->secret('merchant_id'),'amount'=>(int)$l->amount_rial,'authority'=>$l->authority])->throw()->json();
        if(!in_array((int)data_get($j,'data.code'),[100,101],true))throw new RuntimeException('تأیید زرین‌پال ناموفق؛ کد '.data_get($j,'errors.code','نامشخص'));
        $ref=(string)data_get($j,'data.ref_id');if(!ctype_digit($ref)||$ref==='0')throw new RuntimeException('مرجع پرداخت معتبر نیست.');return $ref;
    }
    if($l->gateway==='pasargad') {
        if(strtolower((string)($callback['status']??$callback['Status']??''))!=='success' ||
           (string)($callback['invoiceId']??'')!==(string)$l->id)
            throw new RuntimeException('بازگشت پاسارگاد وضعیت موفق یا شماره فاکتور معتبر ندارد.');
        $token=$this->pasargadToken($i);
        $payload=['invoice'=>(string)$l->id,'urlId'=>(string)$l->authority];
        $verify=Http::withToken($token)->acceptJson()->timeout(25)->post('https://pep.shaparak.ir/dorsa1/api/payment/verify-transactions',$payload)->throw()->json();
        if((int)data_get($verify,'resultCode')!==0)throw new RuntimeException('تأیید اولیه پاسارگاد ناموفق بود.');
        $amount=data_get($verify,'data.amount');
        if($amount!==null&&(int)$amount!==(int)$l->amount_rial)throw new RuntimeException('مبلغ تأییدشده پاسارگاد با مبلغ نوبت مطابقت ندارد.');
        $confirm=Http::withToken($token)->acceptJson()->timeout(25)->post('https://pep.shaparak.ir/dorsa1/api/payment/confirm-transactions',$payload)->throw()->json();
        if((int)data_get($confirm,'resultCode')!==0)throw new RuntimeException('تسویه/تأیید نهایی پاسارگاد ناموفق است و نیاز به بررسی دارد.');
        $ref=(string)(data_get($confirm,'data.referenceNumber')??data_get($verify,'data.referenceNumber')??'');
        if($ref===''||mb_strlen($ref)>160)throw new RuntimeException('شماره مرجع پاسارگاد معتبر نیست.');
        return $ref;
    }
    if((string)($callback['ResCode']??'')!=='0'||!hash_equals((string)$l->authority,(string)($callback['RefId']??''))||(string)($callback['SaleOrderId']??'')!==(string)$l->id||!ctype_digit((string)($callback['SaleReferenceId']??'')))throw new RuntimeException('پارامترهای بازگشت ملت معتبر نیست.');
    $ref=(string)$callback['SaleReferenceId'];$params=$this->credentials($i)+['orderId'=>$l->id,'saleOrderId'=>$l->id,'saleReferenceId'=>$ref];$soap=$this->soap($i);
    $v=(string)$soap->bpVerifyRequest($params)->return;if(!in_array($v,['0','43','45'],true))throw new RuntimeException('تأیید ملت ناموفق؛ کد '.$v);
    $settle=(string)$soap->bpSettleRequest($params)->return;if(!in_array($settle,['0','45'],true))throw new RuntimeException('تسویه ملت نیازمند بررسی؛ کد '.$settle);return $ref;
 }
}
