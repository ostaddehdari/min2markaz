<?php

namespace App\Http\Controllers;

use App\Models\Centre;
use App\Models\CommerceBookingIntent;
use App\Models\TelephonePaymentAttempt;
use App\Services\TelephonePaymentService;
use Illuminate\Http\Request;

class TelephonePaymentController extends Controller
{
    public function checkout(Request $request, Centre $centre, TelephonePaymentService $service)
    {
        $data = $request->validate(['booking_id'=>'required|uuid',
            'wordpress_user_id'=>'required|string|max:120',
            'return_url'=>'required|url:https|max:1000']);
        $intent = CommerceBookingIntent::where('centre_id',$centre->id)
            ->where('public_id',$data['booking_id'])->firstOrFail();
        return response()->json($service->checkout($centre,$intent,
            $data['wordpress_user_id'],$data['return_url']))->header('Cache-Control','no-store');
    }

    public function receipt(Request $request, Centre $centre)
    {
        $data = $request->validate(['booking_id'=>'required|uuid',
            'wordpress_user_id'=>'required|string|max:120']);
        $intent = CommerceBookingIntent::with('appointment.branch','appointment.counselor')
            ->where('centre_id',$centre->id)->where('public_id',$data['booking_id'])
            ->where('wordpress_user_id',$data['wordpress_user_id'])->firstOrFail();
        abort_unless(data_get($intent->metadata,'booking_channel')==='telephone_stage01' && !data_get($intent->metadata,'native_site_id'),404);
        $attempt = TelephonePaymentAttempt::where('intent_id',$intent->id)->first();
        $a = $intent->appointment;
        return response()->json(['data'=>[
            'booking_id'=>$intent->public_id,
            'status'=>$attempt && $attempt->status==='pending' && $intent->expires_at->isPast()
                ? 'expired' : ($attempt?->status ?? ($intent->status==='pending' && $intent->expires_at->isPast()?'expired':$intent->status)),
            'number'=>$a->appointment_number, 'branch'=>$a->branch?->name,
            'timezone'=>$a->branch?->effectiveTimezone() ?? 'Asia/Tehran',
            'counselor'=>$a->counselor?->display_name,
            'start'=>$a->starts_at->toIso8601String(), 'amount'=>$intent->amount,
            'currency'=>$intent->currency, 'payment_reference'=>in_array($attempt?->status,['paid','paid_review'],true)?$attempt->bank_reference:null,
        ]])->header('Cache-Control','private,no-store');
    }

    public function callback(Request $request, TelephonePaymentAttempt $attempt, TelephonePaymentService $service)
    {
        $data = $request->validate(['Authority'=>'nullable|string|max:200','Status'=>'nullable|string|max:10']);
        if ($attempt->authority && ($data['Status'] ?? '')==='OK' &&
            hash_equals((string)$attempt->authority,(string)($data['Authority'] ?? ''))) {
            if (!$attempt->callback_seen_at) $attempt->update(['callback_seen_at'=>now()]);
            $service->verify($attempt);
        }
        $separator = str_contains($attempt->return_url,'?') ? '&' : '?';
        return redirect()->away($attempt->return_url.$separator.http_build_query([
            'ensha_phone_receipt'=>$attempt->intent->public_id], '', '&', PHP_QUERY_RFC3986))
            ->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
    }
}
