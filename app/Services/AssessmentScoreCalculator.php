<?php
namespace App\Services;

/** Numeric scoring only. The author supplies every clinical interpretation rule. */
class AssessmentScoreCalculator
{
    public function calculate(array $options, array $answers, string $type, float $weight, bool $reverse = false): float
    {
        if (!in_array($type,AssessmentFieldCatalog::choices(),true)) return 0.0;
        $scores = array_column($options,'score');
        if (!$scores) return 0.0;
        $minimum = min($scores); $maximum = max($scores); $points = 0.0;
        foreach ($options as $option) {
            if (!in_array((string)$option['value'],array_map('strval',$answers),true)) continue;
            $score=(float)$option['score'];
            if ($reverse && in_array($type,['single_choice','scale'],true)) $score = $minimum + $maximum - $score;
            $points += $score;
        }
        return round($points * $weight, 2);
    }
}
