<?php
/** One management workspace for the merged Ensha plugin. */
defined('ABSPATH') || exit;

function ensha_management_fetch(string $path,int $localId=0): array {
    if (!current_user_can('manage_options')) return ['error'=>'دسترسی مجاز نیست.'];
    $centre=$localId?ensha_centres_get($localId,true):ensha_centres_default();
    if(!$centre)return ['error'=>'اتصال مرکز تنظیم نشده است.'];
    [$route,$search]=array_pad(explode('?',$path,2),2,'');$query=[];parse_str($search,$query);
    $r=Ensha_Unified_Phone_Booking::bridge('GET',$route,$query,[],'',$centre);
    return is_wp_error($r)?['error'=>$r->get_error_message()]:$r;
}
add_action('admin_init',function(){register_setting('ensha_booking_display','ensha_management_booking_settings',[
    'type'=>'array','default'=>[],'sanitize_callback'=>function($raw){$raw=(array)$raw;
        return ['title'=>wp_html_excerpt(sanitize_text_field($raw['title']??'نوبت مشاوره تلفنی'),120),
            'intro'=>wp_html_excerpt(sanitize_textarea_field($raw['intro']??''),500),
            'primary_color'=>sanitize_hex_color($raw['primary_color']??'')?:'#116c56',
            'max_days'=>in_array((int)($raw['max_days']??120),[30,60,90,120],true)?(int)$raw['max_days']:120,
            'default_centre'=>absint($raw['default_centre']??0),
            'show_profiles'=>!empty($raw['show_profiles'])?'1':'0'];
    }]);});

function ensha_unified_admin(): void {
    if(!current_user_can('ensha_manage_assessments')&&!current_user_can('manage_options'))wp_die('دسترسی مجاز نیست.','',['response'=>403]);
    wp_enqueue_style('ensha-management',plugins_url('assets/ensha-management.css',__FILE__),[],'0.45.8');
    $manager=current_user_can('manage_options');
    $allowed=['overview','bookings','integrations','booking_settings','shortcodes','pages','connection'];
    $view=sanitize_key($_GET['view']??'overview');if(!in_array($view,$allowed,true))$view='overview';
    if(!$manager&&in_array($view,['bookings','integrations','booking_settings','connection'],true))$view='overview';
    $base=admin_url('admin.php?page=ensha-suite');
    $menu=[
        ['overview','پیشخوان','dashicons-dashboard'],['bookings','نوبت‌ها و درخواست‌ها','dashicons-calendar-alt'],
        ['connection','اتصال مراکز','dashicons-networking'],['integrations','پیامک، پرداخت و VoIP','dashicons-admin-settings'],
        ['booking_settings','تنظیمات فرم رزرو','dashicons-admin-appearance'],
        ['shortcodes','شورت‌کدها','dashicons-shortcode'],['pages','برگه‌ها و ویجت‌ها','dashicons-admin-page'],
    ];
    echo '<div class="wrap ensha-management" dir="rtl"><div class="ensha-layout"><aside class="ensha-side" aria-label="بخش‌های مدیریت انشا"><div class="ensha-brand"><span class="dashicons dashicons-heart"></span><strong>انشاء</strong><button type="button" data-ensha-collapse aria-label="جمع کردن سایدبار" aria-expanded="true">☰</button></div><nav>';
    foreach($menu as [$key,$label,$icon]){
        if(!$manager&&in_array($key,['bookings','integrations','booking_settings','connection'],true))continue;
        echo '<a class="'.($view===$key?'active':'').'" href="'.esc_url(add_query_arg('view',$key,$base)).'" '.($view===$key?'aria-current="page"':'').'><span class="dashicons '.esc_attr($icon).'"></span><span class="ensha-label">'.esc_html($label).'</span></a>';
    }
    echo '<a href="'.esc_url(admin_url('admin.php?page=ensha-assessment-people')).'"><span class="dashicons dashicons-clipboard"></span><span class="ensha-label">مراجعان و آزمون‌ها</span></a>';
    if($manager)echo '<a href="'.esc_url(admin_url('admin.php?page=ensha-assessment-store')).'"><span class="dashicons dashicons-cart"></span><span class="ensha-label">فروشگاه آزمون</span></a>';
    if(current_user_can('manage_woocommerce'))echo '<a href="'.esc_url(admin_url('admin.php?page=ensha-payments')).'"><span class="dashicons dashicons-money-alt"></span><span class="ensha-label">پرداخت‌های ووکامرس</span></a>';
    echo '</nav></aside><main class="ensha-main"><header class="ensha-hero"><div><span>ENSHA / MANAGEMENT</span><h1>مدیریت یکپارچه انشاء</h1><p>نوبت‌دهی و خدمات مراکز متصل در یک افزونه</p></div><span class="ensha-version">افزونه ۰.۴۵.۶</span></header>';
    $notice=get_transient('ensha_manage_notice_'.get_current_user_id());if($notice){delete_transient('ensha_manage_notice_'.get_current_user_id());echo '<div class="ensha-notice" role="status">'.esc_html($notice).'</div>';}
    if(!$manager){echo '<div class="ensha-card"><h2>مراجعان و آزمون‌ها</h2><p>برای مدیریت آزمون‌ها از منوی سمت راست استفاده کنید.</p></div>';}
    elseif(in_array($view,['overview','bookings'],true)) ensha_management_bookings($view==='overview');
    elseif($view==='integrations') ensha_management_integrations_page();
    elseif($view==='booking_settings') ensha_management_booking_settings();
    elseif($view==='shortcodes') ensha_management_shortcodes();
    elseif($view==='pages') ensha_suite_admin();
    elseif($view==='connection') ensha_centres_page();
    echo '</main></div></div><script>document.addEventListener("DOMContentLoaded",()=>{const r=document.querySelector(".ensha-management"),b=r?.querySelector("[data-ensha-collapse]");if(!b)return;const set=v=>{r.classList.toggle("collapsed",v);b.setAttribute("aria-expanded",String(!v));};set(localStorage.getItem("ensha-sidebar-closed")==="1");b.addEventListener("click",()=>{const v=!r.classList.contains("collapsed");set(v);localStorage.setItem("ensha-sidebar-closed",v?"1":"0")});});</script>';
}

function ensha_management_bookings(bool $overview=false): void {
    $centres=ensha_centres_active();
    $local=absint($_GET['centre_local_id']??0);
    if(!isset($centres[$local]))$local=(int)(ensha_centres_default()['local_id']??0);
    $currentCentre=$centres[$local]??null;
    $fields=['q'=>wp_html_excerpt(sanitize_text_field(wp_unslash($_GET['q']??'')),100),
        'status'=>sanitize_key($_GET['status']??'all'),
        'payment'=>sanitize_key($_GET['payment']??'all'),
        'journey'=>sanitize_key($_GET['journey']??'all'),
        'mode'=>sanitize_key($_GET['mode']??'all'),
        'page'=>max(1,absint($_GET['p']??1))];
    foreach(['status'=>['all','pending','confirmed','arrived','in_session','completed','cancelled','no_show'],
        'payment'=>['all','paid','unpaid','review'],'journey'=>['all','interested','booked'],
        'mode'=>['all','phone','video','in_person']] as $field=>$allowed)if(!in_array($fields[$field],$allowed,true))$fields[$field]='all';
    if($overview)$fields=['page'=>1];
    $data=$currentCentre?ensha_management_fetch('/telephone/admin/bookings?'.http_build_query($fields,'','&',PHP_QUERY_RFC3986),$local):['error'=>'مرکزی به سایت متصل نیست.'];
    $summary=$data['summary']??[];
    echo '<div class="ensha-section-head"><div><h2>'.($overview?'وضعیت مرکز '.esc_html($currentCentre['name']??''):'نوبت‌ها و درخواست‌های ناتمام').'</h2><p>درخواست ناتمام یعنی نگهداری یا سفارش ثبت‌شده‌ای که هنوز نوبت قطعی نشده است.</p></div></div>';
    if(isset($data['error'])){echo '<div class="ensha-notice">'.esc_html($data['error']).'</div>';return;}
    echo '<div class="ensha-stats">';foreach(['total'=>'همه نوبت‌ها','completed'=>'مشاوره انجام‌شده','unpaid'=>'بدون وجه ثبت‌شده','open_intents'=>'رزرو موقت باز'] as $key=>$label)
        echo '<div class="ensha-stat"><strong>'.number_format_i18n((int)($summary[$key]??0)).'</strong><span>'.esc_html($label).'</span></div>';
    echo '</div>';
    if(!$overview){
        echo '<form method="get" class="ensha-filters"><input type="hidden" name="page" value="ensha-suite"><input type="hidden" name="view" value="bookings">';
        echo '<label>نام، تلفن یا شماره نوبت<input type="search" name="q" value="'.esc_attr($fields['q']).'" placeholder="جست‌وجو"></label>';
        echo '<label>مرکز<select name="centre_local_id">';foreach($centres as $c)echo '<option value="'.absint($c['local_id']).'" '.selected($local,(int)$c['local_id'],false).'>'.esc_html($c['name']).'</option>';echo '</select></label>';
        foreach(['status'=>['all'=>'همه وضعیت‌ها','pending'=>'در انتظار','confirmed'=>'تأییدشده','arrived'=>'حاضر','in_session'=>'در جلسه','completed'=>'انجام‌شده','cancelled'=>'لغوشده','no_show'=>'عدم حضور'],
            'payment'=>['all'=>'همه پرداخت‌ها','paid'=>'پرداخت‌شده','unpaid'=>'پرداخت‌نشده','review'=>'نیازمند بررسی'],
            'journey'=>['all'=>'همه درخواست‌ها','interested'=>'درخواست ناتمام','booked'=>'نوبت قطعی'],
            'mode'=>['all'=>'همه روش‌ها','phone'=>'تلفنی','video'=>'تصویری','in_person'=>'حضوری']] as $field=>$opts){
            echo '<label>'.esc_html(['status'=>'وضعیت مشاوره','payment'=>'وضعیت پرداخت','journey'=>'مرحله رزرو','mode'=>'نوع مشاوره'][$field]).'<select name="'.esc_attr($field).'">';foreach($opts as $value=>$label)echo '<option value="'.esc_attr($value).'" '.selected($fields[$field],$value,false).'>'.esc_html($label).'</option>';echo '</select></label>';
        }echo '<button type="submit" class="button button-primary">اعمال فیلتر</button></form>';
    }
    echo '<div class="ensha-card"><div class="ensha-table-head"><h3>فهرست نوبت‌های '.esc_html($currentCentre['name']??'').'</h3><span>'.number_format_i18n((int)($data['total']??0)).' نتیجه</span></div><div class="ensha-scroll"><table class="widefat striped"><thead><tr><th>مراجع</th><th>مشاور</th><th>زمان</th><th>وضعیت مشاوره</th><th>پرداخت</th><th>مرحله رزرو</th><th>شماره</th></tr></thead><tbody>';
    foreach($data['data']??[] as $a){$date=!empty($a['start'])?wp_date('Y/m/d H:i',strtotime($a['start']),new DateTimeZone('Asia/Tehran')):'—';
        echo '<tr><td><strong>'.esc_html($a['client']??'—').'</strong><br>'.esc_html($a['phone']??'').'</td><td>'.esc_html($a['counselor']??'').'</td><td>'.esc_html($date).'</td><td>'.esc_html(($a['consultation_done']??false)?'انجام‌شده':($a['status']??'—')).'</td><td>'.esc_html((int)($a['paid_amount']??0)>0?'پرداخت‌شده':($a['payment_status']??'پرداخت‌نشده')).'</td><td>'.esc_html($a['journey']??'—').'</td><td>'.esc_html($a['number']??'—').'</td></tr>';
    }
    if(empty($data['data']))echo '<tr><td colspan="7">موردی با این فیلتر پیدا نشد.</td></tr>';
    echo '</tbody></table></div></div>';
    if($overview){echo '<p><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=ensha-suite&view=bookings')).'">مشاهده و فیلتر همه نوبت‌ها</a></p>';return;}
    $current=(int)($data['page']??1);$last=(int)($data['last_page']??1);echo '<div class="ensha-pager"><span>صفحه '.number_format_i18n($current).' از '.number_format_i18n($last).'</span>';
    foreach([max(1,$current-1)=>'قبلی',min($last,$current+1)=>'بعدی'] as $p=>$label)if($p!==$current)echo '<a class="button" href="'.esc_url(add_query_arg('p',$p)).'">'.esc_html($label).'</a>';echo '</div>';
}

function ensha_management_integrations_page(): void {
    echo '<div class="ensha-section-head"><h2>اتصال‌های مراکز</h2><p>وضعیت خدمات از لاراول هر مرکز خوانده می‌شود؛ کلیدهای محرمانه نمایش داده نمی‌شوند.</p></div>';
    foreach(ensha_centres_all() as $c){
        $data=ensha_management_fetch('/telephone/admin/integrations',(int)$c['local_id']);
        echo '<section class="ensha-card"><h3>'.esc_html($c['name']).'</h3>';
        if(isset($data['error'])){echo '<p class="ensha-notice">'.esc_html($data['error']).'</p></section>';continue;}
        $services=$data['services']??[];
        foreach(['payment'=>'درگاه پرداخت','sms'=>'سامانه پیامک'] as $kind=>$label){
            $rows=array_values(array_filter($services,fn($x)=>($x['category']??'')===$kind));
            $names=array_unique(array_map(fn($x)=>($x['driver']??'').(!empty($x['active'])?' (فعال)':' (غیرفعال)'),$rows));
            echo '<p><strong>'.esc_html($label).':</strong> '.esc_html($names?implode('، ',$names):'تنظیم نشده').'</p>';
        }
        $lines=$data['voip_lines']??[];echo '<p><strong>VoIP:</strong> ';
        echo esc_html($lines?implode('، ',array_map(fn($x)=>($x['title']??'خط').' · '.($x['did']??'').' '.(!empty($x['enabled'])?'(فعال)':'(غیرفعال)'),$lines)):'خطی ثبت نشده است');
        echo '</p><p><a class="button" target="_blank" rel="noopener" href="'.esc_url(rtrim($c['base_url'],'/').'/centres/'.(int)$c['centre_id'].'/telephone-integrations').'">تنظیم خدمات در لاراول</a></p></section>';
    }
}

function ensha_management_shortcodes(): void {
    $groups=[
        'نوبت‌دهی تلفنی'=>[
            ['همهٔ مراکز متصل','[ensha_phone_booking_all]','انتخاب مرکز، موضوع، مشاور و ساعت آزاد'],
            ['یک مرکز مشخص','[ensha_phone_booking_centre id="1"]','شناسهٔ اتصال وردپرس را از بخش اتصال مراکز بردارید'],
            ['همهٔ مراکز، نام کوتاه','[ensha_phone_booking]','هم‌ارز نمایش همه مراکز'],
            ['یک مرکز، نام کوتاه','[ensha_phone_booking centre_id="1"]','شناسهٔ اتصال وردپرس'],
            ['نام قدیمی یک مرکز','[ensha_phone_booking_branch id="1"]','شناسهٔ اتصال مرکز در وردپرس'],
            ['نام سازگار با نسخهٔ نخست','[ensha_phone_booking_stage1]','برای برگه‌های قدیمی'],
            ['نوبت‌های تلفنی من','[ensha_phone_my_appointments]','نمایش وضعیت و مدیریت نوبت‌های تلفنی مراجع'],
        ],
        'نوبت و خدمات مراجع'=>[
            ['نوبت‌گیری ووکامرسی','[ensha_booking]','مسیر نوبت‌گیری غیرتلفنی'],
            ['همهٔ نوبت‌های غیرتلفنی من','[ensha_appointments]','سوابق نوبت کاربر'],
            ['داشبورد حساب مراجع','[ensha_client_dashboard]','نمای کلی حساب، نوبت‌ها، آزمون‌ها و اعتبار'],
            ['حساب کاربری مراجع','[ensha_my_account]','حساب ووکامرس؛ بدون ووکامرس، داشبورد خدمات مراجع'],
            ['حساب استاندارد ووکامرس','[woocommerce_my_account]','وابسته به افزونهٔ ووکامرس'],
            ['پذیرش و فرم مراجع','[ensha_intake]','فرم اطلاعات اولیه'],
            ['اعتبار خدمات','[ensha_credits]','مانده و سوابق اعتبار'],
            ['گزارش پرداخت‌ها','[ensha_payments]','مخصوص کاربران مجاز مدیریت ووکامرس'],
        ],
        'مشاوران'=>[
            ['فهرست مشاوران','[ensha_counselors view="grid"]','نمای شبکه‌ای؛ view="slider" برای اسلایدر'],
            ['پروفایل مشاور','[ensha_counselor_profile]','نمایش پروفایل بر اساس شناسه یا نشانی مشاور'],
        ],
        'آزمون و تحلیل'=>[
            ['فروشگاه آزمون‌ها و بسته‌ها','[ensha_assessment_catalog]','جست‌وجو و دسته‌بندی آزمون'],
            ['نام کوتاه فروشگاه آزمون','[ensha_tests]','هم‌ارز فروشگاه آزمون'],
            ['دسته‌های آزمون','[ensha_test_categories]','پیوند دسته‌ها به فروشگاه'],
            ['آزمون‌های تکی','[ensha_single_tests]','فقط آزمون‌های تکی'],
            ['بسته‌های آزمون','[ensha_test_bundles]','فقط بسته‌ها'],
            ['آزمون‌های من','[ensha_my_tests]','فهرست آزمون‌های فعال و تکمیل‌شدهٔ حساب'],
            ['پاسخ‌گویی آزمون','[ensha_test_runner]','برای یک تخصیص: assignment_id="UUID"'],
            ['تحلیل آزمون','[ensha_test_analysis]','برای یک گزارش: report_id="UUID"'],
            ['آزمون عمومی با لینک اختصاصی','[ensha_public_test]','اجرا فقط با لینک و مجوز اختصاصی'],
        ],
    ];
    echo '<div class="ensha-section-head"><h2>همهٔ شورت‌کدهای افزونه</h2><p>این فهرست بر اساس شورت‌کدهای ثبت‌شده در نسخهٔ نصب‌شده تهیه شده است. شناسهٔ مرکز در نمونه‌ها، شناسهٔ اتصال وردپرس است.</p></div>';
    foreach($groups as $heading=>$rows){
        echo '<section class="ensha-card"><h3>'.esc_html($heading).'</h3><div class="ensha-table-scroll"><table class="widefat striped"><thead><tr><th>کاربرد</th><th>شورت‌کد</th><th>توضیح</th></tr></thead><tbody>';
        foreach($rows as [$label,$shortcode,$description]){
            $tag=trim(explode(' ',trim($shortcode,'[]'),2)[0]);
            echo '<tr><td>'.esc_html($label).'</td><td><code dir="ltr">'.esc_html($shortcode).'</code></td><td>'.esc_html($description).(!shortcode_exists($tag)?' <strong>در این نصب فعال نیست</strong>':'').'</td></tr>';
        }
        echo '</tbody></table></div></section>';
    }
    echo '<p>برای آزمون اختصاصی و شورت‌کدهای وابسته به حساب، ورود کاربر یا لینک مجاز لازم است. پارامترهای UUID باید از تخصیص یا گزارش معتبر گرفته شوند.</p>';
}

function ensha_management_booking_settings(): void {
    $o=(array)get_option('ensha_management_booking_settings',[]);$centres=ensha_centres_active();
    echo '<div class="ensha-section-head"><h2>تنظیمات فرم تلفنی</h2><p>ظاهر و محدودهٔ تقویم در وردپرس ذخیره می‌شود؛ تعرفه و اسلات از لاراول می‌آیند.</p></div><div class="ensha-card"><form method="post" action="options.php">';
    settings_fields('ensha_booking_display');$name='ensha_management_booking_settings';echo '<table class="form-table">';
    echo '<tr><th>عنوان فرم</th><td><input class="regular-text" name="'.$name.'[title]" maxlength="120" value="'.esc_attr($o['title']??'نوبت مشاوره تلفنی').'"></td></tr>';
    echo '<tr><th>متن معرفی</th><td><textarea class="large-text" name="'.$name.'[intro]" maxlength="500" rows="3">'.esc_textarea($o['intro']??'').'</textarea></td></tr>';
    echo '<tr><th>رنگ اصلی</th><td><input type="color" name="'.$name.'[primary_color]" value="'.esc_attr($o['primary_color']??'#116c56').'"></td></tr>';
    echo '<tr><th>بازه نوبت‌دهی</th><td><select name="'.$name.'[max_days]">';foreach([30,60,90,120] as $n)echo '<option value="'.$n.'" '.selected((int)($o['max_days']??120),$n,false).'>'.$n.' روز</option>';echo '</select></td></tr>';
    echo '<tr><th>مرکز پیش‌فرض فرم</th><td><select name="'.$name.'[default_centre]"><option value="0">انتخاب توسط مراجع</option>';foreach($centres as $c)echo '<option value="'.absint($c['local_id']).'" '.selected((int)($o['default_centre']??0),(int)$c['local_id'],false).'>'.esc_html($c['name']).'</option>';echo '</select></td></tr>';
    echo '<tr><th>پروفایل مشاور</th><td><label><input type="checkbox" name="'.$name.'[show_profiles]" value="1" '.checked($o['show_profiles']??'1','1',false).'> نمایش پیوند پروفایل روی کارت مشاور</label></td></tr></table>';
    submit_button('ذخیره تنظیمات فرم');echo '</form></div>';
}
