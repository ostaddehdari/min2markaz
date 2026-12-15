<form class="csms-form" method="POST" action="{{ route('centres.auth-sms.patterns',$centre) }}">@csrf
@php($dialogId=$entry?'pattern-'.$entry->id:'new-pattern')
@php($retry=old('_sms_dialog')===$dialogId)
<input type="hidden" name="_sms_dialog" value="{{ $dialogId }}">
@if($entry)<input type="hidden" name="id" value="{{ $entry->id }}">@endif
<label>کاربرد قالب<select name="purpose" required>@foreach($purposes as $key=>$label)<option value="{{ $key }}" @selected(($retry?old('purpose'):($entry?->purpose??$initialPurpose))===$key)>{{ $label }}</option>@endforeach</select></label>
<label>حساب پیامکی<select name="account_id" required><option value="">انتخاب حساب</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected((int)($retry?old('account_id'):$entry?->account_id)===$a->id)>{{ $a->label }} ({{ $catalog[$a->driver]['label']??$a->driver }})</option>@endforeach</select></label>
<label>عنوان قالب<input name="label" value="{{ $retry?old('label'):$entry?->label }}" placeholder="ورود به سامانه" required></label>
<label>کد قالب / شناسه پترن<input name="pattern" value="{{ $retry?old('pattern'):$entry?->pattern }}" dir="ltr" required></label>
<label>نام متغیر در قالب<input name="variable" value="{{ $retry?old('variable'):($entry?->variable??'code') }}" dir="ltr" required></label>
<label class="check"><input type="checkbox" name="is_active" value="1" @checked($retry?old('is_active'):$entry?->is_active)> فعال‌سازی قالب</label><button class="csms-btn csms-primary" type="submit">ذخیره قالب</button>
</form>
