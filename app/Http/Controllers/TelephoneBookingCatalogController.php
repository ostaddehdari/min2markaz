<?php

namespace App\Http\Controllers;

use App\Models\AppointmentSlot;
use App\Models\Centre;
use App\Models\CentreBranch;
use App\Models\ServiceTariff;
use App\Models\User;
use App\Services\AppointmentPricingService;
use App\Services\SlotGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Read-only public catalog for signed WordPress bridge requests. */
class TelephoneBookingCatalogController extends Controller
{
    public function branches(Centre $centre)
    {
        return response()->json(['data' => CentreBranch::query()->where('centre_id', $centre->id)
            ->where('is_active', true)->orderByDesc('is_default')->orderBy('name')
            ->get()->map(fn ($branch) => [
                'id' => $branch->id, 'name' => $branch->name, 'code' => $branch->code,
                'timezone' => $branch->effectiveTimezone(), 'is_default' => $branch->is_default,
            ])]);
    }

    public function categories(Request $request, Centre $centre)
    {
        $data = $request->validate(['branch_id' => 'required|integer|min:1']);
        $this->branch($centre, (int) $data['branch_id']);
        $categories = DB::table('service_categories as category')
            ->join('service_topics as topic', 'topic.category_id', '=', 'category.id')
            ->where('category.centre_id', $centre->id)->where('category.is_general',false)->where('topic.is_active', true)
            ->where('topic.allowed_modes', 'like', '%"phone"%')
            ->whereExists(function ($query) use ($centre, $data) {
                $query->selectRaw('1')->from('counselor_topics as mapping')
                    ->join('user_role_centres as assignment', 'assignment.user_id', '=', 'mapping.user_id')
                    ->join('roles as role', 'role.id', '=', 'assignment.role_id')
                    ->join('users as usr', 'usr.id', '=', 'mapping.user_id')
                    ->whereColumn('mapping.topic_id', 'topic.id')
                    ->where(fn($q)=>$q->where('mapping.centre_id',$centre->id)->orWhereNull('mapping.centre_id'))
                    ->where('mapping.is_active', true)->where('assignment.centre_id', $centre->id)
                    ->where(function ($q) use ($data) { $q->whereNull('assignment.branch_id')->orWhere('assignment.branch_id', $data['branch_id']); })
                    ->where('role.slug', 'counselor')->where('role.is_active',true)
                    ->where('usr.status', 'active')->where('usr.is_active', true);
            })
            ->select('category.id', 'category.name', 'category.parent_id', 'category.sort_order', 'topic.id as topic_id',
                'topic.name as topic_name', 'topic.session_minutes', 'topic.price as base_price')
            ->orderBy('category.sort_order')->orderBy('category.name')->orderBy('topic.name')->get();
        return response()->json(['data' => $categories->groupBy('id')->map(fn ($rows) => [
            'id' => (int) $rows[0]->id, 'name' => $rows[0]->name,
            'parent_id' => $rows[0]->parent_id ? (int) $rows[0]->parent_id : null,
            'topics' => $rows->map(fn ($row) => ['id' => (int) $row->topic_id,
                'name' => $row->topic_name, 'minutes' => (int) $row->session_minutes,
                'base_price' => (int) $row->base_price, 'currency' => 'IRR'])->values(),
        ])->values()]);
    }

    public function counselors(Request $request, Centre $centre)
    {
        $data = $request->validate(['branch_id' => 'required|integer|min:1',
            'category_id' => 'nullable|integer|min:1', 'topic_id' => 'nullable|integer|min:1']);
        $this->branch($centre, (int) $data['branch_id']);
        $users = User::query()->with('staffProfile')->where('status', 'active')->where('is_active', true)
            ->whereHas('roleAssignments', fn (Builder $q) => $q->where('centre_id', $centre->id)
                ->where(fn (Builder $b) => $b->whereNull('branch_id')->orWhere('branch_id', $data['branch_id']))
                ->whereHas('role', fn (Builder $r) => $r->where('slug', 'counselor')->where('is_active',true)))
            ->whereExists(function ($q) use ($centre, $data) {
                $q->selectRaw('1')->from('counselor_topics as mapping')
                    ->join('service_topics as topic', 'topic.id', '=', 'mapping.topic_id')
                    ->join('service_categories as category', 'category.id', '=', 'topic.category_id')
                    ->whereColumn('mapping.user_id', 'users.id')
                    ->where(fn($query)=>$query->where('mapping.centre_id',$centre->id)->orWhereNull('mapping.centre_id'))
                    ->where('mapping.is_active', true)->where('topic.is_active', true)
                    ->where('category.centre_id', $centre->id)
                    ->where('topic.allowed_modes', 'like', '%"phone"%')
                    ->when($data['category_id'] ?? null, fn ($query, $id) => $query->where('category.id', $id))
                    ->when($data['topic_id'] ?? null, fn ($query, $id) => $query->where('topic.id', $id));
            })->orderBy('last_name')->limit(100)->get();
        return response()->json(['data' => $users->map(fn (User $user) => [
            'id' => $user->id, 'name' => $user->display_name,
            'profile_public' => (bool)$user->staffProfile?->is_public,
            'slug' => $user->staffProfile?->is_public ? $user->staffProfile->public_slug : null,
            'avatar_url' => $user->staffProfile?->is_public ? $user->avatar_url : null,
            'title' => $user->staffProfile?->is_public ? ($user->staffProfile->public_title ?: $user->staffProfile->job_title) : null,
            'specialty' => $user->staffProfile?->is_public ? $user->staffProfile->specialty : null,
            'short_bio' => $user->staffProfile?->is_public ? $user->staffProfile->short_bio : null,
        ])]);
    }

    public function availability(Request $request, Centre $centre, AppointmentPricingService $pricing, SlotGenerator $generator)
    {
        $data = $request->validate([
            'branch_id' => 'required|integer|min:1', 'category_id' => 'nullable|integer|min:1',
            'topic_id' => 'required|integer|min:1', 'counselor_id' => 'required|integer|min:1',
            'from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from',
        ]);
        $branch = $this->branch($centre, (int) $data['branch_id']);
        abort_if(\Carbon\CarbonImmutable::parse($data['from'])->diffInDays(\Carbon\CarbonImmutable::parse($data['to'])) > 31, 422, 'بازه جست‌وجو حداکثر ۳۱ روز است.');
        $this->assertCatalogSlot($centre, $branch, (int) $data['topic_id'], (int) $data['counselor_id'], $data['category_id'] ?? null);
        // Shifts are the source of truth. Materialize only this signed, scoped, bounded
        // request so the first visitor sees bookable times without a separate admin step.
        $generator->generate((int) $centre->id, (int) $branch->id, (int) $data['topic_id'],
            (int) $data['counselor_id'], $data['from'], $data['to'], 'phone');
        $candidates = AppointmentSlot::with('topic')->where('centre_id', $centre->id)->where('branch_id', $branch->id)
            ->where('topic_id', $data['topic_id'])->where('counselor_id', $data['counselor_id'])
            ->where('mode', 'phone')->where('status', 'available')->whereColumn('booked_count', '<', 'capacity')
            ->where('starts_at', '>', now())->whereDate('slot_date', '>=', $data['from'])
            ->whereDate('slot_date', '<=', $data['to'])->orderBy('starts_at')->limit(1500)->get();
        $slots = $candidates->filter(function (AppointmentSlot $slot) {
                try {
                    app(\App\Services\AppointmentAvailabilityService::class)->assertBookable($slot, null);
                    return true;
                } catch (\Illuminate\Validation\ValidationException $exception) {
                    return false;
                }
            });
        $notice = null;
        if ($slots->isEmpty()) {
            $shiftExists = DB::table('counselor_shifts')->where('centre_id', $centre->id)
                ->where('user_id', $data['counselor_id'])->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branch->id))->exists();
            $notice = ! $shiftExists
                ? 'برای این مشاور در مرکز انتخاب‌شده برنامهٔ کاری فعالی ثبت نشده است.'
                : ($candidates->isNotEmpty()
                    ? 'زمان‌های این بازه با محدودیت برنامهٔ کاری، تعطیلی، مرخصی یا نوبت‌های موجود قابل رزرو نیستند.'
                    : 'از برنامهٔ کاری این مشاور در این بازه زمان تلفنی قابل رزرو به دست نیامد؛ مدت جلسه و اعتبار تخصص را بررسی کنید.');
        }
        return response()->json(['meta' => ['notice' => $notice], 'data' => $slots->map(function (AppointmentSlot $slot) use ($pricing) {
            $tariff = ServiceTariff::effectiveOn($slot->slot_date->toDateString())->where('centre_id', $slot->centre_id)
                ->where('topic_id', $slot->topic_id)
                ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $slot->branch_id))
                ->where(fn ($q) => $q->whereNull('counselor_id')->orWhere('counselor_id', $slot->counselor_id))
                ->orderByRaw('counselor_id IS NULL')->orderByRaw('branch_id IS NULL')->orderByDesc('version')->first();
            $quote = $pricing->quote($slot, null, 0, $tariff?->price);
            return ['id' => $slot->id, 'branch_id' => $slot->branch_id, 'topic_id' => $slot->topic_id,
                'counselor_id' => $slot->counselor_id, 'start' => $slot->starts_at->toIso8601String(),
                'end' => $slot->ends_at->toIso8601String(), 'amount' => $quote['final_price'],
                'currency' => $tariff?->currency ?? 'IRR', 'remaining' => $slot->capacity - $slot->booked_count];
        })->values()])->header('Cache-Control', 'private, no-store');
    }

    public function assertCatalogSlot(Centre $centre, CentreBranch $branch, int $topicId, int $counselorId, ?int $categoryId = null): void
    {
        abort_unless(DB::table('service_topics as topic')->join('service_categories as category', 'category.id', '=', 'topic.category_id')
            ->where('topic.id', $topicId)->where('category.centre_id', $centre->id)
            ->where('topic.is_active', true)->when($categoryId, fn ($q, $id) => $q->where('category.id', $id))
            ->where('topic.allowed_modes', 'like', '%"phone"%')->exists(), 404);
        abort_unless(DB::table('counselor_topics')->where(fn($q)=>$q->where('centre_id',$centre->id)->orWhereNull('centre_id'))
            ->where('topic_id', $topicId)
            ->where('user_id', $counselorId)->where('is_active', true)->exists(), 404);
        abort_unless(User::query()->whereKey($counselorId)->where('status', 'active')->where('is_active', true)
            ->whereHas('roleAssignments', fn (Builder $q) => $q->where('centre_id', $centre->id)
                ->where(fn (Builder $b) => $b->whereNull('branch_id')->orWhere('branch_id', $branch->id))
                ->whereHas('role', fn (Builder $r) => $r->where('slug', 'counselor')->where('is_active',true)))->exists(), 404);
    }

    private function branch(Centre $centre, int $id): CentreBranch
    {
        return CentreBranch::where('centre_id', $centre->id)->where('is_active', true)->findOrFail($id);
    }
}
