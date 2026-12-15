<?php
namespace App\Services;
use App\Models\{Assessment,AssessmentVersion};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AssessmentStudioService
{
    public function state(Assessment $assessment, AssessmentVersion $version): array
    {
        $version->load('sections.questions.options');
        return ['title'=>$assessment->title,'category'=>$assessment->category,'description'=>$assessment->description,
            'form_settings'=>array_merge(['show_numbers'=>true,'show_progress'=>true,'page_mode'=>'breaks'], $version->form_settings??[]), 'instructions'=>$version->instructions,'estimated_minutes'=>$version->estimated_minutes,'scoring_method'=>$version->scoring_method,
            'interpretation_rules'=>$version->interpretation_rules??[],
            'sections'=>$version->sections->map(fn($s)=>['id'=>$s->id,'title'=>$s->title,'instructions'=>$s->instructions,'questions'=>$s->questions->map(fn($q)=>[
                'id'=>$q->id,'public_id'=>$q->public_id,'prompt'=>$q->prompt,'type'=>$q->type,'is_required'=>$q->is_required,'weight'=>(float)$q->weight,
                'settings'=>array_merge(['key'=>'q_'.$q->id,'width'=>'full'], array_filter($q->settings??[],fn($v,$k)=>$k!=='option_media'||!empty($v),ARRAY_FILTER_USE_BOTH)),
                'options'=>$q->options->map->only(['label','value','score'])->values()->all(),
            ])->values()->all()])->values()->all()];
    }
    public function fingerprint(Assessment $a, AssessmentVersion $v): string { return hash('sha256',json_encode($this->state($a,$v),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)); }
    public function save(Assessment $a, AssessmentVersion $v, array $d, string $base): array
    {
        return DB::transaction(function()use($a,$v,$d,$base){
            $a=Assessment::whereKey($a->id)->lockForUpdate()->firstOrFail(); $v=AssessmentVersion::whereKey($v->id)->lockForUpdate()->firstOrFail();
            app(AssessmentBuilderService::class)->assertDraft($v);
            abort_unless(hash_equals($this->fingerprint($a,$v),$base),409,'این نسخه در صفحه دیگری تغییر کرده است. ابتدا تغییرات خود را دریافت و صفحه را تازه کنید.');
            $existingSections=$v->sections->keyBy('id'); $existingQuestions=$v->sections->flatMap->questions->keyBy('id'); $seen=[];$keys=[];
            foreach($d['sections'] as $i=>$section){
                $s=empty($section['id'])?$v->sections()->create(['title'=>$section['title'],'sort_order'=>($i+1)*10]):$existingSections->get($section['id']);
                abort_unless($s,422,'بخش متعلق به نسخه نیست.');
                if(isset($seen['s'.$s->id]))throw ValidationException::withMessages(['sections'=>'بخش تکراری است.']); $seen['s'.$s->id]=true;
                $s->update(['title'=>$section['title'],'instructions'=>$section['instructions']??null,'sort_order'=>($i+1)*10]);
                foreach($section['questions']??[] as $j=>$field){
                    $settings=$field['settings']??[]; $key=$settings['key']??'field_'.Str::lower(Str::random(10));
                    if(isset($keys[$key]))throw ValidationException::withMessages(['fields'=>'کلید فیلد تکراری است: '.$key]);
                    foreach($settings['conditions']??[] as $condition) if(!isset($keys[$condition['field']]))throw ValidationException::withMessages(['fields'=>'شرط نمایش باید به یک فیلد قبلی اشاره کند.']);
                    if(in_array($field['type'],['calculation','total'],true)) {
                        preg_match_all('/\{([A-Za-z][A-Za-z0-9_.]*)\}/',$settings['formula']??'', $m);
                        foreach($m[1] as $ref)if(!isset($keys[$ref]))throw ValidationException::withMessages(['fields'=>'محاسبه باید از فیلدهای قبلی استفاده کند: '.$ref]);
                        try{app(ReportFormula::class)->evaluate($settings['formula']??'0',array_fill_keys(array_keys($keys),1));}catch(\InvalidArgumentException $e){if(!str_contains($e->getMessage(),'تقسیم بر صفر'))throw ValidationException::withMessages(['fields'=>$e->getMessage()]);}
                    }
                    $keys[$key]=true; $settings['key']=$key;
                    $data=['assessment_section_id'=>$s->id,'prompt'=>$field['prompt'],'type'=>$field['type'],'is_required'=>!in_array($field['type'],AssessmentFieldCatalog::layout(),true)&&($field['is_required']??false),'weight'=>$field['weight']??1,'sort_order'=>($j+1)*10,'settings'=>$settings];
                    if(empty($field['id']))$q=$s->questions()->create($data+['public_id'=>(string)Str::uuid()]);
                    else {$q=$existingQuestions->get($field['id']);abort_unless($q,422,'فیلد متعلق به نسخه نیست.');if(isset($seen['q'.$q->id]))abort(422,'فیلد تکراری است.');$q->update($data);}
                    $seen['q'.$q->id]=true; $q->options()->delete();
                    $values=[];
                    foreach($field['options']??[] as $n=>$option){$value=$option['value']??'option_'.($n+1);if(isset($values[$value]))abort(422,'مقدار گزینه‌ها باید یکتا باشد.');$values[$value]=true;$q->options()->create(['label'=>$option['label'],'value'=>$value,'score'=>$option['score']??0,'sort_order'=>($n+1)*10]);}
                    if(in_array($q->type,AssessmentFieldCatalog::choices(),true)&&count($values)<2)abort(422,'فیلد انتخابی حداقل دو گزینه لازم دارد.');
                }
            }
            foreach($existingQuestions as $q)if(!isset($seen['q'.$q->id]))$q->delete();
            foreach($existingSections as $s)if(!isset($seen['s'.$s->id]))$s->delete();
            $a->update(['title'=>$d['title'],'category'=>$d['category']??null,'description'=>$d['description']??null]);
            $v->update(['form_settings'=>$d['form_settings']??[], 'instructions'=>$d['instructions']??null,'estimated_minutes'=>$d['estimated_minutes']??null,'scoring_method'=>$d['scoring_method'],'interpretation_rules'=>$d['interpretation_rules']??[]]);
            return ['state'=>$this->state($a,$v),'fingerprint'=>$this->fingerprint($a,$v)];
        },3);
    }
}
