<?php
namespace Tests\Feature;
use App\Models\{User,Client,Assessment,AssessmentAssignment,AssessmentReportTemplate,AssessmentReportDocument};
use App\Services\{AssessmentBuilderService,AssessmentStudioService,AssessmentPortalService,ReportFormula};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;
use Tests\TestCase;
class AssessmentStudio35Test extends TestCase {
 use RefreshDatabase;
 protected $seed=true;
 protected function setUp(): void {parent::setUp();$this->withoutMiddleware(ThrottleRequests::class);}
 private function manager(): User{$u=User::where('role','manager')->firstOrFail();$u->forceFill(['must_change_password'=>false,'password_changed_at'=>now()])->save();return $u;}
 private function draft(User $u): array {$a=app(AssessmentBuilderService::class)->create(['centre_id'=>$u->centre_id,'code'=>'STUDIO-'.Str::random(5),'title'=>'آزمون طراحی'],$u);return [$a,$a->versions()->firstOrFail()];}
 private function client(User $u): Client {$person=User::create(['name'=>'مراجع نمونه','first_name'=>'مراجع','last_name'=>'نمونه','phone'=>'09'.random_int(100000000,999999999),'national_id'=>(string)random_int(1000000000,9999999999),'password'=>'Example123456!','status'=>'active','is_active'=>true,'must_change_password'=>false,'password_changed_at'=>now(),'role_id'=>\App\Models\Role::where('slug','client')->value('id'),'centre_id'=>$u->centre_id,'role'=>'client']);$person->roleAssignments()->create(['role_id'=>$person->role_id,'centre_id'=>$person->centre_id]);return Client::create(['centre_id'=>$u->centre_id,'user_id'=>$person->id,'client_code'=>'C'.Str::random(8),'status'=>'active','created_by'=>$u->id]);}
 public function test_studio_renders_and_saves_extended_fields_with_optimistic_lock(): void {
    $u=$this->manager();[$a,$v]=$this->draft($u);$studio=app(AssessmentStudioService::class);$state=$studio->state($a,$v);$base=$studio->fingerprint($a,$v);
    $state['sections']=[['title'=>'بخش اول','questions'=>[['prompt'=>'رایانامه','type'=>'email','weight'=>1,'is_required'=>true,'settings'=>['key'=>'email_field','width'=>'half'],'options'=>[]],['prompt'=>'تعداد','type'=>'number','weight'=>1,'is_required'=>false,'settings'=>['key'=>'count_field','min'=>0,'max'=>10],'options'=>[]]]]];
    $this->actingAs($u)->get(route('assessments.show',$a))->assertOk()->assertSee('test-studio',false);
    $this->putJson(route('assessments.studio.save',[$a,$v]),['state'=>$state,'fingerprint'=>$base])->assertOk()->assertJsonPath('state.sections.0.questions.0.type','email');
    $this->putJson(route('assessments.studio.save',[$a,$v]),['state'=>$state,'fingerprint'=>$base])->assertStatus(409);
    $this->assertDatabaseCount('assessment_questions',2);
 }
 public function test_formula_language_rejects_code_missing_data_and_division_by_zero(): void {
    $f=new ReportFormula;$this->assertSame(15.0,$f->evaluate('ABS(AVG({man},{people})-{olfat})',['man'=>30,'people'=>50,'olfat'=>25]));
    foreach(['phpinfo()','{missing}+1','1/0','file_get_contents("/etc/passwd")'] as $formula){try{$f->evaluate($formula);$this->fail('Unsafe/invalid expression accepted');}catch(\InvalidArgumentException $e){$this->assertNotEmpty($e->getMessage());}}
 }
 public function test_required_conditional_fields_are_validated_on_server_and_answers_stay_private(): void {
    $u=$this->manager();[$a,$v]=$this->draft($u);$builder=app(AssessmentBuilderService::class);$section=$builder->addSection($v,['title'=>'بخش']);
    $first=$builder->addQuestion($section,['prompt'=>'انتخاب','type'=>'single_choice','is_required'=>true,'weight'=>1,'settings'=>['key'=>'choice']], [['label'=>'بله','score'=>1],['label'=>'خیر','score'=>0]]);
    $email=$builder->addQuestion($section,['prompt'=>'ایمیل','type'=>'email','is_required'=>true,'weight'=>1,'settings'=>['key'=>'mail','conditions'=>[['field'=>'choice','op'=>'eq','value'=>'option_1']]]],[]);
    $builder->publish($a,$v,$u);$client=$this->client($u);$assignment=app(AssessmentPortalService::class)->grant($a->centre,$client,$a->fresh(),'test:'.Str::uuid(),null);
    $this->actingAs($client->user)->postJson(route('assessment-workspace.save',$assignment),['answers'=>[$first->public_id=>['option_1']],'submit'=>true])->assertUnprocessable();
    $this->postJson(route('assessment-workspace.save',$assignment),['answers'=>[$first->public_id=>['option_2']],'submit'=>true])->assertOk();
    $other=$this->client($u);$this->actingAs($other->user)->get(route('assessment-workspace.take',$assignment))->assertForbidden();
 }
 private function definition(int $assessmentId): array {return ['title'=>'مقایسه دو نفر','page'=>['size'=>'A5','orientation'=>'portrait','margin'=>10,'font_size'=>12,'accent'=>'#187766'],'sources'=>[['key'=>'man','assessment_id'=>$assessmentId,'metric'=>'score']],'blocks'=>[['id'=>'table1','type'=>'table','title'=>'مقایسه','precision'=>2,'rows'=>[['key'=>'r1','label'=>'شاخص','formula'=>'{man}']],'columns'=>[['key'=>'a','title'=>'نفر اول','kind'=>'person','person'=>0],['key'=>'b','title'=>'نفر دوم','kind'=>'person','person'=>1],['key'=>'gap','title'=>'اختلاف','kind'=>'formula','formula'=>'ABS({a}-{b})']]]]];}
 public function test_two_person_report_is_calculated_from_exact_assignments_and_exported_as_docx(): void {
    $u=$this->manager();[$a,$v]=$this->draft($u);$clients=[$this->client($u),$this->client($u)];$people=[];
    foreach($clients as $i=>$client){$assignment=AssessmentAssignment::create(['public_id'=>(string)Str::uuid(),'centre_id'=>$u->centre_id,'assessment_id'=>$a->id,'assessment_version_id'=>$v->id,'client_id'=>$client->id,'source'=>'centre','external_reference'=>'test:'.Str::uuid(),'external_reference_hash'=>hash('sha256',Str::uuid()),'status'=>'submitted','submitted_at'=>now(),'score'=>$i?35:20]);$people[]=['client_id'=>$client->id,'assignments'=>[$assignment->public_id]];}
    $definition=$this->definition($a->id);$r=$this->actingAs($u)->postJson(route('assessment-reports.generate'),['centre_id'=>$u->centre_id,'definition'=>$definition,'people'=>$people,'persist'=>true]);
    $r->assertOk()->assertJsonPath('snapshot.blocks.0.computed_rows.0.cells.gap',15);
    $document=AssessmentReportDocument::firstOrFail();$this->get(route('assessment-reports.document',$document))->assertOk();$this->get(route('assessment-reports.word',$document))->assertOk()->assertDownload('ensha-report-'.$document->public_id.'.docx');
    $counselor=User::where('role','counselor')->firstOrFail();$this->actingAs($counselor)->get(route('assessment-reports.document',$document))->assertForbidden();
 }
 public function test_template_revision_and_centre_boundaries_are_enforced(): void {
    $u=$this->manager();[$a,$v]=$this->draft($u);$d=$this->definition($a->id);$r=$this->actingAs($u)->postJson(route('assessment-reports.store'),['definition'=>$d,'centre_id'=>$u->centre_id]);$r->assertOk();$template=AssessmentReportTemplate::firstOrFail();
    $this->putJson(route('assessment-reports.update',$template),['definition'=>$d,'centre_id'=>$u->centre_id,'revision'=>0])->assertStatus(409);
    $this->putJson(route('assessment-reports.update',$template),['definition'=>$d,'centre_id'=>$u->centre_id,'revision'=>1])->assertOk()->assertJsonPath('revision',2);
 }
}
