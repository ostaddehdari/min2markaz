<?php
namespace App\Services;

use App\Models\Client;
use App\Support\{Audit,ProfileForm,ProfileOptions,CounselorPrivacy};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\{Rule,ValidationException};

class CalendarClientProfile
{
    private function role(Request $r): string {return $r->user()->assignedRole?->slug??$r->user()->role;}
    public function check(Request $r,Client $client,bool $write=false): void
    {
        abort_unless(!CounselorPrivacy::isCounselor($r->user())&&$r->user()->centre_id&&(int)$client->centre_id===(int)$r->user()->centre_id,404);
        abort_unless($r->user()->hasPermission('appointments.manage')&&$r->user()->hasPermission($write?'clients.manage':'clients.view'),403);
        abort_if($client->merged_into_id||$client->status==='archived',409,'پرونده ادغام یا بایگانی شده است.');
        if($write)abort_unless($this->canEdit($r,$client),403,'تکمیل پروفایل برای نقش شما مجاز نیست.');
    }
    public function canEdit(Request $r,Client $client): bool
    {
        $settings=DB::table('client_record_settings')->where('centre_id',$client->centre_id)->first();
        $roles=json_decode($settings?->completer_roles??'["manager","secretary","counselor","client"]',true)??[];
        return $r->user()->hasPermission('clients.manage')&&in_array($this->role($r),$roles,true);
    }
    private function permissions(Request $r,Client $c)
    {
        return DB::table('client_profile_field_permissions')->where('centre_id',$c->centre_id)->where('role',$this->role($r))->get()->keyBy('profile_field_id');
    }
    public function revision(Client $c): string
    {
        $c->loadMissing('user.profileValues');$u=$c->user;
        return hash('sha256',json_encode([$u->first_name,$u->last_name,$u->phone,$u->national_id,$c->profile_state,$u->profileValues->sortBy('profile_field_id')->map(fn($v)=>[$v->profile_field_id,$v->value])->values()->all()]));
    }
    public function payload(Request $r,Client $c): array
    {
        $this->check($r,$c);$c->loadMissing('user.profileValues');$permissions=$this->permissions($r,$c);$default=in_array($this->role($r),['manager','secretary'],true);$canEdit=$this->canEdit($r,$c);
        $fields=ProfileForm::fields('client')->filter(fn($f)=>(bool)($permissions[$f->id]->can_view??$default))->map(function($f)use($c,$permissions,$default,$canEdit){$raw=$c->user->profileValues->firstWhere('profile_field_id',$f->id)?->value;
            return ['id'=>$f->id,'key'=>$f->key,'label'=>$f->label,'type'=>$f->field_type,'required'=>$f->is_required,'editable'=>$canEdit&&(bool)($permissions[$f->id]->can_edit??$default),'options'=>ProfileOptions::normalized($f->options),'help'=>(string)($f->settings['help']??''),'value'=>in_array($f->field_type,['multi_select','checkbox_group'],true)?(json_decode($raw??'[]',true)?:[]):$raw];
        })->values();
        return ['id'=>$c->id,'code'=>$c->client_code,'name'=>$c->user->display_name,'first_name'=>$c->user->first_name,'last_name'=>$c->user->last_name,'phone'=>str_starts_with($c->user->phone??'','TMP')?'':$c->user->phone,'national_id'=>$c->user->national_id,'profile_state'=>$c->profile_state,'revision'=>$this->revision($c),'editable'=>$canEdit,'fields'=>$fields];
    }
    public function update(Request $r,Client $c): array
    {
        $this->check($r,$c,true);$permissions=$this->permissions($r,$c);$default=in_array($this->role($r),['manager','secretary'],true);
        $fields=ProfileForm::fields('client')->filter(fn($f)=>(bool)($permissions[$f->id]->can_view??$default)&&(bool)($permissions[$f->id]->can_edit??$default)&&!in_array($f->field_type,ProfileForm::DISPLAY_TYPES,true));
        $input=$r->input('profile',[]);if(!is_array($input)||array_diff(array_keys($input),$fields->pluck('id')->all()))throw ValidationException::withMessages(['profile'=>'یکی از فیلدهای پروفایل قابل ویرایش نیست.']);
        $digits=fn($s)=>str_replace(['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹','٠','١','٢','٣','٤','٥','٦','٧','٨','٩'],str_split('01234567890123456789'),trim((string)$s));
        if($r->exists('phone'))$r->merge(['phone'=>$digits($r->input('phone'))?:null]);if($r->exists('national_id'))$r->merge(['national_id'=>$digits($r->input('national_id'))?:null]);
        $rules=['revision'=>'required|string|size:64','complete'=>'boolean','first_name'=>'sometimes|required|string|max:100','last_name'=>'sometimes|required|string|max:100','phone'=>['sometimes',$r->boolean('complete')?'required':'nullable',new \App\Rules\IranianMobile,Rule::unique('users','phone')->ignore($c->user_id)],'national_id'=>['sometimes',$r->boolean('complete')?'required':'nullable',new \App\Rules\IranianNationalId,Rule::unique('users','national_id')->ignore($c->user_id)]];
        $attributes=[];foreach($fields as $f){$name='profile.'.$f->id;$attributes[$name]=$f->label;$presence=$r->boolean('complete')&&$f->is_required?'required':'sometimes';$rules[$name]=[$presence,'nullable'];
            if(in_array($f->field_type,['multi_select','checkbox_group'],true)){$rules[$name]=[$presence,$r->boolean('complete')&&$f->is_required?'required':'nullable','array','max:30'];$rules[$name.'.*']=['string',Rule::in(ProfileOptions::values($f->options))];}
            elseif($f->field_type==='boolean')$rules[$name]=[$presence,'nullable','boolean'];
            else{$rules[$name][]=match($f->field_type){'email'=>'email','url'=>'url','number'=>'numeric','date'=>'date','time'=>'date_format:H:i','datetime'=>'date_format:Y-m-d\TH:i',default=>'string'};if($f->field_type!=='number')$rules[$name][]='max:2000';if(in_array($f->field_type,['select','radio'],true))$rules[$name][]=Rule::in(ProfileOptions::values($f->options));}
        }
        $d=$r->validate($rules,[],$attributes);
        DB::transaction(function()use($r,$c,$d,$fields){DB::table('users')->where('id',$c->user_id)->lockForUpdate()->first();$c->refresh()->load('user.profileValues');abort_unless(hash_equals($this->revision($c),$d['revision']),409,'پروفایل در پنجره دیگری تغییر کرده است؛ دوباره دریافت کنید.');
            $base=array_intersect_key($d,array_flip(['first_name','last_name','phone','national_id']));if(($base['phone']??null)===null)unset($base['phone']);$base['name']=trim(($base['first_name']??$c->user->first_name).' '.($base['last_name']??$c->user->last_name));$c->user->update($base);
            foreach($fields as $f)if(array_key_exists($f->id,$d['profile']??[])){$value=$d['profile'][$f->id];$c->user->profileValues()->updateOrCreate(['profile_field_id'=>$f->id],['value'=>is_array($value)?json_encode($value,JSON_UNESCAPED_UNICODE):($f->field_type==='boolean'&&$value!==null?(string)(int)$value:$value)]);}
            $c->load('user.profileValues');$complete=!str_starts_with($c->user->phone??'','TMP')&&filled($c->user->phone)&&filled($c->user->national_id)&&filled($c->user->first_name)&&filled($c->user->last_name);
            foreach(ProfileForm::fields('client')->where('is_required',true) as $f){if(in_array($f->field_type,ProfileForm::DISPLAY_TYPES,true))continue;$value=$c->user->profileValues->firstWhere('profile_field_id',$f->id)?->value;if($value===null||$value===''||in_array($f->field_type,['multi_select','checkbox_group'],true)&&!(json_decode($value,true)?:[]))$complete=false;}
            if($r->boolean('complete')&&!$complete)throw ValidationException::withMessages(['profile'=>'بعضی مشخصات ضروری پرونده هنوز کامل نیستند.']);$c->update(['profile_state'=>$complete?'complete':'minimal']);
        });
        Audit::record('ویرایش پروفایل از اسکجول',$r,'info',['client_id'=>$c->id],$c,'client.calendar_profile.updated');return $this->payload($r,$c->fresh());
    }
}
