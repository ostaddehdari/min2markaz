<?php
declare(strict_types=1);

namespace App\Services\Mind2;

use App\Models\{Appointment, AppointmentSlot, Assessment, Centre, CentreBranch, CentreSite, Client, DemoRequest, Mind2AssessmentOrder, Role, ServiceCategory, ServiceTopic, User};
use App\Services\AssessmentPortalService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** An opt-in, wholly synthetic sample centre. Never seed an existing account or send an SMS. */
final class TarannomDemoProvisioner
{
    public const CODE = 'TARANNOM-DEMO';
    public const SLUG = 'tarannom-behesht';
    public const SOURCE = 'tarannom_demo';
    public const PHONE_PREFIX = '0912000000';
    private const MODES = ['in_person', 'online', 'phone'];

    public function provision(User $admin, string $password): CentreSite
    {
        if (!$admin->isSuperAdmin() || strlen($password)<12 || strlen($password)>72) {
            throw new RuntimeException('Invalid demo credentials');
        }
        return DB::transaction(function () use ($admin, $password) {
            if (Centre::where('code', self::CODE)->exists() || CentreSite::where('slug', self::SLUG)->exists()) {
                throw new RuntimeException('The demo centre already exists');
            }
            $centre = Centre::create([
                'name'=>'ترنم بهشت', 'code'=>self::CODE, 'timezone'=>'Asia/Tehran', 'is_active'=>true,
                'description'=>'مرکز مشاوره نمایشی؛ تمام افراد، تعرفه‌ها و نوبت‌ها ساختگی هستند.',
            ]);
            $centre->forceFill(['is_demo'=>true])->save();
            $branch = CentreBranch::create([
                'centre_id'=>$centre->id,'name'=>'شعبه مرکزی ترنم بهشت (نمونه)','code'=>'MAIN',
                'timezone'=>'Asia/Tehran','is_active'=>true,'is_default'=>true,
            ]);
            $people = [
                ['مریم','آرام','manager','مدیر مرکز'],
                ['سارا','روشن','counselor','ازدواج و روابط'],
                ['رضا','نیک‌خواه','counselor','خانواده و ارتباطات'],
                ['نرگس','بهاری','counselor','کودک و والدین'],
                ['امیر','فرهمند','counselor','استعدادیابی و مسیر شغلی'],
                ['الهام','مهربان','secretary','پذیرش و هماهنگی نوبت‌ها'],
                ['علی','نمونه','client','male'],
                ['فاطمه','نمونه','client','female'],
            ];
            $counselors = []; $clients = []; $manager = null;
            foreach ($people as $i=>[$first,$last,$roleSlug,$title]) {
                $phone = self::PHONE_PREFIX.$i;
                if (User::withTrashed()->where('phone',$phone)->exists()) {
                    throw new RuntimeException('Synthetic phone conflicts with an existing account');
                }
                $role = Role::where('slug',$roleSlug)->where('is_active',true)->firstOrFail();
                $user = User::create([
                    'first_name'=>$first,'last_name'=>$last,'name'=>$first.' '.$last,'phone'=>$phone,
                    'password'=>$password,'role'=>$roleSlug,'role_id'=>$role->id,'centre_id'=>$centre->id,
                    'is_active'=>true,'status'=>'active','password_changed_at'=>now(),'must_change_password'=>false,
                    'created_by'=>$admin->id,'metadata'=>['demo_account'=>true,'tarannom_seed'=>true],
                ]);
                $user->roleAssignments()->create(['role_id'=>$role->id,'centre_id'=>$centre->id,'branch_id'=>$branch->id]);
                if ($roleSlug==='manager') $manager=$user;
                if ($roleSlug==='client') {
                    $clients[]=Client::create([
                        'user_id'=>$user->id,'centre_id'=>$centre->id,'client_code'=>'TARANNOM-C'.($i-5),
                        'gender'=>$title==='male'?'مرد':'زن','date_of_birth'=>now()->subYears($i===6?32:28)->toDateString(),
                        'profile_state'=>'minimal','status'=>'active','notes'=>'داده ساختگی برای نمایش سامانه',
                        'created_by'=>$manager->id,
                    ]);
                    continue;
                }
                $user->staffProfile()->create([
                    'job_title'=>$title,'specialty'=>$title,'is_public'=>$roleSlug==='counselor',
                    'is_featured'=>$roleSlug==='counselor','public_sort_order'=>$i,
                    'public_title'=>$title,'public_slug'=>'tarannom-staff-'.$i,
                    'short_bio'=>'پروفایل ساختگی جهت نمایش امکانات مرکز؛ ارائه‌دهنده واقعی خدمات نیست.',
                    'biography'=>'این حساب و اطلاعات حرفه‌ای صرفاً نمونه هستند.',
                    'session_modes'=>$roleSlug==='counselor'?self::MODES:[],
                    'languages'=>['فارسی'],
                ]);
                if ($roleSlug==='counselor') $counselors[]=$user;
            }
            $topics=[];
            foreach ([
                ['ازدواج','مشاوره پیش از ازدواج و رابطه','#2D7567'],
                ['خانواده','مشاوره خانواده و تعارض‌ها','#B8794E'],
                ['کودک','مشاوره کودک و والدگری','#57759D'],
                ['استعدادیابی','مشاوره استعداد و مسیر شغلی','#8861A5'],
            ] as [$categoryName,$name,$color]) {
                $category=ServiceCategory::create(['centre_id'=>$centre->id,'name'=>$categoryName]);
                $topics[]=ServiceTopic::create([
                    'category_id'=>$category->id,'name'=>$name,'minimum_minutes'=>45,'session_minutes'=>45,
                    'break_minutes'=>0,'capacity'=>1,'price'=>2500000,'color'=>$color,
                    'requires_room'=>false,'is_active'=>true,'allowed_modes'=>self::MODES,
                ]);
            }
            foreach ($counselors as $counselor) {
                foreach ($topics as $topic) DB::table('counselor_topics')->insert([
                    'centre_id'=>$centre->id,'user_id'=>$counselor->id,'topic_id'=>$topic->id,'is_active'=>true,
                ]);
                for ($weekday=0;$weekday<=6;$weekday++) DB::table('counselor_shifts')->insert([
                    'centre_id'=>$centre->id,'branch_id'=>$branch->id,'user_id'=>$counselor->id,'weekday'=>$weekday,
                    'starts_at'=>'08:00:00','ends_at'=>'20:00:00','slot_interval_minutes'=>15,'hourly_pay'=>0,
                    'is_active'=>true,'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
            $site=$centre->sites()->create([
                'slug'=>self::SLUG,'status'=>'published','published_at'=>now(),'demo_expires_at'=>now()->addDays(30),
                'settings'=>['title'=>'ترنم بهشت','description'=>'مرکز مشاوره نمایشی • همراهی در مسیر آگاهی و رشد','primaryColor'=>'#235C50'],
            ]);
            $this->design($site,$manager);
            $this->appointments($centre,$branch,$manager,$counselors,$clients,$topics);
            $this->assessments($centre,$site,$manager,$clients);
            DemoRequest::create([
                'name'=>'دموی اولیه ترنم بهشت','phone'=>$manager->phone,'centre_name'=>$centre->name,
                'status'=>'ready','centre_id'=>$centre->id,'demo_user_id'=>$manager->id,
                'reviewed_by'=>$admin->id,'reviewed_at'=>now(),'message'=>'ساخته شده با نصب تمیز نسخه ۱.۰.۱',
            ]);
            return $site;
        });
    }

    private function appointments(Centre $centre, CentreBranch $branch, User $manager, array $counselors, array $clients, array $topics): void
    {
        // Use the remaining days of the local Saturday–Friday week, packing sessions if needed.
        // If already Friday, use today's future hours where all eight fit; otherwise next week.
        $now=now('Asia/Tehran');
        $weekEnd=$now->copy()->endOfWeek(Carbon::FRIDAY)->startOfDay();
        $first=$now->copy()->addDay()->startOfDay();
        if ($first->gt($weekEnd)) {
            $first=$now->hour<8?$now->copy()->startOfDay():$first;
            if ($first->gt($weekEnd)) $weekEnd=$first->copy()->endOfWeek(Carbon::FRIDAY)->startOfDay();
        }
        $days=max(1,min(4,(int)$first->diffInDays($weekEnd)+1));
        $pending=DB::table('appointment_statuses')->where('centre_id',$centre->id)->where('slug','pending')->value('id');
        foreach ($topics as $i=>$topic) foreach ($clients as $j=>$client) {
            $day=$first->copy()->addDays($i%$days);
            $start=$day->setTime(9+2*intdiv($i,$days)+$j,0);
            $mode=self::MODES[($i+$j)%3]; $counselor=$counselors[$i];
            $slot=AppointmentSlot::create([
                'centre_id'=>$centre->id,'branch_id'=>$branch->id,'topic_id'=>$topic->id,'counselor_id'=>$counselor->id,
                'slot_date'=>$start->toDateString(),'starts_at'=>$start,'ends_at'=>$start->copy()->addMinutes(45),
                'mode'=>$mode,'capacity'=>1,'booked_count'=>1,'status'=>'full','source'=>'manual',
            ]);
            $number='TB-'.$start->format('Ymd').'-'.($i+1).'-'.($j+1);
            do {$public=(string)random_int(1000000000000,9999999999999);} while (Appointment::withTrashed()->where('public_id',$public)->exists());
            $a=Appointment::create([
                'appointment_number'=>$number,'public_id'=>$public,'centre_id'=>$centre->id,'branch_id'=>$branch->id,
                'client_id'=>$client->id,'topic_id'=>$topic->id,'counselor_id'=>$counselor->id,'slot_id'=>$slot->id,
                'seat_number'=>1,'mode'=>$mode,'starts_at'=>$slot->starts_at,'ends_at'=>$slot->ends_at,'status'=>'pending',
                'status_id'=>$pending,'status_snapshot'=>'نوبت','price'=>$topic->price,'base_price'=>$topic->price,
                'final_price'=>$topic->price,'balance_amount'=>$topic->price,'paid_amount'=>0,'unit_price_snapshot'=>$topic->price,
                'duration_minutes'=>45,'currency'=>'IRR','topic_name_snapshot'=>$topic->name,'topic_color_snapshot'=>$topic->color,
                'source'=>self::SOURCE,'created_by'=>$manager->id,'notes'=>'نوبت کاملاً ساختگی؛ بدون پرداخت یا تماس واقعی',
            ]);
            DB::table('appointment_status_histories')->insert([
                'appointment_id'=>$a->id,'to_status'=>'pending','reason'=>'نوبت نمونه','changed_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
        // Materialize free consultation slots for anonymous browsing; three modalities over the next week.
        foreach ($counselors as $counselor) for ($day=1;$day<=7;$day++) foreach ($topics as $i=>$topic) {
            $start=$now->copy()->addDays($day)->setTime(16+$i,0);
            if (AppointmentSlot::where('counselor_id',$counselor->id)->where('starts_at',$start)->exists()) continue;
            AppointmentSlot::create([
                'centre_id'=>$centre->id,'branch_id'=>$branch->id,'topic_id'=>$topic->id,'counselor_id'=>$counselor->id,
                'slot_date'=>$start->toDateString(),'starts_at'=>$start,'ends_at'=>$start->copy()->addMinutes(45),
                'mode'=>self::MODES[($day+$i)%3],'capacity'=>1,'booked_count'=>0,'status'=>'available','source'=>'manual',
            ]);
        }
    }

    private function assessments(Centre $centre, CentreSite $site, User $manager, array $clients): void
    {
        // Original demo questions — not the standardized NEO or Holland inventories.
        $tests=[
            ['NEO-DEMO','NEO — نمونه نمایشی پنج عامل','شخصیت',[
                'گشودگی'=>['از آشنایی با شیوه‌های تازه یادگیری لذت می‌برم.','دوست دارم موضوعات ناآشنا را کشف کنم.'],
                'وظیفه‌شناسی'=>['برای کارهای روزانه خود برنامه می‌نویسم.','کارهای شروع‌شده را تا پایان پیگیری می‌کنم.'],
                'برون‌گرایی'=>['در فعالیت گروهی معمولاً احساس انرژی دارم.','از گفت‌وگو با افراد جدید استقبال می‌کنم.'],
                'توافق‌پذیری'=>['برای فهم دیدگاه دیگران وقت می‌گذارم.','هنگام اختلاف نظر به دنبال راه‌حل مشترک هستم.'],
                'حساسیت هیجانی'=>['تغییرهای ناگهانی گاهی ذهنم را مشغول می‌کنند.','در موقعیت ناآشنا گاهی نیاز به زمان برای آرام شدن دارم.'],
            ]],
            ['HOLLAND-DEMO','هالند — نمونه نمایشی رغبت شغلی','رغبت شغلی',[
                'واقع‌گرا'=>['از ساختن یا تعمیر وسایل لذت می‌برم.','کار با ابزار و مواد برایم جذاب است.'],
                'جست‌وجوگر'=>['حل مسئله با مشاهده و آزمایش را دوست دارم.','دنبال علت و شواهد برای پاسخ به پرسش‌ها می‌گردم.'],
                'هنری'=>['طراحی ایده‌های بصری یا نوشتن خلاقانه برایم جذاب است.','از ساخت محتوای تازه لذت می‌برم.'],
                'اجتماعی'=>['از آموزش یک مهارت به دیگران لذت می‌برم.','همکاری و کمک به اعضای گروه برایم جذاب است.'],
                'متهور'=>['از هماهنگی یک پروژه و ارائه ایده استقبال می‌کنم.','علاقه دارم تصمیم‌های کار گروهی را پیش ببرم.'],
                'قراردادی'=>['مرتب‌کردن اطلاعات و دسته‌بندی پرونده‌ها را دوست دارم.','از کار منظم مطابق فهرست و دستورالعمل لذت می‌برم.'],
            ]],
        ];
        foreach ($tests as [$code,$title,$category,$groups]) {
            $test=Assessment::create([
                'centre_id'=>$centre->id,'public_id'=>(string)Str::uuid(),'code'=>$code,'title'=>$title,
                'category'=>$category,'description'=>'پرسش‌های تألیفی و ساختگی برای نمایش اجرای آزمون؛ فاقد هنجار و اعتبار تشخیصی.',
                'status'=>'published','created_by'=>$manager->id,'sale_price'=>0,'currency'=>'IRR',
                'sale_enabled'=>true,'commerce_configured'=>true,
            ]);
            $version=$test->versions()->create([
                'version_number'=>1,'status'=>'published','instructions'=>'برای نمایش فرم، نزدیک‌ترین گزینه را انتخاب کنید. این پرسشنامه استاندارد نیست و نتیجه آن کاربرد بالینی یا تصمیم‌گیری ندارد.',
                'estimated_minutes'=>4,'scoring_method'=>'sum','minimum_score'=>0,'maximum_score'=>count($groups)*8,
                'created_by'=>$manager->id,'published_by'=>$manager->id,'published_at'=>now(),
                'interpretation_rules'=>[],
            ]);
            $sectionNumber=0;
            foreach ($groups as $group=>$prompts) {
                $section=$version->sections()->create(['title'=>$group,'sort_order'=>++$sectionNumber]);
                foreach ($prompts as $i=>$prompt) {
                    $question=$section->questions()->create([
                        'public_id'=>(string)Str::uuid(),'prompt'=>$prompt,'type'=>'single_choice',
                        'is_required'=>true,'weight'=>1,'sort_order'=>$i+1,'settings'=>['score_group'=>$group],
                    ]);
                    foreach (['کاملاً مخالفم','مخالفم','نظری ندارم','موافقم','کاملاً موافقم'] as $score=>$label) {
                        $question->options()->create(['label'=>$label,'value'=>(string)$score,'score'=>$score,'sort_order'=>$score]);
                    }
                }
            }
            $test->update(['current_version_id'=>$version->id]);
            foreach ($clients as $client) {
                app(AssessmentPortalService::class)->grant(
                    $centre,$client,$test,'tarannom:'.$site->id.':'.$client->id.':'.$code,30,
                    ['native_site_id'=>$site->id,'report_delivery'=>null,'non_clinical_demo'=>true],self::SOURCE
                );
                Mind2AssessmentOrder::create([
                    'public_id'=>(string)Str::uuid(),'idempotency_key'=>(string)Str::uuid(),
                    'centre_id'=>$centre->id,'site_id'=>$site->id,'client_id'=>$client->id,
                    'items'=>[['id'=>$test->public_id,'title'=>$test->title,'kind'=>'test','price'=>0,'version'=>$version->id]],
                    'amount'=>0,'currency'=>'IRR','status'=>'demo_paid','paid_at'=>now(),
                ]);
            }
        }
    }

    private function design(CentreSite $site, User $manager): void
    {
        $data=json_decode(file_get_contents(resource_path('mind2-builder/demo/tarannom.json')),true,512,JSON_THROW_ON_ERROR);
        $versions=[];
        foreach ($data['documents'] as $entry) {
            $doc=$entry['document'];
            app(DesignLibrary::class)->validateForSite($site,$entry['kind'],$doc);
            $record=$site->documents()->create([
                'kind'=>$entry['kind'],'slug'=>$entry['slug'],'title'=>$entry['title'],'version'=>1,'draft'=>$doc,
            ]);
            $record->revisions()->create(['version'=>1,'title'=>$entry['title'],'document'=>$doc]);
            $versions[$record->id]=1;
        }
        // Publish once so menu links to custom documents are valid, then save the complete site release.
        app(SiteDelivery::class)->saveRelease($site,$versions,$manager->id);
        $designOptions=app(SiteDesignOptions::class);$defaults=$designOptions->defaults();$provided=$data['options']??[];
        $provided['theme']=array_replace($defaults['theme'],$provided['theme']??[]);
        $provided['menus']=$provided['menus']??[];$provided['primaryMenu']=$provided['primaryMenu']??null;
        $provided['site']=array_replace($defaults['site'],$provided['site']??[]);
        $designOptions->save($site,0,$provided);
        app(SiteDelivery::class)->saveRelease($site,$versions,$manager->id);
    }
}
