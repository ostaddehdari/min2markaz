<?php
namespace Tests\Feature;

use App\Models\{User,AssessmentReportTemplate,AssessmentReportDocument};
use App\Services\{ReportScript,ReportMatrix};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

class ReportStudio36Test extends TestCase
{
    use RefreshDatabase;
    protected $seed=true;
    private function manager(): User {$u=User::where('role','manager')->firstOrFail();$u->forceFill(['must_change_password'=>false,'password_changed_at'=>now()])->save();$this->withoutMiddleware(ThrottleRequests::class);return $u;}
    private function definition(): array {return ['title'=>'گزارش مرجع','page'=>['size'=>'A4','orientation'=>'portrait','margin'=>12,'font_size'=>11,'accent'=>'#187766'],'sources'=>[],'script'=>'emit("rows",tbl("reference",[])); emit("mean",tblAvg("reference","score"));','data_tables'=>[['name'=>'reference','title'=>'مرجع آزمایشی','columns'=>[['key'=>'label','title'=>'عنوان','type'=>'text','required'=>true,'unique'=>true],['key'=>'score','title'=>'نمره','type'=>'number','required'=>true]],'rows'=>[['label'=>'الف','score'=>0],['label'=>'ب','score'=>25]]]],'blocks'=>[['id'=>'data','type'=>'dataset','title'=>'جدول','dataset'=>'vars.rows','data_columns'=>[['key'=>'label','title'=>'عنوان'],['key'=>'score','title'=>'نمره']]],['id'=>'kpi','type'=>'card','title'=>'میانگین','value_path'=>'vars.mean','formula'=>'0','card_style'=>'gradient','span'=>1],['id'=>'progress','type'=>'progress','title'=>'نسبت به هدف','value_path'=>'vars.mean','target'=>25,'formula'=>'0','span'=>1]]];}
    public function test_data_script_bindings_and_progress_are_persisted_as_an_immutable_snapshot(): void {
        $u=$this->manager();$d=$this->definition();$r=$this->actingAs($u)->postJson(route('assessment-reports.generate'),['definition'=>$d,'people'=>[],'persist'=>true]);
        $r->assertOk()->assertJsonPath('snapshot.variables.mean',12.5)->assertJsonPath('snapshot.blocks.0.data_rows.0.score',0)->assertJsonPath('snapshot.blocks.2.percent',50);
        $doc=AssessmentReportDocument::firstOrFail();$before=$doc->checksum;$d['data_tables'][0]['rows'][0]['score']=100;
        $this->postJson(route('assessment-reports.store'),['definition'=>$d])->assertOk();$this->assertSame($before,$doc->fresh()->checksum);$this->assertSame(0,$doc->fresh()->snapshot['blocks'][0]['data_rows'][0]['score']);
        $this->get(route('assessment-reports.data',[$doc,'format'=>'csv']))->assertOk();
    }
    public function test_template_and_script_versions_are_retained_and_stale_writes_are_rejected(): void {
        $u=$this->manager();$this->actingAs($u)->postJson(route('assessment-reports.store'),['definition'=>$this->definition()])->assertOk()->assertJsonPath('revision',1);$template=AssessmentReportTemplate::firstOrFail();
        $this->putJson(route('assessment-reports.update',$template),['definition'=>$this->definition(),'revision'=>1])->assertOk()->assertJsonPath('revision',2);
        $this->getJson(route('assessment-reports.history',$template))->assertOk()->assertJsonCount(2,'versions');
        $this->putJson(route('assessment-reports.update',$template),['definition'=>$this->definition(),'revision'=>1])->assertStatus(409);
        $r=$this->postJson(route('report-scripts.store'),['title'=>'توابع','code'=>'function double(x) { return x*2; }'])->assertOk();$id=$r->json('script.public_id');
        $this->putJson('/assessment-reports/scripts/'.$id,['title'=>'توابع','code'=>'function double(x) { return x*3; }','revision'=>1])->assertOk();
        $this->getJson('/assessment-reports/scripts/'.$id.'?revision=1')->assertOk()->assertJsonPath('script.code','function double(x) { return x*2; }')->assertJsonCount(2,'versions');
        $counselor=User::where('role','counselor')->firstOrFail();$this->actingAs($counselor)->getJson('/assessment-reports/scripts/'.$id)->assertForbidden();
    }
    public function test_json_import_validation_accepts_a_complete_report_and_rejects_unknown_tables(): void {
        $u=$this->manager();$definition=$this->definition();
        $this->actingAs($u)->postJson(route('assessment-reports.validate-import'),['definition'=>$definition])
            ->assertOk()->assertJsonPath('definition.data_tables.0.name','reference');
        $definition['script']='emit("wrong",tbl("unknown_table",[]));';
        $this->postJson(route('assessment-reports.validate-import'),['definition'=>$definition])->assertUnprocessable();
        $this->assertDatabaseCount('assessment_report_templates',0);
    }
    public function test_incomplete_prerequisites_allow_preview_and_block_final_persistence(): void {
        $u=$this->manager();$d=$this->definition();$d['requirements']=['min_people'=>2,'block_persist'=>true];$this->actingAs($u)->postJson(route('assessment-reports.generate'),['definition'=>$d,'people'=>[],'persist'=>false])->assertOk()->assertJsonPath('snapshot.readiness.ready',false);
        $this->postJson(route('assessment-reports.generate'),['definition'=>$d,'people'=>[],'persist'=>true])->assertUnprocessable();
    }
    public function test_invalid_table_values_unregistered_sources_and_invalid_inputs_are_rejected(): void {
        $u=$this->manager();$d=$this->definition();$d['data_tables'][0]['rows'][1]['label']='الف';$this->actingAs($u)->postJson(route('assessment-reports.store'),['definition'=>$d])->assertUnprocessable();
        $d=$this->definition();$d['script']='emit("data",tbl("users",[]));';$this->postJson(route('assessment-reports.generate'),['definition'=>$d,'people'=>[]])->assertUnprocessable();
        $d=$this->definition();$d['inputs']=[['key'=>'rating','label'=>'امتیاز','type'=>'rating','min'=>0,'max'=>5]];$this->postJson(route('assessment-reports.generate'),['definition'=>$d,'people'=>[],'inputs'=>['rating'=>6]])->assertUnprocessable();
    }
    public function test_matrix_totals_aggregate_source_values_instead_of_averages_of_averages(): void {
        $m=(new ReportMatrix)->build(['matrix_row'=>'person','matrix_column'=>'test','matrix_value'=>'score','aggregate'=>'avg','totals'=>true],[['person'=>'A','test'=>'one','score'=>20],['person'=>'A','test'=>'one','score'=>30],['person'=>'B','test'=>'one','score'=>90]]);
        $this->assertEqualsWithDelta(140/3,end($m['rows'])['total'],0.000001);
    }
    public function test_script_functions_reduce_grouping_pivot_and_statistics(): void {
        $script=new ReportScript;$r=$script->run('let rows=[{id:"a",field:"x",value:2},{id:"a",field:"y",value:3}]; emit("pivot",tblPivot(rows,"id","field","value")); emit("sum",[1,2,3].reduce((total,item)=>total+item,0)); emit("correlation",correlation([1,2,3],[2,4,6])); emit("days",dateDiff("2026-01-01","2026-01-31"));');
        $this->assertSame(6.0,$r['variables']['sum']);$this->assertEquals(1,$r['variables']['correlation']);$this->assertSame(30,$r['variables']['days']);$this->assertEquals(3,$r['variables']['pivot'][0]['y']);
    }
}
