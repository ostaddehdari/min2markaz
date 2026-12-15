<?php

namespace App\Services;

use App\Models\Centre;
use App\Models\Client;
use App\Models\ServiceCreditAccount;
use App\Models\ServiceCreditEntry;
use App\Models\ServiceTopic;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ServiceCreditLedgerService
{
    public function grant(
        Centre $centre,
        Client $client,
        ?int $topicId,
        int $units,
        string $source,
        string $externalReference,
        string $idempotencyKey,
        ?int $expiryDays = null,
        array $metadata = [],
    ): ServiceCreditAccount {
        if ((int) $client->centre_id !== (int) $centre->id) {
            abort(404);
        }
        if ($units < 1 || $units > 1000000) {
            throw ValidationException::withMessages(['units' => 'تعداد اعتبار باید بین ۱ تا ۱٬۰۰۰٬۰۰۰ باشد.']);
        }
        if ($topicId && ! ServiceTopic::query()->whereKey($topicId)->whereHas('category', fn ($query) => $query->where('centre_id', $centre->id))->exists()) {
            throw ValidationException::withMessages(['topic_id' => 'خدمت انتخاب‌شده متعلق به این مرکز نیست.']);
        }

        $referenceHash = hash('sha256', $externalReference);

        try {
            return DB::transaction(function () use ($centre, $client, $topicId, $units, $source, $externalReference, $referenceHash, $idempotencyKey, $expiryDays, $metadata) {
                $existing = ServiceCreditAccount::query()
                    ->where('centre_id', $centre->id)
                    ->where('source', $source)
                    ->where('external_reference_hash', $referenceHash)
                    ->lockForUpdate()
                    ->first();
                if ($existing) {
                    return $this->validatedExisting($existing, $client, $topicId, $units, $externalReference);
                }

                $account = ServiceCreditAccount::query()->create([
                    'public_id' => (string) Str::uuid(),
                    'centre_id' => $centre->id,
                    'client_id' => $client->id,
                    'topic_id' => $topicId,
                    'source' => $source,
                    'external_reference' => $externalReference,
                    'external_reference_hash' => $referenceHash,
                    'granted_units' => $units,
                    'consumed_units' => 0,
                    'status' => 'active',
                    'expires_at' => $expiryDays ? now()->addDays($expiryDays) : null,
                    'metadata' => $metadata,
                ]);
                ServiceCreditEntry::query()->create([
                    'public_id' => (string) Str::uuid(),
                    'centre_id' => $centre->id,
                    'account_id' => $account->id,
                    'client_id' => $client->id,
                    'type' => 'grant',
                    'signed_units' => $units,
                    'idempotency_key' => $idempotencyKey,
                    'external_reference' => $externalReference,
                    'metadata' => $metadata,
                    'occurred_at' => now(),
                ]);

                return $account->load('topic');
            }, 3);
        } catch (QueryException $exception) {
            if (! $this->isUniqueConstraintViolation($exception)) {
                throw $exception;
            }
            $existing = ServiceCreditAccount::query()
                ->where('centre_id', $centre->id)
                ->where('source', $source)
                ->where('external_reference_hash', $referenceHash)
                ->first();
            if (! $existing) {
                throw $exception;
            }

            return $this->validatedExisting($existing, $client, $topicId, $units, $externalReference);
        }
    }

    public function balances(Client $client): array
    {
        $accounts = ServiceCreditAccount::query()
            ->with('topic:id,name')
            ->where('client_id', $client->id)
            ->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->whereColumn('consumed_units', '<', 'granted_units')
            ->orderByRaw('expires_at IS NULL')
            ->orderBy('expires_at')
            ->get();

        return $accounts->map(fn (ServiceCreditAccount $account) => [
            'id' => $account->public_id,
            'topic' => $account->topic ? ['id' => $account->topic_id, 'name' => $account->topic->name] : null,
            'granted_units' => (int) $account->granted_units,
            'consumed_units' => (int) $account->consumed_units,
            'available_units' => $account->available_units,
            'expires_at' => $account->expires_at?->toIso8601String(),
            'source' => $account->source,
        ])->values()->all();
    }

    private function validatedExisting(ServiceCreditAccount $existing, Client $client, ?int $topicId, int $units, string $externalReference): ServiceCreditAccount
    {
        $same = (int) $existing->client_id === (int) $client->id
            && ($existing->topic_id ? (int) $existing->topic_id : null) === $topicId
            && (int) $existing->granted_units === $units
            && hash_equals((string) $existing->external_reference, $externalReference);
        if (! $same) {
            throw ValidationException::withMessages(['external_reference' => 'مرجع خرید قبلاً برای اعتبار دیگری استفاده شده است.']);
        }

        return $existing->load('topic');
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        return in_array((string) $exception->getCode(), ['23000', '23505'], true)
            || str_contains(strtolower($exception->getMessage()), 'unique constraint');
    }
}
