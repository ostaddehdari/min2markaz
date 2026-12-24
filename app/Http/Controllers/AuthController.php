<?php

namespace App\Http\Controllers;

use App\Models\Centre;
use App\Models\AuthSmsSetting;
use App\Models\AuthSmsChallenge;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\CentreBranch;
use App\Models\Role;
use App\Models\User;
use App\Rules\IranianMobile;
use App\Rules\IranianNationalId;
use App\Support\Audit;
use App\Support\PhoneNormalizer;
use App\Support\SessionRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        return auth()->check() ? redirect()->route('dashboard') : view('auth.login', ['otpReady'=>true,'passwordFirst'=>request()->query('method')==='password' || (session()->has('errors') && old('phone')),'loginCentres'=>Centre::where('is_active',true)->where('is_demo',false)->orderBy('name')->get(['id','name'])]);
    }

    public function login(Request $request): RedirectResponse
    {
        $request->merge(['phone' => PhoneNormalizer::normalize((string) $request->input('phone'))]);
        $credentials = $request->validate([
            'phone' => ['required', function($attribute,$value,$fail) { if (preg_match('/^000[0-9]{8}$/D',(string)$value)) { if (!User::where('phone',$value)->where('metadata->demo_account',true)->exists()) $fail('شناسه ورود معتبر نیست.'); } else (new IranianMobile)->validate($attribute,$value,$fail); }],
            'password' => ['required', 'string', 'min:6'],
        ], [], ['phone' => 'شماره تلفن', 'password' => 'رمز عبور']);

        if (! Auth::attempt([
            'phone' => $credentials['phone'],
            'password' => $credentials['password'],
            'is_active' => true,
            'status' => 'active',
        ], $request->boolean('remember'))) {
            Audit::record('ورود ناموفق', $request, 'warning', ['phone' => $credentials['phone']]);

            return back()->withErrors(['phone' => 'شماره تلفن یا رمز عبور صحیح نیست.'])->withInput($request->only('phone'));
        }

        if (! $request->user()->roleAssignments()->whereHas('role',fn($query)=>$query->where('is_active',true))->exists()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors(['phone' => 'ورود به این حساب در حال حاضر امکان‌پذیر نیست.']);
        }

        return $this->finishLogin($request);
    }

    public function finishLogin(Request $request): RedirectResponse
    {
        $request->session()->forget(['auth_otp_token','auth_otp_verified','mind2.registration_centre']);
        $request->session()->regenerate();
        SessionRegistry::putRevision($request, $request->user());
        $request->user()->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->saveQuietly();
        SessionRegistry::record($request, $request->user());
        Audit::record('ورود موفق', $request, 'info', [], $request->user(), 'auth.login');

        return $request->user()->roleAssignments()->count() > 1 ? redirect()->route('account.roles') : redirect()->intended(route('dashboard'));
    }

    public function showRegister(): View|RedirectResponse
    {
        if (auth()->check()) return redirect()->route('dashboard');
        $verified=AuthOtpController::verifiedRegistration(request());
        if(!$verified) return redirect()->route('login');
        return view('auth.register',['verifiedPhone'=>$verified?->phone]);
    }

    public function register(Request $request): RedirectResponse
    {
        abort_if(auth()->check(),403);
        $verified=AuthOtpController::verifiedRegistration($request);
        if(!$verified) return redirect()->route('login')->withErrors(['phone'=>'ابتدا شماره موبایل را تأیید کنید.']);
        if($verified) $request->merge(['phone'=>$verified->phone]);
        $request->merge([
            'phone' => PhoneNormalizer::normalize((string) $request->input('phone')),
            'national_id' => PhoneNormalizer::normalizeDigits((string) $request->input('national_id')),
        ]);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'national_id' => ['required', new IranianNationalId, 'unique:users,national_id'],
            'phone' => ['required', new IranianMobile, 'unique:users,phone'],
            'password' => [$verified ? 'nullable' : 'required', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()->symbols()],
        ]);

        // OTP registrants may skip a backup password. A random unusable-by-default password preserves the existing schema.
        if(empty($data['password'])) $data['password']=Str::random(64);
        $clientRole = Role::query()->where('slug', 'client')->where('is_active',true)->firstOrFail();
        $defaultCentre = Centre::query()->where('is_active', true)->findOrFail($verified->centre_id);
        abort_if($request->session()->has('mind2.registration_centre') && (int)$request->session()->get('mind2.registration_centre')!==(int)$defaultCentre->id,409);

        $user = DB::transaction(function() use($verified,$data,$clientRole,$defaultCentre) {
        $settings=AuthSmsSetting::whereKey($verified->setting_id)->lockForUpdate()->firstOrFail()->resolved();
        if(!$settings->ready() || !$settings->registration_enabled || $verified->revision!==$settings->revision || (int)$settings->centre_id!==(int)$defaultCentre->id || \App\Services\AuthSmsScope::identity($verified->phone)['reason']!=='not_found') abort(409,'تنظیمات ورود تغییر کرده است؛ دوباره شماره را تأیید کنید.');
        if($verified && AuthSmsChallenge::whereKey($verified->id)->where('status','verified')->where('expires_at','>',now())->update(['status'=>'consumed'])!==1) abort(409,'کد ثبت‌نام منقضی یا مصرف شده است.');
        $user = User::create([
            ...$data,
            'name' => trim($data['first_name'].' '.$data['last_name']),
            'role' => 'client',
            'role_id' => $clientRole->id,
            'centre_id' => $defaultCentre?->id,
            'is_active' => true,
            'status' => 'active',
            'status_changed_at' => now(),
            'password_changed_at' => now(),
            'must_change_password' => false,
        ]);

        $user->roleAssignments()->create([
            'role_id'=>$clientRole->id,
            'centre_id'=>$defaultCentre?->id,
            'branch_id'=>$defaultCentre ? CentreBranch::where('centre_id',$defaultCentre->id)->where('is_default',true)->value('id') : null,
        ]);
        return $user;
        });
        $request->session()->forget(['auth_otp_token','auth_otp_verified','mind2.registration_centre']);
        Auth::login($user);
        $request->session()->regenerate();
        SessionRegistry::putRevision($request, $user);
        SessionRegistry::record($request, $user);
        Audit::record('ثبت‌نام مراجعه‌کننده', $request, 'info', ['user_id' => $user->id], $user, 'auth.register');

        return redirect()->intended(route('dashboard'))->with('success', 'حساب مراجعه‌کننده با موفقیت ساخته شد.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Audit::record('خروج از سامانه', $request);
        SessionRegistry::revokeCurrent($request, 'logout');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public static function normalizePhone(string $phone): string
    {
        return PhoneNormalizer::normalize($phone);
    }
}

