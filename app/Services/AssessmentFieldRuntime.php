<?php
namespace App\Services;
use App\Models\{AssessmentAssignment,AssessmentQuestion,PrivateFile};
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
class AssessmentFieldRuntime
{
    public function visible(array $settings, array $values): bool {
        $checks=[];foreach($settings['conditions']??[] as $c){$v=$values[$c['field']]??[];$target=(string)($c['value']??'');$flat=array_map(fn($x)=>is_scalar($x)?(string)$x:'',$v);$checks[]=match($c['op']){'eq'=>in_array($target,$flat,true),'ne'=>!in_array($target,$flat,true),'contains'=>collect($flat)->contains(fn($x)=>str_contains($x,$target)),'gt'=>isset($flat[0])&&is_numeric($flat[0])&&(float)$flat[0]>(float)$target,'lt'=>isset($flat[0])&&is_numeric($flat[0])&&(float)$flat[0]<(float)$target,'empty'=>empty($v),'filled'=>!empty($v),default=>false};}
        return !$checks || (($settings['condition_mode']??'all')==='any'?in_array(true,$checks,true):!in_array(false,$checks,true));
    }
    public function normalize(AssessmentQuestion $q, mixed $answer, AssessmentAssignment $a): array {
        $s=$q->settings??[];$type=$q->type;$fail=fn($message)=>throw ValidationException::withMessages(['answers.'.$q->public_id=>$q->prompt.': '.$message]);
        if(in_array($type,AssessmentFieldCatalog::layout(),true))return [];
        if(!is_array($answer))$answer=[$answer];if(count($answer)>100)$fail('تعداد پاسخ بیش از حد مجاز است.');
        if(in_array($type,['name','address','matrix','list','repeater'],true)){
            $v=$answer[0]??[];if(!is_array($v))$fail('پاسخ ساختاریافته معتبر نیست.');if(strlen(json_encode($v))>50000)$fail('پاسخ بیش از حد طولانی است.');
            if(in_array($type,['list','repeater'],true)){
                if(count($v)>50)$fail('حداکثر ۵۰ ردیف مجاز است.');$cols=max(1,count($s['columns']??['مقدار']));
                foreach($v as $row){if(!is_array($row)||count($row)!==$cols)$fail('ستون‌های فهرست معتبر نیست.');foreach($row as $cell)if(!is_scalar($cell)||mb_strlen((string)$cell)>1000)$fail('مقدار فهرست معتبر نیست.');}
                return $v?[$v]:[];
            }
            $allowed=$type==='name'?['first_name','last_name']:($type==='address'?['province','city','street','postal_code']:array_map('strval',array_keys($s['rows']??[])));
            foreach($v as $key=>$value){if(!in_array((string)$key,$allowed,true)||!is_scalar($value)||mb_strlen((string)$value)>2000)$fail('زیر‌فیلد معتبر نیست.');if($type==='matrix'&&(!ctype_digit((string)$value)||(int)$value<1||(int)$value>count($s['columns']??[])))$fail('گزینه ماتریس معتبر نیست.');}
            $v=array_filter($v,fn($x)=>(string)$x!=='');return $v?[$v]:[];
        }
        if($type==='captcha'){
            $v=$answer[0]??[];if(empty($v))return [];
            try{$token=json_decode(\Illuminate\Support\Facades\Crypt::decryptString($v['token']??''),true,8,JSON_THROW_ON_ERROR);}catch(\Throwable $e){$fail('کد بررسی معتبر نیست.');}
            if(($token['a']??'')!==$a->public_id||($token['q']??'')!==$q->public_id||($token['expires']??0)<time()||(string)($v['value']??'')!==(string)$token['answer'])$fail('پاسخ کد بررسی صحیح نیست.');return ['verified'];
        }
        if($type==='chained'){
            $v=$answer[0]??[];if(!$v)return [];if(!is_array($v))$fail('انتخاب وابسته معتبر نیست.');$paths=$s['paths']??[];$valid=false;foreach($paths as $path)if(array_values($v)===array_values($path))$valid=true;if(!$valid)$fail('مسیر انتخاب معتبر نیست.');return [array_values($v)];
        }
        $values=[];foreach($answer as $v){if(!is_scalar($v)&&$v!==null)$fail('نوع پاسخ معتبر نیست.');if($v!==null&&trim((string)$v)!=='')$values[]=trim((string)$v);}
        if(!in_array($type,array_merge(AssessmentFieldCatalog::multiple(),AssessmentFieldCatalog::uploads()),true)&&count($values)>1)$fail('تنها یک پاسخ مجاز است.');
        if(!$values)return [];
        if(in_array($type,AssessmentFieldCatalog::choices(),true)){if(array_diff($values,$q->options->pluck('value')->all()))$fail('گزینه انتخابی معتبر نیست.');return array_values(array_unique($values));}
        if(in_array($type,AssessmentFieldCatalog::uploads(),true)){
            $max=$s['max_files']??1;if(count($values)>$max)$fail('تعداد فایل بیش از حد مجاز است.');
            $count=PrivateFile::where('client_id',$a->client_id)->where('description','assessment:'.$a->public_id.':'.$q->public_id)->whereIn('id',$values)->count();if($count!==count(array_unique($values)))$fail('فایل متعلق به این پاسخ نیست.');return $values;
        }
        $v=$values[0];if(in_array($type,array_merge(AssessmentFieldCatalog::numeric(),['phone','national_id','date','time']),true)){$v=strtr($v,array_combine(preg_split('//u','۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩',-1,PREG_SPLIT_NO_EMPTY),str_split('01234567890123456789')));$values[0]=$v;}if(mb_strlen($v)>($s['max_length']??20000)&&$type!=='signature')$fail('پاسخ بیش از حد طولانی است.');
        if(in_array($type,AssessmentFieldCatalog::numeric(),true)){
            if(!is_numeric($v)||!is_finite((float)$v)||abs((float)$v)>1e9)$fail('عدد معتبر نیست.');if(isset($s['min'])&&(float)$v<(float)$s['min'])$fail('عدد کمتر از حداقل است.');if(isset($s['max'])&&(float)$v>(float)$s['max'])$fail('عدد بیشتر از حداکثر است.');if($type==='quantity'&&((float)$v<0||floor((float)$v)!=(float)$v))$fail('تعداد باید عدد صحیح نامنفی باشد.');
        }
        if($type==='email'&&!filter_var($v,FILTER_VALIDATE_EMAIL))$fail('ایمیل معتبر نیست.');
        if($type==='url'&&(!filter_var($v,FILTER_VALIDATE_URL)||!in_array(parse_url($v,PHP_URL_SCHEME),['http','https'],true)))$fail('نشانی وب معتبر نیست.');
        if($type==='phone'&&!preg_match('/^\+?[0-9 ()-]{7,20}$/',$v))$fail('شماره تماس معتبر نیست.');
        if($type==='national_id'){$digits=str_split($v);if(!preg_match('/^\d{10}$/',$v)||count(array_unique($digits))===1)$fail('کد ملی معتبر نیست.');$sum=0;for($i=0;$i<9;$i++)$sum+=(int)$digits[$i]*(10-$i);$r=$sum%11;if((int)$digits[9]!==($r<2?$r:11-$r))$fail('کد ملی معتبر نیست.');}
        if($type==='date'){$d=\DateTimeImmutable::createFromFormat('!Y-m-d',$v);if(!$d||$d->format('Y-m-d')!==$v)$fail('تاریخ معتبر نیست.');}
        if($type==='time'&&!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',$v))$fail('ساعت معتبر نیست.');
        if($type==='consent'&&$v!=='1')$fail('رضایت باید به صورت صریح ثبت شود.');
        if($type==='signature'){$raw=str_starts_with($v,'data:image/png;base64,')?base64_decode(substr($v,22),true):false;if($raw===false||strlen($raw)>500000||!str_starts_with($raw,"\x89PNG\r\n\x1a\n"))$fail('تصویر امضا معتبر نیست.');}
        if($type==='password'){if(mb_strlen($v)<8)$fail('رمز حداقل ۸ نویسه لازم دارد.');return [Hash::make($v)];}
        return $values;
    }
    public function answers(AssessmentAssignment $a, $questions, array $incoming, bool $final=false): array {
        $known=$questions->keyBy('public_id');foreach(array_keys($incoming) as $id)if(!$known->has($id))throw ValidationException::withMessages(['answers'=>'فیلد متعلق به این آزمون نیست.']);
        $existing=$a->responses()->get()->keyBy('assessment_question_id');$out=[];$values=[];$numeric=[];
        foreach($questions as $q){$s=$q->settings??[];$key=$s['key']??'q_'.$q->id;$visible=$this->visible($s,$values);
            if(!$visible||in_array($q->type,AssessmentFieldCatalog::layout(),true))$answer=[];
            elseif($q->type==='hidden')$answer=isset($s['default'])&&$s['default']!==''?[(string)$s['default']]:[];
            elseif(in_array($q->type,['calculation','total'],true)){
                try{$answer=[(string)app(ReportFormula::class)->evaluate($s['formula']??'0',$numeric)];}catch(\InvalidArgumentException $e){if($final)throw ValidationException::withMessages(['answers'=>$q->prompt.': '.$e->getMessage()]);$answer=[];}
            }
            else $answer=array_key_exists($q->public_id,$incoming)?$this->normalize($q,$incoming[$q->public_id],$a):($existing->get($q->id)?->answer??[]);
            if($final&&$visible&&$q->is_required&&!in_array($q->type,AssessmentFieldCatalog::layout(),true)){
                $complete=!empty($answer);if($q->type==='matrix')$complete=count($answer[0]??[])===count($s['rows']??[]);if($q->type==='name')$complete=!empty($answer[0]['first_name'])&&!empty($answer[0]['last_name']);
                if(!$complete)throw ValidationException::withMessages(['answers.'.$q->public_id=>'پاسخ الزامی: '.$q->prompt]);
            }
            $out[$q->id]=$answer;$values[$key]=$answer;
            if(in_array($q->type,AssessmentFieldCatalog::choices(),true))$numeric[$key]=app(AssessmentScoreCalculator::class)->calculate($q->options->map->only(['value','score'])->all(),$answer,$q->type,1,(bool)($s['reverse_score']??false));
            elseif(isset($answer[0])&&is_numeric($answer[0]))$numeric[$key]=(float)$answer[0];else $numeric[$key]=null;
        }
        return $out;
    }
}
