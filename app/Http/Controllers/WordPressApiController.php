<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AppointmentSlot;
use App\Models\Centre;
use App\Models\Client;
use App\Models\ClientIntake;
use App\Models\ExternalIdentity;
use App\Models\Role;
use App\Models\User;
use App\Services\AppointmentBookingService;
use App\Services\AppointmentRescheduleService;
use App\Services\ServiceCreditLedgerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WordPressApiController extends Controller
{
    public function availability(Request $request, Centre $centre)
    {
        $data = $request->validate(['from' => 'required|date', 'to' => 'required|date|after:from', 'topic_id' => 'nullable|integer', 'counselor_id' => 'nullable|integer']);
        $slots = AppointmentSlot::with(['topic', 'counselor'])->where('centre_id', $centre->id)->where('status', 'available')->whereColumn('booked_count','<','capacity')->where('starts_at','>',now())->where('starts_at', '>=', $data['from'])->where('starts_at', '<', $data['to'])
            ->when($data['topic_id'] ?? null, fn ($q, $id) => $q->where('topic_id', $id))->when($data['counselor_id'] ?? null, fn ($q, $id) => $q->where('counselor_id', $id))->orderBy('starts_at')->limit(300)->get();

        return response()->json(['data' => $slots->map(fn ($s) => ['id' => $s->id, 'start' => $s->starts_at->toIso8601String(), 'end' => $s->ends_at->toIso8601String(), 'topic' => ['id' => $s->topic_id, 'name' => $s->topic?->name], 'counselor' => ['id' => $s->counselor_id, 'name' => $s->counselor?->display_name], 'mode' => $s->mode])->values()]);
    }

    public function book(Request $request, Centre $centre, AppointmentBookingService $booking)
    {
        $data = $request->validate(['slot_id' => 'required|integer', 'wordpress_user_id' => 'required|string|max:120', 'first_name' => 'required|string|max:100', 'last_name' => 'required|string|max:100', 'phone' => 'required|string|max:20', 'email' => 'nullable|email|max:190', 'notes' => 'nullable|string|max:2000']);
        $slot = AppointmentSlot::where('centre_id', $centre->id)->findOrFail($data['slot_id']);
        $actorId = $this->managerActorId($centre);
        $client = $this->resolveOrCreatePortalClient($centre, $data, $actorId);
        $appointment = $booking->book($slot->id, $client->id, null, (int) $actorId, $data['notes'] ?? null, ['source' => 'wordpress']);

        return response()->json(['appointment_id' => $appointment->public_id, 'number' => $appointment->appointment_number, 'status' => $appointment->status], 201);
    }

    public function portalAppointments(Request $request, Centre $centre)
    {
        $data = $request->validate(['wordpress_user_id' => 'required|string|max:120']);
        $client = $this->portalClient($centre, $data['wordpress_user_id']);
        if (! $client) {
            return response()->json(['data' => []]);
        }

        $appointments = Appointment::query()
            ->with(['topic:id,name', 'counselor:id,name,first_name,last_name'])
            ->where('centre_id', $centre->id)
            ->where('client_id', $client->id)
            ->orderByDesc('starts_at')
            ->limit(50)
            ->get();

        return response()->json(['data' => $appointments->map(fn (Appointment $appointment) => $this->appointmentPayload($appointment))->values()]);
    }

    public function portalCancel(Request $request, Centre $centre, string $publicId, AppointmentBookingService $booking)
    {
        $data = $request->validate([
            'wordpress_user_id' => 'required|string|max:120',
            'reason' => 'required|string|min:3|max:500',
        ]);
        [$client, $appointment] = $this->portalAppointment($centre, $data['wordpress_user_id'], $publicId);
        abort_if(\App\Models\CommerceBookingIntent::where('appointment_id',$appointment->id)
            ->where('metadata->booking_channel','telephone_stage01')->exists(),409,
            'برای نوبت تلفنی از مسیر اختصاصی پرتال استفاده کنید.');
        abort_unless(in_array($appointment->status, ['pending', 'confirmed'], true) && $appointment->starts_at->isFuture(), 422, 'این نوبت دیگر از پنل مراجع قابل لغو نیست.');

        $updated = $booking->transition($appointment, 'cancelled', $this->managerActorId($centre), $data['reason']);

        return response()->json(['message' => 'نوبت لغو شد.', 'appointment' => $this->appointmentPayload($updated->load(['topic', 'counselor']))]);
    }

    public function portalReschedule(Request $request, Centre $centre, string $publicId, AppointmentRescheduleService $reschedule)
    {
        $data = $request->validate([
            'wordpress_user_id' => 'required|string|max:120',
            'slot_id' => 'required|integer',
            'reason' => 'nullable|string|max:500',
        ]);
        [$client, $appointment] = $this->portalAppointment($centre, $data['wordpress_user_id'], $publicId);
        abort_if(\App\Models\CommerceBookingIntent::where('appointment_id',$appointment->id)
            ->where('metadata->booking_channel','telephone_stage01')->exists(),409,
            'برای نوبت تلفنی از مسیر اختصاصی پرتال استفاده کنید.');
        abort_unless(in_array($appointment->status, ['pending', 'confirmed'], true) && $appointment->starts_at->isFuture(), 422, 'این نوبت دیگر از پنل مراجع قابل جابه‌جایی نیست.');
        $slot = AppointmentSlot::query()
            ->where('centre_id', $centre->id)
            ->where('topic_id', $appointment->topic_id)
            ->where('starts_at', '>', now())
            ->findOrFail($data['slot_id']);

        $updated = $reschedule->move($appointment, $slot, $this->managerActorId($centre), false, $data['reason'] ?: 'جابجایی توسط مراجع در WordPress');

        return response()->json(['message' => 'زمان نوبت تغییر کرد.', 'appointment' => $this->appointmentPayload($updated->load(['topic', 'counselor']))]);
    }

    public function portalIntake(Request $request, Centre $centre)
    {
        $data = $request->validate(['wordpress_user_id' => 'required|string|max:120']);
        $client = $this->portalClient($centre, $data['wordpress_user_id']);
        if (! $client) {
            return response()->json(['data' => null]);
        }

        return response()->json(['data' => $this->intakePayload($client->intakes()->latest('id')->first())]);
    }

    public function portalIntakeStore(Request $request, Centre $centre)
    {
        $data = $request->validate([
            'wordpress_user_id' => 'required|string|max:120',
            'status' => ['required', Rule::in(['draft', 'complete'])],
            'referral_source' => 'nullable|string|max:190',
            'presenting_concern' => 'required_if:status,complete|nullable|string|max:5000',
            'medical_notes' => 'nullable|string|max:5000',
            'preferred_contact' => ['nullable', Rule::in(['phone', 'sms', 'email', 'whatsapp'])],
            'emergency_name' => 'nullable|string|max:190',
            'emergency_phone' => 'nullable|string|max:32',
        ]);
        $client = $this->portalClient($centre, $data['wordpress_user_id']);
        abort_unless($client, 404, 'برای این حساب وردپرس هنوز پرونده‌ای در مرکز ایجاد نشده است. ابتدا یک نوبت رزرو کنید.');

        $intake = DB::transaction(function () use ($client, $data) {
            $intake = ClientIntake::query()->firstOrNew([
                'client_id' => $client->id,
                'intake_number' => 'WP-PORTAL-'.$client->id,
            ]);
            $answers = array_filter([
                'preferred_contact' => $data['preferred_contact'] ?? null,
                'emergency_name' => $data['emergency_name'] ?? null,
                'emergency_phone' => $data['emergency_phone'] ?? null,
                'source' => 'wordpress_portal',
            ], fn ($value) => $value !== null && $value !== '');
            $intake->fill([
                'intake_date' => $intake->intake_date ?: now()->toDateString(),
                'status' => $data['status'],
                'risk_level' => $intake->risk_level ?: 'unknown',
                'referral_source' => $data['referral_source'] ?? null,
                'presenting_concern' => $data['presenting_concern'] ?? null,
                'medical_notes' => $data['medical_notes'] ?? null,
                'answers' => $answers,
                'completed_by' => null,
                'completed_at' => $data['status'] === 'complete' ? now() : null,
            ])->save();
            $client->update([
                'preferred_contact' => $data['preferred_contact'] ?? $client->preferred_contact,
                'referral_source' => $data['referral_source'] ?? $client->referral_source,
                'profile_state' => $data['status'] === 'complete' ? 'complete' : $client->profile_state,
            ]);
            if (! empty($data['emergency_name']) && ! empty($data['emergency_phone'])) {
                $client->emergencyContacts()->updateOrCreate(
                    ['notes' => 'ثبت توسط مراجع در پرتال WordPress'],
                    [
                        'full_name' => $data['emergency_name'],
                        'relationship' => 'اعلام‌شده توسط مراجع',
                        'phone' => $data['emergency_phone'],
                        'priority' => 1,
                        'authorized_for_contact' => true,
                    ],
                );
            }

            return $intake->fresh();
        });

        return response()->json(['message' => $data['status'] === 'complete' ? 'فرم پذیرش ثبت نهایی شد.' : 'پیش‌نویس فرم پذیرش ذخیره شد.', 'data' => $this->intakePayload($intake)]);
    }

    public function portalCredits(Request $request, Centre $centre, ServiceCreditLedgerService $credits)
    {
        $data = $request->validate(['wordpress_user_id' => 'required|string|max:120']);
        $client = $this->portalClient($centre, $data['wordpress_user_id']);
        if (! $client) {
            return response()->json(['data' => [], 'total_available' => 0]);
        }

        $balances = $credits->balances($client);

        return response()->json([
            'data' => $balances,
            'total_available' => array_sum(array_column($balances, 'available_units')),
        ]);
    }

    public function commerceGrantCredits(Request $request, Centre $centre, ServiceCreditLedgerService $credits)
    {
        $data = $request->validate([
            'wordpress_user_id' => 'required|string|max:120',
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'phone' => 'required|string|max:20',
            'email' => 'nullable|email|max:190',
            'order_id' => 'required|string|max:120',
            'order_item_id' => 'required|string|max:120',
            'product_id' => 'nullable|integer|min:1',
            'product_name' => 'nullable|string|max:190',
            'topic_id' => 'nullable|integer|min:1',
            'units' => 'required|integer|min:1|max:1000000',
            'expiry_days' => 'nullable|integer|min:1|max:3650',
        ]);
        $actorId = $this->managerActorId($centre);
        $client = $this->resolveOrCreatePortalClient($centre, $data, $actorId);
        $externalReference = 'woocommerce:order:'.$data['order_id'].':item:'.$data['order_item_id'];
        $account = $credits->grant(
            $centre,
            $client,
            isset($data['topic_id']) ? (int) $data['topic_id'] : null,
            (int) $data['units'],
            'woocommerce',
            $externalReference,
            (string) $request->header('X-Ensha-Idempotency-Key'),
            isset($data['expiry_days']) ? (int) $data['expiry_days'] : null,
            array_filter([
                'order_id' => $data['order_id'],
                'order_item_id' => $data['order_item_id'],
                'product_id' => $data['product_id'] ?? null,
                'product_name' => $data['product_name'] ?? null,
            ], fn ($value) => $value !== null && $value !== ''),
        );

        return response()->json([
            'message' => 'اعتبار خدمت ثبت شد.',
            'credit' => [
                'id' => $account->public_id,
                'available_units' => $account->available_units,
                'granted_units' => (int) $account->granted_units,
                'expires_at' => $account->expires_at?->toIso8601String(),
            ],
        ], 201);
    }

    private function portalClient(Centre $centre, string $wordpressUserId): ?Client
    {
        return ExternalIdentity::query()
            ->where('provider', 'wordpress')
            ->where('external_id', $wordpressUserId)
            ->whereHas('client', fn ($query) => $query->where('centre_id', $centre->id)->whereNull('merged_into_id'))
            ->with('client')
            ->first()?->client;
    }

    private function resolveOrCreatePortalClient(Centre $centre, array $data, int $actorId): Client
    {
        $identity = ExternalIdentity::query()
            ->where('provider', 'wordpress')
            ->where('external_id', $data['wordpress_user_id'])
            ->whereHas('client', fn ($query) => $query->where('centre_id', $centre->id)->whereNull('merged_into_id'))
            ->with('client')
            ->first();
        if ($identity) {
            $identity->update([
                'external_email' => $data['email'] ?? $identity->external_email,
                'last_synced_at' => now(),
            ]);

            return $identity->client;
        }
        abort_if(
            ExternalIdentity::query()->where('provider', 'wordpress')->where('external_id', $data['wordpress_user_id'])->exists(),
            409,
            'این حساب WordPress قبلاً به مرکز دیگری متصل شده است.',
        );

        return DB::transaction(function () use ($data, $centre, $actorId) {
            $role = Role::query()->where('slug', 'client')->firstOrFail();
            $user = User::query()->create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'name' => trim($data['first_name'].' '.$data['last_name']),
                'phone' => $data['phone'],
                'password' => Str::random(48),
                'role' => 'client',
                'role_id' => $role->id,
                'centre_id' => $centre->id,
                'status' => 'active',
                'is_active' => true,
                'must_change_password' => true,
                'created_by' => $actorId,
            ]);
            $user->roleAssignments()->create(['role_id' => $role->id, 'centre_id' => $centre->id]);
            $client = Client::query()->create([
                'user_id' => $user->id,
                'centre_id' => $centre->id,
                'client_code' => 'WP-'.Str::upper(Str::random(10)),
                'status' => 'active',
                'profile_state' => 'minimal',
                'created_by' => $actorId,
            ]);
            ExternalIdentity::query()->create([
                'client_id' => $client->id,
                'provider' => 'wordpress',
                'external_id' => $data['wordpress_user_id'],
                'external_email' => $data['email'] ?? null,
                'linked_at' => now(),
                'last_synced_at' => now(),
            ]);

            return $client;
        });
    }

    private function portalAppointment(Centre $centre, string $wordpressUserId, string $publicId): array
    {
        $client = $this->portalClient($centre, $wordpressUserId);
        abort_unless($client, 404, 'پرونده مراجع پیدا نشد.');
        $appointment = Appointment::query()
            ->where('centre_id', $centre->id)
            ->where('client_id', $client->id)
            ->where('public_id', $publicId)
            ->firstOrFail();

        return [$client, $appointment];
    }

    private function managerActorId(Centre $centre): int
    {
        $actorId = DB::table('user_role_centres as urc')
            ->join('roles as r', 'r.id', '=', 'urc.role_id')
            ->where('urc.centre_id', $centre->id)
            ->whereIn('r.slug', ['manager', 'super_admin'])
            ->orderByRaw("CASE WHEN r.slug = 'manager' THEN 0 ELSE 1 END")
            ->value('urc.user_id');
        abort_unless($actorId, 422, 'مدیر مرکز برای انجام عملیات عمومی مشخص نشده است.');

        return (int) $actorId;
    }

    private function appointmentPayload(Appointment $appointment): array
    {
        $mutable = in_array($appointment->status, ['pending', 'confirmed'], true) && $appointment->starts_at->isFuture();

        return [
            'id' => $appointment->public_id,
            'number' => $appointment->appointment_number,
            'status' => $appointment->status,
            'status_label' => $appointment->status_snapshot ?: $appointment->status,
            'payment_status'=>$appointment->payment_status, 'paid_amount'=>(int)$appointment->paid_amount, 'balance_amount'=>(int)$appointment->balance_amount,
            'start' => $appointment->starts_at->toIso8601String(),
            'end' => $appointment->ends_at->toIso8601String(),
            'mode' => $appointment->mode,
            'topic' => ['id' => $appointment->topic_id, 'name' => $appointment->topic?->name ?: $appointment->topic_name_snapshot],
            'counselor' => ['id' => $appointment->counselor_id, 'name' => $appointment->counselor?->display_name ?: $appointment->counselor?->name],
            'can_cancel' => $mutable,
            'can_reschedule' => $mutable,
        ];
    }

    private function intakePayload(?ClientIntake $intake): ?array
    {
        if (! $intake) {
            return null;
        }

        return [
            'status' => $intake->status,
            'referral_source' => $intake->referral_source,
            'presenting_concern' => $intake->presenting_concern,
            'medical_notes' => $intake->medical_notes,
            'preferred_contact' => data_get($intake->answers, 'preferred_contact'),
            'emergency_name' => data_get($intake->answers, 'emergency_name'),
            'emergency_phone' => data_get($intake->answers, 'emergency_phone'),
            'completed_at' => $intake->completed_at?->toIso8601String(),
        ];
    }
}
