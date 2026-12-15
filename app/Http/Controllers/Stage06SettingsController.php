<?php

namespace App\Http\Controllers;

use App\Models\Centre;
use App\Models\ProfileField;
use App\Models\SessionReportTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class Stage06SettingsController extends Controller
{
    private function centre(Request $request, Centre $centre): int
    {
        abort_unless($request->user()->isSuperAdmin() || $request->user()->assignedRole?->slug==='manager',403);
        abort_unless($request->user()->isSuperAdmin() || (int) $request->user()->centre_id === (int) $centre->id, 403);
        return (int) $centre->id;
    }
    public function index(Request $request, Centre $centre)
    {
        $centreId=$this->centre($request, $centre);
        $discounts=DB::table('discounts')->where('centre_id',$centreId)->orderByDesc('id')->get();
        $statuses=DB::table('appointment_statuses')->where('centre_id',$centreId)->orderBy('sort_order')->get();
        $topics=DB::table('service_topics as t')->join('service_categories as c','c.id','=','t.category_id')->where('c.centre_id',$centreId)->select('t.*')->get();
        $counselors=DB::table('users as u')->join('user_role_centres as a','a.user_id','=','u.id')->join('roles as r','r.id','=','a.role_id')
            ->where('a.centre_id',$centreId)->where('r.slug','counselor')->select('u.id','u.name')->distinct()->get();
        $mappings=DB::table('counselor_topics as m')
            ->join('users as u','u.id','=','m.user_id')->join('service_topics as t','t.id','=','m.topic_id')
            ->where('m.centre_id',$centreId)
            ->select('m.*','u.name as counselor_name','t.name as topic_name')->orderBy('u.name')->orderBy('t.name')->get();
        $fields=ProfileField::whereIn('role',['all','client'])->orderBy('sort_order')->get();
        $record=DB::table('client_record_settings')->where('centre_id',$centreId)->first();
        $bookingPolicy=\App\Services\BookingPolicy::forCentre($centreId);
        $fieldPermissions=DB::table('client_profile_field_permissions')->where('centre_id',$centreId)->get()->keyBy(fn ($v) => $v->profile_field_id.'_'.$v->role);
        SessionReportTemplate::ensureDefault($centreId);
        $reportTemplates=SessionReportTemplate::with('topic')->where('centre_id',$centreId)->orderByDesc('is_active')->orderByDesc('version')->get();
        return view('appointments.stage06-settings',compact('centre','centreId','discounts','statuses','topics','counselors','mappings','fields','record','fieldPermissions','bookingPolicy','reportTemplates'));
    }
    public function bookingPolicy(Request $request, Centre $centre)
    {
        $centreId = $this->centre($request, $centre);
        $data = $request->validate([
            'check_rooms' => 'required|boolean',
            'allow_past_bookings' => 'required|boolean',
        ]);
        DB::table('centre_booking_policies')->updateOrInsert(
            ['centre_id' => $centreId],
            ['check_rooms' => (bool) $data['check_rooms'],
             'allow_past_bookings' => (bool) $data['allow_past_bookings'],
             'updated_at' => now()]
        );
        return redirect()->to(route('centres.appointments-settings.index',$centre).'#policy')->with('success', 'تنظیمات نوبت‌دهی ذخیره شد.');
    }

    public function discountsPage(Request $request,Centre $centre)
    {
        return $this->index($request,$centre)->with('initialTab','discounts');
    }
    public function discount(Request $request, Centre $centre)
    {
        $centreId=$this->centre($request,$centre);
        foreach(['value','minimum_amount','maximum_discount'] as $key)if($request->filled($key)&&is_scalar($request->input($key)))$request->merge([$key=>str_replace(['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹','٠','١','٢','٣','٤','٥','٦','٧','٨','٩',',','٬',' '],array_merge(str_split('01234567890123456789'),['','','']),$request->input($key))]);
        $rules=['name'=>'required|string|max:120','type'=>['required',Rule::in(['percent','fixed'])],'value'=>'required|integer|min:1|max:'.($request->input('type')==='percent'?'100':'999999999999'),'starts_at'=>'nullable|date','ends_at'=>['nullable','date',...($request->filled('starts_at')?['after:starts_at']:[])],'minimum_amount'=>'nullable|integer|between:0,999999999999','maximum_discount'=>'nullable|integer|between:0,999999999999','is_active'=>'nullable|boolean'];
        $validator=\Illuminate\Support\Facades\Validator::make($request->all(),$rules,[],['name'=>'نام تخفیف','value'=>'مقدار تخفیف','starts_at'=>'شروع اعتبار','ends_at'=>'پایان اعتبار']);
        if($validator->fails()){if($request->expectsJson())throw new \Illuminate\Validation\ValidationException($validator);return redirect()->to(route('centres.appointments-settings.index',$centre).'#discounts')->withErrors($validator,'discount')->withInput();}
        $d=$validator->validated();$d['minimum_amount']=(int)($d['minimum_amount']??0);$d['maximum_discount']=$d['maximum_discount']??null;
        foreach(['starts_at','ends_at'] as $key)$d[$key]=!empty($d[$key])?\Illuminate\Support\Carbon::parse($d[$key],$centre->timezone?:config('app.timezone'))->timezone(config('app.timezone'))->format('Y-m-d H:i:s'):null;
        DB::table('discounts')->insert([...$d,'centre_id'=>$centreId,'is_active'=>(bool)($d['is_active']??false),'created_at'=>now(),'updated_at'=>now()]);
        return redirect()->to(route('centres.appointments-settings.index',$centre).'#discounts')->with('success','تخفیف ثبت شد.');
    }
    public function status(Request $request, Centre $centre)
    {
        $centreId=$this->centre($request, $centre);
        $d=$request->validate(['name'=>'required|string|max:80','slug'=>['required','alpha_dash','max:24',Rule::unique('appointment_statuses')->where('centre_id',$centreId)],
            'indicator_color'=>['required','regex:/^#[0-9A-Fa-f]{6}$/'],'text_color'=>['required','regex:/^#[0-9A-Fa-f]{6}$/'],
            'sort_order'=>'integer|min:0|max:999','is_final'=>'nullable|boolean','blocks_slot'=>'nullable|boolean']);
        DB::table('appointment_statuses')->insert([...$d,'centre_id'=>$centreId,'sort_order'=>$d['sort_order']??99,
            'is_initial'=>false,'is_final'=>(bool) ($d['is_final']??false),'blocks_slot'=>(bool) ($d['blocks_slot']??false),
            'is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        return redirect()->to(route('centres.appointments-settings.index',$centre).'#statuses')->with('success','وضعیت ثبت شد.');
    }
    public function mapping(Request $request, Centre $centre)
    {
        $centreId=$this->mappingCentre($request, $centre);
        if (!$request->has('counselor_ids') && $request->filled('counselor_id')) {
            $request->merge(['counselor_ids'=>[$request->input('counselor_id')]]);
        }
        $d=$request->validate(['counselor_ids'=>'required|array|min:1|max:100','counselor_ids.*'=>'required|integer|distinct','topic_id'=>'required|integer','is_active'=>'nullable|boolean',
            'price_override'=>'nullable|integer|min:0','duration_override'=>'nullable|integer|min:1|max:1440',
            'valid_from'=>'nullable|date','valid_until'=>'nullable|date|after_or_equal:valid_from']);
        $this->assertMappingTargets($centreId,(int)$d['topic_id'],array_map('intval',$d['counselor_ids']));
        DB::transaction(function () use ($centreId,$d) {
            foreach ($d['counselor_ids'] as $id) {
                DB::table('counselor_topics')->updateOrInsert(['user_id'=>(int)$id,'topic_id'=>(int)$d['topic_id']],
                    $this->mappingValues($centreId,$d));
            }
        });
        return redirect()->to(route('centres.operations',$centre).'#assignments')->with('success',count($d['counselor_ids']).' تخصیص ثبت یا به‌روزرسانی شد.');
    }

    private function mappingCentre(Request $request,Centre $centre): int
    {
        $actor=$request->user();
        abort_unless($actor->isSuperAdmin() || $actor->hasPermission('fees.manage'),403);
        if (!$actor->isSuperAdmin()) {
            abort_unless($actor->roleAssignments()->where('centre_id',$centre->id)
                ->whereHas('role',fn($role)=>$role->where('is_active',true))->exists(),403);
        }
        return (int)$centre->id;
    }

    private function assertMappingTargets(int $centreId, int $topicId, array $counselorIds): void
    {
        abort_unless(DB::table('service_topics as t')->join('service_categories as c','c.id','=','t.category_id')
            ->where('t.id',$topicId)->where('c.centre_id',$centreId)->exists(),422);
        $count=DB::table('user_role_centres as a')->join('roles as r','r.id','=','a.role_id')
            ->join('users as u','u.id','=','a.user_id')->where('a.centre_id',$centreId)
            ->where('r.slug','counselor')->where('u.is_active',true)->where('u.status','active')
            ->whereIn('a.user_id',$counselorIds)->distinct()->count('a.user_id');
        abort_unless($count===count($counselorIds),422,'یکی از مشاوران در این مرکز فعال نیست.');
    }

    private function mappingValues(int $centreId,array $data): array
    {
        return ['centre_id'=>$centreId,'is_active'=>(bool)($data['is_active']??false),
            'price_override'=>$data['price_override']??null,'duration_override'=>$data['duration_override']??null,
            'valid_from'=>$data['valid_from']??null,'valid_until'=>$data['valid_until']??null];
    }

    public function updateMapping(Request $request,Centre $centre,int $counselor,int $topic)
    {
        $centreId=$this->mappingCentre($request,$centre);
        $d=$request->validate(['counselor_id'=>'required|integer','topic_id'=>'required|integer','is_active'=>'nullable|boolean',
            'price_override'=>'nullable|integer|min:0','duration_override'=>'nullable|integer|min:1|max:1440',
            'valid_from'=>'nullable|date','valid_until'=>'nullable|date|after_or_equal:valid_from']);
        $ids=[(int)$d['counselor_id']];$this->assertMappingTargets($centreId,(int)$d['topic_id'],$ids);
        DB::transaction(function () use ($centreId,$counselor,$topic,$d) {
            abort_unless(DB::table('service_topics as t')->join('service_categories as c','c.id','=','t.category_id')
                ->where('t.id',$topic)->where('c.centre_id',$centreId)->exists(),404);
            $old=DB::table('counselor_topics')->where('user_id',$counselor)
                ->where('topic_id',$topic)->lockForUpdate()->first();
            abort_unless($old,404);
            if ($counselor!==(int)$d['counselor_id'] || $topic!==(int)$d['topic_id']) {
                abort_if(DB::table('counselor_topics')->where('user_id',$d['counselor_id'])
                    ->where('topic_id',$d['topic_id'])->exists(),422,'این تخصیص قبلاً ثبت شده است.');
                DB::table('counselor_topics')->where('user_id',$counselor)->where('topic_id',$topic)->delete();
                DB::table('counselor_topics')->insert(['user_id'=>(int)$d['counselor_id'],'topic_id'=>(int)$d['topic_id'],...$this->mappingValues($centreId,$d)]);
            } else {
                DB::table('counselor_topics')->where('user_id',$counselor)->where('topic_id',$topic)
                    ->update($this->mappingValues($centreId,$d));
            }
        });
        return redirect()->to(route('centres.operations',$centre).'#assignments')->with('success','تخصیص ویرایش شد.');
    }

    public function deleteMapping(Request $request,Centre $centre,int $counselor,int $topic)
    {
        $centreId=$this->mappingCentre($request,$centre);
        abort_unless(DB::table('service_topics as t')->join('service_categories as c','c.id','=','t.category_id')
            ->where('t.id',$topic)->where('c.centre_id',$centreId)->exists(),404);
        $deleted=DB::table('counselor_topics')->where('user_id',$counselor)
            ->where('topic_id',$topic)->delete();
        abort_unless($deleted,404);
        return redirect()->to(route('centres.operations',$centre).'#assignments')->with('success','تخصیص مشاور حذف شد.');
    }
    public function record(Request $request, Centre $centre)
    {
        $centreId=$this->centre($request, $centre);
        $d=$request->validate(['draft_on'=>['required',Rule::in(['booking','manual'])],
            'complete_required_on'=>['required',Rule::in(['never','arrival','session'])],
            'completer_roles'=>'required|array|min:1','completer_roles.*'=>[Rule::in(['manager','secretary','counselor','client'])]]);
        DB::table('client_record_settings')->updateOrInsert(['centre_id'=>$centreId],
            ['draft_on'=>$d['draft_on'],'complete_required_on'=>$d['complete_required_on'],
                'completer_roles'=>json_encode($d['completer_roles']),'updated_at'=>now(),'created_at'=>now()]);
        return redirect()->to(route('centres.appointments-settings.index',$centre).'#records')->with('success','تنظیمات پرونده ثبت شد.');
    }
    public function fieldPermission(Request $request, Centre $centre)
    {
        $centreId=$this->centre($request, $centre);
        $d=$request->validate(['field_id'=>'required|integer|exists:profile_fields,id','role'=>[Rule::in(['manager','secretary','counselor','client'])],
            'can_view'=>'nullable|boolean','can_edit'=>'nullable|boolean']);
        abort_unless(ProfileField::whereKey($d['field_id'])->whereIn('role',['client','all'])->exists(),422);
        DB::table('client_profile_field_permissions')->updateOrInsert(['centre_id'=>$centreId,'profile_field_id'=>$d['field_id'],'role'=>$d['role']],
            ['can_view'=>(bool) ($d['can_view']??false),'can_edit'=>(bool) ($d['can_edit']??false)]);
        return redirect()->to(route('centres.appointments-settings.index',$centre).'#permissions')->with('success','دسترسی فیلد ثبت شد.');
    }

    public function reportTemplate(Request $request, Centre $centre)
    {
        $centreId=$this->centre($request, $centre);
        abort_unless($request->user()->hasPermission('session_report_templates.manage'),403);
        $data=$request->validate([
            'name'=>'required|string|max:150',
            'topic_id'=>'nullable|integer|exists:service_topics,id',
            'is_default'=>'nullable|boolean',
            'fields'=>'required|array|min:1|max:30',
            'fields.*.label'=>'required|string|max:150',
            'fields.*.type'=>['required',Rule::in(['checkbox','text','textarea','select','number'])],
            'fields.*.options'=>'nullable|string|max:2000',
            'fields.*.required'=>'nullable|boolean',
        ]);
        if (! empty($data['topic_id'])) {
            abort_unless(DB::table('service_topics as t')->join('service_categories as c','c.id','=','t.category_id')
                ->where('t.id',$data['topic_id'])->where('c.centre_id',$centreId)->exists(),422,'موضوع متعلق به این مرکز نیست.');
        }
        $templateFields=[];
        foreach (array_values($data['fields']) as $index=>$field) {
            $options=array_values(array_filter(array_map('trim',preg_split('/[|،,\r\n]+/u',(string)($field['options']??'')))));
            if ($field['type']==='select' && count($options)<2) {
                throw \Illuminate\Validation\ValidationException::withMessages(["fields.{$index}.options"=>'برای فهرست انتخابی حداقل دو گزینه وارد کنید.']);
            }
            $templateFields[]=[
                'key'=>'field_'.($index+1).'_'.substr(sha1($field['label']),0,8),
                'label'=>$field['label'],
                'type'=>$field['type'],
                'required'=>(bool)($field['required']??false),
                'options'=>$field['type']==='select'?$options:[],
            ];
        }
        DB::transaction(function () use ($request,$centreId,$data,$templateFields) {
            $version=((int)SessionReportTemplate::where('centre_id',$centreId)->where('topic_id',$data['topic_id']??null)
                ->where('name',$data['name'])->max('version'))+1;
            if (! empty($data['is_default'])) {
                SessionReportTemplate::where('centre_id',$centreId)->where('topic_id',$data['topic_id']??null)->update(['is_default'=>false]);
            }
            SessionReportTemplate::create([
                'centre_id'=>$centreId,
                'topic_id'=>$data['topic_id']??null,
                'name'=>$data['name'],
                'version'=>$version,
                'fields'=>$templateFields,
                'is_default'=>(bool)($data['is_default']??false),
                'is_active'=>true,
                'created_by'=>$request->user()->id,
            ]);
        });
        return redirect()->to(route('centres.appointments-settings.index',$centre).'#report-templates')->with('success','فرم گزارش جلسه ثبت شد.');
    }

    public function toggleReportTemplate(Request $request, Centre $centre, SessionReportTemplate $template)
    {
        $centreId=$this->centre($request, $centre);
        abort_unless($request->user()->hasPermission('session_report_templates.manage'),403);
        abort_unless((int)$template->centre_id===$centreId,404);
        $template->update(['is_active'=>!$template->is_active]);
        return redirect()->to(route('centres.appointments-settings.index',$centre).'#report-templates')->with('success','وضعیت فرم گزارش تغییر کرد.');
    }
}
