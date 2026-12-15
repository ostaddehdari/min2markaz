{{-- Ensha 0.46.0 multi-line VoIP centre tab. No public webhook token, only IP allowlisting. --}}
@php
  $vt=in_array(request('voip_tab'),['lines','extensions','mobile','shifts','logs','scenario'])?request('voip_tab'):'lines';
  $selectedLine=$lines->firstWhere('id',(int)request('line_id')) ?? $lines->first();
  $editingLine=$lines->firstWhere('id',(int)request('edit_line'));
  $editingAccount=$accounts->firstWhere('id',(int)request('edit_account'));
  $baseVoip='/centres/'.$centre->id.'/integrations?tab=phone&voip_tab=';
  $scriptHistory=$selectedLine ? ($scripts->get($selectedLine->id)??collect()) : collect();
  $initialPhp=$selectedLine ? \App\Voip\ScenarioTemplate::php($selectedLine->id) : '';
@endphp
<style>
.vm-wrap{direction:rtl;font-family:inherit;color:#203346}.vm-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin:20px 0}.vm-head h3{font-size:20px;margin:0}.vm-muted{color:#627489;font-size:12px;line-height:1.9}.vm-tabs{display:flex;gap:7px;overflow-x:auto;white-space:nowrap;border-bottom:1px solid #d9e3ee;margin:17px 0 22px;padding-bottom:9px}.vm-tabs a{font-size:12px;border:1px solid #dce4eb;border-radius:11px;padding:9px 13px;color:#506277;text-decoration:none;background:#f8fafc}.vm-tabs a.on{background:#e2f6ef;border-color:#83d4b6;color:#075842;font-weight:750}.vm-panel{background:#fff;border:1px solid #dde6ef;border-radius:15px;padding:19px;margin:15px 0;box-shadow:0 4px 12px #19304509}.vm-panel h4{font-size:16px;margin:0 0 11px}.vm-toolbar{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}.vm-btn{display:inline-flex;align-items:center;justify-content:center;gap:5px;border:0;background:#087d65;color:white;padding:10px 15px;border-radius:9px;cursor:pointer;font-size:12px;font-family:inherit;text-decoration:none}.vm-btn.secondary{background:#e9f0f7;color:#214760;border:1px solid #d7e2eb}.vm-btn.danger{background:#fff0f1;color:#9b2339;border:1px solid #eed3d9}.vm-form{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:13px;margin:12px 0}.vm-form label{display:flex;flex-direction:column;gap:6px;font-size:12px;color:#2d4457;font-weight:650}.vm-form input:not([type=checkbox]),.vm-form select,.vm-form textarea{width:100%;padding:11px;border:1px solid #c9d7e2;border-radius:9px;box-sizing:border-box;background:#fff;color:#18344a;font-size:12px;font-family:inherit;font-weight:400}.vm-form textarea{line-height:1.65}.vm-form .wide{grid-column:1/-1}.vm-check{display:flex!important;flex-direction:row!important;align-items:center;gap:7px}.vm-check input{width:auto}.vm-table-wrap{width:100%;overflow-x:auto}.vm-table{width:100%;border-collapse:collapse;min-width:670px;font-size:12px}.vm-table th,.vm-table td{padding:12px 9px;text-align:right;border-bottom:1px solid #e8edf3;vertical-align:middle}.vm-table th{font-size:11px;color:#5f7486;background:#f6f9fc}.vm-table tr:hover td{background:#f9fcfd}.vm-code{direction:ltr;text-align:left;overflow-wrap:anywhere;background:#f1f6f9;border:1px solid #dee8ef;padding:9px;border-radius:8px;font-size:11px;font-family:monospace}.vm-ipnote{background:#fff8e6;border:1px solid #f0dfba;color:#72541d;border-radius:10px;padding:13px;font-size:12px;line-height:1.85;margin:10px 0}.vm-tag{background:#edf2f6;color:#486075;padding:4px 9px;border-radius:12px;font-size:11px;white-space:nowrap}.vm-tag.on{background:#e2f7ee;color:#0d744a}.vm-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.vm-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(270px,1fr));gap:13px}.vm-info{display:flex;gap:15px;flex-wrap:wrap;margin:12px 0}.vm-info span{background:#eef4f9;border-radius:9px;padding:8px 12px;font-size:12px;color:#486277}.vm-script{font-family:monospace!important;direction:ltr;text-align:left;min-height:260px;white-space:pre;tab-size:4}.vm-copy{border:1px solid #a9d8c7;background:#effbf6;color:#11765b;border-radius:7px;padding:7px 10px;font-size:11px;cursor:pointer;font-family:inherit}.vm-message{font-size:12px;color:#425c71;background:#f1f7fd;border-radius:10px;padding:11px;margin-bottom:12px}@media(max-width:650px){.vm-panel{padding:12px}.vm-tabs a{padding:8px 10px}}
</style>
<div class="vm-wrap">
  <div class="vm-head"><div><h3>مدیریت مرکز تلفن هوشمند انشا</h3><p class="vm-muted">چند شماره مستقل برای هر مرکز، پنج داخلی مشترک، شیفت‌های قابل تنظیم و اپلیکیشن مشاوران</p></div><span class="vm-tag">VoIP 0.46.0</span></div>
  <div class="vm-tabs" role="navigation" aria-label="تنظیمات تلفن">
    @foreach(['lines'=>'خطوط تلفن و وب‌هوک','extensions'=>'داخلی‌های تلفنچی','mobile'=>'موبایل و توکن‌ها','shifts'=>'شیفت‌ها و نوبت‌ها','logs'=>'لاگ وب‌هوک','scenario'=>'سناریوی پنج‌داخلی'] as $key=>$label)
      <a class="{{ $vt===$key?'on':'' }}" href="{{ $baseVoip.$key }}" @if($vt===$key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
  </div>
  @if($errors->any())<div class="vm-ipnote"><strong>لطفاً موارد زیر را اصلاح کنید:</strong> {{ $errors->first() }}</div>@endif
  @if($vt==='lines')
    <div class="vm-panel"><div class="vm-toolbar"><div><h4>جدول شماره‌های تلفن مرکز</h4><p class="vm-muted">هر شماره تنظیمات، وب‌هوک و پیش‌نویس PHP ویژه خودش را دارد.</p></div><a class="vm-btn" href="{{ $baseVoip.'lines&edit_line=new#vm-line-edit' }}">+ شماره جدید</a></div>
      <div class="vm-table-wrap"><table class="vm-table"><thead><tr><th>عنوان</th><th>شماره</th><th>سرور</th><th>سناریو</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
      @forelse($lines as $line)<tr><td>{{ $line->title }}</td><td dir="ltr">{{ $line->did }}</td><td dir="ltr">{{ $line->sip_server??'—' }}</td><td>{{ $line->scenario==='appointment_5'?'پنج داخلی مشترک':'غیرفعال' }}</td><td><span class="vm-tag {{ $line->enabled?'on':'' }}">{{ $line->enabled?'فعال':'متوقف' }}</span></td><td><div class="vm-actions"><a class="vm-btn secondary" href="{{ $baseVoip.'lines&edit_line='.$line->id.'#vm-line-edit' }}">ویرایش</a><a class="vm-btn secondary" href="{{ $baseVoip.'scenario&line_id='.$line->id }}">کد PHP</a></div></td></tr>
      @empty<tr><td colspan="6">هیچ شماره‌ای ثبت نشده است. با «شماره جدید» شروع کنید.</td></tr>@endforelse
      </tbody></table></div>
    </div>
    @foreach($lines as $line)
      <div class="vm-panel"><div class="vm-toolbar"><strong>{{ $line->title }} — {{ $line->did }}</strong><span class="vm-tag">خط #{{ $line->id }}</span></div>
        <p class="vm-muted">آدرس‌ها بدون توکن هستند؛ فقط IPهای ثبت‌شده در همان خط اجازه درخواست دارند.</p>
        <div class="vm-grid"><div><div class="vm-muted">SmartAPI — انتخاب داخلی</div><div class="vm-code" id="vm-smart-{{ $line->id }}">{{ url('/api/voip/lines/'.$line->id.'/smart-api') }}</div><button type="button" class="vm-copy" data-vm-copy="vm-smart-{{ $line->id }}">کپی آدرس</button></div><div><div class="vm-muted">Event — ثبت نتیجه واقعی تماس</div><div class="vm-code" id="vm-event-{{ $line->id }}">{{ url('/api/voip/lines/'.$line->id.'/event') }}</div><button type="button" class="vm-copy" data-vm-copy="vm-event-{{ $line->id }}">کپی آدرس</button></div></div>
      </div>
    @endforeach
    @if(request('edit_line') || $lines->isEmpty())
    <div class="vm-panel" id="vm-line-edit"><h4>{{ $editingLine?'ویرایش خط '.$editingLine->title:'افزودن شماره تلفن جدید' }}</h4>
      <p class="vm-muted">اطلاعات را برای هر شماره مستقل وارد کنید. فیلد «Trunk» از این فرم حذف شده است.</p>
      <form class="vm-form" method="POST" action="{{ route('voip.lines.save',$centre) }}">@csrf
        @if($editingLine)<input type="hidden" name="line_id" value="{{ $editingLine->id }}">@endif
        <label>عنوان خط<input required name="title" value="{{ old('title',$editingLine->title??'') }}" placeholder="خط مشاوره / خط رزرو / خط پیگیری"></label>
        <label>شماره DID<input required name="did" dir="ltr" value="{{ old('did',$editingLine->did??'') }}" placeholder="+9821…"></label>
        <label>ارائه‌دهنده<input name="provider" value="{{ old('provider',$editingLine->provider??'') }}" placeholder="پیشگامان / تلفنچی"></label>
        <label>Server<input name="sip_server" dir="ltr" value="{{ old('sip_server',$editingLine->sip_server??'') }}" placeholder="ngn.pishgaman.net"></label>
        <label>Username<input name="sip_username" dir="ltr" value="{{ old('sip_username',$editingLine->sip_username??'') }}"></label>
        <label>Password<input name="sip_password" type="password" autocomplete="new-password" placeholder="{{ $editingLine?->sip_password_enc?'رمز حفظ شده است؛ برای تغییر وارد کنید':'رمز خط' }}"></label>
        <label>تعداد کانال<input type="number" min="1" name="max_channels" value="{{ old('max_channels',$editingLine->max_channels??'') }}"></label>
        <label>تعداد کاربر مجاز<input type="number" min="1" name="max_users" value="{{ old('max_users',$editingLine->max_users??'') }}"></label>
        <label>نوع سناریو<select name="scenario"><option value="appointment_5" @selected(old('scenario',$editingLine->scenario??'appointment_5')==='appointment_5')>مشاوره خودکار با پنج داخلی مشترک</option><option value="disabled" @selected(old('scenario',$editingLine->scenario??'')==='disabled')>بدون مسیریابی خودکار</option></select></label>
        <label class="wide">IP ثابت مجاز تلفنچی (هر IP یا CIDR در یک خط)<textarea name="allowed_ips" rows="3" dir="ltr" placeholder="203.0.113.10">{{ old('allowed_ips',$editingLine->allowed_ips??'') }}</textarea></label>
        <label class="vm-check wide"><input type="checkbox" name="enabled" value="1" @checked(old('enabled',$editingLine->enabled??false))> فعال‌سازی وب‌هوک و مسیریابی این خط</label>
        <div class="wide vm-actions"><button class="vm-btn" type="submit">ذخیره شماره و تنظیمات</button><a class="vm-btn secondary" href="{{ $baseVoip.'lines' }}">بازگشت</a></div>
      </form>
      <div class="vm-ipnote">وب‌هوک بدون توکن است، اما نباید از همه اینترنت قابل فراخوانی باشد. IP واقعی خروجی درخواست‌های تلفنچی را از پشتیبانی دریافت و در فهرست مجاز ثبت کنید. تنظیمات Reverse Proxy نیز باید درست باشد.</div>
    </div>
    @endif
  @elseif($vt==='extensions')
    <div class="vm-panel"><h4>داخلی‌ها / کاربران تلفنچی</h4><p class="vm-muted">داخلی‌های ۱ تا ۵ برای سناریوی پنج‌کاربره در نظر گرفته شده‌اند؛ می‌توانید ۱ تا ۱۰ یا تعداد دلخواه ثبت کنید، ولی سناریوی پیش‌فرض فقط پنج داخلی فعال اول را هم‌زمان استفاده می‌کند. همه داخلی‌ها مشترک‌اند و به مشاور مشخصی وابسته نیستند.</p>
      <div class="vm-table-wrap"><table class="vm-table"><thead><tr><th>داخلی</th><th>Username</th><th>Server</th><th>Transport</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
      @forelse($accounts as $acct)<tr><td>{{ $acct->extension }}</td><td dir="ltr">{{ $acct->sip_username }}</td><td dir="ltr">{{ $acct->sip_host }}</td><td>{{ $acct->transport }}</td><td><span class="vm-tag {{ $acct->enabled?'on':'' }}">{{ $acct->enabled?'فعال':'غیرفعال' }}</span></td><td><div class="vm-actions"><a class="vm-btn secondary" href="{{ $baseVoip.'extensions&edit_account='.$acct->id.'#vm-account-form' }}">ویرایش</a><form method="post" action="{{ route('voip.accounts.state',[$centre,$acct->id]) }}">@csrf @method('PATCH')<input type="hidden" name="enabled" value="{{ $acct->enabled?0:1 }}"><button class="vm-btn secondary">{{ $acct->enabled?'غیرفعال‌سازی':'فعال‌سازی' }}</button></form></div></td></tr>
      @empty<tr><td colspan="6">داخلی ثبت نشده است.</td></tr>@endforelse
      </tbody></table></div>
    </div>
    <div class="vm-panel" id="vm-account-form"><h4>{{ $editingAccount?'ویرایش داخلی '.$editingAccount->extension:'افزودن داخلی تلفنچی' }}</h4>
      <form class="vm-form" method="POST" action="{{ route('voip.accounts.store',$centre) }}">@csrf
        @if($editingAccount)<input type="hidden" name="account_id" value="{{ $editingAccount->id }}">@endif
        <label>شماره داخلی<input name="extension" required pattern="[0-9]{1,8}" value="{{ old('extension',$editingAccount->extension??'') }}" placeholder="1"></label>
        <label>SIP Server<input name="sip_host" required dir="ltr" value="{{ old('sip_host',$editingAccount->sip_host??'') }}" placeholder="pbx.example.com"></label>
        <label>SIP Username<input name="sip_username" required dir="ltr" value="{{ old('sip_username',$editingAccount->sip_username??'') }}"></label>
        <label>SIP Password<input type="password" name="sip_password" autocomplete="new-password" placeholder="{{ $editingAccount?'بدون تغییر: خالی بگذارید':'رمز مستقل داخلی' }}"></label>
        <label>Transport<select name="transport">@foreach(['tls','tcp','udp'] as $transport)<option value="{{ $transport }}" @selected(old('transport',$editingAccount->transport??'tls')===$transport)>{{ strtoupper($transport) }}</option>@endforeach</select></label>
        <label class="vm-check"><input type="checkbox" name="enabled" value="1" @checked(old('enabled',$editingAccount->enabled??false))> قابل تخصیص</label>
        <div class="wide vm-actions"><button class="vm-btn">ذخیره داخلی</button><a class="vm-btn secondary" href="{{ $baseVoip.'extensions' }}">داخلی جدید</a></div>
      </form><p class="vm-ipnote">هر داخلی باید با همین شماره، نام کاربری و رمز در پنل تلفنچی نیز وجود داشته باشد. رمز خط ورودی اصلی را برای داخلی استفاده نکنید. تمام رمزها در دیتابیس رمزگذاری شده‌اند.</p>
    </div>
  @elseif($vt==='mobile')
    <div class="vm-panel"><h4>اپلیکیشن مشاوران و توکن گوشی‌ها</h4><p class="vm-muted">مشاوران به‌طور خودکار از نقش‌های فعلی مرکز خوانده می‌شوند؛ فهرست انتساب مشاور به خط حذف شده است. فقط دستگاهی که برای آن مشاور مجاز است می‌تواند رمز داخلی موقت خود را دریافت کند.</p>
      @if(session('voip_one_time_device_token'))<div class="vm-ipnote">این توکن فقط یک بار نمایش داده می‌شود. <div class="vm-code" id="vm-device-token">{{ session('voip_one_time_device_token') }}</div><button type="button" class="vm-copy" data-vm-copy="vm-device-token">کپی توکن دستگاه</button></div>@endif
      <form class="vm-form" method="POST" action="{{ route('voip.devices.issue',$centre) }}">@csrf
        <label>مشاور صاحب گوشی<select name="user_id" required><option value="">مشاور را انتخاب کنید</option>@foreach($staff as $person)<option value="{{ $person->id }}">{{ $person->name }}</option>@endforeach</select></label>
        <label>نام گوشی<input name="device_label" required placeholder="گوشی اصلی"></label>
        <div class="wide"><button class="vm-btn">صدور توکن ورود گوشی</button></div>
      </form>
      <div class="vm-table-wrap"><table class="vm-table"><thead><tr><th>مشاور</th><th>گوشی</th><th>آخرین ارتباط</th><th>عملیات</th></tr></thead><tbody>
        @forelse($devices as $d)<tr><td>{{ $d->user_name }}</td><td>{{ $d->device_label }}</td><td>{{ $d->last_used_at??'متصل نشده' }}</td><td><form method="post" action="{{ route('voip.devices.revoke',[$centre,$d->id]) }}">@csrf @method('DELETE')<button class="vm-btn danger" onclick="return confirm('توکن گوشی لغو شود؟')">ابطال</button></form></td></tr>@empty<tr><td colspan="4">گوشی ثبت نشده است.</td></tr>@endforelse
      </tbody></table></div>
      <div class="vm-ipnote">اپلیکیشن نمونه هر دقیقه تخصیص را بررسی می‌کند و فقط داخلی اختصاص‌یافته را رجیستر می‌کند. برای زنگ‌خوردن پایدار در پس‌زمینه، نسخه Android هنوز به Foreground Service / Push / Telecom و تست روی دستگاه واقعی نیاز دارد.</div>
      <p class="vm-muted"><code dir="ltr">GET /api/voip/me/assignment</code> و <code dir="ltr">POST /api/voip/me/ready</code> با Bearer Token گوشی اجرا می‌شوند. این توکن ربطی به وب‌هوک بدون توکن تلفنچی ندارد.</p>
    </div>
  @elseif($vt==='shifts')
    <div class="vm-panel"><h4>شیفت‌های واکشی نوبت‌ها</h4><p class="vm-muted">پیش‌فرض ۶ صبح و ۲ بعدازظهر است (Asia/Tehran). می‌توانید زمان، نام و وضعیت شیفت‌ها را تغییر دهید. در آغاز هر شیفت، فهرست مشاوران دارای نوبت تلفنی ثبت می‌شود؛ رزرو داخلی نزدیک شروع هر نوبت به‌روز می‌ماند.</p>
      @foreach($shifts as $shift)
      <form method="post" action="{{ route('voip.shifts.save',$centre) }}" class="vm-form" style="border-bottom:1px solid #edf0f4;padding:12px 0">@csrf<input type="hidden" name="shift_id" value="{{ $shift->id }}"><label>عنوان<input name="label" required value="{{ $shift->label }}"></label><label>ساعت آغاز<input name="starts_at" type="time" required value="{{ substr($shift->starts_at,0,5) }}"></label><label class="vm-check"><input type="checkbox" name="enabled" value="1" @checked($shift->enabled)>فعال</label><div class="vm-actions"><button class="vm-btn secondary">ذخیره شیفت</button></div></form>
      @endforeach
      <form method="post" action="{{ route('voip.shifts.save',$centre) }}" class="vm-form">@csrf<label>شیفت جدید<input name="label" required placeholder="شیفت شب"></label><label>ساعت<input name="starts_at" type="time" required></label><label class="vm-check"><input name="enabled" type="checkbox" value="1" checked>فعال</label><button class="vm-btn">افزودن شیفت</button></form>
      <div class="vm-actions"><form method="post" action="{{ route('voip.shifts.sync',$centre) }}">@csrf<button class="vm-btn secondary">همگام‌سازی دستی نوبت‌های شیفت فعلی</button></form></div>
    </div>
    <div class="vm-panel"><h4>مشاوران دارای نوبت در شیفت فعلی</h4>
      @if($activeShift)<p class="vm-muted">{{ $activeShift['shift']->label }} — از {{ $activeShift['start']->format('Y-m-d H:i') }} تا {{ $activeShift['end']->format('Y-m-d H:i') }}</p>@endif
      <div class="vm-table-wrap"><table class="vm-table"><thead><tr><th>مشاور</th><th>تعداد نوبت</th><th>اولین نوبت</th><th>وضعیت اتصال</th></tr></thead><tbody>
      @forelse($roster as $r)<tr><td>{{ $r->advisor_name }}</td><td>{{ $r->appointments_count }}</td><td>{{ $r->next_appointment_at }}</td><td>در فهرست آمادگی؛ تخصیص داخلی نزدیک نوبت</td></tr>@empty<tr><td colspan="4">برای این شیفت هنوز نوبتی همگام نشده است.</td></tr>@endforelse
      </tbody></table></div>
    </div>
  @elseif($vt==='logs')
    <div class="vm-panel"><h4>آخرین ۸۰ رویداد وب‌هوک</h4><p class="vm-muted">این لاگ‌ها شامل نتیجه پردازش، شناسه تماس و IP درخواست‌اند؛ شماره شخص، رمز SIP و بدنه خام درخواست ذخیره نمی‌شوند.</p>
      <div class="vm-table-wrap"><table class="vm-table"><thead><tr><th>زمان</th><th>خط</th><th>نوع</th><th>نتیجه</th><th>HTTP</th><th>زمان اجرا</th><th>IP</th><th>شناسه تماس</th></tr></thead><tbody>
      @forelse($logs as $log)<tr><td>{{ $log->created_at }}</td><td>{{ $log->line_title??'حذف‌شده' }}</td><td>{{ $log->kind }}</td><td>{{ $log->result }}</td><td>{{ $log->http_status }}</td><td>{{ $log->duration_ms }}ms</td><td dir="ltr">{{ $log->client_ip }}</td><td dir="ltr">{{ $log->call_id??'—' }}</td></tr>@empty<tr><td colspan="8">هنوز رویدادی ثبت نشده است.</td></tr>@endforelse
      </tbody></table></div>
    </div>
    <div class="vm-panel"><h4>آخرین ۳۰ تخصیص داخلی</h4><div class="vm-table-wrap"><table class="vm-table"><thead><tr><th>نوبت</th><th>مشاور</th><th>داخلی</th><th>خط</th><th>وضعیت</th></tr></thead><tbody>@forelse($leases as $l)<tr><td>{{ $l->appointment_id }}</td><td>{{ $l->advisor_name }}</td><td>{{ $l->extension }}</td><td>{{ $l->line_title??'پیش‌رزرو' }}</td><td>{{ $l->state }}</td></tr>@empty<tr><td colspan="5">تخصیصی وجود ندارد.</td></tr>@endforelse</tbody></table></div></div>
  @elseif($vt==='scenario')
    <div class="vm-panel"><h4>سناریوی هوشمند پنج‌کاربره</h4><p class="vm-muted">بررسی نوبت تماس‌گیرنده، تخصیص یکی از پنج داخلی آزاد، کنترل آمادگی اپلیکیشن، وضعیت اشغال و عدم پاسخ. متن PHP برای هر خط به‌صورت جداگانه ذخیره می‌شود.</p>
      <div class="vm-info"><span>۱. دریافت src و call_id</span><span>۲. بررسی نوبت</span><span>۳. انتخاب داخلی ۱ تا ۵</span><span>۴. اتصال به گوشی مشاور</span><span>۵. رویداد + پیامک</span></div>
      @if(!$selectedLine)<div class="vm-ipnote">ابتدا در تب خطوط، شماره جدید تعریف کنید.</div>@else
      <div class="vm-actions">@foreach($lines as $line)<a class="vm-btn {{ $line->id===$selectedLine->id?'':'secondary' }}" href="{{ $baseVoip.'scenario&line_id='.$line->id }}">{{ $line->title }}</a>@endforeach</div>
      <p class="vm-ipnote">کد زیر نمونه منطق سمت سرور است؛ موتور عملیاتی در فایل‌های PHP لاراول قرار دارد. ویرایش این متن، تماس زنده را تغییر نمی‌دهد و از پنل هیچ PHP دلخواهی اجرا نمی‌شود.</p>
      <form class="vm-form" method="POST" action="{{ route('voip.scripts.store',$centre) }}">@csrf<input type="hidden" name="line_id" value="{{ $selectedLine->id }}"><label class="wide">نام نسخه سناریو<input name="name" required value="{{ old('name','مسیر مشاوره پنج داخلی — '.$selectedLine->title) }}"></label><label class="wide">PHP پیشنویس خط {{ $selectedLine->did }}<textarea class="vm-script" dir="ltr" name="php_source" required rows="19" spellcheck="false">{{ old('php_source',$scriptHistory->first()?->php_source??$initialPhp) }}</textarea></label><div class="wide"><button class="vm-btn">ذخیره نسخه PHP مخصوص این خط</button></div></form>
      @foreach($scriptHistory as $draft)<details class="vm-panel"><summary>نسخه {{ $draft->version }} — {{ $draft->name }} — {{ $draft->created_at }}</summary><textarea readonly class="vm-script" rows="10" style="width:100%">{{ $draft->php_source }}</textarea></details>@endforeach
      <p class="vm-muted">برای راه‌اندازی عملی، تکنسین تلفنچی باید شاخه <code dir="ltr">connect</code> را به شماره‌گیری داخلی با مهلت ۳۰ ثانیه وصل کند و busy/no-answer/caller-abandoned را به آدرس Event همان خط بفرستد.</p>
      @endif
    </div>
  @endif
</div>
<script>
(()=>{document.querySelectorAll('[data-vm-copy]').forEach(b=>b.addEventListener('click',async()=>{
 const value=document.getElementById(b.dataset.vmCopy)?.textContent?.trim();if(!value)return;
 try{await navigator.clipboard.writeText(value);const previous=b.textContent;b.textContent='کپی شد ✓';setTimeout(()=>{b.textContent=previous},1500)}
 catch(_){window.prompt('آدرس را کپی کنید:',value)}
}));})();
</script>
