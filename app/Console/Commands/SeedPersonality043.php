<?php
namespace App\Console\Commands;

use App\Models\{Assessment,AssessmentAssignment,AssessmentBundle,AssessmentBundleItem,AssessmentQuestion,AssessmentResponse,Client,ServiceTopic,User};
use App\Services\AssessmentBundleService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Explicit opt-in synthetic data for development/staging only. Never run automatically on deploy. */
class SeedPersonality043 extends Command
{
    protected $signature='ensha:seed-personality-043 {--centre= : Existing centre ID} {--force : Explicit permission to run outside local/testing}';
    protected $description='Seed six synthetic clients, real assessment responses, two bundles and consultation subjects';
    private const TESTS=['GF-PERSONALITY-SELF','GF-PERSONALITY-OTHERS','GF-OLFAT'];

    public function handle():int
    {
        if (!app()->environment(['local','testing']) && !$this->option('force')) {$this->error('Production requires explicit --force.');return self::FAILURE;}
        $centre=(int)$this->option('centre');
        if (!$centre || !DB::table('centres')->where('id',$centre)->exists()) {$this->error('Choose an existing --centre=ID.');return self::FAILURE;}
        $admin=User::where('centre_id',$centre)->whereIn('role',['super_admin','manager'])->first();
        if (!$admin) {$this->error('Existing centre administrator required.');return self::FAILURE;}
        $assessments=[];
        foreach(self::TESTS as $code){$a=Assessment::where('centre_id',$centre)->where('code',$code)->first();if(!$a||$a->status!=='published'||!$a->currentVersion||$a->currentVersion->status!=='published'){$this->error("Published test and version missing: $code");return self::FAILURE;}
            $questions=$a->currentVersion->sections()->with('questions.options')->get()->flatMap(fn($s)=>$s->questions)->filter(fn($q)=>!in_array($q->type,\App\Services\AssessmentFieldCatalog::layout(),true));
            if($questions->isEmpty()){$this->error("No questions: $code");return self::FAILURE;}
            foreach($questions as $q){if($q->is_required && !($q->options->isNotEmpty() || in_array($q->type,['text','paragraph','number','rating','slider','name','email','phone','national_id','date','time','consent'],true))){$this->error("Cannot synthesize required question {$q->id} ($q->type) in $code");return self::FAILURE;}}
            $assessments[$code]=[$a,$questions];
        }
        $people=[['آرش','رضایی','male','12',68],['سامان','کریمی','male','21',71],['کیان','مرادی','male','24',64],['نرگس','امینی','female','42',78],['مهسا','احمدی','female','43',73],['یلدا','سلیمانی','female','34',66]];
        $category=DB::table('service_categories')->where('centre_id',$centre)->where('name','موضوعات آزمایشی ۰٫۴۳')->first();
        if(!$category){$catId=DB::table('service_categories')->insertGetId(['centre_id'=>$centre,'name'=>'موضوعات آزمایشی ۰٫۴۳','created_at'=>now(),'updated_at'=>now()]);}else $catId=$category->id;
        foreach([['مشاوره استعدادیابی',500000],['مشاوره ازدواج',1000000]] as [$title,$toman]){
            // Look across all categories in this centre: moving a fixture topic must not recreate it.
            $topic = ServiceTopic::whereHas('category', fn ($q) => $q->where('centre_id', $centre))
                ->where('name', $title)->first();
            if (! $topic) {
                $topic = ServiceTopic::create(['category_id'=>$catId,'name'=>$title,
                    'minimum_minutes'=>30,'session_minutes'=>60,'break_minutes'=>0,'capacity'=>1,
                    'requires_room'=>false,'is_active'=>true,'allowed_modes'=>['phone','video'],
                    'color'=>'#0045ec','price'=>$toman*10]);
            }
            // Never reset the manager's configured category, fee, availability, or modes on deploy.
            $this->line("Topic: {$topic->id} / {$title} (IRR)");
        }
        $counselor=User::where('centre_id',$centre)->where('name','مشاور نمونه')->first();
        if(!$counselor){$this->warn('No existing مشاور نمونه in this centre: no shifts or counselor_topics changed.');}
        else {
            foreach(ServiceTopic::where('category_id',$catId)->get() as $topic) DB::table('counselor_topics')->insertOrIgnore(['user_id'=>$counselor->id,'topic_id'=>$topic->id]);
            for($day=0;$day<7;$day++){
                $exists=DB::table('counselor_shifts')->where(['user_id'=>$counselor->id,'centre_id'=>$centre,'weekday'=>$day])->where('starts_at','00:00:00')->where('ends_at','23:59:00')->exists();
                if(!$exists)DB::table('counselor_shifts')->insert(['user_id'=>$counselor->id,'centre_id'=>$centre,'weekday'=>$day,'starts_at'=>'00:00:00','ends_at'=>'23:59:00','hourly_pay'=>0,'created_at'=>now(),'updated_at'=>now()]);
            }
        }
        $bundles=[];
        foreach([['بسته استعدادیابی',[self::TESTS[0],self::TESTS[1]]],['بسته ازدواج',self::TESTS]] as [$title,$codes]){
            $bundle=AssessmentBundle::where('centre_id',$centre)->where('title',$title)->first();
            if(!$bundle)$bundle=new AssessmentBundle(['centre_id'=>$centre,'public_id'=>(string)Str::uuid(),'created_by'=>$admin->id,'title'=>$title]);
            $bundle->fill(['description'=>'بسته آزمایشی 0.43.0','sale_price'=>0,'currency'=>'IRR','sale_enabled'=>false,'is_active'=>true,'sequential'=>false,'deliver_report'=>false]);$bundle->save();
            foreach($codes as $pos=>$code)AssessmentBundleItem::updateOrCreate(['assessment_bundle_id'=>$bundle->id,'assessment_id'=>$assessments[$code][0]->id],['position'=>$pos+1]);
            $bundles[]=$bundle;
        }
        foreach($people as $i=>[$first,$last,$gender,$type,$percent]){
            // Invalid, non-real national identifier intentionally stored as metadata, not validated user identity.
            $phone='099000430'.str_pad((string)($i+1),2,'0',STR_PAD_LEFT);
            $user=User::withTrashed()->where('phone',$phone)->first();
            if(!$user){$user=new User(['first_name'=>$first,'last_name'=>$last,'name'=>"$first $last",'phone'=>$phone,'password'=>Hash::make(Str::random(48)),'role'=>'client','centre_id'=>$centre,'is_active'=>true,'status'=>'active']);$user->save();}
            if($user->trashed()){ $this->warn("Skipped soft-deleted synthetic phone $phone");continue; }
            $metadata=(array)$user->metadata;
            // Do not re-label an existing non-demo account.
            if($user->wasRecentlyCreated===false && !($metadata['demo_043']??false)){$this->warn("Skipped pre-existing non-demo phone $phone");continue;}
            $metadata['demo_043']=true;$metadata['demo_national_id']??='000000000'.($i+1);$metadata['field_personality-type']??=$type;$metadata['field_type_darsad']??=$percent;$metadata['personality_type_first']=(int)substr((string)$metadata['field_personality-type'],0,1);$metadata['personality_type_second']=(int)substr((string)$metadata['field_personality-type'],1,1);$user->metadata=$metadata;$user->save();
            $client=Client::firstOrCreate(['user_id'=>$user->id],['centre_id'=>$centre,'client_code'=>'DEMO043-'.($i+1),'gender'=>$gender,'status'=>'active','created_by'=>$admin->id]);
            foreach($bundles as $bundle){$reference="demo043:c{$centre}:u{$user->id}:b{$bundle->id}";app(AssessmentBundleService::class)->grant($bundle,$client,'demo_043',$reference,null,['synthetic'=>true,'demo_043'=>true]);}
            foreach($assessments as $code=>[$a,$questions]){
                $assignments=AssessmentAssignment::where('client_id',$client->id)->where('assessment_id',$a->id)->where('source','demo_043')->get();
                foreach($assignments as $assignment){
                    // Deployed upgrades must not overwrite existing test attempts. Original 0.43
                    // importer ran on every deployment; keep the fixture immutable once answered.
                    if ($assignment->responses()->exists()) {
                        $this->line('Demo responses preserved: assignment '.$assignment->public_id);
                        continue;
                    }
                    $sum=0;$count=0;$unsupported=[];
                    foreach($questions as $index=>$q){$options=$q->options->values();$value=null;$score=null;
                        if($options->isNotEmpty()){
                            $idx=abs(crc32("043:$i:$code:{$q->id}"))%$options->count();$chosen=$options[$idx];$value=[(string)$chosen->value];$score=(float)$chosen->score*(float)$q->weight;
                        }elseif(in_array($q->type,['number','rating','slider'],true)){$value=[(string)(1+(($index+$i)%5))];}
                        elseif(in_array($q->type,['text','paragraph','name'],true)){$value=['پاسخ آزمایشی برای آزمون غیرواقعی'];}
                        elseif($q->type==='consent'){$value=['1'];}
                        else {$unsupported[]=$q->id;continue;}
                        AssessmentResponse::updateOrCreate(['assessment_assignment_id'=>$assignment->id,'assessment_question_id'=>$q->id],['answer'=>$value,'awarded_score'=>$score,'answered_at'=>now()]);$sum+=($score??0);$count++;
                    }
                    $meta=(array)$assignment->metadata;$meta['synthetic']=true;$meta['demo_043']=true;$meta['unsupported_question_ids']=$unsupported;
                    $assignment->metadata=$meta;$assignment->status=$unsupported?'in_progress':'submitted';$assignment->score=$unsupported?null:$sum;$assignment->submitted_at=$unsupported?null:now();$assignment->result_label=$unsupported?'پاسخ آزمایشی ناقص':'پاسخ آزمایشی کامل';$assignment->result_payload=['synthetic'=>true,'answered'=>$count,'total'=>$questions->count(),'method'=>'demo-not-clinical'];$assignment->save();
                }
            }
            $this->line("Demo user {$user->id}: $first $last / $type / $percent%");
        }
        $this->info('0.43.0 demo fixtures seeded into native Laravel tables. Never use synthetic responses for clinical decisions.');return self::SUCCESS;
    }
}
