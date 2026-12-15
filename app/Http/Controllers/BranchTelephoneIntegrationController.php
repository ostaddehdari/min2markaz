<?php

namespace App\Http\Controllers;

use App\Models\BranchIntegration;
use App\Models\Centre;
use App\Models\CentreBranch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BranchTelephoneIntegrationController extends Controller
{
    private function authorizeCentre(Request $request, Centre $centre): void
    {
        abort_unless($request->user()->hasPermission('integrations.manage') &&
            ($request->user()->isSuperAdmin() || (int)$request->user()->centre_id === (int)$centre->id), 403);
    }

    public function index(Request $request, Centre $centre)
    {
        $this->authorizeCentre($request, $centre);
        $branches = CentreBranch::where('centre_id', $centre->id)->orderByDesc('is_default')->get();
        $configs = BranchIntegration::where('centre_id', $centre->id)->get()->groupBy('branch_id');
        return view('centres.telephone-booking-integrations', compact('centre', 'branches', 'configs'));
    }

    public function update(Request $request, Centre $centre, CentreBranch $branch, string $category)
    {
        $this->authorizeCentre($request, $centre);
        abort_unless((int)$branch->centre_id === (int)$centre->id && in_array($category, ['payment','sms'], true), 404);
        $data = $request->validate([
            'driver' => ['required', Rule::in($category === 'payment' ? ['zarinpal'] : ['sms_kavenegar','sms_ippanel'])],
            'enabled'=>'nullable|boolean',
            'merchant_id'=>'nullable|uuid', 'api_key'=>'nullable|string|max:2000',
            'sender'=>'nullable|string|max:50', 'notify_phone'=>'nullable|regex:/^09\d{9}$/',
        ]);
        $config = BranchIntegration::firstOrNew(['branch_id'=>$branch->id, 'category'=>$category]);
        $secrets = $config->secret_payload ?: [];
        $secretKey = $category === 'payment' ? 'merchant_id' : 'api_key';
        if ($config->exists && $config->driver !== $data['driver'] && empty($data[$secretKey]))
            throw ValidationException::withMessages([$secretKey=>'برای تغییر ارائه‌دهنده، کلید جدید را وارد کنید.']);
        if (!empty($data[$secretKey])) $secrets[$secretKey] = trim($data[$secretKey]);
        if ($request->boolean('enabled') && empty($secrets[$secretKey]))
            throw ValidationException::withMessages([$secretKey=>'برای فعال‌سازی، اطلاعات اتصال شعبه را وارد کنید.']);
        if ($request->boolean('enabled') && $category === 'sms' && empty($data['sender']))
            throw ValidationException::withMessages(['sender'=>'شماره فرستنده پیامک الزامی است.']);
        DB::transaction(function () use ($config, $centre, $branch, $category, $data, $secrets, $request) {
            $config->centre_id = $centre->id; $config->branch_id = $branch->id;
            $config->category = $category; $config->driver = $data['driver'];
            $config->secret_payload = $secrets;
            $config->settings = $category === 'sms' ? ['sender'=>$data['sender'] ?? '',
                'notify_phone'=>$data['notify_phone'] ?? ''] : [];
            $config->is_active = $request->boolean('enabled');
            $config->save();
        });
        return back()->with('success','اتصال این شعبه ذخیره شد؛ کلید و مرچنت در صفحه نمایش داده نمی‌شوند.');
    }
}
