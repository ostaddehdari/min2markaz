<?php

namespace App\Http\Controllers;

use App\Models\AssessmentDisplayTemplate;
use App\Models\Centre;
use App\Support\AssessmentAppearance;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class AssessmentDisplayTemplateController extends Controller
{
    private function centre(Request $request): Centre
    {
        $id = $request->user()->isSuperAdmin() ? $request->integer('centre_id') : (int) $request->user()->centre_id;
        return Centre::findOrFail($id);
    }

    public function index(Request $request)
    {
        $centre = $this->centre($request);
        return response()->json(['data' => AssessmentDisplayTemplate::where('centre_id', $centre->id)
            ->orderBy('name')->get(['id', 'name', 'appearance'])]);
    }

    public function save(Request $request, ?AssessmentDisplayTemplate $template = null)
    {
        $centre = $this->centre($request);
        if ($template) abort_unless((int) $template->centre_id === (int) $centre->id, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('assessment_display_templates', 'name')
                ->where('centre_id', $centre->id)->ignore($template?->id)],
            'appearance' => 'required|array:theme,choice_layout',
            ...AssessmentAppearance::rules('appearance.theme'),
            ...AssessmentAppearance::layoutRules('appearance.choice_layout'),
        ]);
        $values = ['centre_id' => $centre->id, 'name' => $data['name'], 'appearance' => $data['appearance'],
            'created_by' => $template?->created_by ?? $request->user()->id];
        if ($template) $template->update($values);
        else $template = AssessmentDisplayTemplate::create($values);
        Audit::record('ذخیره قالب نمایشی آزمون', $request, 'info', ['template_id' => $template->id], null, 'assessment.display_template_saved');
        return response()->json(['data' => $template->only(['id', 'name', 'appearance'])]);
    }

    public function destroy(Request $request, AssessmentDisplayTemplate $template)
    {
        abort_unless((int) $template->centre_id === (int) $this->centre($request)->id, 404);
        $template->delete();
        Audit::record('حذف قالب نمایشی آزمون', $request, 'warning', ['template_id' => $template->id], null, 'assessment.display_template_deleted');
        return response()->json(['deleted' => true]);
    }

    public function background(Request $request)
    {
        $centre = $this->centre($request);
        $request->validate(['image' => 'required|image|mimes:jpeg,png,webp|max:3072']);
        $path = $request->file('image')->store('assessment-backgrounds/'.$centre->id, 'public');
        return response()->json(['url' => asset(Storage::disk('public')->url($path))]);
    }
}
