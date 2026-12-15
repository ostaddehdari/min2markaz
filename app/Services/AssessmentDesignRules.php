<?php
namespace App\Services;
use Illuminate\Http\Request;
class AssessmentDesignRules {
 public static function rules(): array { return [
            'fingerprint'=>'required|string|size:64','state'=>'required|array','state.title'=>'required|string|max:200','state.category'=>'nullable|string|max:100','state.description'=>'nullable|string|max:5000',
            'state.form_settings'=>'array:show_numbers,show_progress,page_mode,next_label,previous_label,submit_label,save_label,success_message,theme,choice_layout','state.form_settings.show_numbers'=>'boolean','state.form_settings.show_progress'=>'boolean','state.form_settings.page_mode'=>'in:breaks,sections','state.form_settings.next_label'=>'nullable|string|max:80','state.form_settings.previous_label'=>'nullable|string|max:80','state.form_settings.submit_label'=>'nullable|string|max:80','state.form_settings.save_label'=>'nullable|string|max:80','state.form_settings.success_message'=>'nullable|string|max:1000',
            ...\App\Support\AssessmentAppearance::rules('state.form_settings.theme'),
            ...\App\Support\AssessmentAppearance::layoutRules('state.form_settings.choice_layout'),
            'state.instructions'=>'nullable|string|max:10000','state.estimated_minutes'=>'nullable|integer|min:1|max:1440','state.scoring_method'=>['required',\Illuminate\Validation\Rule::in(['sum','weighted','manual'])],
            'state.interpretation_rules'=>'array|max:200','state.interpretation_rules.*.min'=>'required|numeric|between:-1000000000,1000000000','state.interpretation_rules.*.max'=>'required|numeric|between:-1000000000,1000000000','state.interpretation_rules.*.label'=>'required|string|max:500','state.interpretation_rules.*.group'=>'nullable|string|max:100',
            'state.sections'=>'present|array|max:100','state.sections.*.id'=>'nullable|integer','state.sections.*.title'=>'required|string|max:200','state.sections.*.instructions'=>'nullable|string|max:3000','state.sections.*.questions'=>'array|max:500',
            'state.sections.*.questions.*.id'=>'nullable|integer','state.sections.*.questions.*.prompt'=>'required|string|max:5000','state.sections.*.questions.*.type'=>['required',\Illuminate\Validation\Rule::in(array_keys(\App\Services\AssessmentFieldCatalog::labels()))],
            'state.sections.*.questions.*.is_required'=>'boolean','state.sections.*.questions.*.weight'=>'numeric|between:0,1000',
            'state.sections.*.questions.*.settings'=>'array:key,width,description,placeholder,min,max,step,max_length,rows,columns,conditions,condition_mode,default,accept,max_files,max_size_mb,consent_text,image_urls,formula,reverse_score,score_group,gravity_field_id,paths,prompt_media,option_media',

            'state.sections.*.questions.*.settings.prompt_media'=>'nullable|array:kind,url,alt,caption','state.sections.*.questions.*.settings.prompt_media.kind'=>'required_with:state.sections.*.questions.*.settings.prompt_media|in:image,video,audio','state.sections.*.questions.*.settings.prompt_media.url'=>'required_with:state.sections.*.questions.*.settings.prompt_media|url:http,https|max:1000','state.sections.*.questions.*.settings.prompt_media.alt'=>'nullable|string|max:300','state.sections.*.questions.*.settings.prompt_media.caption'=>'nullable|string|max:1000',
            'state.sections.*.questions.*.settings.option_media'=>'array|max:100','state.sections.*.questions.*.settings.option_media.*'=>'array:kind,url,alt,caption','state.sections.*.questions.*.settings.option_media.*.kind'=>'required|in:image,video,audio','state.sections.*.questions.*.settings.option_media.*.url'=>'required|url:http,https|max:1000','state.sections.*.questions.*.settings.option_media.*.alt'=>'nullable|string|max:300','state.sections.*.questions.*.settings.option_media.*.caption'=>'nullable|string|max:1000',
            'state.sections.*.questions.*.settings.paths'=>'array|max:200','state.sections.*.questions.*.settings.paths.*'=>'array|min:1|max:5','state.sections.*.questions.*.settings.paths.*.*'=>'required|string|max:100',
            'state.sections.*.questions.*.settings.gravity_field_id'=>'nullable|numeric',
            'state.sections.*.questions.*.settings.key'=>'required|regex:/^[A-Za-z][A-Za-z0-9_]{0,63}$/',
            'state.sections.*.questions.*.settings.width'=>'nullable|in:full,half,third',
            'state.sections.*.questions.*.settings.description'=>'nullable|string|max:3000','state.sections.*.questions.*.settings.placeholder'=>'nullable|string|max:300',
            'state.sections.*.questions.*.settings.min'=>'nullable|numeric|between:-1000000000,1000000000','state.sections.*.questions.*.settings.max'=>'nullable|numeric|between:-1000000000,1000000000',
            'state.sections.*.questions.*.settings.step'=>'nullable|numeric|min:0.000001','state.sections.*.questions.*.settings.max_length'=>'nullable|integer|min:1|max:20000',
            'state.sections.*.questions.*.settings.rows'=>'array|max:50','state.sections.*.questions.*.settings.rows.*'=>'string|max:200','state.sections.*.questions.*.settings.columns'=>'array|max:20','state.sections.*.questions.*.settings.columns.*'=>'string|max:200',
            'state.sections.*.questions.*.settings.conditions'=>'array|max:20','state.sections.*.questions.*.settings.conditions.*.field'=>'required|string|max:64','state.sections.*.questions.*.settings.conditions.*.op'=>'required|in:eq,ne,contains,gt,lt,empty,filled','state.sections.*.questions.*.settings.conditions.*.value'=>'nullable|string|max:500',
            'state.sections.*.questions.*.settings.condition_mode'=>'nullable|in:all,any','state.sections.*.questions.*.settings.default'=>'nullable|string|max:1000',
            'state.sections.*.questions.*.settings.formula'=>'nullable|string|max:4000','state.sections.*.questions.*.settings.score_group'=>'nullable|string|max:100','state.sections.*.questions.*.settings.reverse_score'=>'boolean',
            'state.sections.*.questions.*.settings.consent_text'=>'nullable|string|max:4000','state.sections.*.questions.*.settings.accept'=>'nullable|string|max:100','state.sections.*.questions.*.settings.max_files'=>'nullable|integer|min:1|max:5','state.sections.*.questions.*.settings.max_size_mb'=>'nullable|integer|min:1|max:10',
            'state.sections.*.questions.*.settings.image_urls'=>'array|max:100','state.sections.*.questions.*.settings.image_urls.*'=>'nullable|url:http,https|max:1000',
            'state.sections.*.questions.*.options'=>'array|max:100','state.sections.*.questions.*.options.*.label'=>'required|string|max:500','state.sections.*.questions.*.options.*.value'=>'nullable|string|max:160','state.sections.*.questions.*.options.*.score'=>'numeric|between:-1000000,1000000',
        ]; }
 public static function validate(Request $r): array {
  $d=$r->validate(self::rules());$count=collect($d['state']['sections'])->sum(fn($s)=>count($s['questions']??[]));abort_if($count>500,422,'حداکثر ۵۰۰ فیلد در هر نسخه مجاز است.');
  $rules=$d['state']['interpretation_rules']??[];foreach($rules as $i=>$rule){abort_if($rule['min']>$rule['max'],422,'بازه تفسیر معکوس است.');foreach(array_slice($rules,0,$i) as $previous)abort_if(($previous['group']??'')===($rule['group']??'')&&$rule['min']<=$previous['max']&&$rule['max']>=$previous['min'],422,'بازه‌های تفسیر هم‌پوشانی دارند.');}
  return $d;
 }
}
