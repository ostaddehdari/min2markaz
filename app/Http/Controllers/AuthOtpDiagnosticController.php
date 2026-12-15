<?php

namespace App\Http\Controllers;

use App\Models\{Centre,User};
use App\Rules\IranianMobile;
use App\Services\{AuthOtpInspection,AuthSmsScope};
use App\Support\PhoneNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class AuthOtpDiagnosticController extends Controller
{
    /** Only reachable through the persistent-super-admin deployment middleware. */
    public function globalDiagnostic(Request $request)
    {
        return $this->display($request, null);
    }

    public function centre(Request $request,Centre $centre)
    {
        $actor = $request->user();
        abort_unless(!$request->session()->has('impersonator_id') && $actor->hasPermission('integrations.manage')
            && ($actor->isSuperAdmin() || (int)$actor->centre_id === (int)$centre->id),403);
        return $this->display($request,$centre);
    }

    private function display(Request $request,?Centre $centre)
    {
        $phone = '';
        $result = null;
        if ($request->isMethod('POST')) {
            $raw = $request->input('diagnostic_phone');
            $request->merge(['diagnostic_phone'=>is_string($raw) ? PhoneNormalizer::normalize($raw) : '']);
            $phone = $request->validate(['diagnostic_phone'=>['required',new IranianMobile]])['diagnostic_phone'];
            if ($centre && !$this->mayInspectCentreNumber($request,$centre,$phone)) {
                // No indication of whether a number exists in a different centre or globally.
                $result = ['reason'=>'outside_visible_directory','restricted'=>true];
            } else {
                $result = AuthOtpInspection::inspect($phone);
                // A local manager may view their own global routing result, but
                // not another account's global settings or diagnostic metadata.
                if ($centre && ($result['setting_scope']??null)==='global'
                    && PhoneNormalizer::normalize(User::findOrFail($request->user()->id)->phone)!==$phone) {
                    $result = ['reason'=>'outside_visible_directory','restricted'=>true];
                }
            }
        }
        return response()->view('auth.otp-diagnostic',compact('centre','phone','result'))
            ->header('Cache-Control','private, no-store');
    }

    private function mayInspectCentreNumber(Request $request,Centre $centre,string $phone): bool
    {
        $actor = $request->user();
        $original = User::findOrFail($actor->id);
        if (PhoneNormalizer::normalize($original->phone)===$phone) return true;
        try {
            $target = AuthSmsScope::identity($phone)['user'];
            return $target && !$target->trashed()
                && $target->roleAssignments()->where('centre_id',$centre->id)->exists()
                && Gate::forUser($actor)->allows('view',$target);
        } catch (\Throwable) {
            return false;
        }
    }
}
