<?php
namespace App\Services\Messengers;
final class MessageTemplates {
 public const CENTRE_EVENTS=[
 'assessment_single'=>'ارسال آزمون تکی توسط منشی','assessment_bundle'=>'ارسال بسته آزمون توسط منشی',
 'assessment_link'=>'اطلاع‌رسانی خودکار آزمون، بسته و آماده‌شدن گزارش',
 'appointment_reminder'=>'یادآوری نوبت مشاوره','telephone_booking_client'=>'تأیید نوبت تلفنی مراجع',
 'telephone_booking_reminder'=>'یادآوری نوبت تلفنی','telephone_booking_branch'=>'اطلاع رزرو تلفنی به شعبه',
 'telephone_booking_cancelled'=>'لغو نوبت تلفنی','voip_busy_secretary'=>'اشغال بودن داخلی مشاور (منشی)',
 'voip_no_answer_secretary'=>'تماس بی‌پاسخ (منشی)','voip_no_answer_advisor'=>'تماس بی‌پاسخ (مشاور)'];
 public static function contexts(bool $global):array{return $global?['otp'=>'کد ورود انشا']:self::CENTRE_EVENTS;}
 public static function fields(string $context):array{return match($context){'otp'=>['OTP','site_name'],'assessment_single'=>['message','site_name','test_name','link'],'assessment_bundle'=>['message','site_name','bundle_name','links'],default=>['message','site_name']};}
 public static function defaultBody(string $context):string{return match($context){'otp'=>"کد ورود شما به {site_name}: {OTP}\nاین کد را در اختیار دیگران قرار ندهید.",'assessment_single'=>"آزمون {test_name} برای شما فعال شد.\n{link}\n{site_name}",default=>"{message}\n{site_name}"};}
 public static function validate(string $context,string $body):bool {
  if(trim($body)===''||strlen($body)>3000)return false;
  preg_match_all('/\{([^{}]+)\}/u',$body,$m);
  return !array_diff($m[1],self::fields($context))&&match($context){'otp'=>str_contains($body,'{OTP}'),'assessment_single'=>str_contains($body,'{message}')||str_contains($body,'{link}'),'assessment_bundle'=>str_contains($body,'{message}')||str_contains($body,'{links}'),default=>str_contains($body,'{message}')};
 }
 public static function render(string $context,string $body,array $values):string {
  if(!self::validate($context,$body))throw new \InvalidArgumentException('Invalid message template.');
  $map=[];foreach(self::fields($context) as $key){if(!str_contains($body,'{'.$key.'}'))continue;if(!isset($values[$key])||!is_string($values[$key]))throw new \InvalidArgumentException('Missing message variable.');$map['{'.$key.'}']=$values[$key];}
  return strtr($body,$map);
 }
}
