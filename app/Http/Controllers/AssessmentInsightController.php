<?php
namespace App\Http\Controllers;

use App\Models\{Appointment,AssessmentAssignment};
use App\Services\AssessmentInsightIndex;
use App\Support\CounselorPrivacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Private report view with fresh permission checks on EVERY request. */
final class AssessmentInsightController extends Controller
{
    public function staff(Request $request, AssessmentAssignment $assignment, AssessmentInsightIndex $insights)
    {
        $user = $request->user();
        abort_unless(!CounselorPrivacy::isCounselor($user)
            && ($user->hasPermission('tests.assign') || $user->hasPermission('tests.manage'))
            && ($user->isSuperAdmin() || (int)$user->centre_id === (int)$assignment->centre_id), 403);
        return $this->render($assignment, $insights, null);
    }

    public function counselor(Request $request, Appointment $appointment, AssessmentAssignment $assignment, AssessmentInsightIndex $insights)
    {
        $user = $request->user();
        abort_unless(CounselorPrivacy::isCounselor($user) && $user->hasPermission('appointments.view'), 403);
        abort_unless((int)$appointment->counselor_id === (int)$user->id
            && (int)$appointment->centre_id === (int)$user->centre_id
            && (int)$appointment->client_id === (int)$assignment->client_id
            && (int)$assignment->centre_id === (int)$user->centre_id, 404);
        abort_unless(DB::table('counselor_assessment_access')
            ->where('centre_id',$user->centre_id)->where('counselor_id',$user->id)
            ->where('assignment_id',$assignment->id)->exists(), 404);
        return $this->render($assignment, $insights, $appointment);
    }

    private function render(AssessmentAssignment $assignment, AssessmentInsightIndex $insights, ?Appointment $appointment)
    {
        $assignment->load('assessment');
        $document = $insights->document($assignment);
        return response()->view('assessments.insight', compact('assignment','document','appointment'))
            ->header('Cache-Control','private, no-store')->header('X-Robots-Tag','noindex, nofollow');
    }
}
