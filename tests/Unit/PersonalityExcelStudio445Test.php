<?php
namespace Tests\Unit;

use App\Services\PersonalityExcelEngine437;
use App\Services\PersonalityReportStudio445;
use App\Services\ReportFormula;
use Tests\TestCase;

class PersonalityExcelStudio445Test extends TestCase
{
    public function test_all_eight_types_generate_seventy_five_traits_and_twelve_composites(): void
    {
        $engine=new PersonalityExcelEngine437();
        $answers=array_fill_keys(range(1,75),3);
        foreach ([12,21,24,42,43,34,13,31] as $code) {
            $result=$engine->calculate($answers,$answers,$code,65);
            $this->assertCount(75,$result['traits']);
            $this->assertCount(12,$result['composites']);
            $this->assertEquals(10.0,$result['global']['self']);
            $this->assertEquals(10.0,$result['global']['people']);
        }
    }

    public function test_editor_formulas_are_parsed_by_safe_numeric_interpreter(): void
    {
        $values=['raw_answer'=>3,'corrected'=>4,'weight'=>5,'weighted_sum'=>1000,'total_weight'=>475,'divisor'=>95,
            'main_value'=>3,'secondary_value'=>4,'main_percent'=>70,'secondary_percent'=>30,'self_validation'=>3,
            'people_validation'=>5,'raw'=>4,'mirror_score'=>80,'expected_score'=>50,'difference'=>30,'mirror_raw'=>4,'expected_raw'=>3];
        foreach(PersonalityReportStudio445::formulas() as $formula) {
            $this->assertIsFloat(app(ReportFormula::class)->evaluate($formula,$values));
        }
    }

    public function test_changing_an_approved_formula_changes_calculation(): void
    {
        $engine=new PersonalityExcelEngine437();
        $answers=array_fill_keys(range(1,75),3);
        $baseline=$engine->calculate($answers,$answers,12,70);
        $custom=$engine->calculate($answers,$answers,12,70,null,['display'=>'20+20*({raw}-1)']);
        $this->assertNotEquals($baseline['traits'][0]['expected_score'],$custom['traits'][0]['expected_score']);
        $this->assertCount(75,$custom['traits']);
    }

    public function test_missing_answer_never_generates_invented_total_score(): void
    {
        $engine=new PersonalityExcelEngine437();
        $result=$engine->calculate([1=>3],[],12,70);
        $this->assertNull($result['global']['self']);
        $this->assertNull($result['global']['people']);
        $this->assertNull($result['traits'][0]['test_score']);
    }
}
