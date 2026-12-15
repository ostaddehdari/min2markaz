<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Install two individually selectable, Excel-backed personality report definitions. */
return new class extends Migration {
    public function up(): void {
        if (!Schema::hasTable('assessment_report_templates') || !Schema::hasTable('assessments')) return;
        $codes = ['GF-PERSONALITY-SELF', 'GF-PERSONALITY-OTHERS'];
        $centres = DB::table('assessments')->whereIn('code', $codes)->distinct()->pluck('centre_id');
        foreach ($centres as $centreId) {
            $assessments = DB::table('assessments')->where('centre_id', $centreId)->whereIn('code', $codes)->get()->keyBy('code');
            if ($assessments->count() !== 2) continue;
            $owner = DB::table('users')->where('centre_id', $centreId)->orderBy('id')->value('id');
            if (!$owner) continue;
            foreach (['short' => 'تحلیل شخصیت‌شناسی من و مردم — گزارش مختصر اکسل', 'detailed' => 'تحلیل شخصیت‌شناسی من و مردم — گزارش مفصل اکسل'] as $format => $title) {
                $exists = DB::table('assessment_report_templates')->where('centre_id', $centreId)->where('title', $title)->exists();
                if ($exists) continue;
                $definition = [
                    'title' => $title,
                    'personality_engine' => ['engine' => 'PersonalityExcelEngine437', 'format' => $format, 'input_codes' => $codes, 'source_json' => 'man_mardom_external_tables', 'schema' => '1.0'],
                    'page' => ['size'=>'A4','orientation'=>$format === 'short' ? 'landscape' : 'portrait','margin'=>12,'font_size'=>11,'accent'=>'#23334e','header'=>'گزارش تست من و مردم','footer'=>'گزارش تحلیلی؛ نتایج نیازمند بررسی متخصص است'],
                    'sources' => [
                        ['key'=>'self_total','assessment_id'=>(int)$assessments['GF-PERSONALITY-SELF']->id,'metric'=>'score'],
                        ['key'=>'others_total','assessment_id'=>(int)$assessments['GF-PERSONALITY-OTHERS']->id,'metric'=>'score'],
                    ],
                    'audience' => ['mode'=>'manual','min_people'=>1,'max_people'=>1,'include_all_profiles'=>true,
                        'person_slots'=>[['key'=>'person_1','label'=>'مراجعه‌کننده','required'=>true,'match'=>'all','filters'=>[]]],
                        'assessment_selection'=>[
                            ['key'=>'self_test','label'=>'من','assessment_id'=>(int)$assessments['GF-PERSONALITY-SELF']->id,'required'=>true],
                            ['key'=>'others_test','label'=>'مردم','assessment_id'=>(int)$assessments['GF-PERSONALITY-OTHERS']->id,'required'=>true],
                        ]],
                    'requirements'=>['min_people'=>1,'assessments'=>[(int)$assessments['GF-PERSONALITY-SELF']->id,(int)$assessments['GF-PERSONALITY-OTHERS']->id],'profiles'=>['field_personality-type','field_type_darsad'],'block_persist'=>true],
                    'blocks' => [['id'=>'personality_excel_report','type'=>'text','title'=>$title,'text'=>'این قالب با موتور محاسبات شخصیت مبتنی بر JSON و دو آزمون من و مردم اجرا می‌شود. برای اجرای واقعی از گزینه اجرای گزارش کنار قالب استفاده کنید.']],
                ];
                DB::table('assessment_report_templates')->insert([
                    'public_id'=>(string)Str::uuid(),'centre_id'=>$centreId,'title'=>$title,
                    'definition'=>json_encode($definition,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                    'revision'=>1,'created_by'=>$owner,'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
        }
    }
    public function down(): void { /* Do not delete templates that may have been customized. */ }
};
