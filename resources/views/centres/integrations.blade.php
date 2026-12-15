@extends('layouts.app',['title'=>'مرکز اتصالات و یکپارچه‌سازی'])
@push('head')
<style>
.integration-hub{direction:rtl;max-width:1500px;margin:auto;padding:15px 5px 35px;color:#25354e}.ih-hero{background:linear-gradient(115deg,#192840,#2d4260);color:#fff;border-radius:20px;padding:27px 30px;display:flex;justify-content:space-between;gap:20px;align-items:center}.ih-hero h2{margin:7px 0;font-size:24px}.ih-hero p{color:#dae5ee;font-size:13px;margin:0}.ih-summary{font-size:12px;padding:9px 13px;background:#ffffff1b;border:1px solid #ffffff33;border-radius:12px}.ih-tabs{display:flex;flex-wrap:wrap;gap:10px;margin:18px 0;padding:8px;background:#f0f4f8;border-radius:16px}.ih-tab{border:0;background:transparent;padding:12px 22px;cursor:pointer;border-radius:11px;color:#40516a;font-weight:750;font:inherit}.ih-tab[aria-selected=true]{background:#fff;color:#116d62;box-shadow:0 1px 8px #19304c17}.ih-category{display:none}.ih-category.is-visible{display:block}.ih-group-head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin:18px 0}.ih-group-head h3{margin:0;font-size:18px}.ih-group-head p{margin:5px 0 0;color:#6b7888;font-size:12px}.ih-search{max-width:310px;width:100%;padding:11px 13px;border:1px solid #d9e1eb;border-radius:10px}.ih-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:15px}.ih-card{background:#fff;border:1px solid #dde5ee;border-radius:15px;padding:18px;box-shadow:0 3px 14px #17243807}.ih-card.is-active{border-color:#399e85;box-shadow:0 0 0 1px #399e8524}.ih-head{display:flex;justify-content:space-between;align-items:flex-start;gap:8px}.ih-head h4{margin:0 0 6px;font-size:15px}.ih-status{font-size:11px;border-radius:18px;background:#eef2f6;padding:5px 9px;color:#65748a;white-space:nowrap}.ih-status.is-on{background:#dcf7e9;color:#147650}.ih-warning{display:block;font-size:11px;color:#9a5b18;margin-top:5px}.ih-form{margin-top:13px;display:grid;grid-template-columns:1fr 1fr;gap:10px}.ih-form label{font-size:11px;color:#536174;display:flex;flex-direction:column;gap:5px}.ih-form input{border:1px solid #dae2eb;border-radius:9px;padding:9px;min-width:0;width:100%;font-size:12px}.ih-form .ih-wide{grid-column:1/-1}.ih-opts{display:flex;flex-direction:row!important;align-items:center;gap:7px!important;font-weight:650}.ih-opts input{width:auto}.ih-actions{display:flex;gap:7px;align-items:center;margin-top:11px}.ih-btn{border:1px solid #d1dce7;border-radius:9px;background:#fff;color:#36495e;padding:9px 13px;font-size:12px;cursor:pointer}.ih-btn-primary{background:#117a69;border-color:#117a69;color:white}.ih-note{margin-top:14px;padding:12px 15px;border-radius:11px;border:1px solid #e4e9ee;background:#f9fafb;font-size:12px;color:#536174}.ih-number-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}.ih-number{border:1px solid #dfe6ee;border-radius:12px;background:#fff;padding:15px}.ih-number strong{display:block;direction:ltr;text-align:right;font-size:17px}.ih-number small{color:#64758b}.ih-number form{margin-top:10px}.ih-subtitle{font-size:11px;color:#69788e}.ih-hidden{display:none!important}@media(max-width:640px){.ih-hero{display:block}.ih-form{grid-template-columns:1fr}.ih-tabs{gap:3px}.ih-tab{padding:10px 12px}}

/* 0.44.16: compact featured catalog and on-demand provider enrollment. */
.ih-group-actions{display:flex;flex-wrap:wrap;align-items:center;gap:9px}.ih-feature-note{font-size:11px;color:#64748b}
.ih-card[data-ih-card]{transition:box-shadow .16s,border-color .16s}.ih-card[data-ih-card]:hover{box-shadow:0 8px 24px #203a5e12}
.ih-add-panel{margin:0 0 18px;padding:20px;background:linear-gradient(135deg,#f5fbfa,#f8fafd);border:1px solid #b7d5cf;border-radius:17px}
.ih-add-panel[hidden]{display:none!important}.ih-add-header{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;margin-bottom:14px}.ih-add-header h4{margin:0;font-size:16px;color:#194d48}.ih-add-header p{margin:5px 0 0;font-size:12px;color:#64748b}
.ih-add-selector{display:grid;grid-template-columns:minmax(180px,1fr) minmax(230px,1.5fr);gap:10px;margin-bottom:13px}.ih-add-selector label{display:flex;flex-direction:column;gap:5px;font-size:12px;color:#42566a}.ih-add-selector input,.ih-add-selector select{width:100%;min-width:0;border:1px solid #ccd9e5;border-radius:9px;padding:10px;background:white;font:inherit;font-size:13px}
.ih-provider-note{margin:9px 0 2px;padding:9px 12px;border:1px solid #d7e4ee;border-radius:9px;font-size:12px;background:white;color:#526578}.ih-provider-note.is-unavailable{color:#975b12;background:#fff9eb;border-color:#f0d9a2}
.ih-add-panel .ih-form{margin-top:12px}.ih-add-panel .ih-actions{justify-content:flex-start}.ih-add-panel .ih-btn:disabled{opacity:.48;cursor:not-allowed}
.ih-card-caption{font-size:12px;color:#66768a;margin:5px 0 13px}.ih-count{font-size:11px;display:inline-flex;align-items:center;background:#e8f0f5;border-radius:12px;padding:3px 8px;color:#51667c}
.ih-phone-header{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px}
@media(max-width:720px){.ih-add-selector{grid-template-columns:1fr}.ih-group-head{align-items:flex-start;flex-direction:column}.ih-group-actions{width:100%;justify-content:space-between}.ih-add-panel{padding:14px}}
</style>
@endpush
@section('content')
<div class="integration-hub">
<div class="ih-hero"><div><div class="ih-subtitle" style="color:#b5cadb">ENSHA / INTEGRATION HUB</div><h2>مرکز اتصالات و یکپارچه‌سازی</h2><p>تنظیم مستقل سرویس‌های پیامک، پرداخت، هوش مصنوعی و شماره‌های مجازی برای {{ $centre->name }}</p></div><div class="ih-summary">کلیدها رمزگذاری‌شده و مخفی هستند<br>سرویس اختصاصی مرکز بر سرویس سراسری اولویت دارد</div></div>
@if(session('success'))<div class="ih-note" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="ih-note" role="alert" style="color:#ab3030;border-color:#f3aaaa">{{ $errors->first() }}</div>@endif
<div class="ih-note"><a class="ih-btn ih-btn-primary" href="{{ route('centres.auth-sms.index',$centre) }}">تنظیمات بیشتر پیامک و ورود ←</a> تنها مسیر مدیریت حساب‌ها، قالب‌های پیام، سیاست ورود و گزارش ارسال.</div>
<div class="ih-tabs" role="tablist" aria-label="دسته سرویس‌ها">
@foreach(['payment'=>'<span>▣</span> درگاه بانکی','ai'=>'<span>✧</span> هوش مصنوعی','phone'=>'<span>☎</span> تلفن ابری VoIP'] as $cat=>$title)
<button class="ih-tab" type="button" role="tab" data-ih-tab="{{ $cat }}" aria-selected="{{ $loop->first?'true':'false' }}">{!! $title !!}</button>
@endforeach
</div>
@php
// The catalog is still complete, but only three primary choices are shown initially.
$featured = [
    'payment'=>['zarinpal','mellat','pasargad'],
    'ai'=>['ai_openai','ai_gemini','ai_claude'],
];
$addLabels=['payment'=>'افزودن درگاه بانکی','ai'=>'افزودن سرویس هوش مصنوعی'];
@endphp
@foreach(['payment'=>'پرداخت بانکی و اینترنتی','ai'=>'سرویس‌های هوش مصنوعی'] as $cat=>$heading)
@php
$hiddenChoices=array_filter($catalog,fn($provider,$driver)=>$provider['category']===$cat && !in_array($driver,$featured[$cat],true) && !$integrations->has($driver) && !$shared->has($driver),ARRAY_FILTER_USE_BOTH);
@endphp
<section class="ih-category {{ $loop->first?'is-visible':'' }}" data-ih-category="{{ $cat }}" role="tabpanel">
<div class="ih-group-head"><div><h3>{{ $heading }}</h3><p>سه ارائه‌دهنده اصلی نمایش داده می‌شوند؛ سایر سرویس‌ها را از «افزودن جدید» انتخاب کنید.</p></div>
<div class="ih-group-actions"><input class="ih-search" type="search" placeholder="جست‌وجو در کارت‌های موجود…" aria-label="جست‌وجو در کارت‌های {{ $heading }}" data-ih-search="{{ $cat }}"><button class="ih-btn ih-btn-primary" type="button" data-ih-add-toggle="{{ $cat }}" aria-expanded="false" aria-controls="ih-add-{{ $cat }}">＋ {{ $addLabels[$cat] }}</button></div></div>
<div id="ih-add-{{ $cat }}" class="ih-add-panel" data-ih-add-panel="{{ $cat }}" hidden>
  <div class="ih-add-header"><div><h4>{{ $addLabels[$cat] }}</h4><p>یکی از ارائه‌دهندگان فهرست را پیدا و انتخاب کنید، سپس تنظیمات اختصاصی مرکز را ذخیره کنید.</p></div><button type="button" class="ih-btn" data-ih-add-close="{{ $cat }}" aria-label="بستن فرم">✕ بستن</button></div>
  <div class="ih-add-selector">
    <label>جست‌وجوی نام ارائه‌دهنده<input type="search" data-ih-provider-filter="{{ $cat }}" placeholder="بخشی از نام سرویس…" autocomplete="off"></label>
    <label>انتخاب ارائه‌دهنده
      <select required name="provider_driver" data-ih-provider-pick="{{ $cat }}" form="ih-extra-form-{{ $cat }}"><option value="">یک سرویس انتخاب کنید…</option>
      @foreach($hiddenChoices as $driver=>$provider)<option value="{{ $driver }}" data-supported="{{ $provider['supported']?'1':'0' }}" @selected(old('provider_driver')===$driver)>{{ $provider['label'] }}</option>@endforeach
      </select>
    </label>
  </div>
  <div class="ih-provider-note" data-ih-provider-note="{{ $cat }}" aria-live="polite">بعد از انتخاب سرویس، مشخصات اتصال آن را وارد کنید. سرویس‌های فاقد آداپتور فقط به‌صورت غیرفعال ذخیره می‌شوند.</div>
  <form id="ih-extra-form-{{ $cat }}" method="POST" action="{{ route('centres.integrations.update',[$centre,'__DRIVER__']) }}" data-ih-new-form="{{ $cat }}" data-action-template="{{ route('centres.integrations.update',[$centre,'__DRIVER__']) }}" class="ih-form">
    @csrf @method('PUT')
    
    @if($cat==='ai')<label>شناسه مدل<input name="model" placeholder="شناسه دقیق مدل"></label><label>Organization (اختیاری)<input name="organization"></label>@endif
    @if($cat==='ai')<label class="ih-wide">Endpoint سفارشی (در صورت نیاز)<input name="endpoint" type="url" placeholder="https://api.example.com/…"></label>@endif
    @if($cat==='payment')<label>Merchant ID<input name="merchant_id" type="password" autocomplete="new-password" placeholder="شناسه پذیرنده"></label><label>Terminal ID<input name="terminal_id" type="password" autocomplete="new-password"></label><label>نام کاربری<input name="username" type="password" autocomplete="new-password"></label><label>رمز پذیرنده<input name="password" type="password" autocomplete="new-password"></label>@endif
    @if($cat!=='payment')<label class="ih-wide">API Key / Token<input name="api_key" type="password" autocomplete="new-password" placeholder="کلید اتصال"></label>@endif
    <label class="ih-opts ih-wide"><input type="checkbox" name="is_active" value="1" data-ih-new-enable="{{ $cat }}" disabled> فعال‌سازی سرویس این مرکز (تنها یک سرویس در هر دسته)</label>
    @if(request()->user()->isSuperAdmin())<label class="ih-opts ih-wide"><input type="checkbox" name="is_global" value="1"> استفاده سراسری برای همه مراکز (فقط مدیرکل)</label>@endif
    <div class="ih-wide ih-actions"><button class="ih-btn ih-btn-primary" data-ih-new-save="{{ $cat }}" type="submit" disabled>ذخیره و افزودن سرویس</button></div>
  </form>
</div>
<p class="ih-card-caption">سرویس‌های اصلی و سرویس‌هایی که قبلاً تنظیم کرده‌اید <span class="ih-count">۳ سرویس اصلی</span></p>
<div class="ih-cards">
@foreach($catalog as $driver=>$provider)
@if($provider['category']===$cat && (in_array($driver,$featured[$cat],true) || $integrations->has($driver) || $shared->has($driver)))
@php($item=$integrations->get($driver))
@php($globalItem=$shared->get($driver))
<div class="ih-card {{ ($active[$cat]??null)===$driver?'is-active':'' }}" data-ih-card data-label="{{ $provider['label'] }}">
<div class="ih-head"><div><h4>{{ $provider['label'] }}</h4><small class="ih-subtitle">{{ $driver }} @if($globalItem?->is_active) · سرویس سراسری آماده استفاده @endif</small></div><span class="ih-status {{ ($active[$cat]??null)===$driver?'is-on':'' }}">{{ ($active[$cat]??null)===$driver?'فعال':'غیرفعال' }}</span></div>
@if(!$provider['supported'])<span class="ih-warning">نیازمند توسعه آداپتور اجرایی — فعال‌سازی تا تکمیل اتصال مسدود است</span>@endif
<form method="POST" action="{{ route('centres.integrations.update',[$centre,$driver]) }}" class="ih-form">
@csrf @method('PUT')

@if($cat==='ai')<label>مدل<input name="model" value="{{ data_get($item?->settings,'model') }}" placeholder="شناسه دقیق مدل"></label><label>Organization (اختیاری)<input name="organization" value="{{ data_get($item?->settings,'organization') }}"></label>@endif
@if($cat==='ai')<label class="ih-wide">Endpoint سفارشی (فقط HTTPS عمومی)<input name="endpoint" type="url" value="{{ data_get($item?->settings,'endpoint') }}" placeholder="https://api.example.com/v1/…"></label>@endif
@if($cat==='payment')<label>شناسه پذیرنده / Merchant ID<input type="password" name="merchant_id" autocomplete="new-password" placeholder="برای حفظ مقدار قبلی خالی بگذارید"></label><label>Terminal ID<input type="password" name="terminal_id" autocomplete="new-password" placeholder="شماره پایانه"></label><label>نام کاربری<input type="password" name="username" autocomplete="new-password" placeholder="نام کاربری پذیرنده"></label><label>رمز پذیرنده<input type="password" name="password" autocomplete="new-password" placeholder="ثبت یا تغییر رمز"></label>@endif
@if($cat!=='payment')<label class="ih-wide">API Key / Token<input type="password" name="api_key" autocomplete="new-password" placeholder="{{ $item && filled($item->secret('api_key'))?'کلید فعلی محفوظ است؛ برای تغییر وارد کنید':'کلید اتصال را وارد کنید' }}"></label>@endif
<label class="ih-opts ih-wide"><input type="checkbox" name="is_active" value="1" {{ !$provider['supported']?'disabled':'' }} @checked($item?->is_active)> فعال‌سازی سرویس این مرکز</label>
@if(request()->user()->isSuperAdmin())<label class="ih-opts ih-wide"><input type="checkbox" name="is_global" value="1"> ذخیره به‌عنوان تنظیم سراسری همه مراکز (مدیرکل)</label>@endif
<div class="ih-wide ih-actions"><button class="ih-btn ih-btn-primary" type="submit">ذخیره تنظیمات</button></div>
</form>
@if($item)<form method="POST" action="{{ route('centres.integrations.check',[$centre,$driver]) }}" class="ih-actions">@csrf<button class="ih-btn" type="submit">بررسی تنظیمات</button><span class="ih-subtitle">{{ $item->last_status??'آزمایش نشده' }}</span></form>@endif
</div>
@endif
@endforeach
</div>
<div class="ih-note">«ذخیره» به‌معنی تأیید واقعی سرویس بانکی، ارسال پیامک یا اجرای مدل نیست. فقط ارائه‌دهندگان دارای آداپتور اجرایی فعال می‌شوند. درگاه‌های جدید به اتصال مستقل درخواست، بازگشت، امضای تراکنش و تأیید نهایی نیاز دارند.</div>
</section>
@endforeach
<section class="ih-category" data-ih-category="phone" role="tabpanel">
@include('voip.phone-tab')
</section>

</div>
@push('scripts')<script>
(()=>{
  const tabs=[...document.querySelectorAll('[data-ih-tab]')];
  const qs = key => document.querySelector(key);
  function choose(key){
    tabs.forEach(t=>t.setAttribute('aria-selected',String(t.dataset.ihTab===key)));
    document.querySelectorAll('[data-ih-category]').forEach(s=>s.classList.toggle('is-visible',s.dataset.ihCategory===key));
    try{const url=new URL(location.href);url.searchParams.set('tab',key);history.replaceState(null,'',url.pathname+url.search+url.hash);}catch(e){}
  }
  tabs.forEach(t=>t.addEventListener('click',()=>choose(t.dataset.ihTab)));
  const initial=new URLSearchParams(location.search).get('tab')||location.hash.slice(1);
  if(tabs.some(t=>t.dataset.ihTab===initial))choose(initial);
  document.querySelectorAll('[data-ih-search]').forEach(input=>input.addEventListener('input',()=>{
    const parent=qs('[data-ih-category="'+input.dataset.ihSearch+'"]');
    parent.querySelectorAll('[data-ih-card]').forEach(card=>card.classList.toggle('ih-hidden',!card.dataset.label.toLowerCase().includes(input.value.trim().toLowerCase())));
  }));
  function openPanel(key,open){
    const panel=qs('[data-ih-add-panel="'+key+'"]');
    const trigger=qs('[data-ih-add-toggle="'+key+'"]');
    if(!panel||!trigger)return;
    panel.hidden=!open;trigger.setAttribute('aria-expanded',String(open));
    if(open){choose(key);const search=qs('[data-ih-provider-filter="'+key+'"]')||panel.querySelector('input[name="label"]');search?.focus();}
  }
  document.querySelectorAll('[data-ih-add-toggle]').forEach(btn=>btn.addEventListener('click',()=>{
    const key=btn.dataset.ihAddToggle; const panel=qs('[data-ih-add-panel="'+key+'"]');openPanel(key,!!panel?.hidden);
  }));
  document.querySelectorAll('[data-ih-add-close]').forEach(btn=>btn.addEventListener('click',()=>openPanel(btn.dataset.ihAddClose,false)));
  for(const cat of ['payment','ai']){
    const picker=qs('[data-ih-provider-pick="'+cat+'"]');
    const search=qs('[data-ih-provider-filter="'+cat+'"]');
    const note=qs('[data-ih-provider-note="'+cat+'"]');
    const form=qs('[data-ih-new-form="'+cat+'"]');
    const enable=qs('[data-ih-new-enable="'+cat+'"]');
    const save=qs('[data-ih-new-save="'+cat+'"]');
    if(!picker||!search||!form)continue;
    const available=[...picker.options].filter(o=>o.value).map(o=>({value:o.value,label:o.textContent,supported:o.dataset.supported==='1'}));
    function update(){
      const selected=available.find(o=>o.value===picker.value);
      save.disabled=!selected;
      enable.disabled=!selected||!selected.supported;
      if(!selected||!selected.supported)enable.checked=false;
      note.classList.toggle('is-unavailable',!!selected&&!selected.supported);
      note.textContent=!selected?'یک ارائه‌دهنده انتخاب کنید تا فیلدهای اتصال آن آماده شود.':selected.supported
        ?'اتصال «'+selected.label+'» آماده تنظیم است. برای فعال‌سازی اطلاعات لازم را وارد کنید؛ تنها یک سرویس فعال می‌ماند.'
        :'«'+selected.label+'» هنوز آداپتور اجرایی ندارد؛ می‌توانید مشخصات را ذخیره کنید ولی فعال‌سازی امکان‌پذیر نیست.';
      form.action=selected?form.dataset.actionTemplate.replace('__DRIVER__',encodeURIComponent(selected.value)):form.dataset.actionTemplate;
    }
    function filter(){
      const text=search.value.trim().toLocaleLowerCase();
      const selected=picker.value;
      picker.replaceChildren();
      const placeholder=document.createElement('option');placeholder.value='';placeholder.textContent='یک سرویس انتخاب کنید…';picker.appendChild(placeholder);
      for(const entry of available){
        if(text&&!entry.label.toLocaleLowerCase().includes(text)&&!entry.value.toLocaleLowerCase().includes(text))continue;
        const option=document.createElement('option');option.value=entry.value;option.textContent=entry.label;picker.appendChild(option);
      }
      if([...picker.options].some(o=>o.value===selected))picker.value=selected;
      update();
    }
    picker.addEventListener('change',update);search.addEventListener('input',filter);
    form.addEventListener('submit',event=>{if(!picker.value){event.preventDefault();picker.focus();}});
    update();
    if(picker.value)openPanel(cat,true); // Restore the selected service after a validation error.
  }
})();
</script>@endpush
@endsection
