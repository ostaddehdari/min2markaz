<?php

namespace App\Http\Controllers;

use App\Models\Assessment;
use App\Models\AssessmentQuestion;
use App\Models\AssessmentSection;
use App\Models\AssessmentVersion;
use App\Models\Centre;
use App\Services\AssessmentBuilderService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AssessmentController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizePermission($request, 'tests.manage');
        $sort = in_array($request->input('sort'), ['title', 'code', 'status', 'updated_at'], true) ? $request->input('sort') : 'updated_at';
        $direction = $request->input('direction') === 'asc' ? 'asc' : 'desc';
        $assessments = Assessment::visibleTo($request->user())
            ->with(['centre', 'currentVersion'])->withCount(['versions', 'assignments'])
            ->when($request->filled('centre_id') && $request->user()->isSuperAdmin(),fn($q)=>$q->where('centre_id',$request->integer('centre_id')))
            ->when($request->filled('category_id'),fn($q)=>$q->whereIn('category_id',app(\App\Services\AssessmentCategories::class)->descendants((int)($request->user()->isSuperAdmin()?($request->integer('centre_id')?:$request->user()->centre_id):$request->user()->centre_id),$request->integer('category_id'))))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('q'), fn ($query) => $query->where(fn ($nested) => $nested
                ->where('title', 'like', '%'.$request->string('q').'%')
                ->orWhere('code', 'like', '%'.$request->string('q').'%')))
            ->orderBy($sort, $direction)->orderBy('id', 'desc')->paginate(25)->withQueryString();
        $centres = $request->user()->isSuperAdmin() ? Centre::where('is_active', true)->orderBy('name')->get() : collect();

        $reports=\App\Models\AssessmentReportTemplate::query()->when(!$request->user()->isSuperAdmin(),fn($q)=>$q->where('centre_id',$request->user()->centre_id))->orderBy('title')->get();return view('assessments.index', compact('assessments', 'centres','reports'));
    }

    public function destroy(Request $request, Assessment $assessment): RedirectResponse
    {
        $this->authorizeAssessment($request, $assessment, 'tests.manage');
        DB::transaction(function () use ($assessment) {
            $locked = Assessment::whereKey($assessment->id)->lockForUpdate()->firstOrFail();
            if ($locked->assignments()->exists()) {
                throw ValidationException::withMessages(['assessment' => 'برای این آزمون سابقهٔ تخصیص یا تست وجود دارد و حذف آن مجاز نیست.']);
            }
            foreach (['assessment_bundle_items', 'topic_assessment_offerings', 'topic_assessment_delivery_rules'] as $table) {
                if (\Illuminate\Support\Facades\Schema::hasTable($table) && \Illuminate\Support\Facades\Schema::hasColumn($table, 'assessment_id')) {
                    if (DB::table($table)->where('assessment_id', $locked->id)->exists()) {
                        throw ValidationException::withMessages(['assessment' => 'این آزمون در بسته یا قانون موضوع استفاده شده است؛ ابتدا آن اتصال را بردارید.']);
                    }
                }
            }
            $locked->delete();
        });
        Audit::record('حذف آزمون بدون سابقه', $request, 'warning', ['assessment_id' => $assessment->id], $assessment, 'assessment.deleted');
        return redirect()->route('assessments.index', $request->only('centre_id'))->with('success', 'آزمون بدون سابقه حذف شد.');
    }

    public function importGravity(Request $request, \App\Services\GravityAssessmentImportService $importer): RedirectResponse
    {
        $this->authorizePermission($request, 'tests.manage');
        $centreId = $request->user()->isSuperAdmin() ? $request->validate(['centre_id'=>'required|integer|exists:centres,id'])['centre_id'] : $request->user()->centre_id;
        $centre = Centre::findOrFail($centreId);
        $forms = $importer->import($centre, $request->user());
        Audit::record('ورود سه آزمون گراویتی‌فرم', $request, 'info', ['count'=>count($forms), 'centre_id'=>$centre->id], $centre, 'assessment.gravity_imported');
        return redirect()->route('assessments.index')->with('success', 'سه آزمون وارد شدند؛ آزمون‌های موجود دوباره ساخته نمی‌شوند. کلید نمره‌گذاری را پیش از انتشار تأیید کنید.');
    }

    public function store(Request $request, AssessmentBuilderService $builder): RedirectResponse
    {
        $this->authorizePermission($request, 'tests.manage');
        $centreId = $request->user()->isSuperAdmin() ? $request->input('centre_id') : $request->user()->centre_id;
        $data = $request->validate([
            'centre_id' => [$request->user()->isSuperAdmin() ? 'required' : 'nullable', 'integer', 'exists:centres,id'],
            'code' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('assessments')->where(fn ($query) => $query->where('centre_id', $centreId))],
            'title' => 'required|string|max:200',
            'category' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:5000',
        ]);
        $data['centre_id'] = (int) $centreId;
        $assessment = $builder->create($data, $request->user());
        Audit::record('ایجاد آزمون و نسخه پیش‌نویس', $request, 'info', ['assessment_id' => $assessment->id, 'version' => 1], $assessment, 'assessment.created');

        return redirect()->route('assessments.show', $assessment)->with('success', 'آزمون و نسخه پیش‌نویس اول ساخته شد.');
    }

    public function show(Request $request, Assessment $assessment): View
    {
        $this->authorizeAssessment($request, $assessment, 'tests.manage');
        $assessment->load(['centre', 'versions' => fn ($query) => $query->orderByDesc('version_number')]);
        $selectedVersionId = (int) ($request->input('version') ?: ($assessment->versions->firstWhere('status', 'draft')?->id ?: $assessment->current_version_id));
        $version = $assessment->versions->firstWhere('id', $selectedVersionId) ?: $assessment->versions->first();
        $version?->load('sections.questions.options', 'publisher');

        
        $studio = $version ? app(\App\Services\AssessmentStudioService::class)->state($assessment,$version) : null;
        $fingerprint = $version ? app(\App\Services\AssessmentStudioService::class)->fingerprint($assessment,$version) : '';
        return view('assessments.show', compact('assessment', 'version','studio','fingerprint'));
    }

    public function updateVersion(Request $request, Assessment $assessment, AssessmentVersion $version, AssessmentBuilderService $builder): RedirectResponse
    {
        $this->authorizeVersion($request, $assessment, $version, 'tests.manage');
        $data = $request->validate([
            'title' => 'required|string|max:200', 'category' => 'nullable|string|max:100', 'description' => 'nullable|string|max:5000',
            'instructions' => 'nullable|string|max:10000', 'estimated_minutes' => 'nullable|integer|min:1|max:1440',
            'scoring_method' => ['required', Rule::in(['sum', 'weighted', 'manual'])],
            'interpretation_rules_text' => 'nullable|string|max:10000',
        ]);
        $data['interpretation_rules'] = $this->parseInterpretations($data['interpretation_rules_text'] ?? null);
        $builder->updateDraft($assessment, $version, $data, $request->user());
        Audit::record('ویرایش پیش‌نویس آزمون', $request, 'info', ['version' => $version->version_number], $assessment, 'assessment.draft_updated');

        return back()->with('success', 'تنظیمات پیش‌نویس ذخیره شد.');
    }

    public function storeSection(Request $request, Assessment $assessment, AssessmentVersion $version, AssessmentBuilderService $builder): RedirectResponse
    {
        $this->authorizeVersion($request, $assessment, $version, 'tests.manage');
        $data = $request->validate(['title' => 'required|string|max:200', 'instructions' => 'nullable|string|max:3000', 'sort_order' => 'nullable|integer|min:0|max:100000']);
        $builder->addSection($version, $data);

        return back()->with('success', 'بخش جدید به پیش‌نویس افزوده شد.');
    }

    public function reorderQuestions(Request $request, Assessment $assessment, AssessmentVersion $version, AssessmentSection $section, AssessmentBuilderService $builder)
    {
        $this->authorizeSection($request, $assessment, $version, $section, 'tests.manage');
        $builder->assertDraft($version);
        $data = $request->validate(['ids'=>'required|array|max:500', 'ids.*'=>'required|integer|distinct']);
        \Illuminate\Support\Facades\DB::transaction(function () use ($section, $version, $builder, $data) {
            $lockedVersion = AssessmentVersion::whereKey($version->id)->lockForUpdate()->firstOrFail(); $builder->assertDraft($lockedVersion);
            $actual = $section->questions()->lockForUpdate()->pluck('id')->sort()->values()->all();
            $requested = collect($data['ids'])->map(fn($id)=>(int)$id)->sort()->values()->all();
            abort_unless($actual === $requested, 422, 'فهرست سؤال‌ها تغییر کرده است؛ صفحه را تازه کنید.');
            foreach ($data['ids'] as $position=>$id) $section->questions()->whereKey($id)->update(['sort_order'=>($position+1)*10]);
        });
        return response()->json(['message'=>'ترتیب سؤال‌ها ذخیره شد.']);
    }

    public function destroySection(Request $request, Assessment $assessment, AssessmentVersion $version, AssessmentSection $section, AssessmentBuilderService $builder): RedirectResponse
    {
        $this->authorizeSection($request, $assessment, $version, $section, 'tests.manage');
        $builder->deleteSection($section);

        return back()->with('success', 'بخش و سؤال‌های داخل آن حذف شدند.');
    }

    public function storeQuestion(Request $request, Assessment $assessment, AssessmentVersion $version, AssessmentSection $section, AssessmentBuilderService $builder): RedirectResponse
    {
        $this->authorizeSection($request, $assessment, $version, $section, 'tests.manage');
        [$data, $options] = $this->questionData($request);
        $builder->addQuestion($section, $data, $options);

        return back()->with('success', 'سؤال جدید ثبت شد.');
    }

    public function updateQuestion(Request $request, Assessment $assessment, AssessmentVersion $version, AssessmentQuestion $question, AssessmentBuilderService $builder): RedirectResponse
    {
        $this->authorizeQuestion($request, $assessment, $version, $question, 'tests.manage');
        [$data, $options] = $this->questionData($request, true);
        $builder->updateQuestion($question, $data, $options);

        return back()->with('success', 'سؤال به‌روزرسانی شد.');
    }

    public function duplicateQuestion(Request $request, Assessment $assessment, AssessmentVersion $version, AssessmentQuestion $question, AssessmentBuilderService $builder): RedirectResponse
    {
        $this->authorizeQuestion($request,$assessment,$version,$question,'tests.manage');
        $builder->assertDraft($version);
        \Illuminate\Support\Facades\DB::transaction(function () use($version,$question,$builder) {
            $locked = AssessmentVersion::whereKey($version->id)->lockForUpdate()->firstOrFail(); $builder->assertDraft($locked);
            $copy=$question->replicate(['public_id']); $copy->public_id=(string)\Illuminate\Support\Str::uuid();
            $copy->prompt=mb_substr($question->prompt,0,4993).' (کپی)'; $copy->sort_order=($question->section->questions()->max('sort_order')??0)+10; $copy->save();
            foreach($question->options as $option)$copy->options()->create($option->only(['label','value','score','sort_order']));
        });
        return back()->with('success','کپی سؤال به انتهای بخش افزوده شد.');
    }

    public function updateSection(Request $request, Assessment $assessment, AssessmentVersion $version, AssessmentSection $section, AssessmentBuilderService $builder): RedirectResponse
    {
        $this->authorizeSection($request,$assessment,$version,$section,'tests.manage'); $builder->assertDraft($version);
        $data=$request->validate(['title'=>'required|string|max:200','instructions'=>'nullable|string|max:3000']);
        \Illuminate\Support\Facades\DB::transaction(function()use($version,$section,$builder,$data){$locked=AssessmentVersion::whereKey($version->id)->lockForUpdate()->firstOrFail();$builder->assertDraft($locked);$section->update($data);});
        return back()->with('success','بخش ذخیره شد.');
    }

    public function reorderSections(Request $request, Assessment $assessment, AssessmentVersion $version, AssessmentBuilderService $builder)
    {
        $this->authorizeVersion($request,$assessment,$version,'tests.manage');
        $data=$request->validate(['ids'=>'required|array|max:500','ids.*'=>'required|integer|distinct']);
        \Illuminate\Support\Facades\DB::transaction(function()use($version,$builder,$data){
            $locked=AssessmentVersion::whereKey($version->id)->lockForUpdate()->firstOrFail();$builder->assertDraft($locked);
            $actual=$version->sections()->lockForUpdate()->pluck('id')->sort()->values()->all();$requested=collect($data['ids'])->map(fn($id)=>(int)$id)->sort()->values()->all();
            abort_unless($actual===$requested,422,'فهرست بخش‌ها تغییر کرده است؛ صفحه را تازه کنید.');
            foreach($data['ids'] as $position=>$id)$version->sections()->whereKey($id)->update(['sort_order'=>($position+1)*10]);
        });
        return response()->json(['message'=>'ترتیب بخش‌ها ذخیره شد.']);
    }

    public function destroyQuestion(Request $request, Assessment $assessment, AssessmentVersion $version, AssessmentQuestion $question, AssessmentBuilderService $builder): RedirectResponse
    {
        $this->authorizeQuestion($request, $assessment, $version, $question, 'tests.manage');
        $builder->deleteQuestion($question);

        return back()->with('success', 'سؤال حذف شد.');
    }

    public function publish(Request $request, Assessment $assessment, AssessmentVersion $version, AssessmentBuilderService $builder): RedirectResponse
    {
        $this->authorizeVersion($request, $assessment, $version, 'tests.manage');
        $builder->publish($assessment, $version, $request->user());
        Audit::record('انتشار نسخه آزمون', $request, 'warning', ['version' => $version->version_number, 'checksum' => $version->fresh()->content_checksum], $assessment, 'assessment.published');

        return redirect()->route('assessments.show', [$assessment, 'version' => $version->id])->with('success', 'نسخه آزمون منتشر و قفل شد.');
    }

    public function revise(Request $request, Assessment $assessment, AssessmentVersion $version, AssessmentBuilderService $builder): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $this->authorizeVersion($request, $assessment, $version, 'tests.manage');
        $appearance = null;
        if ($request->exists('appearance')) {
            $appearance = $request->validate([
                'appearance' => 'required|array:theme,choice_layout',
                ...\App\Support\AssessmentAppearance::rules('appearance.theme'),
                ...\App\Support\AssessmentAppearance::layoutRules('appearance.choice_layout'),
            ])['appearance'];
        }
        $draft = \Illuminate\Support\Facades\DB::transaction(function () use ($assessment, $version, $builder, $request, $appearance) {
            $draft = $builder->createRevision($assessment, $version, $request->user());
            if ($appearance !== null) {
                $settings = $draft->form_settings ?? [];
                $settings['theme'] = $appearance['theme'] ?? [];
                $settings['choice_layout'] = $appearance['choice_layout'] ?? 'stack';
                $draft->update(['form_settings' => $settings]);
            }
            return $draft;
        });
        Audit::record('ساخت بازنگری آزمون', $request, 'info', ['source_version' => $version->version_number, 'draft_version' => $draft->version_number], $assessment, 'assessment.revised');

        $url = route('assessments.show', [$assessment, 'version' => $draft->id]);
        if ($request->expectsJson()) return response()->json(['url' => $url, 'version_id' => $draft->id]);
        return redirect($url)->with('success', 'نسخه پیش‌نویس جدید از روی نسخه منتشرشده ساخته شد.');
    }

    public function saveStudio(Request $r, Assessment $assessment, AssessmentVersion $version, \App\Services\AssessmentStudioService $studio)
    {
        $this->authorizeVersion($r,$assessment,$version,'tests.manage');
        $d=\App\Services\AssessmentDesignRules::validate($r);$count=collect($d['state']['sections'])->sum(fn($s)=>count($s['questions']??[]));
        $result=$studio->save($assessment,$version,$d['state'],$d['fingerprint']);
        Audit::record('ذخیره استودیو آزمون',$r,'info',['assessment_id'=>$assessment->id,'fields'=>$count],$assessment,'assessment.studio_saved');
        return response()->json($result);
    }

    private function questionData(Request $request, bool $updating = false): array
    {
        $data = $request->validate([
            'prompt' => 'required|string|max:5000',
            'type' => ['required', Rule::in(['single_choice', 'multiple_choice', 'scale', 'text', 'number'])],
            'weight' => 'required|numeric|min:0|max:1000',
            'sort_order' => [$updating ? 'required' : 'nullable', 'integer', 'min:0', 'max:100000'],
            'options_text' => 'nullable|string|max:20000', 'score_group'=>'nullable|string|max:100', 'reverse_score'=>'nullable|boolean',
        ]);
        $data['is_required'] = $request->boolean('is_required');
        if ($request->boolean('reverse_score') && !in_array($data['type'],['single_choice','scale'],true)) throw ValidationException::withMessages(['reverse_score'=>'نمره معکوس فقط برای سؤال تک‌گزینه‌ای یا مقیاسی مجاز است.']);
        $data['settings'] = ['reverse_score'=>$request->boolean('reverse_score'), 'score_group'=>trim($data['score_group']??'')];
        $options = $this->parseOptions($data['options_text'] ?? null);
        if (in_array($data['type'], ['single_choice', 'multiple_choice', 'scale'], true) && count($options) < 2) {
            throw ValidationException::withMessages(['options_text' => 'برای این نوع سؤال حداقل دو گزینه به صورت «عنوان|امتیاز» وارد کنید.']);
        }
        if (in_array($data['type'], ['text', 'number'], true)) {
            $options = [];
        }

        return [$data, $options];
    }

    private function parseOptions(?string $text): array
    {
        if (! trim((string) $text)) {
            return [];
        }
        $options = [];
        foreach (preg_split('/\R/u', trim($text)) as $line) {
            if (! trim($line)) {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            $score = count($parts) > 1 ? array_pop($parts) : 0;
            $label = implode('|', $parts);
            if ($label === '' || (! is_numeric($score) || !is_finite((float)$score) || abs((float)$score)>1000000000)) {
                throw ValidationException::withMessages(['options_text' => 'قالب گزینه‌ها باید «عنوان|امتیاز» باشد.']);
            }
            $options[] = ['label' => $label, 'score' => (float) $score];
        }

        return $options;
    }

    private function parseInterpretations(?string $text): ?array
    {
        if (! trim((string) $text)) {
            return null;
        }
        $rules = [];
        foreach (preg_split('/\R/u', trim($text)) as $line) {
            if (! trim($line)) {
                continue;
            }
            $parts = array_map('trim', explode('|', $line, 4));
            if (!in_array(count($parts),[3,4],true) || ! is_numeric($parts[0]) || ! is_numeric($parts[1]) || (float) $parts[0] > (float) $parts[1] || $parts[2] === '' || !is_finite((float)$parts[0]) || !is_finite((float)$parts[1]) || mb_strlen($parts[3]??'')>100) {
                throw ValidationException::withMessages(['interpretation_rules_text' => 'قالب تفسیر باید «حداقل|حداکثر|عنوان نتیجه» باشد.']);
            }
            foreach($rules as $previous)if(($previous['group']??'')===($parts[3]??'') && (float)$parts[0]<=$previous['max'] && (float)$parts[1]>=$previous['min'])throw ValidationException::withMessages(['interpretation_rules_text'=>'بازه‌های تفسیر یک گروه نباید هم‌پوشانی داشته باشند.']);
            $rules[] = ['min' => (float) $parts[0], 'max' => (float) $parts[1], 'label' => $parts[2], 'group' => $parts[3] ?? ''];
        }

        return $rules ?: null;
    }

    private function authorizePermission(Request $request, string $permission): void
    {
        abort_unless($request->user()->hasPermission($permission), 403);
    }

    private function authorizeAssessment(Request $request, Assessment $assessment, string $permission): void
    {
        $this->authorizePermission($request, $permission);
        abort_unless($request->user()->isSuperAdmin() || (int) $request->user()->centre_id === (int) $assessment->centre_id, 403);
    }

    private function authorizeVersion(Request $request, Assessment $assessment, AssessmentVersion $version, string $permission): void
    {
        $this->authorizeAssessment($request, $assessment, $permission);
        abort_unless((int) $version->assessment_id === (int) $assessment->id, 404);
    }

    private function authorizeSection(Request $request, Assessment $assessment, AssessmentVersion $version, AssessmentSection $section, string $permission): void
    {
        $this->authorizeVersion($request, $assessment, $version, $permission);
        abort_unless((int) $section->assessment_version_id === (int) $version->id, 404);
    }

    private function authorizeQuestion(Request $request, Assessment $assessment, AssessmentVersion $version, AssessmentQuestion $question, string $permission): void
    {
        $this->authorizeVersion($request, $assessment, $version, $permission);
        abort_unless((int) $question->section->assessment_version_id === (int) $version->id, 404);
    }
}
