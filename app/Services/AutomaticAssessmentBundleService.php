<?php
namespace App\Services;

use App\Models\{Appointment,Assessment,AssessmentBundle,Client};
use Illuminate\Support\Facades\DB;

/** Opt-in per-topic assignment. Repeated bookings/retries cannot duplicate the enrolment. */
final class AutomaticAssessmentBundleService
{
    public function run(int $appointmentId,?int $secondClientId=null): void
    {
        $appointment=Appointment::find($appointmentId);
        if(!$appointment || $appointment->status==='cancelled')return;
        $rule=DB::table('topic_assessment_delivery_rules')->where('centre_id',$appointment->centre_id)
            ->where('topic_id',$appointment->topic_id)->where('auto_assign',true)->first();
        if(!$rule)return;
        $bundle=$rule->assessment_bundle_id ? AssessmentBundle::where('centre_id',$appointment->centre_id)
            ->where('is_active',true)->find($rule->assessment_bundle_id) : null;
        $assessment=$rule->assessment_id ? Assessment::where('centre_id',$appointment->centre_id)
            ->where('status','published')->whereNotNull('current_version_id')->find($rule->assessment_id) : null;
        if(!$bundle && !$assessment)return;
        $participants=[$appointment->client_id];
        if($rule->include_second_client){
            $partner=$secondClientId?:DB::table('marriage_appointment_participants')->where('appointment_id',$appointment->id)->value('bride_client_id');
            if($partner)$participants[]=$partner;
        }
        foreach(array_unique(array_map('intval',$participants)) as $id){
            $client=Client::where('centre_id',$appointment->centre_id)->whereNull('merged_into_id')->find($id);
            if(!$client)continue;
            try{
                $meta=['assigned_by'=>$appointment->created_by,'appointment_id'=>$appointment->id,
                    'delivery_mode'=>$rule->delivery_mode,'channel'=>'appointment'];
                if($bundle) app(AssessmentBundleService::class)->grant($bundle,$client,'appointment','appointment:'.$appointment->id.':client:'.$client->id,
                    null,$meta);
                else app(AssessmentPortalService::class)->grant($client->centre,$client,$assessment,
                    'appointment:'.$appointment->id.':client:'.$client->id.':test:'.$assessment->id,null,$meta,'appointment');
            }catch(\Throwable $e){report($e);}
        }
    }
}
