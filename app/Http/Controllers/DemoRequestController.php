<?php
namespace App\Http\Controllers;
use App\Models\{DemoRequest,Centre,CentreBranch,User,Role,Client};
use App\Rules\IranianMobile;
use App\Support\PhoneNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class DemoRequestController extends Controller {
    public function landing(){ return view('landing'); }
    public function store(Request $r){
        $r->merge(['phone'=>PhoneNormalizer::normalize((string)$r->input('phone'))]);
        $data=$r->validate(['name'=>'required|string|max:120','phone'=>['required',new IranianMobile],
            'email'=>'nullable|email|max:190','centre_name'=>'required|string|max:150','message'=>'nullable|string|max:1000','website'=>'nullable|string|max:0']);
        unset($data['website']);
        DemoRequest::create($data);
        return redirect()->route('home')->with('demo_success','درخواست شما ثبت شد. پس از بررسی، برای هماهنگی دمو با شما تماس می‌گیریم.')->withFragment('demo');
    }
    public function index(Request $r){
        $q=DemoRequest::with(['centre.sites','demoUser'])->latest();
        if(in_array($r->input('status'),['pending','ready','closed'],true)) $q->where('status',$r->input('status'));
        if($s=trim((string)$r->input('q'))) $q->where(fn($x)=>$x->where('name','like','%'.$s.'%')->orWhere('phone','like','%'.$s.'%')->orWhere('centre_name','like','%'.$s.'%'));
        return response()->view('admin.demo-requests',['requests'=>$q->paginate(25)->withQueryString(),'counts'=>DemoRequest::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total','status')])->header('Cache-Control','no-store');
    }
    public function provision(Request $r, DemoRequest $demoRequest){
        $credential=DB::transaction(function() use($r,$demoRequest){
            $d=DemoRequest::whereKey($demoRequest->id)->lockForUpdate()->firstOrFail();
            abort_unless($d->status==='pending' && !$d->centre_id,409);
            $centre=Centre::create(['name'=>'مرکز نمایشی مغز دوم • '.$d->id,'code'=>'MIN2-DEMO-'.$d->id,'timezone'=>'Asia/Tehran','is_active'=>true,'description'=>'مرکز آزمایشی؛ تمام اطلاعات ساختگی است.']);
            $centre->forceFill(['is_demo'=>true])->save();
            $branch=CentreBranch::create(['centre_id'=>$centre->id,'name'=>'شعبه نمونه','code'=>'MAIN','timezone'=>'Asia/Tehran','is_default'=>true,'is_active'=>true]);
            $makeUser=function($first,$last,$slug,$password) use($centre,$branch,$r) {
                $role=Role::where('slug',$slug)->where('is_active',true)->firstOrFail();
                do { $phone='000'.random_int(10000000,99999999); } while(User::withTrashed()->where('phone',$phone)->exists());
                $u=User::create(['first_name'=>$first,'last_name'=>$last,'name'=>$first.' '.$last,'phone'=>$phone,
                    'password'=>$password,'role'=>$slug,'role_id'=>$role->id,'centre_id'=>$centre->id,'is_active'=>true,'status'=>'active','password_changed_at'=>now(),'must_change_password'=>false,'created_by'=>$r->user()->id,'metadata'=>['demo_account'=>true]]);
                $u->roleAssignments()->create(['role_id'=>$role->id,'centre_id'=>$centre->id,'branch_id'=>$branch->id]);
                return $u;
            };
            $password=Str::random(24).'!aA1';
            $manager=$makeUser('مدیر','نمایشی','manager',$password);
            $counselors=[];
            foreach([['مشاور','نمونه اول','counselor','روان‌شناسی فردی'],['مشاور','نمونه دوم','counselor','مشاوره خانواده'],['منشی','نمونه','secretary','پذیرش']] as [$first,$last,$slug,$title]){
                $u=$makeUser($first,$last,$slug,Str::random(48));
                $u->staffProfile()->create(['job_title'=>$title,'specialty'=>$title,'is_public'=>$slug==='counselor','session_modes'=>['in_person']]);
                if($slug==='counselor') $counselors[]=$u;
            }
            $category=\App\Models\ServiceCategory::create(['centre_id'=>$centre->id,'name'=>'خدمات نمایشی']);
            $topic=\App\Models\ServiceTopic::create(['category_id'=>$category->id,'name'=>'مشاوره فردی نمونه','minimum_minutes'=>45,'session_minutes'=>45,'price'=>3000000,'color'=>'#187d66','requires_room'=>false,'is_active'=>true,'allowed_modes'=>['in_person']]);
            $samplePassword=Str::random(24).'!aA1';$samplePhone=null;
            foreach($counselors as $counselor)DB::table('counselor_topics')->insertOrIgnore(['centre_id'=>$centre->id,'user_id'=>$counselor->id,'topic_id'=>$topic->id,'is_active'=>true]);
            for($i=1;$i<=6;$i++){
                $u=$makeUser('مراجع','فرضی '.$i,'client',$i===1?$samplePassword:Str::random(48));if($i===1)$samplePhone=$u->phone;
                $client=Client::create(['user_id'=>$u->id,'centre_id'=>$centre->id,'client_code'=>'DEMO-'.$centre->id.'-'.$i,'status'=>'active','date_of_birth'=>now()->subYears(22+$i)->toDateString(),'notes'=>'اطلاعات ساختگی برای نمایش سامانه','created_by'=>$manager->id]);
                $starts=now()->addDays($i)->startOfDay()->addHours(8+$i);
                $ends=$starts->copy()->addMinutes(45); $counselor=$counselors[$i%2];
                $slot=\App\Models\AppointmentSlot::create(['centre_id'=>$centre->id,'branch_id'=>$branch->id,'topic_id'=>$topic->id,'counselor_id'=>$counselor->id,'slot_date'=>$starts->toDateString(),'starts_at'=>$starts,'ends_at'=>$ends,'mode'=>'in_person','capacity'=>1,'booked_count'=>1,'status'=>'booked','source'=>'manual']);
                \App\Models\Appointment::create(['appointment_number'=>'DEMO-'.$centre->id.'-'.$i,'centre_id'=>$centre->id,'branch_id'=>$branch->id,'client_id'=>$client->id,'topic_id'=>$topic->id,'counselor_id'=>$counselor->id,'slot_id'=>$slot->id,'seat_number'=>1,'mode'=>'in_person','starts_at'=>$starts,'ends_at'=>$ends,'status'=>'pending','price'=>3000000,'base_price'=>3000000,'final_price'=>3000000,'balance_amount'=>3000000,'duration_minutes'=>45,'created_by'=>$manager->id,'notes'=>'نوبت فرضی نمایشی']);
            }
            $site=app(\App\Services\Mind2\DemoSiteProvisioner::class)->provision($centre,$manager);
            $d->update(['status'=>'ready','centre_id'=>$centre->id,'demo_user_id'=>$manager->id,'reviewed_by'=>$r->user()->id,'reviewed_at'=>now()]);
            return ['phone'=>$manager->phone,'password'=>$password,'centre'=>$centre->name,'site'=>route('mind2.site.show',['slug'=>$site->slug]),'sample_phone'=>$samplePhone,'sample_password'=>$samplePassword];
        });
        return redirect()->route('admin.demo-requests.index')->with('demo_credentials',$credential);
    }
    public function renew(Request $r,DemoRequest $demoRequest){
        $days=$r->validate(['days'=>'required|integer|min:1|max:30'])['days'];
        DB::transaction(function()use($demoRequest,$days){
            $d=DemoRequest::whereKey($demoRequest->id)->lockForUpdate()->firstOrFail();abort_unless($d->status==='ready',409);
            $centre=Centre::whereKey($d->centre_id)->where('is_demo',true)->where('is_active',true)->firstOrFail();
            $site=$centre->sites()->firstOrFail();$site->update(['demo_expires_at'=>($site->demo_expires_at?->isFuture()?$site->demo_expires_at:now())->addDays($days)]);
        });return back()->with('success','مهلت دمو تمدید شد.');
    }
    public function close(Request $r,DemoRequest $demoRequest){
        DB::transaction(function()use($r,$demoRequest){
            $d=DemoRequest::whereKey($demoRequest->id)->lockForUpdate()->firstOrFail();
            if($d->centre_id) Centre::whereKey($d->centre_id)->where('is_demo',true)->update(['is_active'=>false]);
            if($d->demo_user_id) User::whereKey($d->demo_user_id)->update(['is_active'=>false,'status'=>'inactive']);
            $d->update(['status'=>'closed','reviewed_by'=>$r->user()->id,'reviewed_at'=>now()]);
        });
        return redirect()->route('admin.demo-requests.index')->with('success','درخواست بسته شد.');
    }
}

