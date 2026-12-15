<?php
namespace App\Services;

use App\Models\{AssessmentAssignment,AssessmentDelivery,AssessmentReportDocument};

/** Read-only index: never generates reports or changes assessment states. */
final class AssessmentInsightIndex
{
    public function forAssignment(AssessmentAssignment $assignment): array
    {
        $delivery = AssessmentDelivery::query()
            ->where('centre_id', $assignment->centre_id)
            ->where('client_id', $assignment->client_id)
            ->where(function ($query) use ($assignment) {
                $query->where('assignment_id', $assignment->id);
                if ($assignment->bundle_enrollment_id) $query->orWhere('enrollment_id', $assignment->bundle_enrollment_id);
            })->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', ['ready'])->latest('id')->first();
        $ready = $delivery && $delivery->status === 'ready' && $delivery->document_id
            && AssessmentReportDocument::query()->whereKey($delivery->document_id)
                ->where('centre_id', $assignment->centre_id)->exists();
        return [
            'status' => $assignment->status,
            'submitted' => $assignment->status === 'submitted',
            'scored' => $assignment->score !== null,
            'report_ready' => (bool)$ready,
            'report_status' => $ready ? 'ready' : ($delivery?->status ?: 'not_configured'),
        ];
    }

    public function document(AssessmentAssignment $assignment): ?AssessmentReportDocument
    {
        $row = AssessmentDelivery::query()->where('centre_id', $assignment->centre_id)
            ->where('client_id', $assignment->client_id)
            ->where('status','ready')->whereNotNull('document_id')
            ->where(function($query) use ($assignment) {
                $query->where('assignment_id', $assignment->id);
                if($assignment->bundle_enrollment_id) $query->orWhere('enrollment_id', $assignment->bundle_enrollment_id);
            })->latest('id')->first();
        return $row?->document_id ? AssessmentReportDocument::whereKey($row->document_id)
            ->where('centre_id',$assignment->centre_id)->first() : null;
    }
}
