<?php

namespace App\Http\Controllers;

use App\Models\Centre;
use App\Models\CentreBranch;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit;
use App\Support\SessionRegistry;
use App\Support\ShiftSlotNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CentreOperationsController extends Controller
{
    private function scope(Request $request, ?Centre $centre, string $permission): Centre
    {
        $actor = $request->user();
        abort_unless($actor->hasPermission($permission), 403);

        $centre ??= Centre::findOrFail($actor->centre_id);

        if (! $actor->isSuperAdmin()) {
            $hasActiveAssignment = $actor->roleAssignments()
                ->where('role_id', $actor->role_id)
                ->where('centre_id', $centre->id)
                ->whereHas('role', fn ($role) => $role->where('is_active', true))
                ->exists();

            abort_unless($hasActiveAssignment, 403);
        }

        return $centre;
    }

    private function counselor(Centre $centre, int $userId): User
    {
        return User::query()
            ->whereKey($userId)
            ->where('is_active', true)
            ->where('status', 'active')
            ->whereHas('roleAssignments', fn ($query) => $query
                ->where('centre_id', $centre->id)
                ->whereHas('role', fn ($role) => $role->where('slug', 'counselor')->where('is_active', true)))
            ->firstOrFail();
    }

    public function index(Request $request, ?Centre $centre = null)
    {
        $centre ??= Centre::findOrFail($request->user()->centre_id);

        return $this->topicsPage($request, $centre);
    }

    public function attachCounselor(Request $request, Centre $centre)
    {
        $this->scope($request, $centre, 'counselors.manage');
        $data = $request->validate(['national_id' => ['required', 'string', 'size:10']]);
        $user = User::where('national_id', $data['national_id'])
            ->where('is_active', true)
            ->where('status', 'active')
            ->first();

        if (! $user || ! $user->roleAssignments()->whereHas('role', fn ($query) => $query->where('slug', 'counselor'))->exists()) {
            throw ValidationException::withMessages(['national_id' => 'مشاور فعال با این کد ملی یافت نشد.']);
        }

        $role = Role::where('slug', 'counselor')->where('is_active', true)->firstOrFail();
        $user->roleAssignments()->firstOrCreate(
            ['role_id' => $role->id, 'centre_id' => $centre->id],
            ['branch_id' => CentreBranch::where('centre_id',$centre->id)->where('is_default',true)->value('id')],
        );
        SessionRegistry::invalidateAll($user, 'centre_assigned');
        Audit::record('عضویت مشاور در مرکز', $request, 'warning', ['user_id' => $user->id, 'centre_id' => $centre->id], $user);

        return back()->with('success', 'مشاور به مرکز اضافه شد.');
    }

    private function generalCategory(Centre $centre): int
    {
        $category = DB::table('service_categories')
            ->where('centre_id', $centre->id)->where('name', 'عمومی')->first();
        if ($category) {
            if (! $category->is_general || $category->parent_id !== null) {
                DB::table('service_categories')->where('id', $category->id)
                    ->update(['is_general' => true, 'parent_id' => null, 'updated_at' => now()]);
            }
            return (int) $category->id;
        }
        return (int) DB::table('service_categories')->insertGetId([
            'centre_id' => $centre->id, 'name' => 'عمومی', 'parent_id' => null,
            'is_general' => true, 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function centreCategory(Centre $centre, int $id): object
    {
        return DB::table('service_categories')->where('centre_id', $centre->id)->where('id', $id)->firstOrFail();
    }

    private function centreTopic(Centre $centre, int $id): object
    {
        return DB::table('service_topics as t')->join('service_categories as c', 'c.id', '=', 't.category_id')
            ->where('c.centre_id', $centre->id)->where('t.id', $id)->select('t.*')->firstOrFail();
    }

    private function validateCategoryParent(Centre $centre, ?int $parentId, ?int $editing = null): void
    {
        $visited = [];
        while ($parentId !== null) {
            if ($parentId === $editing || isset($visited[$parentId])) {
                throw ValidationException::withMessages(['parent_id' => 'دسته را نمی‌توان زیر خودش یا زیرمجموعه‌اش قرار داد.']);
            }
            $visited[$parentId] = true;
            $parent = $this->centreCategory($centre, $parentId);
            $parentId = $parent->parent_id === null ? null : (int) $parent->parent_id;
        }
    }

    public function category(Request $request, Centre $centre)
    {
        $this->scope($request, $centre, 'fees.manage');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('service_categories', 'name')->where('centre_id', $centre->id)],
            'parent_id' => 'nullable|integer',
        ]);
        $parentId = isset($data['parent_id']) ? (int) $data['parent_id'] : null;
        $this->validateCategoryParent($centre, $parentId);
        DB::table('service_categories')->insert([
            'name' => $data['name'], 'parent_id' => $parentId, 'centre_id' => $centre->id,
            'sort_order' => 0, 'is_general' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return redirect()->to(route('centres.operations', $centre).'#topics')->with('success', 'دسته جدید ثبت شد.');
    }

    public function updateCategory(Request $request, Centre $centre, int $category)
    {
        $this->scope($request, $centre, 'fees.manage');
        $current = $this->centreCategory($centre, $category);
        abort_if($current->is_general, 422, 'دسته عمومی قابل ویرایش نیست.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('service_categories', 'name')->where('centre_id', $centre->id)->ignore($category)],
            'parent_id' => 'nullable|integer',
        ]);
        $parentId = isset($data['parent_id']) ? (int) $data['parent_id'] : null;
        $this->validateCategoryParent($centre, $parentId, $category);
        DB::table('service_categories')->where('id', $category)->update(['name' => $data['name'], 'parent_id' => $parentId, 'updated_at' => now()]);
        Audit::record('ویرایش دسته موضوع', $request, 'info', ['centre_id' => $centre->id, 'category_id' => $category]);
        return redirect()->to(route('centres.operations', $centre).'#topics')->with('success', 'دسته ویرایش شد.');
    }

    public function deleteCategory(Request $request, Centre $centre, int $category)
    {
        $this->scope($request, $centre, 'fees.manage');
        $current = $this->centreCategory($centre, $category);
        abort_if($current->is_general, 422, 'دسته عمومی را نمی‌توان حذف کرد.');
        DB::transaction(function () use ($centre, $category, $current) {
            $generalId = $this->generalCategory($centre);
            // Preserve topics, bookings and all other references by changing only category_id.
            foreach (DB::table('service_topics')->where('category_id', $category)->get() as $topic) {
                $name = $topic->name;
                if (DB::table('service_topics')->where('category_id', $generalId)->where('name', $name)->exists()) {
                    // Keep both topics and all references even if they had the same name in different categories.
                    $suffix = ' (انتقال '.$topic->id.')';
                    $name = mb_substr($name, 0, 120 - mb_strlen($suffix)).$suffix;
                }
                DB::table('service_topics')->where('id', $topic->id)
                    ->update(['category_id' => $generalId, 'name' => $name, 'updated_at' => now()]);
            }
            // Keep nested categories; move them up one level, without deleting any children.
            DB::table('service_categories')->where('centre_id', $centre->id)->where('parent_id', $category)
                ->update(['parent_id' => $current->parent_id, 'updated_at' => now()]);
            DB::table('service_categories')->where('id', $category)->where('centre_id', $centre->id)->delete();
        });
        Audit::record('حذف دسته با انتقال موضوعات به عمومی', $request, 'warning', ['centre_id' => $centre->id, 'category_id' => $category]);
        return redirect()->to(route('centres.operations', $centre).'#topics')->with('success', 'دسته حذف شد؛ موضوعات آن به «عمومی» منتقل شدند.');
    }

    private function validatedTopic(Request $request, Centre $centre, ?int $id = null): array
    {
        $data = $request->validate([
            'category_id' => 'required|integer',
            'name' => 'required|string|max:120',
            'minimum_minutes' => 'required|integer|min:1|max:1440',
            'session_minutes' => 'required|integer|min:1|max:1440',
            'break_minutes' => 'required|integer|min:0|max:240',
            'capacity' => 'required|integer|min:1|max:100',
            'allowed_modes' => 'required|array|min:1',
            'allowed_modes.*' => ['required', Rule::in(['in_person', 'phone', 'video'])],
            'requires_room' => 'nullable|boolean',
            'price' => 'required|integer|min:0',
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'is_active' => 'nullable|boolean',
        ]);
        $this->centreCategory($centre, (int) $data['category_id']);
        if ($data['session_minutes'] < $data['minimum_minutes']) {
            throw ValidationException::withMessages(['session_minutes' => 'مدت جلسه نباید کمتر از حداقل زمان باشد.']);
        }
        $duplicate = DB::table('service_topics')->where('category_id', $data['category_id'])->where('name', $data['name']);
        if ($id !== null) $duplicate->where('id', '!=', $id);
        if ($duplicate->exists()) {
            throw ValidationException::withMessages(['name' => 'این نام در دسته مقصد وجود دارد.']);
        }
        $data['allowed_modes'] = json_encode(array_values(array_unique($data['allowed_modes'])));
        $data['requires_room'] = (bool) ($data['requires_room'] ?? false);
        $data['is_active'] = (bool) ($data['is_active'] ?? ($id === null));
        return $data;
    }

    public function topic(Request $request, Centre $centre)
    {
        $this->scope($request, $centre, 'fees.manage');
        $data = $this->validatedTopic($request, $centre);
        DB::table('service_topics')->insert([...$data, 'created_at' => now(), 'updated_at' => now()]);
        return redirect()->to(route('centres.operations', $centre).'#topics')->with('success', 'موضوع جدید ثبت شد.');
    }

    public function updateTopic(Request $request, Centre $centre, int $topic)
    {
        $this->scope($request, $centre, 'fees.manage');
        $this->centreTopic($centre, $topic);
        $data = $this->validatedTopic($request, $centre, $topic);
        DB::table('service_topics')->where('id', $topic)->update([...$data, 'updated_at' => now()]);
        Audit::record('ویرایش موضوع و تعرفه', $request, 'info', ['centre_id' => $centre->id, 'topic_id' => $topic]);
        return redirect()->to(route('centres.operations', $centre).'#topics')->with('success', 'موضوع و تعرفه ویرایش شد.');
    }

    public function deleteTopic(Request $request, Centre $centre, int $topic)
    {
        $this->scope($request, $centre, 'fees.manage');
        $this->centreTopic($centre, $topic);
        // Never cascade-delete existing appointments, reports or financial records.
        // "Delete" archives the topic; it can be reactivated from the inactive filter.
        DB::table('service_topics')->where('id', $topic)->update(['is_active' => false, 'updated_at' => now()]);
        Audit::record('بایگانی موضوع', $request, 'warning', ['centre_id' => $centre->id, 'topic_id' => $topic]);
        return redirect()->to(route('centres.operations', $centre).'#topics')->with('success', 'موضوع غیرفعال و بایگانی شد؛ سوابق نوبت و پرداخت محفوظ ماند.');
    }

    public function moveTopic(Request $request, Centre $centre, int $topic)
    {
        $this->scope($request, $centre, 'fees.manage');
        $current = $this->centreTopic($centre, $topic);
        $data = $request->validate(['category_id' => 'required|integer']);
        $destination = $this->centreCategory($centre, (int) $data['category_id']);
        if (DB::table('service_topics')->where('category_id', $destination->id)->where('name', $current->name)->where('id', '!=', $topic)->exists()) {
            throw ValidationException::withMessages(['category_id' => 'موضوعی با همین نام در دسته مقصد وجود دارد.']);
        }
        DB::table('service_topics')->where('id', $topic)->update(['category_id' => $destination->id, 'updated_at' => now()]);
        Audit::record('انتقال موضوع بین دسته‌ها', $request, 'info', ['centre_id' => $centre->id, 'topic_id' => $topic, 'from' => $current->category_id, 'to' => $destination->id]);
        return $request->expectsJson()
            ? response()->json(['ok' => true, 'message' => 'موضوع منتقل شد.'])
            : redirect()->to(route('centres.operations', $centre).'#topics')->with('success', 'موضوع منتقل شد.');
    }

    public function assign(Request $request, Centre $centre)
    {
        $this->scope($request, $centre, 'counselors.manage');
        $data = $request->validate(['user_id' => 'required|integer', 'topic_ids' => 'array', 'topic_ids.*' => 'integer|distinct']);
        $user = $this->counselor($centre, (int) $data['user_id']);
        $ids = array_map('intval', $data['topic_ids'] ?? []);
        $found = DB::table('service_topics as t')
            ->join('service_categories as c', 'c.id', '=', 't.category_id')
            ->where('c.centre_id', $centre->id)
            ->whereIn('t.id', $ids)
            ->count();
        abort_unless($found === count($ids), 403);

        DB::transaction(function () use ($centre, $user, $ids) {
            $centreTopicIds = DB::table('service_topics as t')
                ->join('service_categories as c', 'c.id', '=', 't.category_id')
                ->where('c.centre_id', $centre->id)
                ->pluck('t.id');
            DB::table('counselor_topics')->where('user_id', $user->id)->whereIn('topic_id', $centreTopicIds)->delete();
            foreach ($ids as $id) {
                DB::table('counselor_topics')->insert(['user_id' => $user->id, 'topic_id' => $id]);
            }
        });

        return back()->with('success', 'موضوعات مشاور ثبت شد.');
    }

    public function shift(Request $request, Centre $centre)
    {
        $this->scope($request, $centre, 'schedules.manage');
        $data = $request->validate([
            'user_id' => 'required|integer',
            'weekday' => 'required|integer|between:0,6',
            'slots' => 'required|array|min:1|max:32',
            'slots.*' => ['required', 'string', 'distinct', 'regex:/^(?:[01]\d|2[0-3]):(?:00|30)$/'],
            'hourly_pay' => 'nullable|integer|min:0',
        ]);
        $user = $this->counselor($centre, (int) $data['user_id']);
        $ranges = ShiftSlotNormalizer::normalize($data['slots']);

        DB::transaction(function () use ($request, $centre, $user, $data, $ranges) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();

            foreach ($ranges as $range) {
                $conflicts = DB::table('counselor_shifts as s')
                    ->join('centres as c', 'c.id', '=', 's.centre_id')
                    ->where('s.user_id', $user->id)
                    ->where('s.weekday', $data['weekday'])
                    ->where('s.starts_at', '<', $range['ends_at'])
                    ->where('s.ends_at', '>', $range['starts_at'])
                    ->pluck('c.name')
                    ->unique()
                    ->all();

                if ($conflicts) {
                    throw ValidationException::withMessages([
                        'slots' => 'تداخل با برنامه مرکز: '.implode('، ', $conflicts).'؛ زمان دیگری انتخاب کنید یا ابتدا شیفت قبلی را حذف کنید.',
                    ]);
                }
            }

            foreach ($ranges as $range) {
                $shift = [
                    'user_id' => $user->id,
                    'weekday' => $data['weekday'],
                    'starts_at' => $range['starts_at'],
                    'ends_at' => $range['ends_at'],
                    'hourly_pay' => 0,
                ];
                $id = DB::table('counselor_shifts')->insertGetId([
                    ...$shift,
                    'centre_id' => $centre->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('shift_change_logs')->insert([
                    'shift_id' => $id,
                    'actor_id' => $request->user()->id,
                    'user_id' => $user->id,
                    'centre_id' => $centre->id,
                    'after' => json_encode($shift),
                    'created_at' => now(),
                ]);
            }
        });

        return back()->with('success', count($ranges).' بازه کاری بدون اتصال زمان‌های غیرمتوالی ثبت شد.');
    }

    public function removeShift(Request $request, Centre $centre, int $shift)
    {
        $this->scope($request, $centre, 'schedules.manage');
        DB::transaction(function () use ($request, $centre, $shift) {
            $record = DB::table('counselor_shifts')->where('centre_id', $centre->id)->where('id', $shift)->lockForUpdate()->first();
            abort_unless($record, 404);
            DB::table('shift_change_logs')->insert([
                'actor_id' => $request->user()->id,
                'user_id' => $record->user_id,
                'centre_id' => $centre->id,
                'before' => json_encode($record),
                'created_at' => now(),
            ]);
            DB::table('counselor_shifts')->where('id', $shift)->delete();
        });

        return back()->with('success', 'شیفت حذف شد.');
    }

    public function closure(Request $request, Centre $centre)
    {
        $this->scope($request, $centre, 'schedules.manage');
        $data = $request->validate(['starts_on' => 'required|date', 'ends_on' => 'required|date|after_or_equal:starts_on', 'reason' => 'required|string|max:200']);
        DB::table('centre_closures')->insert([...$data, 'centre_id' => $centre->id, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('success', 'تعطیلی ثبت شد.');
    }

    public function leave(Request $request, Centre $centre)
    {
        $this->scope($request, $centre, 'schedules.manage');
        $data = $request->validate(['user_id' => 'required|integer', 'starts_at' => 'required|date', 'ends_at' => 'required|date|after:starts_at', 'reason' => 'nullable|string|max:200']);
        $this->counselor($centre, (int) $data['user_id']);
        DB::table('counselor_leaves')->insert([...$data, 'centre_id' => $centre->id, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('success', 'مرخصی ثبت شد.');
    }

    public function room(Request $request, Centre $centre)
    {
        $this->scope($request, $centre, 'schedules.manage');
        $data = $request->validate(['name' => 'required|string|max:120', 'branch_id' => 'nullable|integer', 'capacity' => 'required|integer|min:1|max:100', 'room_type' => ['required', Rule::in(['consulting','group','virtual'])], 'priority_user_id' => 'nullable|integer', 'topic_ids' => 'array', 'topic_ids.*' => 'integer']);
        if (! empty($data['branch_id'])) abort_unless(CentreBranch::whereKey($data['branch_id'])->where('centre_id', $centre->id)->exists(), 403);
        $id = DB::table('centre_rooms')->insertGetId(['centre_id' => $centre->id, 'branch_id' => $data['branch_id'] ?? null, 'name' => $data['name'], 'capacity' => $data['capacity'], 'room_type' => $data['room_type'], 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->saveRoomPreferences($centre, $id, $data);

        return back()->with('success', 'اتاق ثبت شد.');
    }

    public function updateRoom(Request $request, Centre $centre, int $room)
    {
        $this->scope($request, $centre, 'schedules.manage');
        $data = $request->validate(['capacity' => 'required|integer|min:1|max:100', 'room_type' => ['required', Rule::in(['consulting','group','virtual'])], 'priority_user_id' => 'nullable|integer', 'topic_ids' => 'array', 'topic_ids.*' => 'integer']);
        abort_unless(DB::table('centre_rooms')->where('id', $room)->where('centre_id', $centre->id)->exists(), 404);
        DB::table('centre_rooms')->where('id', $room)->update(['capacity' => $data['capacity'], 'room_type' => $data['room_type'], 'updated_at' => now()]);
        $this->saveRoomPreferences($centre, $room, $data);

        return back()->with('success', 'تنظیمات اتاق ذخیره شد.');
    }

    private function saveRoomPreferences(Centre $centre, int $room, array $data): void
    {
        DB::transaction(function () use ($centre, $room, $data) {
            DB::table('room_counselors')->where('room_id', $room)->delete();
            DB::table('room_topics')->where('room_id', $room)->delete();

            if (! empty($data['priority_user_id'])) {
                $valid = User::whereKey($data['priority_user_id'])
                    ->whereHas('roleAssignments', fn ($query) => $query
                        ->where('centre_id', $centre->id)
                        ->whereHas('role', fn ($role) => $role->where('slug', 'counselor')))
                    ->exists();
                if ($valid) {
                    DB::table('room_counselors')->insert(['room_id' => $room, 'user_id' => $data['priority_user_id'], 'priority' => 0]);
                }
            }

            foreach (array_unique(array_map('intval', $data['topic_ids'] ?? [])) as $topic) {
                $valid = DB::table('service_topics as t')
                    ->join('service_categories as c', 'c.id', '=', 't.category_id')
                    ->where('c.centre_id', $centre->id)
                    ->where('t.id', $topic)
                    ->exists();
                if ($valid) {
                    DB::table('room_topics')->insert(['room_id' => $room, 'topic_id' => $topic]);
                }
            }
        });
    }

    public function autoBundleRule(Request $request,Centre $centre)
    {
        $this->scope($request,$centre,'fees.manage');
        $d=$request->validate(['topic_id'=>'required|integer','old_topic_id'=>'nullable|integer','assessment_bundle_id'=>'nullable|integer','assessment_id'=>'nullable|integer',
            'auto_assign'=>'nullable|boolean','delivery_mode'=>'required|in:all,first','include_second_client'=>'nullable|boolean']);
        abort_if((bool)($d['assessment_bundle_id']??null)===(bool)($d['assessment_id']??null),422,'یک بسته یا یک آزمون تکی انتخاب کنید.');
        $topic=$this->centreTopic($centre,(int)$d['topic_id']);
        $oldTopic=isset($d['old_topic_id'])?(int)$d['old_topic_id']:null;
        if($oldTopic!==null){
            $this->centreTopic($centre,$oldTopic);
            abort_unless(DB::table('topic_assessment_delivery_rules')->where('centre_id',$centre->id)
                ->where('topic_id',$oldTopic)->exists(),404);
            if($oldTopic!==(int)$topic->id)abort_if(DB::table('topic_assessment_delivery_rules')
                ->where('centre_id',$centre->id)->where('topic_id',$topic->id)->exists(),422,'این موضوع قبلاً قانون تخصیص آزمون دارد.');
        }
        if(!empty($d['assessment_bundle_id']))
            abort_unless(\App\Models\AssessmentBundle::where('centre_id',$centre->id)->where('is_active',true)->whereKey($d['assessment_bundle_id'])->exists(),422,'بسته فعال این مرکز انتخاب نشده است.');
        else abort_unless(\App\Models\Assessment::where('centre_id',$centre->id)->where('status','published')->whereNotNull('current_version_id')
            ->whereHas('currentVersion',fn($q)=>$q->where('status','published'))
            ->whereKey($d['assessment_id'])->exists(),422,'آزمون منتشرشدهٔ این مرکز انتخاب نشده است.');
        DB::transaction(function()use($centre,$topic,$oldTopic,$d,$request){
            if($oldTopic!==null&&$oldTopic!==(int)$topic->id)DB::table('topic_assessment_delivery_rules')
                ->where('centre_id',$centre->id)->where('topic_id',$oldTopic)->delete();
            DB::table('topic_assessment_delivery_rules')->updateOrInsert(['topic_id'=>$topic->id],[
                'centre_id'=>$centre->id,'assessment_bundle_id'=>isset($d['assessment_bundle_id'])?(int)$d['assessment_bundle_id']:null,
                'assessment_id'=>isset($d['assessment_id'])?(int)$d['assessment_id']:null,
                'auto_assign'=>$request->boolean('auto_assign'),'delivery_mode'=>$d['delivery_mode'],
                'include_second_client'=>$request->boolean('include_second_client'),'updated_at'=>now(),
            ]);
        });
        return redirect()->to(route('centres.operations',$centre).'#assessment-assignments')->with('success','ارتباط موضوع و آزمون یا بسته ذخیره شد.');
    }

    public function deleteAutoBundleRule(Request $request,Centre $centre,int $topic)
    {
        $this->scope($request,$centre,'fees.manage');
        $this->centreTopic($centre,$topic);
        $deleted=DB::table('topic_assessment_delivery_rules')->where('centre_id',$centre->id)
            ->where('topic_id',$topic)->delete();
        abort_unless($deleted,404);
        Audit::record('حذف قانون تخصیص خودکار آزمون',$request,'warning',['centre_id'=>$centre->id,'topic_id'=>$topic]);
        return redirect()->to(route('centres.operations',$centre).'#assessment-assignments')->with('success','تخصیص آزمون حذف شد.');
    }

    public function topicsPage(Request $request, Centre $centre)
    {
        $this->scope($request, $centre, 'fees.view');
        $this->generalCategory($centre);
        $categories = DB::table('service_categories')->where('centre_id', $centre->id)
            ->orderByDesc('is_general')->orderBy('sort_order')->orderBy('name')->get();
        $topics = DB::table('service_topics as t')
            ->join('service_categories as c', 'c.id', '=', 't.category_id')
            ->where('c.centre_id', $centre->id)
            ->select('t.*', 'c.name as category_name')->orderBy('t.name')->get();
        $counselors = DB::table('users as u')
            ->join('user_role_centres as a', 'a.user_id', '=', 'u.id')
            ->join('roles as r', 'r.id', '=', 'a.role_id')
            ->where('a.centre_id', $centre->id)->where('r.slug', 'counselor')
            ->select('u.id', 'u.name')->distinct()->orderBy('u.name')->get();
        $mappings = DB::table('counselor_topics as m')
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->join('service_topics as t', 't.id', '=', 'm.topic_id')
            ->join('service_categories as c', 'c.id', '=', 't.category_id')
            ->where('c.centre_id', $centre->id)
            ->select('m.*', 'u.name as counselor_name', 't.name as topic_name')
            ->orderBy('u.name')->orderBy('t.name')->get();
        $autoBundleRules=DB::table('topic_assessment_delivery_rules')->where('centre_id',$centre->id)->get()->keyBy('topic_id');
        $availableBundles=\App\Models\AssessmentBundle::where('centre_id',$centre->id)->where('is_active',true)->orderBy('title')->get();
        $availableAssessments=\App\Models\Assessment::where('centre_id',$centre->id)->where('status','published')
            ->whereNotNull('current_version_id')->whereHas('currentVersion',fn($q)=>$q->where('status','published'))
            ->orderBy('title')->get(['id','title','code']);
        $canManage = $request->user()->hasPermission('fees.manage');
        $canMap = $canManage || $request->user()->isSuperAdmin();
        return view('centres.topics', compact('centre', 'categories', 'topics', 'counselors', 'mappings', 'canManage', 'canMap', 'autoBundleRules', 'availableBundles','availableAssessments'));
    }

    public function workHours(Request $request, Centre $centre)
    {
        $this->scope($request, $centre, 'schedules.view');
        $counselors = User::whereHas('roleAssignments', fn ($query) => $query
            ->where('centre_id', $centre->id)
            ->whereHas('role', fn ($role) => $role->where('slug', 'counselor')))
            ->orderBy('last_name')
            ->get();
        $shifts = DB::table('counselor_shifts')->where('centre_id', $centre->id)->get()->groupBy('user_id');

        return view('centres.work-hours', compact('centre', 'counselors', 'shifts'));
    }

    public function holidays(Request $request, Centre $centre)
    {
        $this->scope($request, $centre, 'schedules.view');
        $closures = DB::table('centre_closures')->where('centre_id', $centre->id)->orderByDesc('starts_on')->get();
        $officialYear = DB::table('official_holidays')->where('is_active', true)->max('jalali_year');
        $official = DB::table('official_holidays')
            ->where('is_active', true)
            ->when($officialYear, fn ($query) => $query->where('jalali_year', $officialYear))
            ->orderBy('jalali_date')
            ->get();

        return view('centres.holidays', compact('centre', 'closures', 'official', 'officialYear'));
    }

    public function leavesPage(Request $request, Centre $centre)
    {
        $this->scope($request, $centre, 'schedules.view');
        $counselors = User::whereHas('roleAssignments', fn ($query) => $query
            ->where('centre_id', $centre->id)
            ->whereHas('role', fn ($role) => $role->where('slug', 'counselor')))
            ->orderBy('last_name')
            ->get();
        $leaves = DB::table('counselor_leaves as l')
            ->join('users as u', 'u.id', '=', 'l.user_id')
            ->where('l.centre_id', $centre->id)
            ->select('l.*', 'u.first_name', 'u.last_name')
            ->orderByDesc('l.starts_at')
            ->get();

        return view('centres.leaves', compact('centre', 'counselors', 'leaves'));
    }

    public function roomsPage(Request $request, Centre $centre)
    {
        $this->scope($request, $centre, 'schedules.view');
        $rooms = DB::table('centre_rooms')->where('centre_id', $centre->id)->orderBy('name')->get();
        foreach ($rooms as $room) {
            $room->priority_user_id = DB::table('room_counselors')->where('room_id', $room->id)->value('user_id');
            $room->topic_ids = DB::table('room_topics')->where('room_id', $room->id)->pluck('topic_id')->all();
        }
        $topics = DB::table('service_topics as t')
            ->join('service_categories as c', 'c.id', '=', 't.category_id')
            ->where('c.centre_id', $centre->id)
            ->select('t.*', 'c.name as category_name')
            ->orderBy('c.name')
            ->get();
        $counselors = User::whereHas('roleAssignments', fn ($query) => $query
            ->where('centre_id', $centre->id)
            ->whereHas('role', fn ($role) => $role->where('slug', 'counselor')))
            ->orderBy('last_name')
            ->get();

        $branches = CentreBranch::where('centre_id', $centre->id)->where('is_active', true)->orderByDesc('is_default')->get();

        return view('centres.rooms', compact('centre', 'rooms', 'topics', 'counselors', 'branches'));
    }
}
