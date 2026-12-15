<form class="csms-form" method="POST" action="{{ route('centres.auth-sms.accounts',$centre) }}">@csrf
@php($dialogId=$account?'edit-'.$account->id:'new-account')
@php($retry=old('_sms_dialog')===$dialogId)
<input type="hidden" name="_sms_dialog" value="{{ $dialogId }}">
@if($account)<input type="hidden" name="id" value="{{ $account->id }}"><input type="hidden" name="driver" value="{{ $account->driver }}">@else<label>ارائه‌دهنده<select name="driver" required><option value="">انتخاب ارائه‌دهنده</option>@foreach($catalog as $key=>$item)<option value="{{ $key }}" @selected($retry && old('driver')===$key)>{{ $item['label'] }}{{ \App\Services\AuthSmsService::supported($key)?'':' — فقط ثبت غیرفعال' }}</option>@endforeach</select></label>@endif
<label>نام حساب<input name="label" value="{{ $retry?old('label'):$account?->label }}" required placeholder="مثلاً حساب اصلی مرکز"></label>
<label>کلید API / Token<input name="api_key" type="password" autocomplete="new-password" placeholder="{{ filled($account?->api_key)?'برای حفظ کلید قبلی خالی بگذارید':'کلید API' }}"></label>
<label>شماره فرستنده (در IPPanel و فراز الزامی)<input name="sender" dir="ltr" value="{{ $retry?old('sender'):$account?->sender }}" placeholder="+983000505"></label>
<label class="check"><input type="checkbox" name="is_active" value="1" @checked($retry?old('is_active'):$account?->is_active)> فعال‌سازی حساب</label><label class="check"><input type="checkbox" name="is_service_default" value="1" @checked($retry?old('is_service_default'):$account?->is_service_default)> حساب پیش‌فرض خدمات (ارسال متن آزاد)</label><button class="csms-btn csms-primary" type="submit">{{ $account?'ذخیره حساب':'ساخت حساب' }}</button>
</form>
