<?php
namespace App\Services;

use Illuminate\Validation\ValidationException;

class ReportDataModel
{
    public const SYSTEM_TABLES=['people','test_attempts','profile_values','answers'];
    public function validate(array $d): void
    {
        if(strlen(json_encode($d,JSON_UNESCAPED_UNICODE))>1800000)$this->error('حجم طرح و جدول‌ها باید کمتر از ۱٫۸ مگابایت باشد.');
        $names=array_fill_keys(self::SYSTEM_TABLES,true);
        foreach($d['data_tables']??[] as $t){
            if(isset($names[$t['name']]))$this->error('نام جدول تکراری یا رزروشده است: '.$t['name']);$names[$t['name']]=true;
            $columns=array_column($t['columns'],'key');if(count($columns)!==count(array_unique($columns)))$this->error('کلید ستون‌های جدول تکراری است.');
            $unique=[];
            foreach($t['rows'] as $i=>$row){
                if(!is_array($row))$this->error('هر ردیف جدول باید آبجکت باشد.');
                if(array_diff(array_keys($row),$columns))$this->error('ستون تعریف‌نشده در جدول '.$t['name'].'، ردیف '.($i+1));
                foreach($t['columns'] as $c){$value=$row[$c['key']]??null;$blank=$value===null||$value==='';
                    if(($c['required']??false)&&$blank)$this->error($t['name'].' / ردیف '.($i+1).' / '.$c['key'].': مقدار لازم است.');
                    if(!$blank){$valid=match($c['type']){'number'=>is_numeric($value)&&is_finite((float)$value)&&abs((float)$value)<=1e12,'boolean'=>is_bool($value),'date'=>is_string($value)&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$value)&&checkdate((int)substr($value,5,2),(int)substr($value,8,2),(int)substr($value,0,4)),'json'=>is_array($value),default=>is_scalar($value)&&mb_strlen((string)$value)<=10000};if(!$valid)$this->error($t['name'].' / ردیف '.($i+1).' / '.$c['key'].': نوع داده معتبر نیست.');
                        if($c['unique']??false){$key=$c['type']==='number'?(string)(float)$value:json_encode($value);if(isset($unique[$c['key']][$key]))$this->error('مقدار تکراری در ستون یکتا: '.$t['name'].'.'.$c['key']);$unique[$c['key']][$key]=true;}
                    }
                }
            }
        }
        foreach($d['relations']??[] as $r){if(!isset($names[$r['left']],$names[$r['right']])||isset($names[$r['name']]))$this->error('منبع یا نام خروجی اتصال معتبر نیست.');$names[$r['name']]=true;}
        $inputs=array_column($d['inputs']??[],'key');if(count($inputs)!==count(array_unique($inputs)))$this->error('نام ورودی تکراری است.');
        $registry=array_merge(array_column($d['audience']['person_slots']??[],'key'),array_column($d['audience']['slots']??[],'key'),array_column($d['audience']['assessment_selection']??[],'key'));if(count($registry)!==count(array_unique($registry)))$this->error('نام متغیرهای افراد، گروه‌ها و آزمون‌ها باید یکتا باشد.');
        $keys=array_column($d['scripts']??[],'key');if(in_array('main',$keys,true)||count($keys)!==count(array_unique($keys)))$this->error('نام فایل اسکریپت تکراری است.');
        foreach($d['inputs']??[] as $f){if(isset($f['min'],$f['max'])&&$f['min']>$f['max'])$this->error('کمینه ورودی نباید از بیشینه بزرگ‌تر باشد.');if($f['type']==='table_select'){if(!collect($d['data_tables']??[])->contains('name',$f['table']??''))$this->error('منبع انتخاب جدولی باید یک جدول کمکی همین قالب باشد.');if(!empty($f['depends_on'])&&(!in_array($f['depends_on'],$inputs,true)||array_search($f['depends_on'],$inputs,true)>=array_search($f['key'],$inputs,true)))$this->error('ورودی والد وجود ندارد.');}}
        try{app(ReportScript::class)->compile(app(ReportScriptBundle::class)->code($d));foreach($d['blocks'] as $b){if(filled($b['visibility']??''))app(ReportScript::class)->compile('emit("condition", '.$b['visibility'].');');}}
        catch(\InvalidArgumentException $e){$this->error(app(ReportScriptBundle::class)->describe($d,$e->getMessage()));}
    }
    public function tables(array $d): array
    {
        $out=[];foreach($d['data_tables']??[] as $t){$rows=[];foreach($t['rows'] as $r){$row=[];foreach($t['columns'] as $c){$v=$r[$c['key']]??null;if($v!==null&&$v!==''&&$c['type']==='number')$v=(float)$v;$row[$c['key']]=$v;}$rows[]=$row;}$out[$t['name']]=$rows;}return $out;
    }
    public function relations(array $d,array $tables): array
    {
        $code='';foreach($d['relations']??[] as $r){$args=implode(',',array_map(fn($s)=>json_encode($s,JSON_UNESCAPED_UNICODE),[$r['left'],$r['right'],$r['left_key'],$r['right_key'],$r['join']]));$code.='tblCreate('.json_encode($r['name']).', tblJoin('.$args.'));';}
        return $code?app(ReportScript::class)->run($code,$tables)['tables']:$tables;
    }
    public function inputs(array $d,array $values,array $people,int $centreId): array
    {
        if(strlen(json_encode($values))>100000)$this->error('حجم ورودی‌های گزارش بیش از حد است.');
        $out=[];$tables=$this->tables($d);$number=function($v,$f){if(!is_numeric($v)||!is_finite((float)$v)||abs((float)$v)>1e12)$this->error('عدد معتبر نیست: '.$f['label']);$v=(float)$v;if(isset($f['min'])&&$v<$f['min']||isset($f['max'])&&$v>$f['max'])$this->error('عدد خارج از بازه است: '.$f['label']);return $v;};
        $date=fn($v)=>is_string($v)&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$v)&&checkdate((int)substr($v,5,2),(int)substr($v,8,2),(int)substr($v,0,4));
        foreach($d['inputs']??[] as $f){$type=$f['type'];$value=match($type){'person'=>$people[(int)($f['person']??0)]['id']??null,'people'=>array_column($people,'id'),default=>array_key_exists($f['key'],$values)?$values[$f['key']]:($f['default']??match($type){'slider','rating'=>$f['min']??0,'boolean'=>false,'color'=>'#187766','multi_choice','assessment_multi'=>[],default=>null})};
            if(($f['required']??false)&&($value===null||$value===''||$value===[]))$this->error('ورودی لازم است: '.$f['label']);
            if($value!==null&&$value!==''){
                if(in_array($type,['number','slider','rating'],true)){$bounds=$f;if(in_array($type,['slider','rating'],true)){$bounds['min']??=0;$bounds['max']??=$type==='rating'?5:100;}$value=$number($value,$bounds);}
                elseif($type==='number_range'){if(is_string($value))$value=json_decode($value,true);if(!is_array($value)||!isset($value['min'],$value['max']))$this->error('بازه عددی معتبر نیست.');$value=['min'=>$number($value['min'],$f),'max'=>$number($value['max'],$f)];if($value['min']>$value['max'])$this->error('ترتیب بازه عددی معتبر نیست.');}
                elseif($type==='date_range'){if(is_string($value))$value=json_decode($value,true);if(!is_array($value)||!$date($value['from']??null)||!$date($value['to']??null)||$value['from']>$value['to'])$this->error('بازه تاریخ معتبر نیست.');$value=['from'=>$value['from'],'to'=>$value['to']];}
                elseif($type==='boolean'){if(!is_bool($value))$this->error('ورودی بله/خیر معتبر نیست.');}
                elseif($type==='date'&&!$date($value))$this->error('تاریخ معتبر نیست.');
                elseif($type==='time'&&(!is_string($value)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',$value)))$this->error('ساعت معتبر نیست.');
                elseif($type==='email'&&(!is_string($value)||!filter_var($value,FILTER_VALIDATE_EMAIL)))$this->error('ایمیل معتبر نیست.');
                elseif($type==='color'&&(!is_string($value)||!preg_match('/^#[a-fA-F0-9]{6}$/',$value)))$this->error('رنگ معتبر نیست.');
                elseif($type==='choice'&&!in_array($value,$f['options']??[],true))$this->error('گزینه ورودی مجاز نیست: '.$f['label']);
                elseif($type==='multi_choice'){if(is_string($value))$value=json_decode($value,true);if(!is_array($value)||count($value)>100||count(array_filter($value,'is_string'))!==count($value)||array_diff($value,$f['options']??[]))$this->error('گزینه‌های انتخابی مجاز نیستند.');$value=array_values(array_unique($value));}
                elseif(in_array($type,['assessment','assessment_multi'],true)){$ids=$type==='assessment'?[$value]:(is_string($value)?json_decode($value,true):$value);if(!is_array($ids)||count($ids)>100||count(array_filter($ids,fn($id)=>is_scalar($id)&&ctype_digit((string)$id)))!==count($ids)||count($ids)!==\App\Models\Assessment::where('centre_id',$centreId)->whereIn('id',$ids)->count())$this->error('آزمون انتخاب‌شده مجاز نیست.');$value=$type==='assessment'?(int)$value:array_map('intval',$ids);}
                elseif($type==='table_select'){$rows=$tables[$f['table']]??[];if(!empty($f['depends_on']))$rows=($out[$f['depends_on']]??null)===null?[]:array_values(array_filter($rows,fn($r)=>isset($r[$f['filter_key']??''])&&(string)$r[$f['filter_key']]===(string)$out[$f['depends_on']]));$allowed=array_map('strval',array_column($rows,$f['value_key']??'code'));$selected=($f['multiple']??false)?$value:[$value];if(!is_array($selected)||count($selected)>100||count(array_filter($selected,'is_scalar'))!==count($selected)||array_diff(array_map('strval',$selected),$allowed))$this->error('گزینه جدول یا ورودی والد معتبر نیست: '.$f['label']);}
                elseif($type==='json'){if(is_string($value)){try{$value=json_decode($value,true,20,JSON_THROW_ON_ERROR);}catch(\JsonException){$this->error('JSON ورودی معتبر نیست.');}}if(!is_array($value))$this->error('ورودی JSON باید آرایه یا آبجکت باشد.');try{json_encode($value,JSON_THROW_ON_ERROR,20);}catch(\JsonException){$this->error('عمق یا داده JSON معتبر نیست.');}}
                if(!in_array($type,['json','number_range','date_range','multi_choice','assessment_multi','table_select','people'],true)&&(is_array($value)||is_object($value)||strlen((string)$value)>10000))$this->error('ورودی گزارش معتبر نیست.');
            }$out[$f['key']]=$value;
        }return $out;
    }
    public function path(array $values,string $path): mixed
    {
        $v=$values;foreach(explode('.',$path) as $key){if(!is_array($v)||!array_key_exists($key,$v))return null;$v=$v[$key];}return $v;
    }
    public function bind(string $text,array $values): string
    {
        $format=fn($v)=>is_bool($v)?($v?'بله':'خیر'):(is_scalar($v)?(string)$v:($v===null?'—':json_encode($v,JSON_UNESCAPED_UNICODE)));
        $text=preg_replace_callback('/\{\{\s*([A-Za-z][A-Za-z0-9_.-]*)\s*\}\}/',fn($m)=>$format($this->path($values,$m[1])),$text);
        return preg_replace_callback('/\{\s*(name|first_name|last_name|gender|client_code|date_of_birth|age|profile\.[A-Za-z0-9_-]+)\s*,\s*([0-9۰-۹]+|[A-Za-z][A-Za-z0-9_]*)\s*\}/u',function($m)use($values,$format){$digits=strtr($m[2],['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']);$person=ctype_digit($digits)?($values['people'][max(0,(int)$digits-1)]??null):($values['persons'][$digits]??null);if(!$person)return '—';$field=$m[1];$v=$person[$field]??($person['profile'][$field]??($person['profile']['profile.'.$field]??null));return $format($v);},$text);
    }
    private function error(string $message): never {throw ValidationException::withMessages(['definition'=>$message]);}
}
