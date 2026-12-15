<?php
namespace App\Voip;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Resolves appointments against the existing Ensha clients -> users relationship. */
final class AppointmentResolver
{
    private function base(int $centreId, array $phones): Builder
    {
        $query = DB::table('appointments as a')
            ->join('clients as c', 'c.id', '=', 'a.client_id')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->where('a.centre_id', $centreId)
            ->whereNull('a.deleted_at')->whereNull('c.deleted_at')->whereNull('u.deleted_at')
            ->where('a.mode', 'phone')
            ->whereIn('a.status', ['confirmed', 'arrived', 'in_session'])
            ->whereIn('u.phone', $phones);
        if (config('ensha_voip.require_paid')) {
            $query->where(fn(Builder $q) => $q->where('a.payment_status', 'paid')
                ->orWhere('a.final_price', 0));
        }
        return $query->select('a.id as appointment_id', 'a.counselor_id as advisor_id',
            'a.starts_at', 'a.ends_at');
    }

    public function match(int $centreId, string $phone): array
    {
        $phones = PhoneNumbers::variants($phone);
        if (!$phones) return ['state'=>'unknown'];
        $now = CarbonImmutable::now(config('ensha_voip.timezone'));
        $window = $now->addMinutes(config('ensha_voip.early_minutes'));
        $current = $this->base($centreId, $phones)
            ->where('a.starts_at', '<=', $window->format('Y-m-d H:i:s'))
            ->where('a.ends_at', '>=', $now->format('Y-m-d H:i:s'))
            ->orderBy('a.starts_at')->limit(2)->get();
        if ($current->count() > 1) return ['state'=>'ambiguous'];
        if ($current->count() === 1) return ['state'=>'valid','appointment'=>(array)$current[0]];
        $future = $this->base($centreId, $phones)
            ->where('a.starts_at', '>', $window->format('Y-m-d H:i:s'))
            ->where('a.starts_at', '<=', $now->addDay()->format('Y-m-d H:i:s'))->exists();
        return ['state'=>$future ? 'not_yet' : 'unknown'];
    }

    public function upcoming(int $centreId): iterable
    {
        $now = CarbonImmutable::now(config('ensha_voip.timezone'));
        return DB::table('appointments as a')
            ->where('a.centre_id', $centreId)->whereNull('a.deleted_at')
            ->where('a.mode','phone')->whereIn('a.status',['confirmed','arrived'])
            ->when(config('ensha_voip.require_paid'), fn(Builder $q) => $q->where(
                fn(Builder $x) => $x->where('a.payment_status','paid')->orWhere('a.final_price',0)))
            ->where('a.ends_at', '>', $now->format('Y-m-d H:i:s'))
            ->where('a.starts_at', '<=', $now->addMinutes(config('ensha_voip.prewarm_minutes'))->format('Y-m-d H:i:s'))
            ->select('a.id as appointment_id', 'a.counselor_id as advisor_id', 'a.ends_at')
            ->orderBy('a.starts_at')->get();
    }
}
