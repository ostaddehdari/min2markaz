<?php
use App\Services\PersonalityReportStudio448;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB, Schema};

/** 0.44.10: configure per-person profile-field selection on existing personality templates.
 * Keep all prior template versions, custom scripts and report documents unchanged.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('assessment_report_templates') || !Schema::hasTable('centres')) return;
        $oldScript=trim(file_get_contents(resource_path('personality/personality_main_0448_original.script')));
        $newScript=file_get_contents(resource_path('personality/personality_main_0448.script'));
        foreach (DB::table('centres')->pluck('id') as $centreId) {
            DB::transaction(function() use ($centreId,$oldScript,$newScript) {
                foreach (['a78e55e4-fe29-47bc-b532-db4080ccc713','5f2de3f4-504b-483f-a91c-648822dd17ca'] as $uuid) {
                    $template=DB::table('assessment_report_templates')
                        ->where('centre_id',$centreId)->where('public_id',$uuid)->lockForUpdate()->first();
                    if (!$template) continue;
                    $definition=json_decode($template->definition,true) ?: [];
                    $old=$definition;
                    $audience=$definition['audience']??[];
                    $slots=$audience['person_slots']??[];
                    if (!$slots) $slots=[['key'=>'person_1','label'=>'مراجعه‌کننده','required'=>true,'match'=>'all','filters'=>[]]];
                    foreach ($slots as &$slot) {
                        $slot['profile_fields']=array_values(array_unique(array_merge(
                            $slot['profile_fields']??[],
                            ['field_personality-type','field_type_darsad']
                        )));
                    } unset($slot);
                    $audience['person_slots']=$slots;
                    $definition['audience']=$audience;
                    // Upgrade only unedited 0.44.8 default script. A user-customized script stays intact.
                    if(trim($definition['script']??'')===$oldScript) $definition['script']=$newScript;
                    $existing=$definition['published_variables']??[];
                    $keys=array_column($existing,'key');
                    if(str_contains((string)($definition['script']??''),'emit("profile_type_code"')) {
                        foreach(PersonalityReportStudio448::publishedVariables() as $v) {
                            if(!in_array($v['key'],$keys,true)) {$existing[]=$v;$keys[]=$v['key'];}
                        }
                        $definition['published_variables']=$existing;
                    }
                    if($definition===$old) continue;
                    if(Schema::hasTable('assessment_report_template_versions')) {
                        DB::table('assessment_report_template_versions')->insertOrIgnore([
                            'template_id'=>$template->id,'revision'=>$template->revision,'definition'=>$template->definition,
                            'created_by'=>$template->created_by,'created_at'=>now(),
                        ]);
                    }
                    $revision=$template->revision+1;
                    $json=json_encode($definition,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
                    DB::table('assessment_report_templates')->where('id',$template->id)
                        ->update(['definition'=>$json,'revision'=>$revision,'updated_at'=>now()]);
                    if(Schema::hasTable('assessment_report_template_versions')) {
                        DB::table('assessment_report_template_versions')->insertOrIgnore([
                            'template_id'=>$template->id,'revision'=>$revision,'definition'=>$json,
                            'created_by'=>$template->created_by,'created_at'=>now(),
                        ]);
                    }
                }
            });
        }
    }
    public function down(): void { /* Historic snapshots and user profile fields are never deleted. */ }
};
