@php($wpIntegration=\App\Models\CentreIntegration::where('centre_id',$centre->id)->where('driver','wordpress')->first())
@php($wpSettings=$wpIntegration?->settings??[])
<section class="ensha-card" style="padding:24px;margin-top:24px;border:1px solid #bdd8d4;border-radius:18px">
 <div style="display:flex;justify-content:space-between;gap:16px;align-items:center;flex-wrap:wrap"><div><h3 style="font-size:19px;font-weight:800;margin:0">اتصال سایت معرفی مرکز و آزمون‌های وردپرسی</h3><p style="font-size:13px;color:#64748b;margin:6px 0">تنظیمات اختصاصی همین مرکز؛ این کلید برای امضای درخواست‌های افزونه است و نباید عمومی شود.</p></div><span class="ensha-status {{ $wpIntegration?->is_active?'success':'warning' }}">{{ $wpIntegration?->is_active?'اتصال فعال':'اتصال غیرفعال' }}</span></div>
 @if(session('wordpress_api_key_once'))
 <div class="ensha-status warning" style="margin:14px 0"><strong>کلید جدید؛ فقط همین بار قابل مشاهده است:</strong><div style="display:flex;gap:8px;margin-top:8px"><input type="text" id="wp-bridge-key-once" readonly dir="ltr" class="kt-input" style="flex:1" value="{{ session('wordpress_api_key_once') }}"><button type="button" class="ensha-secondary-btn" onclick="navigator.clipboard.writeText(document.getElementById('wp-bridge-key-once').value).then(()=>this.innerText='کپی شد')">کپی کلید API</button></div><small>پس از بارگذاری مجدد، کلید نمایش داده نمی‌شود؛ در صورت گم‌شدن، کلید جدید ایجاد کنید.</small></div>
 @endif
 <form method="POST" action="{{ route('centres.wordpress.update',$centre) }}" style="margin-top:16px">@csrf @method('PUT')
 <div class="ensha-admin-grid">
 <label>نشانی سایت معرفی مرکز<input required class="kt-input" type="url" name="site_url" dir="ltr" placeholder="https://enshaa.ir" value="{{ old('site_url',$wpSettings['site_url']??$wpSettings['endpoint']??'') }}"></label>
 <label>نشانی صفحه اختصاصی آزمون<input class="kt-input" type="url" name="test_page_url" dir="ltr" placeholder="https://enshaa.ir/testpage/" value="{{ old('test_page_url',$wpSettings['test_page_url']??'') }}"></label>
 </div>
 <label style="display:block;margin-top:12px"><input type="checkbox" name="is_active" value="1" @checked(old('is_active',$wpIntegration?->is_active))> فعال‌سازی اتصال سایت همین مرکز</label>
 <p style="font-size:12px;color:#64748b;margin-top:8px">شناسه مرکز برای تنظیم افزونه وردپرس: <b dir="ltr">{{ $centre->id }}</b> · آدرس API لاراول: <code dir="ltr">{{ url('/') }}</code> · وضعیت کلید: {{ $wpIntegration && filled($wpIntegration->secret('api_key'))?'ثبت شده':'ثبت نشده' }}</p>
 <button type="submit" class="ensha-primary-btn">ذخیره اتصال وردپرس</button>
 </form>
 <form method="POST" action="{{ route('centres.wordpress.generate',$centre) }}" style="margin-top:12px" onsubmit="return confirm('ساخت کلید جدید، کلید قبلی را بلافاصله باطل می‌کند. ادامه می‌دهید؟')">@csrf<button class="ensha-secondary-btn" type="submit">ساخت / بازتولید کلید API امن</button></form>
 <p style="font-size:12px;color:#64748b;margin-top:10px">بعد از دریافت کلید، آن را در تنظیمات افزونه «Ensha Client Portal» روی وردپرس وارد کنید و سپس اتصال را فعال کنید.</p>
</section>
