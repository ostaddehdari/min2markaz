<?php
namespace Tests\Unit;

use App\Models\{Assessment,AssessmentAssignment,AssessmentQuestion,AssessmentQuestionOption,AssessmentResponse,AssessmentSection,AssessmentVersion};
use App\Services\PersonalityAnswerResolver;
use Tests\TestCase;

class PersonalityAnswerResolver04411Test extends TestCase
{
    private function fixture(bool $extraLayout, bool $invalidSecond=false, bool $extraText=false): AssessmentAssignment
    {
        $questions=[];$responses=[];
        foreach(range(1,75) as $i) {
            $q=new AssessmentQuestion(['prompt'=>'سؤال '.$i,'type'=>'single_choice','sort_order'=>$i*10,
                'settings'=>['gravity_field_id'=>$i]]);
            $q->id=$i;
            $opts=[];
            foreach(range(1,5) as $j){
                $o=new AssessmentQuestionOption(['label'=>'گزینه '.$j,'value'=>(string)$j,'score'=>$j,'sort_order'=>$j]);$o->id=$j+($i*10);$opts[]=$o;
            }
            $q->setRelation('options',collect($opts));$questions[]=$q;
            $r=new AssessmentResponse(['answer'=>[$invalidSecond&&$i===2?'متن غیرعددی':'3']]);
            $r->assessment_question_id=$i;$r->setRelation('question',$q);$responses[]=$r;
        }
        if($extraLayout||$extraText) {
            $q=new AssessmentQuestion(['prompt'=>'توضیحات اضافی','type'=>$extraLayout?'content':'text','sort_order'=>15,'settings'=>[]]);
            $q->id=760;$q->setRelation('options',collect());$questions[]=$q;
        }
        $section=new AssessmentSection(['sort_order'=>1]);$section->setRelation('questions',collect($questions));
        $version=new AssessmentVersion();$version->setRelation('sections',collect([$section]));
        $assignment=new AssessmentAssignment(['source'=>'demo_043','metadata'=>['synthetic'=>true]]);
        $assignment->setRelation('version',$version);
        $assignment->setRelation('responses',collect($responses));
        $assignment->setRelation('assessment',new Assessment(['code'=>'GF-PERSONALITY-OTHERS']));
        return $assignment;
    }

    public function test_imported_75_question_ids_ignore_extra_layout_field():void
    {
        $result=app(PersonalityAnswerResolver::class)->extract($this->fixture(true));
        $this->assertSame(76,$result['diagnostics']['version_fields']);
        $this->assertSame(75,$result['diagnostics']['defined_questions']);
        $this->assertSame(75,$result['diagnostics']['recognized_answers']);
        $this->assertSame([],$result['diagnostics']['missing_questions']);
        $this->assertSame('gravity_field_id',$result['diagnostics']['mapping_mode']);
    }

    public function test_extra_text_field_does_not_shift_all_imported_question_ids():void
    {
        $result=app(PersonalityAnswerResolver::class)->extract($this->fixture(false,false,true));
        $this->assertSame(75,$result['diagnostics']['defined_questions']);
        $this->assertSame(75,$result['diagnostics']['recognized_answers']);
    }

    public function test_non_numeric_question_two_is_reported_without_imagining_a_score():void
    {
        $result=app(PersonalityAnswerResolver::class)->extract($this->fixture(false,true));
        $this->assertSame(74,$result['diagnostics']['recognized_answers']);
        $this->assertSame([2],$result['diagnostics']['missing_questions']);
        $this->assertSame([2],$result['diagnostics']['unrecognized_questions']);
    }
}
