<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Install a native, editable starter template for the real two-test personality report. */
return new class extends Migration {
    public function up(): void {
        if (!Schema::hasTable('assessment_report_templates') || !Schema::hasTable('assessments')) return;
        $centres=DB::table('assessments')->whereIn('code',['GF-PERSONALITY-SELF','GF-PERSONALITY-OTHERS'])
            ->groupBy('centre_id')->havingRaw('COUNT(DISTINCT code) = 2')->pluck('centre_id');
        foreach ($centres as $centreId) {
            $tests=DB::table('assessments')->where('centre_id',$centreId)->whereIn('code',['GF-PERSONALITY-SELF','GF-PERSONALITY-OTHERS'])->get()->keyBy('code');
            $owner=DB::table('users')->where('centre_id',$centreId)->whereIn('role',['super_admin','manager'])->value('id');
            if (!$owner || $tests->count()!=2) continue;
            $title='تحلیل شخصیت‌شناسی من و مردم — مرجع اکسل (نسخه 0.43.2)';
            if (DB::table('assessment_report_templates')->where('centre_id',$centreId)->where('title',$title)->exists()) continue;
            $definition=[
              'title'=>$title,
              'page'=>['size'=>'A4','orientation'=>'portrait','margin'=>15,'font_size'=>12,'accent'=>'#0045ec','header'=>'گزارش توصیفی شخصیت','footer'=>'برای استفاده آموزشی؛ نیازمند بررسی متخصص'],
              'sources'=>[
                ['key'=>'self_total','assessment_id'=>(int)$tests['GF-PERSONALITY-SELF']->id,'metric'=>'score'],
                ['key'=>'others_total','assessment_id'=>(int)$tests['GF-PERSONALITY-OTHERS']->id,'metric'=>'score']
              ],
              'audience'=>['mode'=>'manual','min_people'=>1,'max_people'=>1,'include_all_profiles'=>true,'profile_fields'=>[],
                'person_slots'=>[['key'=>'person_1','label'=>'مراجعه‌کننده','required'=>true,'match'=>'all','filters'=>[]]],
                'assessment_selection'=>[
                  ['key'=>'self_test','label'=>'تست شخصیت من','assessment_id'=>(int)$tests['GF-PERSONALITY-SELF']->id,'required'=>true],
                  ['key'=>'others_test','label'=>'تست شخصیت مردم','assessment_id'=>(int)$tests['GF-PERSONALITY-OTHERS']->id,'required'=>true]
                ]],
              'inputs'=>[],'data_tables'=>[],'relations'=>[],'scripts'=>[],
              'blocks'=>[
                 ['id'=>'intro','type'=>'text','title'=>'راهنمای گزارش','text'=>'داده‌ها از پاسخ‌های ثبت‌شده آزمون شخصیت (من) و شخصیت (مردم) خوانده می‌شوند. امتیاز کل آزمون‌ها با امتیاز ۷۵ صفت اکسل یکسان نیست؛ تفسیر صفات به نگاشت سؤال و وزن‌های مرجع نیاز دارد.'],
                 ['id'=>'person','type'=>'profile','title'=>'مشخصات مراجعه‌کننده','fields'=>['first_name','last_name','gender','client_code']],
                 ['id'=>'comparison','type'=>'table','title'=>'امتیاز ثبت‌شده دو آزمون (مقیاس خام آزمون‌ساز)','precision'=>2,
                  'rows'=>[['key'=>'self','label'=>'من','formula'=>'self_total'],['key'=>'others','label'=>'مردم','formula'=>'others_total']],
                  'columns'=>[['key'=>'value','title'=>'امتیاز خام','kind'=>'person','person'=>0]]],
                 ['id'=>'comparison_chart','type'=>'chart','title'=>'مقایسه امتیازهای خام','chart_type'=>'bar','table_id'=>'comparison','height'=>260],
                 ['id'=>'notice','type'=>'text','title'=>'۷۵ صفت و تحلیل کامل اکسل','text'=>'نمای تفصیلی ۷۵ صفت از صفحه تحلیل شخصیت مراجعه‌کننده در فهرست گزارش‌ساز قابل مشاهده است. ویژگی‌های بدون نگاشت معتبر بدون نمره نمایش داده می‌شوند. تیپ شخصیتی و درصد از فیلدهای پرونده فرد خوانده می‌شوند و به‌تنهایی برای محاسبه نمره صفات کافی نیستند.']
              ], 'published_variables'=>[]
            ];
            DB::table('assessment_report_templates')->insert(['public_id'=>(string)Str::uuid(),'centre_id'=>$centreId,'title'=>$title,'definition'=>json_encode($definition,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'revision'=>1,'created_by'=>$owner,'created_at'=>now(),'updated_at'=>now()]);
        }
    }
    public function down(): void { /* Never delete user-edited report templates. */ }
};
