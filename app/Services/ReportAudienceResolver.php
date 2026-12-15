<?php
namespace App\Services;
use App\Models\{AssessmentAssignment,Client};
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
class ReportAudienceResolver
{
    public function resolve(array $definition,array $provided,int $centreId): array
    {
        $a=$definition['audience']??[];$mode=$a['mode']??'manual';$max=max(1,min(50,(int)($a['max_people']??50)));if($mode==='automatic')$provided=$this->candidates($a,$centreId,$max);elseif($mode==='review'&&!$provided)throw ValidationException::withMessages(['people'=>'ابتدا افراد پیشنهادی را بازبینی کنید.']);if(count($provided)>$max)throw ValidationException::withMessages(['people'=>'تعداد افراد بیش از سقف تحلیل است.']);
        $slots=collect($this->personSlots($a))->keyBy('key');$used=[];$out=[];foreach(array_values($provided) as $i=>$person){$key=(string)($person['variable_key']??$slots->keys()->get($i,'person_'.($i+1)));$slot=$slots->get($key);if($slots->isNotEmpty()&&!$slot)throw ValidationException::withMessages(['people'=>'جایگاه «'.$key.'» تعریف نشده است.']);if(isset($used[$key]))throw ValidationException::withMessages(['people'=>'برای هر متغیر فقط یک فرد انتخاب کنید.']);$client=Client::with(['user.profileValues.field'])->where('centre_id',$centreId)->findOrFail($person['client_id']);if($slot&&!$this->matchesSlot($client,$slot))throw ValidationException::withMessages(['people'=>'فرد انتخاب‌شده با شرط «'.$slot['label'].'» منطبق نیست.']);$used[$key]=true;$out[]=['client_id'=>$client->id,'label'=>$person['label']??null,'variable_key'=>$key,'audience_group'=>$slot['label']??null,'assignments'=>$this->assignments($client,$person['assignments']??[],$a['assessment_selection']??[])];}foreach($slots as $slot)if(($slot['required']??true)&&!isset($used[$slot['key']]))throw ValidationException::withMessages(['people'=>'انتخاب «'.$slot['label'].'» الزامی است.']);return $out;
    }
    public function search(array $definition,int $centreId,string $slotKey,string $term=''): array
    {
        $slot=collect($this->personSlots($definition['audience']??[]))->firstWhere('key',$slotKey);if(!$slot)throw ValidationException::withMessages(['slot_key'=>'متغیر فرد پیدا نشد.']);$pool=Client::with(['user.profileValues.field'])->where('centre_id',$centreId)->whereNull('merged_into_id')->when($term!=='',fn($q)=>$q->whereHas('user',fn($u)=>$u->where(fn($n)=>$n->where('first_name','like','%'.$term.'%')->orWhere('last_name','like','%'.$term.'%'))))->orderByDesc('id')->limit(301)->get();if($pool->count()>300)throw ValidationException::withMessages(['q'=>'نتیجه زیاد است؛ بخشی از نام را وارد کنید.']);return $pool->filter(fn($c)=>$this->matchesSlot($c,$slot))->take(30)->values()->map(fn($c)=>['id'=>$c->id,'name'=>$c->user->display_name,'code'=>$c->client_code,'variable_key'=>$slotKey])->all();
    }
    public function preview(array $definition,int $centreId): array
    {
        $a=$definition['audience']??[];$people=$this->candidates($a,$centreId,100);$total=count($people);$preview=array_slice($people,0,50);$clients=Client::with('user')->where('centre_id',$centreId)->whereIn('id',array_column($preview,'client_id'))->get()->keyBy('id');return ['total'=>$total,'limited'=>$total>50,'people'=>array_values(array_map(function($p)use($clients,$a){$c=$clients[$p['client_id']];return ['id'=>$c->id,'name'=>$c->user->display_name,'code'=>$c->client_code,'variable_key'=>$p['variable_key']??null,'variable_label'=>$p['audience_group']??null,'assignments_count'=>count($this->assignments($c,[],$a['assessment_selection']??[]))];},$preview))];
    }
    private function personSlots(array $a): array
    {
        if(!empty($a['person_slots']))return array_values($a['person_slots']);$out=[];foreach($a['slots']??[] as $slot){$count=max(1,(int)($slot['count']??1));for($i=0;$i<$count;$i++)$out[]=['key'=>$count===1?($slot['key']??'person_1'):($slot['key']??'person').'_'.($i+1),'label'=>$count===1?($slot['label']??'فرد اول'):($slot['label']??'فرد').' '.($i+1),'required'=>true,'match'=>$slot['match']??'all','filters'=>$slot['filters']??[]];}return $out;
    }
    private function candidates(array $a,int $centreId,int $limit): array
    {
        $slots=$this->personSlots($a);$pool=Client::with(['user.profileValues.field'])->where('centre_id',$centreId)->whereNull('merged_into_id')->orderBy('id')->limit(501)->get();if($pool->count()>500)throw ValidationException::withMessages(['audience'=>'فیلتر دقیق‌تری تعیین کنید.']);if(!$slots)$slots=[['key'=>'person_1','label'=>'فرد اول','required'=>false,'match'=>'all','filters'=>[]]];$seen=[];$out=[];foreach($slots as $slot){foreach($pool as $client){if(isset($seen[$client->id])||!$this->matchesSlot($client,$slot))continue;$seen[$client->id]=true;$out[]=['client_id'=>$client->id,'label'=>null,'variable_key'=>$slot['key'],'audience_group'=>$slot['label'],'assignments'=>[]];break;}if(count($out)>=$limit)break;}return $out;
    }
    private function matchesSlot(Client $client,array $slot): bool
    {
        $filters=$slot['filters']??[];if(!$filters)return true;$r=[];foreach($filters as $f)$r[]=$this->compare($this->value($client,(string)$f['field']),$f['operator']??'eq',$f['value']??null,$f['value_to']??null);return ($slot['match']??'all')==='any'?in_array(true,$r,true):!in_array(false,$r,true);
    }
    private function value(Client $c,string $field): mixed
    {
        if($field==='age')return $c->date_of_birth?Carbon::parse($c->date_of_birth)->age:null;if($field==='date_of_birth')return $c->date_of_birth?->format('Y-m-d');if($field==='gender'&&($c->gender===null||$c->gender===''))return $c->user->profileValues->first(fn($v)=>$v->field?->key==='gender')?->value;if(in_array($field,['gender','client_code','status'],true))return $c->{$field};if(in_array($field,['first_name','last_name'],true))return $c->user->{$field};$key=str_starts_with($field,'profile.')?substr($field,8):$field;return $c->user->profileValues->first(fn($v)=>$v->field?->key===$key)?->value;
    }
    private function compare(mixed $actual,string $op,mixed $value,mixed $to): bool
    {
        if($op==='empty')return $actual===null||$actual==='';if($op==='not_empty')return $actual!==null&&$actual!=='';if($actual===null)return false;if($op==='contains')return mb_stripos((string)$actual,(string)$value)!==false;if($op==='in')return in_array((string)$actual,array_map('trim',explode(',',(string)$value)),true);$g=['male'=>'male','m'=>'male','man'=>'male','مرد'=>'male','آقا'=>'male','female'=>'female','f'=>'female','woman'=>'female','زن'=>'female','خانم'=>'female'];$ak=mb_strtolower(trim((string)$actual));$vk=mb_strtolower(trim((string)$value));if(isset($g[$ak],$g[$vk])){$actual=$g[$ak];$value=$g[$vk];}$a=is_numeric($actual)?(float)$actual:(string)$actual;$b=is_numeric($value)?(float)$value:(string)$value;$c=is_numeric($to)?(float)$to:(string)$to;return match($op){'neq'=>$a!=$b,'gt'=>$a>$b,'gte'=>$a>=$b,'lt'=>$a<$b,'lte'=>$a<=$b,'between'=>$a>=$b&&$a<=$c,default=>$a==$b};
    }
    private function assignments(Client $client,array $provided,array $policies): array
    {
        if(!$policies)return array_values(array_unique($provided));$out=[];foreach($policies as $p){$id=(int)$p['assessment_id'];$strategy=$p['strategy']??'latest';$count=$strategy==='latest_n'?max(1,min(20,(int)($p['count']??1))):1;$q=AssessmentAssignment::where('centre_id',$client->centre_id)->where('client_id',$client->id)->where('assessment_id',$id)->where('status','submitted')->when($p['require_scored']??false,fn($q)=>$q->whereNotNull('score'))->latest('submitted_at')->latest('id');if($strategy==='manual')$out=array_merge($out,$q->whereIn('public_id',$provided)->pluck('public_id')->all());else $out=array_merge($out,$q->limit($count)->pluck('public_id')->all());}return array_values(array_unique($out));
    }
}
