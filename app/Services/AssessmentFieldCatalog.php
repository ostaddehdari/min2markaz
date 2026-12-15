<?php
namespace App\Services;
class AssessmentFieldCatalog
{
    public static function groups(): array
    {
        return [
            'عمومی'=>['text'=>'متن کوتاه','paragraph'=>'متن بلند','number'=>'عدد','dropdown'=>'فهرست کشویی','single_choice'=>'تک‌گزینه‌ای','multiple_choice'=>'چندگزینه‌ای','multiselect'=>'انتخاب چندگانه','image_choice'=>'انتخاب تصویری'],
            'رسانه‌ای'=>['image_multiple_choice'=>'چندانتخابی تصویری','video_choice'=>'تک‌انتخابی ویدیویی','video_multiple_choice'=>'چندانتخابی ویدیویی','audio_choice'=>'تک‌انتخابی صوتی','audio_multiple_choice'=>'چندانتخابی صوتی','image_answer'=>'پاسخ تصویری','video_answer'=>'پاسخ ویدیویی','audio_answer'=>'پاسخ صوتی'],
            'اطلاعات فردی'=>['name'=>'نام و نام خانوادگی','email'=>'ایمیل','phone'=>'تلفن','national_id'=>'کد ملی','address'=>'نشانی','date'=>'تاریخ','time'=>'ساعت','url'=>'وب‌سایت','password'=>'رمز محرمانه'],
            'تخصصی آزمون'=>['scale'=>'طیف لیکرت','rating'=>'امتیاز ستاره‌ای','slider'=>'اسلایدر عددی','matrix'=>'ماتریس چندردیفی','list'=>'فهرست تکرارشونده','consent'=>'رضایت‌نامه','file'=>'بارگذاری فایل','signature'=>'امضا','calculation'=>'محاسبه','quiz'=>'سؤال آزمونی','poll'=>'نظرسنجی','chained'=>'انتخاب وابسته','repeater'=>'جدول تکرارشونده','captcha'=>'کد بررسی'],
            'چیدمان'=>['content'=>'متن راهنما','section'=>'جداکننده بخش','page'=>'صفحه جدید','hidden'=>'مقدار پنهان'],
            'قیمت‌گذاری'=>['product'=>'محصول / خدمت','quantity'=>'تعداد','price_option'=>'گزینه قیمت','shipping'=>'هزینه جانبی','total'=>'جمع مبلغ'],
            'محتوا'=>['post_title'=>'عنوان محتوا','post_content'=>'متن محتوا','post_excerpt'=>'خلاصه محتوا','post_tags'=>'برچسب‌ها','post_category'=>'دسته محتوا','custom_field'=>'فیلد سفارشی'],
        ];
    }
    public static function labels(): array { return array_merge(...array_values(self::groups())); }
    public static function choices(): array { return ['single_choice','multiple_choice','scale','dropdown','multiselect','image_choice','price_option','quiz','poll','image_multiple_choice','video_choice','video_multiple_choice','audio_choice','audio_multiple_choice']; }
    public static function multiple(): array { return ['multiple_choice','multiselect','image_multiple_choice','video_multiple_choice','audio_multiple_choice']; }
    public static function layout(): array { return ['content','section','page']; }
    public static function uploads(): array { return ['file','image_answer','video_answer','audio_answer']; }
    public static function numeric(): array { return ['number','slider','rating','quantity','product','shipping','total','calculation']; }
    public static function publicSettings(array $s): array { return array_intersect_key($s, array_flip(['key','description','placeholder','width','min','max','step','max_length','rows','columns','conditions','condition_mode','default','accept','max_files','max_size_mb','consent_text','image_urls','paths','challenge','challenge_token','prompt_media','option_media'])); }
}
