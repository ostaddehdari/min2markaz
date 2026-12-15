<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ProfileField;
use App\Models\ProfileValue;
use App\Models\AssessmentAssignment;
use App\Models\AssessmentReportTemplate;
use App\Services\PersonalityReportStudio448;
use App\Services\PersonalityExcelEngine437;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PersonalityReports437Controller extends Controller
{
    public function saveProfile(Request $request, Client $client)
    {
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin() || $actor->hasPermission('tests.manage') || $actor->hasPermission('appointments.manage'), 403);
        abort_unless($actor->isSuperAdmin() || (int) $client->centre_id === (int) $actor->centre_id, 403);

        $v = $request->validate([
            'type' => 'required|in:12,21,24,42,43,34,13,31',
            'percent' => 'required|integer|between:0,100',
            'format' => 'required|in:short,detailed',
        ]);

        DB::transaction(function () use ($client, $v) {
            // Self-heal older installations where the profile-field seed/migration was absent.
            // The corresponding migration also registers these fields at deployment time.
            $definitions = [
                'field_personality-type' => [
                    'label' => 'تیپ شخصیتی (اول و دوم)',
                    'field_type' => 'select',
                    'options' => array_map(fn ($value) => ['label' => (string) $value, 'value' => (string) $value],
                        ['12', '21', '24', '42', '43', '34', '13', '31']),
                ],
                'field_type_darsad' => [
                    'label' => 'درصد تیپ اول',
                    'field_type' => 'number',
                ],
            ];

            foreach (['field_personality-type' => $v['type'], 'field_type_darsad' => $v['percent']] as $key => $value) {
                $definition = $definitions[$key];
                $field = ProfileField::firstOrCreate(
                    ['role' => 'client', 'key' => $key],
                    [
                        ...$definition,
                        'is_required' => false,
                        'is_active' => true,
                        'sort_order' => (int) ProfileField::where('role', 'client')->max('sort_order') + 10,
                    ]
                );

                ProfileValue::updateOrCreate(
                    ['user_id' => $client->user_id, 'profile_field_id' => $field->id],
                    ['value' => (string) $value]
                );
            }

            // Backward compatibility for the older 0.43 personality view, which
            // reads the same values from User.metadata instead of profile_values.
            $user = $client->user()->lockForUpdate()->firstOrFail();
            $metadata = $user->metadata ?? [];
            $metadata['field_personality-type'] = (string) $v['type'];
            $metadata['field_type_darsad'] = (int) $v['percent'];
            $metadata['personality_type_first'] = (int) substr($v['type'], 0, 1);
            $metadata['personality_type_second'] = (int) substr($v['type'], 1, 1);
            $user->metadata = $metadata;
            $user->save();
        });

        return redirect()->route($v['format'] === 'short' ? 'personality437.short' : 'personality437.detailed', $client)
            ->with('success', 'تیپ و درصد در پرونده مراجعه‌کننده ذخیره شد.');
    }

    public function show(Request $request, Client $client, PersonalityExcelEngine437 $engine, string $format = 'short')
    {
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin() || $actor->hasPermission('tests.manage') || $actor->hasPermission('appointments.view'), 403);
        abort_unless($actor->isSuperAdmin() || (int) $client->centre_id === (int) $actor->centre_id, 403);

        $profile = DB::table('profile_values as pv')
            ->join('profile_fields as pf', 'pf.id', '=', 'pv.profile_field_id')
            ->where('pv.user_id', $client->user_id)
            ->where('pf.role', 'client')
            ->whereIn('pf.key', ['field_personality-type', 'field_type_darsad'])
            ->pluck('pv.value', 'pf.key');
        $metadata = $client->user?->metadata ?? [];

        $savedType = $profile['field_personality-type'] ?? $metadata['field_personality-type'] ?? '';
        $savedPercent = $profile['field_type_darsad'] ?? $metadata['field_type_darsad'] ?? null;
        $type = (string) $request->query('type', $savedType);
        $percent = $request->query('percent', $savedPercent);

        if (!preg_match('/^(12|21|24|42|43|34|13|31)$/', $type)
            || !is_numeric($percent) || (float) $percent < 0 || (float) $percent > 100) {
            return response()->view('assessment-reports.personality-input-437', compact('client', 'type', 'percent', 'format'))
                ->header('Cache-Control', 'private, no-store');
        }

        // The legacy /personality-reports URLs now render the same editable Studio
        // calculation and 2-table design as the current assessment report templates.
        $id = $format === 'detailed'
            ? '5f2de3f4-504b-483f-a91c-648822dd17ca'
            : 'a78e55e4-fe29-47bc-b532-db4080ccc713';
        $template = AssessmentReportTemplate::where('centre_id', $client->centre_id)->where('public_id', $id)->first();
        if ($template && ($template->definition['personality_engine']['studio'] ?? null) === '0.44.8') {
            $assignments=[];
            foreach (['GF-PERSONALITY-SELF','GF-PERSONALITY-OTHERS'] as $code) {
                $attempt=AssessmentAssignment::where('centre_id',$client->centre_id)
                    ->where('client_id',$client->id)->where('status','submitted')
                    ->whereHas('assessment', fn($q)=>$q->where('code',$code))
                    ->orderByDesc('submitted_at')->orderByDesc('id')->first();
                if ($attempt) $assignments[]=$attempt->public_id;
            }
            if (count($assignments)===2) {
                try {
                    $snapshot=app(PersonalityReportStudio448::class)->build(
                        $template->definition,
                        [['client_id'=>$client->id,'variable_key'=>'person_1','assignments'=>$assignments]],
                        (int)$client->centre_id
                    );
                    return response()->view('assessment-reports.personality-studio-direct-0450',
                        compact('snapshot','client','type','percent','format'))
                        ->header('Cache-Control','private, no-store');
                } catch (\Illuminate\Validation\ValidationException $e) {
                    // Do not silently return a blank score. Show the diagnosable error.
                    $studioError=implode('، ',array_merge(...array_values($e->errors())));
                }
            } else $studioError='برای اجرای گزارش، دو آزمون من و مردم باید هر دو ثبت نهایی شده باشند.';
        } else $studioError='قالب جدید گزارش‌ساز هنوز برای این مرکز ثبت نشده است؛ گزارش قدیمی نمایش داده می‌شود.';
        $result = $engine->run($client, (int)$type, (int)$percent);
        $answerDiagnostics=[];
        foreach(['GF-PERSONALITY-SELF'=>'من','GF-PERSONALITY-OTHERS'=>'مردم'] as $code=>$label) {
            $attempt=AssessmentAssignment::where('centre_id',$client->centre_id)->where('client_id',$client->id)
                ->where('status','submitted')->whereHas('assessment',fn($q)=>$q->where('code',$code))
                ->orderByDesc('submitted_at')->orderByDesc('id')->first();
            if ($attempt) $answerDiagnostics[$label]=app(\App\Services\PersonalityAnswerResolver::class)->extract($attempt)['diagnostics'];
        }
        $view = $format === 'detailed' ? 'assessment-reports.personality-detailed-437' : 'assessment-reports.personality-short-437';
        return response()->view($view, compact('result','client','studioError','answerDiagnostics'))
            ->header('Cache-Control','private, no-store');
    }
}
