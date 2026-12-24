<?php

namespace App\Services;

use App\Models\AppointmentSlot;
use App\Models\Centre;
use App\Models\Client;
use App\Models\CommerceBookingIntent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CommerceBookingService
{
    public function create(Centre $centre, Client $client, AppointmentSlot $slot, User $actor, string $wordpressUserId, ?string $notes = null, bool $telephoneHold = false, ?int $nativeSiteId = null): CommerceBookingIntent
    {
        // Every new checkout also releases every expired hold in this centre,
        // so a buyer never has to wait for the original customer to return.
        $this->expirePending($centre, null, $actor);
        abort_unless((int) $slot->centre_id === (int) $centre->id, 404);

        return DB::transaction(function () use ($centre, $client, $slot, $actor, $wordpressUserId, $notes, $telephoneHold, $nativeSiteId) {
            $appointment = app(AppointmentBookingService::class)->book(
                $slot->id,
                $client->id,
                null,
                $actor->id,
                $notes,
                ['source' => $nativeSiteId && $slot->mode !== 'phone' ? 'mind2_native_hold' : ($telephoneHold ? 'wordpress_telephone_hold' : 'wordpress_checkout')],
            );

            return CommerceBookingIntent::create([
                'public_id' => (string) Str::uuid(),
                'centre_id' => $centre->id,
                'client_id' => $client->id,
                'appointment_id' => $appointment->id,
                'slot_id' => $slot->id,
                'wordpress_user_id' => $wordpressUserId,
                'status' => 'pending',
                'amount' => (int) $appointment->final_price,
                'currency' => $appointment->currency ?: 'IRR',
                'expires_at' => now()->addMinutes($telephoneHold ? 20 : 45),
                'metadata' => ['appointment_number' => $appointment->appointment_number,
                    'booking_channel' => $telephoneHold ? 'telephone_stage01' : 'woocommerce', 'native_site_id'=>$nativeSiteId],
            ])->fresh(['appointment.topic', 'appointment.counselor']);
        }, 3);
    }

    public function confirm(CommerceBookingIntent $intent, Centre $centre, User $actor, string $wordpressUserId, string $orderId, array $metadata = []): CommerceBookingIntent
    {
        abort_if(data_get($intent->metadata, 'booking_channel') === 'telephone_stage01', 409,
            'تأیید نوبت تلفنی فقط پس از راستی‌آزمایی پرداخت در لاراول مجاز است.');
        return DB::transaction(function () use ($intent, $centre, $actor, $wordpressUserId, $orderId, $metadata) {
            $intent = CommerceBookingIntent::query()->lockForUpdate()->findOrFail($intent->id);
            $this->assertOwner($intent, $centre, $wordpressUserId);
            $orderHash = hash('sha256', $orderId);
            $existing = CommerceBookingIntent::query()
                ->where('centre_id', $centre->id)->where('external_order_hash', $orderHash)
                ->whereKeyNot($intent->id)->exists();
            if ($existing) {
                throw ValidationException::withMessages(['order_id' => 'این سفارش قبلاً برای رزرو دیگری ثبت شده است.']);
            }
            if ($intent->status === 'confirmed') {
                abort_unless(hash_equals((string) $intent->external_order_hash, $orderHash), 409, 'شناسه سفارش با تأیید قبلی تطابق ندارد.');

                return $intent->fresh(['appointment.topic', 'appointment.counselor']);
            }
            if ($intent->status !== 'pending' || $intent->expires_at->isPast()) {
                throw ValidationException::withMessages(['booking' => 'مهلت پرداخت این رزرو پایان یافته است.']);
            }

            $appointment = $intent->appointment()->lockForUpdate()->firstOrFail();
            if ((int) $intent->amount > 0) {
                app(PaymentLedgerService::class)->postExternalPayment(
                    $appointment,
                    $actor,
                    (int) $intent->amount,
                    'woocommerce:'.$orderId,
                    'wc-booking-'.hash('sha256', $centre->id.':'.$orderId),
                    $metadata,
                );
            }
            if ($appointment->status === 'pending') {
                app(AppointmentBookingService::class)->transition($appointment, 'confirmed', $actor->id, 'تأیید پرداخت WooCommerce');
            }
            $intent->update([
                'status' => 'confirmed', 'external_order_id' => $orderId,
                'external_order_hash' => $orderHash, 'confirmed_at' => now(),
                'metadata' => array_merge($intent->metadata ?? [], $metadata),
            ]);

            return $intent->fresh(['appointment.topic', 'appointment.counselor']);
        }, 3);
    }

    public function cancel(CommerceBookingIntent $intent, Centre $centre, User $actor, string $wordpressUserId, string $reason): CommerceBookingIntent
    {
        return DB::transaction(function () use ($intent, $centre, $actor, $wordpressUserId, $reason) {
            $intent = CommerceBookingIntent::query()->lockForUpdate()->findOrFail($intent->id);
            $this->assertOwner($intent, $centre, $wordpressUserId);
            if ($intent->status !== 'pending') {
                return $intent;
            }
            $appointment = $intent->appointment()->lockForUpdate()->firstOrFail();
            if ($appointment->status === 'pending') {
                app(AppointmentBookingService::class)->transition($appointment, 'cancelled', $actor->id, $reason);
            }
            $intent->update(['status' => 'cancelled', 'cancelled_at' => now()]);

            return $intent->fresh(['appointment.topic', 'appointment.counselor']);
        }, 3);
    }

    public function expirePending(Centre $centre, ?string $wordpressUserId, User $actor, bool $telephoneOnly = false): int
    {
        $query = CommerceBookingIntent::query()->where('centre_id', $centre->id)
            ->where('status', 'pending')->where('expires_at', '<=', now())
            ->when($telephoneOnly, fn ($builder) => $builder->where('metadata->booking_channel', 'telephone_stage01'))
            ->when($wordpressUserId, fn ($builder) => $builder->where('wordpress_user_id', $wordpressUserId));
        $count = 0;
        foreach ($query->limit(100)->get() as $intent) {
            $this->cancel($intent, $centre, $actor, $intent->wordpress_user_id,
                data_get($intent->metadata, 'booking_channel') === 'telephone_stage01'
                    ? 'انقضای نگهداری موقت نوبت تلفنی' : 'انقضای مهلت پرداخت WooCommerce');
            $count++;
        }

        return $count;
    }

    private function assertOwner(CommerceBookingIntent $intent, Centre $centre, string $wordpressUserId): void
    {
        abort_unless((int) $intent->centre_id === (int) $centre->id && hash_equals((string) $intent->wordpress_user_id, $wordpressUserId), 404);
    }
}
