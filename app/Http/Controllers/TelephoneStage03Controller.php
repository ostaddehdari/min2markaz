<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AppointmentSlot;
use App\Models\Centre;
use App\Models\CentreBranch;
use App\Models\CommerceBookingIntent;
use App\Models\TelephonePaymentAttempt;
use App\Models\ServiceTariff;
use App\Models\UserRoleCentre;
use App\Services\AppointmentBookingService;
use App\Services\AppointmentRescheduleService;
use App\Services\AppointmentPricingService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class TelephoneStage03Controller extends Controller
{
    private function owner(Centre $centre, string $userId): ?int
    {
        return DB::table('external_identities as ei')->join('clients as c', 'c.id', '=', 'ei.client_id')
            ->where('ei.provider', 'wordpress')->where('ei.external_id', $userId)
            ->where('c.centre_id', $centre->id)->where('c.status', 'active')
            ->whereNull('c.merged_into_id')->value('c.id');
    }

    private function intent(Centre $centre, string $userId, string $id): CommerceBookingIntent
    {
        $intent = CommerceBookingIntent::with('appointment.branch', 'appointment.counselor')
            ->where('centre_id', $centre->id)->where('public_id', $id)
            ->where('wordpress_user_id', $userId)->firstOrFail();
        abort_unless(data_get($intent->metadata, 'booking_channel') === 'telephone_stage01', 404);
        return $intent;
    }

    public function portal(Request $request, Centre $centre)
    {
        $data = $request->validate(['wordpress_user_id' => 'required|string|max:120']);
        $id = $data['wordpress_user_id'];
        $clientId = $this->owner($centre, $id);
        $appointments = $clientId ? Appointment::with(['branch', 'counselor', 'topic'])
            ->where('centre_id', $centre->id)->where('client_id', $clientId)
            ->where('mode', 'phone')->orderByDesc('starts_at')->limit(50)->get() : collect();
        $intents = CommerceBookingIntent::where('centre_id', $centre->id)->where('wordpress_user_id', $id)
            ->whereIn('appointment_id', $appointments->pluck('id'))->get()->keyBy('appointment_id');
        $attempts = TelephonePaymentAttempt::where('centre_id', $centre->id)
            ->whereIn('intent_id', $intents->pluck('id'))->get()->keyBy('intent_id');
        $rows = $appointments->map(function (Appointment $a) use ($intents, $attempts) {
            $intent = $intents->get($a->id);
            $attempt = $intent ? $attempts->get($intent->id) : null;
            // Historical bookings without an intent remain visible under their original appointment ID.
            $pendingSafe = $intent && !$attempt && $intent->status === 'pending'
                && $intent->expires_at->isFuture() && $a->status === 'pending'
                && $a->starts_at->isFuture();
            return ['id' => $a->public_id, 'number' => $a->appointment_number,
                'booking_id' => $intent?->public_id, 'branch' => $a->branch?->name,
                'branch_id' => $a->branch_id, 'category_id' => $a->topic?->category_id,
                'topic_id' => $a->topic_id, 'counselor_id' => $a->counselor_id,
                'timezone' => $a->branch?->effectiveTimezone() ?? 'Asia/Tehran',
                'counselor' => $a->counselor?->display_name,
                'topic' => $a->topic?->name ?? $a->topic_name_snapshot,
                'start' => $a->starts_at->toIso8601String(),
                'status' => $a->status, 'payment_status' => $attempt?->status ?? $a->payment_status,
                'amount' => (int) $a->final_price,
                'can_cancel' => (bool) $pendingSafe, 'can_reschedule' => (bool) $pendingSafe];
        });
        return response()->json(['data' => $rows->values()])->header('Cache-Control', 'private,no-store');
    }

    public function cancel(Request $request, Centre $centre, string $booking,
        AppointmentBookingService $appointments)
    {
        $data = $request->validate(['wordpress_user_id' => 'required|string|max:120']);
        $intent = $this->intent($centre, $data['wordpress_user_id'], $booking);
        abort_if(TelephonePaymentAttempt::where('intent_id', $intent->id)->exists(), 409,
            'پرداخت آغاز شده است؛ برای لغو و بررسی وجه با مرکز تماس بگیرید.');
        abort_unless($intent->status === 'pending' && $intent->expires_at->isFuture()
            && $intent->appointment?->status === 'pending'
            && $intent->appointment->starts_at->isFuture(), 409);
        // Existing service holds the intent row and releases capacity in a transaction.
        $actor = DB::table('user_role_centres as urc')->join('roles as r', 'r.id', '=', 'urc.role_id')
            ->where('urc.centre_id', $centre->id)->where('r.slug', 'manager')->value('urc.user_id');
        abort_unless($actor, 422);
        DB::transaction(function () use ($centre, $intent, $actor, $data) {
            $locked = CommerceBookingIntent::where('centre_id',$centre->id)->lockForUpdate()->findOrFail($intent->id);
            abort_if(TelephonePaymentAttempt::where('intent_id',$locked->id)->exists(),409,
                'پرداخت آغاز شده است؛ برای بررسی وجه با مرکز تماس بگیرید.');
            app(\App\Services\CommerceBookingService::class)->cancel($locked, $centre,
                \App\Models\User::findOrFail($actor), $data['wordpress_user_id'], 'لغو از پرتال نوبت تلفنی');
        }, 3);
        return response()->json(['message' => 'نگهداری نوبت لغو شد.'])->header('Cache-Control', 'no-store');
    }

    public function reschedule(Request $request, Centre $centre, string $booking,
        AppointmentRescheduleService $reschedule, AppointmentPricingService $pricing)
    {
        $data = $request->validate(['wordpress_user_id' => 'required|string|max:120',
            'slot_id' => 'required|integer|min:1']);
        $intent = $this->intent($centre, $data['wordpress_user_id'], $booking);
        abort_if(TelephonePaymentAttempt::where('intent_id', $intent->id)->exists(), 409,
            'پرداخت آغاز شده است؛ برای تغییر نوبت با مرکز تماس بگیرید.');
        abort_unless($intent->status === 'pending' && $intent->expires_at->isFuture()
            && $intent->appointment?->status === 'pending'
            && $intent->appointment->starts_at->isFuture(), 409);
        $old = $intent->appointment;
        $slot = AppointmentSlot::with('topic')->where('centre_id', $centre->id)
            ->where('branch_id', $old->branch_id)->where('topic_id', $old->topic_id)
            ->where('counselor_id', $old->counselor_id)->where('mode', 'phone')
            ->where('starts_at', '>', now())->findOrFail($data['slot_id']);
        // Recalculate the exact branch/counselor tariff used by the booking engine.
        $tariff = ServiceTariff::effectiveOn($slot->slot_date->toDateString())
            ->where('centre_id',$centre->id)->where('topic_id',$slot->topic_id)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id',$slot->branch_id))
            ->where(fn ($q) => $q->whereNull('counselor_id')->orWhere('counselor_id',$slot->counselor_id))
            ->orderByRaw('counselor_id IS NULL')->orderByRaw('branch_id IS NULL')
            ->orderByDesc('version')->first();
        abort_unless(($tariff?->currency ?? 'IRR') === $intent->currency
            && (int) $pricing->quote($slot,null,0,$tariff?->price)['final_price'] === (int) $intent->amount, 409,
            'تعرفهٔ زمان جدید متفاوت است؛ یک رزرو تازه انجام دهید.');
        $actor = DB::table('user_role_centres as urc')->join('roles as r', 'r.id', '=', 'urc.role_id')
            ->where('urc.centre_id', $centre->id)->where('r.slug', 'manager')->value('urc.user_id');
        abort_unless($actor, 422);
        DB::transaction(function () use ($centre, $intent, $slot, $actor, $reschedule) {
            $locked = CommerceBookingIntent::where('centre_id', $centre->id)->lockForUpdate()->findOrFail($intent->id);
            abort_if(TelephonePaymentAttempt::where('intent_id', $locked->id)->exists(), 409);
            abort_unless($locked->status === 'pending' && $locked->expires_at->isFuture(), 409);
            $appointment = Appointment::where('centre_id', $centre->id)->lockForUpdate()->findOrFail($locked->appointment_id);
            abort_unless($appointment->status === 'pending' && $appointment->starts_at->isFuture(), 409);
            $reschedule->move($appointment, $slot, (int) $actor, false, 'تغییر زمان نگهداری تلفنی از پرتال');
            $locked->update(['slot_id' => $slot->id]);
        }, 3);
        return response()->json(['message' => 'زمان نگهداری نوبت تغییر کرد.'])->header('Cache-Control', 'no-store');
    }

    private function allowedBranches(Request $request, Centre $centre): ?array
    {
        $user = $request->user();
        abort_unless($user && $user->hasPermission('appointments.view') &&
            ($user->isSuperAdmin() || (int) $user->centre_id === (int) $centre->id), 403);
        if ($user->isSuperAdmin()) return null;
        $assignments = UserRoleCentre::where('user_id', $user->id)->where('centre_id', $centre->id)->get();
        abort_if($assignments->isEmpty(), 403);
        return $assignments->contains(fn ($a) => $a->branch_id === null) ? null
            : $assignments->pluck('branch_id')->map(fn ($id) => (int) $id)->all();
    }

    private function deskQuery(Request $request, Centre $centre, ?array $branches)
    {
        $data = $request->validate(['branch_id' => 'nullable|integer|min:1',
            'counselor_id' => 'nullable|integer|min:1', 'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d', 'status' => 'nullable|in:pending,confirmed,cancelled,completed,no_show',
            'q' => 'nullable|string|max:100']);
        $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
        if ($branchId) abort_unless(CentreBranch::where('centre_id', $centre->id)->whereKey($branchId)->exists()
            && ($branches === null || in_array($branchId, $branches, true)), 403);
        $from = Carbon::createFromFormat('!Y-m-d', $data['from'] ?? now('Asia/Tehran')->toDateString(), 'Asia/Tehran');
        $to = Carbon::createFromFormat('!Y-m-d', $data['to'] ?? $from->copy()->addMonth()->toDateString(), 'Asia/Tehran');
        abort_unless($to->greaterThanOrEqualTo($from) && $from->diffInDays($to) <= 93, 422);
        $query = Appointment::with(['client.user', 'branch', 'counselor', 'topic'])
            ->where('centre_id', $centre->id)->where('mode', 'phone')
            ->where('starts_at', '>=', $from->copy()->utc())
            ->where('starts_at', '<', $to->copy()->addDay()->utc())
            ->when($branches !== null, fn ($q) => $q->whereIn('branch_id', $branches))
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($data['counselor_id'] ?? null, fn ($q, $id) => $q->where('counselor_id', $id))
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s));
        if (!empty($data['q'])) $query->where(function ($q) use ($data) {
            $term = $data['q'];
            $q->where('appointment_number', 'like', '%'.$term.'%')
                ->orWhereHas('client.user', fn ($u) => $u->where('name', 'like', '%'.$term.'%'));
        });
        return $query;
    }

    public function desk(Request $request, Centre $centre)
    {
        $allowed = $this->allowedBranches($request, $centre);
        $branches = CentreBranch::where('centre_id', $centre->id)
            ->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))->orderBy('name')->get();
        $rows = $this->deskQuery($request, $centre, $allowed)->orderBy('starts_at')->paginate(40)->withQueryString();
        $counts = $rows->getCollection()->countBy('status');
        return view('centres.telephone-desk', compact('centre', 'branches', 'rows', 'counts'));
    }

    public function events(Request $request, Centre $centre)
    {
        $allowed = $this->allowedBranches($request, $centre);
        $rows = $this->deskQuery($request, $centre, $allowed)->orderBy('starts_at')->limit(601)->get();
        abort_if($rows->count() > 600, 422, 'بازه شلوغ است؛ شعبه یا بازه کوتاه‌تری انتخاب کنید.');
        return response()->json(['data' => $rows->map(fn ($a) => [
            'number' => $a->appointment_number, 'start' => $a->starts_at->toIso8601String(),
            'branch' => $a->branch?->name, 'counselor' => $a->counselor?->display_name,
            'status' => $a->status,
        ])->values()])->header('Cache-Control', 'private,no-store');
    }

    public function export(Request $request, Centre $centre)
    {
        $allowed = $this->allowedBranches($request, $centre);
        $query = $this->deskQuery($request, $centre, $allowed)->orderBy('starts_at')->limit(5000);
        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['شماره', 'شعبه', 'مشاور', 'زمان تهران', 'وضعیت', 'مبلغ ریال']);
            $safe = static fn ($value) => preg_match('/\A\s*[=+@\-]/u', (string) $value)
                ? "'".(string) $value : (string) $value;
            foreach ($query->get() as $a) fputcsv($out, [$safe($a->appointment_number),
                $safe($a->branch?->name), $safe($a->counselor?->display_name),
                $a->starts_at->timezone('Asia/Tehran')->format('Y-m-d H:i'),
                $a->status, $a->final_price]);
            fclose($out);
        }, 'ensha-telephone-appointments.csv', ['Cache-Control' => 'private,no-store']);
    }
}
