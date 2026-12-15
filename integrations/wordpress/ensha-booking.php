<?php
/**
 * Plugin Name: Ensha Unified Management and Client Portal
 * Description: Ensha management, telephone booking, counselors, assessments and client portal.
 * Version: 0.45.8
 * Requires PHP: 8.0
 */
if (! defined('ABSPATH')) exit;

require_once __DIR__.'/ensha-suite.php';
require_once __DIR__.'/modules/phone/ensha-phone-booking.php';
require_once __DIR__.'/ensha-centres.php';
require_once __DIR__.'/ensha-management.php';

function ensha_unified_migrate_phone_settings(): void {
    $previous=(array)get_option('ensha_phone_stage01_settings',[]);
    if(!get_option('ensha_booking_api_key') && !empty($previous['api_key'])) {
        foreach(['ensha_booking_base_url'=>'base_url','ensha_booking_centre_id'=>'centre_id',
            'ensha_booking_api_key'=>'api_key'] as $target=>$source)
            if(!empty($previous[$source]))update_option($target,$previous[$source],false);
    }
    if(!get_option('ensha_counselor_profile_url') && !empty($previous['profile_url']))
        update_option('ensha_counselor_profile_url',$previous['profile_url'],false);
}

register_activation_hook(__FILE__, function () {
    ensha_unified_migrate_phone_settings();
    ensha_centres_migrate();
    if(!function_exists('is_plugin_active'))require_once ABSPATH.'wp-admin/includes/plugin.php';
    if(is_plugin_active('ensha-phone-booking/ensha-phone-booking.php'))
        deactivate_plugins('ensha-phone-booking/ensha-phone-booking.php');
    ensha_install_assessment_capabilities();
    ensha_install_pages();
    add_rewrite_endpoint('ensha-appointments', EP_ROOT | EP_PAGES);
    add_rewrite_endpoint('ensha-assessments', EP_ROOT | EP_PAGES);
    flush_rewrite_rules();
});
register_deactivation_hook(__FILE__, 'flush_rewrite_rules');

// Normalize the effective viewport even when an older theme prints a fixed desktop width.
add_action('wp_head', function () {
    echo <<<'HTML'
<meta name="viewport" content="width=device-width, initial-scale=1">
<script>(function(){var m=document.querySelector('meta[name="viewport"]');if(!m){m=document.createElement('meta');m.name='viewport';document.head.appendChild(m)}m.content='width=device-width, initial-scale=1'})();</script>
HTML;
}, 999);


// Updating an active WordPress plugin does not invoke its activation hook.
add_action('plugins_loaded',function(){
    if(class_exists('Ensha_Phone_Booking_Stage_01',false)){
        remove_action('rest_api_init',['Ensha_Phone_Booking_Stage_01','routes']);
        remove_action('admin_menu',['Ensha_Phone_Booking_Stage_01','menu']);
        foreach(['ensha_phone_booking_stage1','ensha_phone_booking','ensha_phone_my_appointments'] as $tag)
            add_shortcode($tag,['Ensha_Unified_Phone_Booking',
                $tag==='ensha_phone_my_appointments'?'portal_shortcode':'shortcode']);
    }
},99);
add_action('admin_init',function(){
    if(!current_user_can('activate_plugins') || get_option('ensha_unified_upgrade')==='0.45.8')return;
    ensha_unified_migrate_phone_settings();
    if(!function_exists('is_plugin_active'))require_once ABSPATH.'wp-admin/includes/plugin.php';
    if(is_plugin_active('ensha-phone-booking/ensha-phone-booking.php'))
        deactivate_plugins('ensha-phone-booking/ensha-phone-booking.php');
    ensha_centres_migrate();
    update_option('ensha_unified_upgrade','0.45.8',false);
});

function ensha_sanitize_api_key($value) {
    $value = trim((string) $value);
    $current = (string) get_option('ensha_booking_api_key', '');
    if ($value === '') return $current;
    if (strlen($value) < 32) {
        add_settings_error('ensha_booking_api_key', 'ensha_key_short', 'کلید API باید حداقل ۳۲ کاراکتر باشد.');
        return $current;
    }
    return $value;
}

function ensha_sort_query_values($value) {
    if (! is_array($value)) return $value;
    ksort($value);
    foreach ($value as $key => $item) $value[$key] = ensha_sort_query_values($item);
    return $value;
}

add_action('admin_init', function () {
    register_setting('ensha_booking', 'ensha_booking_base_url', ['sanitize_callback' => 'esc_url_raw']);
    register_setting('ensha_booking', 'ensha_booking_centre_id', ['sanitize_callback' => 'absint']);
    register_setting('ensha_booking', 'ensha_booking_api_key', ['sanitize_callback' => 'ensha_sanitize_api_key']);
    register_setting('ensha_booking', 'ensha_booking_price_divisor', ['sanitize_callback' => function ($value) { $value = absint($value); return in_array($value, [1, 10], true) ? $value : 1; }]);
    register_setting('ensha_booking', 'ensha_counselor_profile_url', ['sanitize_callback' => 'esc_url_raw']);
});

function ensha_proxy($method, $path, $body = [], $idempotency_key = '') {
    $base = rtrim((string) get_option('ensha_booking_base_url'), '/');
    $centre = (int) get_option('ensha_booking_centre_id');
    $target = '/api/v1/centres/'.$centre.$path;
    $url = $base.$target;
    $method = strtoupper($method);
    $timestamp = (string) time();
    $nonce = str_replace('-', '', wp_generate_uuid4());
    $encoded_body = $body ? http_build_query($body, '', '&') : '';
    $url_path = (string) wp_parse_url($target, PHP_URL_PATH);
    parse_str((string) (wp_parse_url($url, PHP_URL_QUERY) ?: ''), $query_values);
    $query = http_build_query(ensha_sort_query_values($query_values), '', '&', PHP_QUERY_RFC3986);
    $canonical = implode("\n", [$method, $url_path, $query, $timestamp, $nonce, hash('sha256', $encoded_body)]);
    $headers = [
        'Accept' => 'application/json',
        'X-Ensha-Timestamp' => $timestamp,
        'X-Ensha-Nonce' => $nonce,
        'X-Ensha-Signature' => hash_hmac('sha256', $canonical, (string) get_option('ensha_booking_api_key')),
    ];
    if (! in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
        $headers['Content-Type'] = 'application/x-www-form-urlencoded';
        $headers['X-Ensha-Idempotency-Key'] = $idempotency_key ?: str_replace('-', '', wp_generate_uuid4());
    }
    if (!$base || !wp_http_validate_url($base) || wp_parse_url($base,PHP_URL_SCHEME)!=='https'
        || wp_parse_url($base,PHP_URL_QUERY) || wp_parse_url($base,PHP_URL_FRAGMENT)
        || $centre<1 || strlen((string)get_option('ensha_booking_api_key'))<32)
        return new WP_Error('ensha_connection','اتصال امن لاراول تنظیم نشده است.');
    return wp_safe_remote_request($url, ['method' => $method, 'headers' => $headers, 'body' => $encoded_body,
        'timeout' => 25, 'redirection' => 0, 'sslverify' => true]);
}

function ensha_api_payload($response) {
    if (is_wp_error($response)) wp_send_json_error(['message' => $response->get_error_message()], 502);
    $status = wp_remote_retrieve_response_code($response);
    $payload = json_decode(wp_remote_retrieve_body($response), true);
    if (! is_array($payload)) $payload = ['message' => 'پاسخ نامعتبر از سامانه انشا دریافت شد.'];
    if ($status >= 300) {
        $message = $payload['message'] ?? $payload['error'] ?? null;
        if (! $message && isset($payload['errors']) && is_array($payload['errors'])) $message = implode(' ', array_map(fn ($v) => is_array($v) ? implode(' ', $v) : $v, $payload['errors']));
        wp_send_json_error(['message' => $message ?: 'انجام درخواست ناموفق بود.'], $status >= 400 && $status < 600 ? $status : 400);
    }
    return $payload;
}

function ensha_api_response($response) {
    if (is_wp_error($response)) return ['ok' => false, 'status' => 502, 'message' => $response->get_error_message(), 'payload' => []];
    $status = (int) wp_remote_retrieve_response_code($response);
    $payload = json_decode(wp_remote_retrieve_body($response), true);
    if (! is_array($payload)) $payload = [];
    $message = $payload['message'] ?? $payload['error'] ?? '';
    if (! $message && isset($payload['errors']) && is_array($payload['errors'])) $message = implode(' ', array_map(fn ($value) => is_array($value) ? implode(' ', $value) : $value, $payload['errors']));
    return ['ok' => $status >= 200 && $status < 300, 'status' => $status, 'message' => $message ?: 'پاسخ نامعتبر از سامانه انشا دریافت شد.', 'payload' => $payload];
}

function ensha_portal_nonce() {
    return wp_create_nonce('ensha_portal_'.get_current_user_id());
}

function ensha_check_portal_nonce() {
    if (! is_user_logged_in()) wp_send_json_error(['message' => 'ابتدا وارد حساب کاربری شوید.'], 401);
    check_ajax_referer('ensha_portal_'.get_current_user_id(), 'nonce');
}

function ensha_widget_style() {
    return '<style>.ensha-widget{--ensha-primary:#0f766e;--ensha-ink:#0f172a;direction:rtl;border:1px solid #e5e7eb;border-radius:18px;padding:20px;background:#fff;font-family:inherit;color:var(--ensha-ink);box-shadow:0 12px 35px rgba(15,23,42,.06)}.ensha-widget label{display:block;margin:0 0 12px}.ensha-widget input,.ensha-widget select,.ensha-widget textarea{box-sizing:border-box;width:100%;padding:11px;border:1px solid #cbd5e1;border-radius:10px;background:#fff}.ensha-widget button,.ensha-button{display:inline-flex;align-items:center;justify-content:center;border:0;border-radius:10px;padding:10px 16px;cursor:pointer;background:var(--ensha-primary);color:#fff!important;margin:4px;text-decoration:none!important}.ensha-widget button[data-secondary]{background:#475569}.ensha-widget button[data-danger]{background:#b91c1c}.ensha-result{margin-top:10px}.ensha-appointment,.ensha-credit,.ensha-test-card{border:1px solid #e2e8f0;border-radius:14px;padding:16px;margin:12px 0;background:#fff}.ensha-appointment h4,.ensha-credit h4,.ensha-test-card h3{margin:0 0 7px}.ensha-credit strong{font-size:1.25em;color:var(--ensha-primary)}.ensha-muted{color:#64748b;font-size:.9em}.ensha-actions{margin-top:10px}.ensha-reschedule{display:none;margin-top:10px}.ensha-grid{display:grid;grid-template-columns:repeat(var(--ensha-columns,3),minmax(0,1fr));gap:20px}.ensha-counselor{position:relative;overflow:hidden;border:1px solid #e2e8f0;border-radius:20px;background:#fff;box-shadow:0 14px 35px rgba(15,23,42,.08);transition:.25s;direction:rtl}.ensha-counselor:hover{transform:translateY(-5px);box-shadow:0 22px 45px rgba(15,23,42,.14)}.ensha-counselor img{width:100%;aspect-ratio:4/4.3;object-fit:cover;background:#f1f5f9}.ensha-counselor-body{padding:18px}.ensha-counselor h3{margin:0 0 4px}.ensha-tags{display:flex;flex-wrap:wrap;gap:6px;margin:12px 0}.ensha-tag{font-size:.82em;background:#ecfdf5;color:#0f766e;border-radius:99px;padding:5px 9px}.ensha-slider{position:relative;overflow:hidden}.ensha-slider-track{display:flex;direction:ltr;gap:20px;overflow:auto;scroll-behavior:smooth;scrollbar-width:none;padding:8px 4px 24px}.ensha-slider-track::-webkit-scrollbar{display:none}.ensha-slider .ensha-counselor{flex:0 0 calc((100% - (var(--ensha-slides,3) - 1)*20px)/var(--ensha-slides,3))}.ensha-slider-nav{display:flex;justify-content:flex-end;gap:8px}.ensha-profile-hero{display:grid;grid-template-columns:minmax(240px,32%) 1fr;gap:30px;align-items:center;background:linear-gradient(135deg,#ecfdf5,#fff);border-radius:24px;padding:28px}.ensha-profile-hero img{width:100%;border-radius:20px;aspect-ratio:1;object-fit:cover}.ensha-profile-section{padding:22px 0;border-bottom:1px solid #e2e8f0;white-space:pre-line}.ensha-question{padding:16px 0;border-bottom:1px solid #e2e8f0}.ensha-question label{display:flex;gap:8px;align-items:center}.ensha-question input[type=radio],.ensha-question input[type=checkbox]{width:auto}.ensha-dashboard-links{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.ensha-dashboard-links a{padding:18px;border:1px solid #dbeafe;border-radius:14px;text-decoration:none;background:#eff6ff;color:#1e3a8a}@media(max-width:767px){.ensha-grid{grid-template-columns:1fr}.ensha-slider .ensha-counselor{flex-basis:88%}.ensha-profile-hero{grid-template-columns:1fr}.ensha-dashboard-links{grid-template-columns:1fr}.ensha-widget,.ensha-widget *{min-width:0;max-width:100%;box-sizing:border-box}.ensha-widget .ensha-slider-track{overflow-x:auto}.ensha-widget .runner-choices{max-width:100%}}</style>';
}

function ensha_login_message() {
    return '<div class="ensha-widget">برای استفاده از خدمات مراجع، ابتدا وارد حساب کاربری خود شوید. <a href="'.esc_url(wp_login_url(wp_unslash($_SERVER['REQUEST_URI']??'/'))).'">ورود به حساب</a></div>';
}

function ensha_public_api($path, $cache_key = '', $ttl = 300) {
    if ($cache_key) $cache_key = get_option('ensha_booking_base_url').'|'.get_option('ensha_booking_centre_id').'|'.hash('sha256',(string)get_option('ensha_booking_api_key')).'|'.$cache_key;
    if ($cache_key) {
        $cached = get_transient('ensha_'.md5($cache_key));
        if (is_array($cached)) return $cached;
    }
    $result = ensha_api_response(ensha_proxy('GET', $path));
    if (! $result['ok']) return new WP_Error('ensha_api', $result['message']);
    if ($cache_key) set_transient('ensha_'.md5($cache_key), $result['payload'], $ttl);
    return $result['payload'];
}

function ensha_counselor_card($counselor, $profile_url = '') {
    $url = $profile_url ?: (string) get_option('ensha_counselor_profile_url');
    $url = $url ? add_query_arg('ensha_counselor', $counselor['slug'] ?: $counselor['id'], $url) : '#';
    $image = $counselor['avatar_url'] ?: 'data:image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 430"><rect width="400" height="430" fill="#e2e8f0"/><circle cx="200" cy="155" r="78" fill="#94a3b8"/><path d="M70 410c10-100 55-150 130-150s120 50 130 150" fill="#94a3b8"/></svg>');
    $tags = array_slice(array_filter(array_merge($counselor['audiences'] ?? [], array_column($counselor['topics'] ?? [], 'name'))), 0, 4);
    ob_start(); ?>
    <article class="ensha-counselor"><img loading="lazy" src="<?php echo esc_url($image); ?>" alt="<?php echo esc_attr($counselor['name']); ?>"><div class="ensha-counselor-body">
        <h3><?php echo esc_html($counselor['name']); ?></h3><div class="ensha-muted"><?php echo esc_html($counselor['title'] ?: $counselor['specialty']); ?></div>
        <?php if (! empty($counselor['short_bio'])): ?><p><?php echo esc_html(wp_trim_words($counselor['short_bio'], 26)); ?></p><?php endif; ?>
        <div class="ensha-tags"><?php foreach ($tags as $tag): ?><span class="ensha-tag"><?php echo esc_html($tag); ?></span><?php endforeach; ?></div>
        <?php if (! empty($counselor['next_available_at'])): ?><div class="ensha-muted">نزدیک‌ترین زمان: <?php echo esc_html(wp_date('Y/m/d H:i', strtotime($counselor['next_available_at']))); ?></div><?php endif; ?>
        <?php if ($url !== '#'): ?><a class="ensha-button" href="<?php echo esc_url($url); ?>">مشاهده پروفایل و رزرو</a><?php endif; ?>
    </div></article>
    <?php return ob_get_clean();
}

add_shortcode('ensha_counselors', function ($atts) {
    $atts = shortcode_atts(['view'=>'grid','featured'=>'0','limit'=>'24','columns'=>'3','slides'=>'3','autoplay'=>'5000','loop'=>'yes','profile_url'=>''], $atts, 'ensha_counselors');
    $query = http_build_query(['featured' => in_array($atts['featured'], ['1','yes','true'], true) ? 1 : 0, 'limit' => max(1, min(100, absint($atts['limit'])))], '', '&', PHP_QUERY_RFC3986);
    $payload = ensha_public_api('/counselors?'.$query, 'counselors:'.$query);
    if (is_wp_error($payload)) return '<div class="ensha-widget">'.esc_html($payload->get_error_message()).'</div>';
    $rows = $payload['data'] ?? [];
    if (! $rows) return '<div class="ensha-widget">هنوز مشاور عمومی ثبت نشده است.</div>';
    $slider = $atts['view'] === 'slider';
    $id = 'ensha-counselors-'.wp_generate_password(8, false, false);
    ob_start(); echo ensha_widget_style(); ?>
    <section id="<?php echo esc_attr($id); ?>" class="ensha-widget <?php echo $slider?'ensha-slider':''; ?>" style="--ensha-columns:<?php echo max(1,min(6,absint($atts['columns']))); ?>;--ensha-slides:<?php echo max(1,min(6,absint($atts['slides']))); ?>">
        <?php if ($slider): ?><div class="ensha-slider-nav"><button type="button" data-next aria-label="بعدی">‹</button><button type="button" data-prev aria-label="قبلی">›</button></div><?php endif; ?>
        <div class="<?php echo $slider?'ensha-slider-track':'ensha-grid'; ?>" data-track><?php foreach ($rows as $row) echo ensha_counselor_card($row, $atts['profile_url']); ?></div>
    </section>
    <?php if ($slider): ?><script>(()=>{const root=document.getElementById(<?php echo wp_json_encode($id); ?>),track=root.querySelector('[data-track]'),step=()=>track.firstElementChild?.getBoundingClientRect().width+20||300,loop=<?php echo wp_json_encode($atts['loop']==='yes'); ?>;const move=d=>{if(loop&&d>0&&track.scrollLeft+track.clientWidth>=track.scrollWidth-10)track.scrollTo({left:0});else if(loop&&d<0&&track.scrollLeft<=10)track.scrollTo({left:track.scrollWidth});else track.scrollBy({left:d*step(),behavior:'smooth'})};root.querySelector('[data-next]').onclick=()=>move(1);root.querySelector('[data-prev]').onclick=()=>move(-1);const delay=<?php echo max(0,absint($atts['autoplay'])); ?>;if(delay){let timer=setInterval(()=>move(1),delay);root.onmouseenter=()=>clearInterval(timer);root.onmouseleave=()=>timer=setInterval(()=>move(1),delay)}})();</script><?php endif; ?>
    <?php return ob_get_clean();
});

add_shortcode('ensha_counselor_profile', function ($atts) {
    $atts = shortcode_atts(['slug'=>'','id'=>'','name'=>'','booking_url'=>''], $atts, 'ensha_counselor_profile');
    $selector = $atts['id'] ?: ($atts['name'] ?: ($atts['slug'] ?: ($_GET['ensha_counselor_id'] ?? ($_GET['ensha_counselor_name'] ?? ($_GET['ensha_counselor'] ?? '')))));
    $slug = sanitize_text_field(wp_unslash((string) $selector));
    if (! $slug) return '<div class="ensha-widget">مشاور انتخاب نشده است.</div>';
    $payload = ensha_public_api('/counselors/'.rawurlencode($slug), 'counselor:'.$slug);
    if (is_wp_error($payload)) return '<div class="ensha-widget">'.esc_html($payload->get_error_message()).'</div>';
    if (empty($payload['data'])) return '<div class="ensha-widget">پروفایل مشاور پیدا نشد.</div>';
    ensha_front_assets(); $c = $payload['data']; $booking_url = $atts['booking_url'] ?: ensha_page_url('booking'); $booking = $booking_url ? add_query_arg('counselor_id', (int)$c['id'], $booking_url) : '';
    ob_start(); echo ensha_widget_style(); ?><article class="ensha-widget">
        <header class="ensha-profile-hero"><?php if($c['avatar_url']): ?><img src="<?php echo esc_url($c['avatar_url']); ?>" alt="<?php echo esc_attr($c['name']); ?>"><?php endif; ?><div><div class="ensha-muted">مشاور انشا</div><h1><?php echo esc_html($c['name']); ?></h1><h3><?php echo esc_html($c['title'] ?: $c['specialty']); ?></h3><p><?php echo esc_html($c['short_bio']); ?></p><div class="ensha-tags"><?php foreach(array_merge($c['languages']??[],$c['session_modes']??[]) as $tag): ?><span class="ensha-tag"><?php echo esc_html($tag); ?></span><?php endforeach; ?></div><?php if($booking): ?><a class="ensha-button" href="<?php echo esc_url($booking); ?>">مشاهده زمان‌ها و رزرو</a><?php endif; ?></div></header>
        <?php foreach(['biography'=>'درباره مشاور','education'=>'تحصیلات و گواهی‌ها','experience'=>'سوابق حرفه‌ای','therapeutic_approach'=>'رویکرد مشاوره','booking_notice'=>'پیش از رزرو'] as $key=>$title): if(!empty($c[$key])): ?><section class="ensha-profile-section"><h2><?php echo esc_html($title); ?></h2><?php echo esc_html($c[$key]); ?></section><?php endif; endforeach; ?>
        <?php if(!empty($c['topics'])): ?><section class="ensha-profile-section"><h2>زمینه‌های مشاوره</h2><div class="ensha-tags"><?php foreach($c['topics'] as $topic): ?><span class="ensha-tag"><?php echo esc_html($topic['name']); ?></span><?php endforeach; ?></div></section><?php endif; ?>
        <?php if(!empty($c['services'])): ?><section class="ensha-profile-section"><h2>خدمات و تعرفه پایه</h2><p class="ensha-muted">مبلغ نهایی با زمان و تعرفه معتبر هنگام رزرو محاسبه می‌شود.</p><div class="ensha-profile-services"><?php foreach($c['services'] as $service): ?><article><strong><?php echo esc_html($service['name']); ?></strong><span><?php echo absint($service['minutes']); ?> دقیقه</span><span><?php echo esc_html(number_format($service['base_price']/max(1,(int)get_option('ensha_booking_price_divisor',1)))); ?> <?php echo (int)get_option('ensha_booking_price_divisor',1)===10?'تومان':'ریال'; ?></span></article><?php endforeach; ?></div></section><?php endif; ?>
        <?php if(!empty($c['upcoming_slots']) && $booking): ?><section class="ensha-profile-section"><h2>نزدیک‌ترین زمان‌های آزاد</h2><div class="ensha-profile-slots"><?php foreach($c['upcoming_slots'] as $slot): ?><a href="<?php echo esc_url(add_query_arg('counselor_id',(int)$c['id'],$booking_url)); ?>"><strong><?php echo esc_html(wp_date('Y/m/d H:i',strtotime($slot['start']))); ?></strong><span><?php echo esc_html($slot['topic']); ?></span>مشاهده و رزرو</a><?php endforeach; ?></div></section><?php endif; ?>
        <?php if(!empty($c['intro_video_url'])): ?><p><a class="ensha-button" target="_blank" rel="noopener" href="<?php echo esc_url($c['intro_video_url']); ?>">مشاهده ویدئوی معرفی</a></p><?php endif; ?>
    </article><?php return ob_get_clean();
});

add_shortcode('ensha_booking', function () {
    if (! is_user_logged_in()) return ensha_login_message();
    $id = 'ensha-booking-'.wp_generate_password(8, false, false);
    $nonce = ensha_portal_nonce(); $phone=(string)get_user_meta(get_current_user_id(),'billing_phone',true);
    ob_start(); echo ensha_widget_style(); ?>
    <form id="<?php echo esc_attr($id); ?>" class="ensha-widget" data-nonce="<?php echo esc_attr($nonce); ?>" data-idempotency="<?php echo esc_attr(str_replace('-', '', wp_generate_uuid4())); ?>">
        <h3>رزرو نوبت</h3>
        <label>شماره همراه<input type="tel" name="phone" value="<?php echo esc_attr($phone); ?>" required maxlength="20" placeholder="0912…"></label>
        <label>از تاریخ<input type="date" name="from" required></label>
        <label>تا تاریخ<input type="date" name="to" required></label>
        <button type="button" data-load>نمایش زمان‌های آزاد</button>
        <label>زمان انتخابی<select name="slot_id" data-slots required><option value="">ابتدا زمان‌ها را دریافت کنید</option></select></label>
        <label>توضیحات<textarea name="notes" rows="3" maxlength="2000"></textarea></label>
        <button type="submit">ادامه و پرداخت امن</button><p class="ensha-result" data-result></p>
    </form>
    <script>(()=>{const f=document.getElementById(<?php echo wp_json_encode($id); ?>),r=f.querySelector('[data-result]'),s=f.querySelector('[data-slots]'),ajax=<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>;const call=async(action,data)=>{const x=await fetch(ajax,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({action,...data,nonce:f.dataset.nonce})}),j=await x.json();if(!j.success)throw new Error(j.data?.message||'خطا در ارتباط');return j.data};f.querySelector('[data-load]').onclick=async()=>{try{r.textContent='در حال دریافت...';const j=await call('ensha_slots',{from:f.from.value,to:f.to.value,counselor_id:new URLSearchParams(location.search).get('counselor_id')||''});s.innerHTML=j.data.length?j.data.map(x=>`<option value="${x.id}">${new Date(x.start).toLocaleString('fa-IR')} — ${x.topic?.name||''} — ${x.counselor?.name||''}</option>`).join(''):'<option value="">زمان آزادی یافت نشد</option>';r.textContent=''}catch(e){r.textContent=e.message}};f.onsubmit=async e=>{e.preventDefault();try{r.textContent='در حال ساخت سفارش امن...';const j=await call('ensha_book',{slot_id:s.value,phone:f.phone.value,notes:f.notes.value,idempotency_key:f.dataset.idempotency});if(j.checkout_url){location.href=j.checkout_url;return}r.textContent=j.message||'نوبت ثبت و تأیید شد.'}catch(e){r.textContent=e.message}}})();</script>
    <?php return ob_get_clean();
});

add_shortcode('ensha_appointments', function () {
    if (! is_user_logged_in()) return ensha_login_message();
    $id = 'ensha-appointments-'.wp_generate_password(8, false, false);
    $nonce = ensha_portal_nonce();
    ob_start(); echo ensha_widget_style(); ?>
    <section id="<?php echo esc_attr($id); ?>" class="ensha-widget" data-nonce="<?php echo esc_attr($nonce); ?>"><h3>نوبت‌های من</h3><div data-list>در حال دریافت...</div><p class="ensha-result" data-result></p></section>
    <script>(()=>{const root=document.getElementById(<?php echo wp_json_encode($id); ?>),list=root.querySelector('[data-list]'),result=root.querySelector('[data-result]'),ajax=<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,esc=s=>String(s??'').replace(/[&<>'"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[c]));const key=()=>crypto.randomUUID().replaceAll('-','');const call=async(action,data={})=>{const x=await fetch(ajax,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({action,...data,nonce:root.dataset.nonce})}),j=await x.json();if(!j.success)throw new Error(j.data?.message||'خطا در ارتباط');return j.data};const load=async()=>{try{const j=await call('ensha_my_appointments'),rows=j.data||[];list.innerHTML=rows.length?rows.map(a=>`<article class="ensha-appointment" data-id="${esc(a.id)}" data-topic="${esc(a.topic?.id)}"><h4>${esc(a.topic?.name)} — ${esc(a.number)}</h4><div>${new Date(a.start).toLocaleString('fa-IR')}</div><div class="ensha-muted">${esc(a.counselor?.name||'')} | ${esc(a.status_label)} | پرداخت: ${esc(({paid:'پرداخت‌شده',partial:'پرداخت ناقص',unpaid:'پرداخت‌نشده'})[a.payment_status]||a.payment_status||'نامشخص')}</div>${a.can_cancel||a.can_reschedule?`<div class="ensha-actions">${a.can_reschedule?'<button type="button" data-reschedule>جابه‌جایی</button>':''}${a.can_cancel?'<button type="button" data-danger data-cancel>لغو نوبت</button>':''}</div><div class="ensha-reschedule"><select data-slots></select><button type="button" data-confirm>تأیید زمان جدید</button></div>`:''}</article>`).join(''):'هنوز نوبتی ثبت نشده است.'}catch(e){list.textContent=e.message}};root.onclick=async e=>{const card=e.target.closest('[data-id]');if(!card)return;try{if(e.target.matches('[data-cancel]')){const reason=prompt('دلیل لغو نوبت را وارد کنید:');if(!reason)return;result.textContent='در حال لغو...';await call('ensha_cancel_appointment',{appointment_id:card.dataset.id,reason,idempotency_key:key()});result.textContent='نوبت لغو شد.';await load()}if(e.target.matches('[data-reschedule]')){result.textContent='در حال دریافت زمان‌ها...';const box=card.querySelector('.ensha-reschedule'),select=box.querySelector('[data-slots]'),j=await call('ensha_reschedule_slots',{topic_id:card.dataset.topic});select.innerHTML=(j.data||[]).map(x=>`<option value="${x.id}">${new Date(x.start).toLocaleString('fa-IR')} — ${esc(x.counselor?.name||'')}</option>`).join('');box.style.display='block';result.textContent=select.options.length?'':'زمان جایگزینی موجود نیست.'}if(e.target.matches('[data-confirm]')){const slot=card.querySelector('[data-slots]').value;if(!slot)return;result.textContent='در حال جابه‌جایی...';await call('ensha_reschedule_appointment',{appointment_id:card.dataset.id,slot_id:slot,idempotency_key:key()});result.textContent='زمان نوبت تغییر کرد.';await load()}}catch(err){result.textContent=err.message}};load()})();</script>
    <?php return ob_get_clean();
});

add_shortcode('ensha_intake', function () {
    if (! is_user_logged_in()) return ensha_login_message();
    $id = 'ensha-intake-'.wp_generate_password(8, false, false);
    $nonce = ensha_portal_nonce();
    ob_start(); echo ensha_widget_style(); ?>
    <form id="<?php echo esc_attr($id); ?>" class="ensha-widget" data-nonce="<?php echo esc_attr($nonce); ?>"><h3>فرم پذیرش</h3>
        <label>نحوه آشنایی با مرکز<input name="referral_source" maxlength="190"></label>
        <label>شیوه تماس ترجیحی<select name="preferred_contact"><option value="">انتخاب کنید</option><option value="phone">تماس تلفنی</option><option value="sms">پیامک</option><option value="email">ایمیل</option><option value="whatsapp">واتساپ</option></select></label>
        <label>موضوع اصلی مراجعه<textarea name="presenting_concern" rows="5" maxlength="5000"></textarea></label>
        <label>نکات پزشکی لازم برای ارائه خدمت<textarea name="medical_notes" rows="4" maxlength="5000"></textarea></label>
        <label>نام تماس اضطراری<input name="emergency_name" maxlength="190"></label>
        <label>شماره تماس اضطراری<input name="emergency_phone" maxlength="32"></label>
        <button type="button" data-save="draft" data-secondary>ذخیره پیش‌نویس</button><button type="button" data-save="complete">ثبت نهایی</button><p class="ensha-result" data-result></p>
    </form>
    <script>(()=>{const f=document.getElementById(<?php echo wp_json_encode($id); ?>),result=f.querySelector('[data-result]'),ajax=<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>;const call=async(action,data={})=>{const x=await fetch(ajax,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({action,...data,nonce:f.dataset.nonce})}),j=await x.json();if(!j.success)throw new Error(j.data?.message||'خطا در ارتباط');return j.data};const values=status=>({status,referral_source:f.referral_source.value,preferred_contact:f.preferred_contact.value,presenting_concern:f.presenting_concern.value,medical_notes:f.medical_notes.value,emergency_name:f.emergency_name.value,emergency_phone:f.emergency_phone.value,idempotency_key:crypto.randomUUID().replaceAll('-','')});const load=async()=>{try{const j=await call('ensha_get_intake'),d=j.data;if(!d)return;['referral_source','preferred_contact','presenting_concern','medical_notes','emergency_name','emergency_phone'].forEach(k=>{if(f[k])f[k].value=d[k]||''});result.textContent=d.status==='complete'?'فرم پذیرش قبلاً ثبت شده و قابل ویرایش است.':'پیش‌نویس بازیابی شد.'}catch(e){result.textContent=e.message}};f.querySelectorAll('[data-save]').forEach(b=>b.onclick=async()=>{try{result.textContent='در حال ذخیره...';const j=await call('ensha_save_intake',values(b.dataset.save));result.textContent=j.message}catch(e){result.textContent=e.message}});load()})();</script>
    <?php return ob_get_clean();
});

add_shortcode('ensha_credits', function () {
    if (! is_user_logged_in()) return ensha_login_message();
    $id = 'ensha-credits-'.wp_generate_password(8, false, false);
    $nonce = ensha_portal_nonce();
    ob_start(); echo ensha_widget_style(); ?>
    <section id="<?php echo esc_attr($id); ?>" class="ensha-widget" data-nonce="<?php echo esc_attr($nonce); ?>"><h3>اعتبار خدمات من</h3><div data-total></div><div data-list>در حال دریافت...</div></section>
    <script>(()=>{const root=document.getElementById(<?php echo wp_json_encode($id); ?>),list=root.querySelector('[data-list]'),total=root.querySelector('[data-total]'),ajax=<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,esc=s=>String(s??'').replace(/[&<>'"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[c]));fetch(ajax,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({action:'ensha_get_credits',nonce:root.dataset.nonce})}).then(x=>x.json()).then(j=>{if(!j.success)throw new Error(j.data?.message||'خطا در ارتباط');const rows=j.data.data||[];total.innerHTML=`مجموع اعتبار قابل استفاده: <strong>${Number(j.data.total_available||0).toLocaleString('fa-IR')}</strong>`;list.innerHTML=rows.length?rows.map(c=>`<article class="ensha-credit"><h4>${esc(c.topic?.name||'اعتبار عمومی خدمات')}</h4><div><strong>${Number(c.available_units).toLocaleString('fa-IR')}</strong> واحد باقی‌مانده</div><div class="ensha-muted">اعطاشده: ${Number(c.granted_units).toLocaleString('fa-IR')} | مصرف‌شده: ${Number(c.consumed_units).toLocaleString('fa-IR')}${c.expires_at?' | انقضا: '+new Date(c.expires_at).toLocaleDateString('fa-IR'):''}</div></article>`).join(''):'اعتبار فعالی برای شما ثبت نشده است.'}).catch(e=>{list.textContent=e.message})})();</script>
    <?php return ob_get_clean();
});

add_shortcode('ensha_tests', function () {
    $payload = ensha_public_api('/assessment-catalog', 'assessment-catalog');
    if (is_wp_error($payload)) return '<div class="ensha-widget">'.esc_html($payload->get_error_message()).'</div>';
    $rows = $payload['data'] ?? [];
    ob_start(); echo ensha_widget_style(); ?><section class="ensha-widget"><h2>آزمون‌های تخصصی</h2><div class="ensha-grid">
    <?php foreach($rows as $test): $product_ids=get_posts(['post_type'=>'product','post_status'=>'publish','numberposts'=>1,'fields'=>'ids','meta_key'=>'_ensha_assessment_id','meta_value'=>$test['id']]); $product_id=(int)($product_ids[0]??0); $product=$product_id&&function_exists('wc_get_product')?wc_get_product($product_id):null; ?>
        <article class="ensha-test-card"><div class="ensha-muted"><?php echo esc_html($test['category'] ?: 'آزمون تخصصی'); ?></div><h3><?php echo esc_html($test['title']); ?></h3><p><?php echo esc_html($test['description']); ?></p><?php if($test['estimated_minutes']): ?><div class="ensha-muted">زمان تقریبی: <?php echo absint($test['estimated_minutes']); ?> دقیقه</div><?php endif; ?>
        <?php if($product): ?><div><?php echo wp_kses_post($product->get_price_html()); ?></div><a class="ensha-button" href="<?php echo esc_url($product->add_to_cart_url()); ?>"><?php echo is_user_logged_in()?'خرید و شروع آزمون':'ورود و خرید آزمون'; ?></a><?php else: ?><div class="ensha-muted">محصول ووکامرس این آزمون هنوز تنظیم نشده است.</div><?php endif; ?></article>
    <?php endforeach; ?></div><?php if(!$rows): ?>هنوز آزمون منتشرشده‌ای وجود ندارد.<?php endif; ?></section><?php return ob_get_clean();
});

add_shortcode('ensha_my_tests', function () {
    if (!is_user_logged_in()) return ensha_login_message();
    wp_enqueue_style('ensha-assessment-store',plugins_url('assets/assessment-store.css',__FILE__),[],'0.45.8');
    wp_enqueue_style('ensha-assessment-studio',plugins_url('assets/assessment-studio.css',__FILE__),[],'0.45.8');
    wp_enqueue_script('ensha-assessment-runtime',plugins_url('assets/assessment-runtime.js',__FILE__),[],'0.45.8',true);
    wp_enqueue_script('ensha-report-visuals',plugins_url('assets/report-visuals.js',__FILE__),[],'0.45.8',true);
    wp_enqueue_script('ensha-report-renderer',plugins_url('assets/report-renderer.js',__FILE__),['ensha-report-visuals'],'0.45.8',true);
    wp_enqueue_script('ensha-assessment-portal',plugins_url('assets/assessment-portal.js',__FILE__),['ensha-assessment-runtime','ensha-report-renderer'],'0.45.8',true);
    $config=['nonce'=>ensha_portal_nonce(),'ajax'=>admin_url('admin-ajax.php'),'report_css'=>plugins_url('assets/assessment-studio.css',__FILE__)];
    return ensha_widget_style().'<section class="ensha-widget studio ensha-my-tests" data-ensha-assessment-portal="'.esc_attr(wp_json_encode($config)).'"><header class="ensha-my-tests-header"><span>ENSHA ASSESSMENTS</span><h2>همه تست‌های من</h2><p>آزمون‌های فعال، بسته‌ها و تحلیل‌های آماده را از همین صفحه دنبال کنید.</p></header><div data-list>در حال دریافت…</div><form data-test hidden><button type="button" data-back>← فهرست آزمون‌ها</button><div class="ensha-test-examinee" data-examinee hidden></div><div data-form></div><div class="runner-actions"><button type="button" data-save>ذخیره موقت</button><button type="submit">ثبت نهایی آزمون</button></div></form><p data-result role="status"></p></section>';
});

add_shortcode('ensha_client_dashboard', function () {
    if (! is_user_logged_in()) return ensha_login_message();
    $appointments=function_exists('wc_get_account_endpoint_url')?wc_get_account_endpoint_url('ensha-appointments'):'#';
    $assessments=function_exists('wc_get_account_endpoint_url')?wc_get_account_endpoint_url('ensha-assessments'):'#';
    $links = '<a href="'.esc_url($appointments).'">همه نوبت‌های من</a><a href="'.esc_url($assessments).'">همه آزمون‌های من</a>';
    foreach (['booking'=>'رزرو نوبت جدید','tests'=>'خرید آزمون','credits'=>'اعتبار خدمات من','intake'=>'فرم پذیرش من'] as $key=>$title) {
        $url=ensha_page_url($key); if($url) $links.='<a href="'.esc_url($url).'">'.esc_html($title).'</a>';
    }
    if(current_user_can('manage_woocommerce')) $links.='<a href="'.esc_url(admin_url('admin.php?page=ensha-payments')).'">گزارش پرداخت‌ها (مدیر)</a>';
    return ensha_widget_style().'<section class="ensha-widget"><h2>پنل خدمات من</h2><div class="ensha-dashboard-links">'.$links.'</div></section>';
});

add_shortcode('ensha_my_account', function () {
    if (!is_user_logged_in()) return ensha_login_message();
    return shortcode_exists('woocommerce_my_account')
        ? do_shortcode('[woocommerce_my_account]')
        : do_shortcode('[ensha_client_dashboard]');
});

add_action('wp_ajax_ensha_slots', function () {
    ensha_check_portal_nonce();
    $query = ['from' => sanitize_text_field(wp_unslash($_POST['from'] ?? '')), 'to' => sanitize_text_field(wp_unslash($_POST['to'] ?? ''))];
    if (! empty($_POST['counselor_id'])) $query['counselor_id'] = absint($_POST['counselor_id']);
    wp_send_json_success(ensha_api_payload(ensha_proxy('GET', '/availability?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986))));
});

add_action('wp_ajax_ensha_book', function () {
    ensha_check_portal_nonce();
    $user = wp_get_current_user();
    $key = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_POST['idempotency_key'] ?? ''));
    if (strlen($key) < 16) wp_send_json_error(['message' => 'کلید Idempotency معتبر نیست.'], 422);
    if (! function_exists('wc_create_order')) wp_send_json_error(['message' => 'برای پرداخت نوبت، WooCommerce باید فعال باشد.'], 503);
    $body = [
        'slot_id' => (int) ($_POST['slot_id'] ?? 0), 'wordpress_user_id' => (string) $user->ID,
        'first_name' => $user->first_name ?: $user->display_name, 'last_name' => $user->last_name ?: '-',
        'phone' => sanitize_text_field(wp_unslash($_POST['phone'] ?? '')),
        'email' => $user->user_email, 'notes' => sanitize_textarea_field(wp_unslash($_POST['notes'] ?? '')),
    ];
    if ($body['phone'] !== '') update_user_meta($user->ID, 'billing_phone', $body['phone']);
    $intent = ensha_api_payload(ensha_proxy('POST', '/commerce/bookings', $body, $key));
    $booking = $intent['booking'] ?? [];
    if (empty($booking['id'])) wp_send_json_error(['message' => 'شناسه رزرو از سامانه دریافت نشد.'], 502);
    if ((int)($booking['amount'] ?? 0) < 1) {
        $confirm = $body + ['order_id' => 'free-'.str_replace('-', '', wp_generate_uuid4()), 'payment_method' => 'free'];
        $done = ensha_api_payload(ensha_proxy('POST', '/commerce/bookings/'.rawurlencode($booking['id']).'/confirm', $confirm, 'free-'.$key));
        wp_send_json_success(['message' => $done['message'] ?? 'نوبت رایگان تأیید شد.']);
    }
    try {
        $order = wc_create_order(['customer_id' => get_current_user_id(), 'created_via' => 'ensha_booking']);
        $fee = new WC_Order_Item_Fee();
        $fee->set_name('نوبت مشاوره '.$booking['appointment']['topic'].' — '.$booking['appointment']['counselor']);
        $divisor = max(1, (int)get_option('ensha_booking_price_divisor', 1));
        $fee->set_amount((float)$booking['amount'] / $divisor); $fee->set_total((float)$booking['amount'] / $divisor); $order->add_item($fee);
        $order->set_address(['first_name'=>$user->first_name ?: $user->display_name,'last_name'=>$user->last_name ?: '-','email'=>$user->user_email,'phone'=>$body['phone']], 'billing');
        $order->update_meta_data('_ensha_booking_intent_id', $booking['id']);
        $order->update_meta_data('_ensha_booking_wordpress_user_id', (string)$user->ID);
        $order->update_meta_data('_ensha_booking_amount_irr', (int)$booking['amount']);
        $order->calculate_totals(); $order->save();
        wp_send_json_success(['checkout_url' => $order->get_checkout_payment_url(), 'order_id' => $order->get_id()]);
    } catch (Throwable $e) {
        ensha_proxy('POST', '/commerce/bookings/'.rawurlencode($booking['id']).'/cancel', ['wordpress_user_id'=>(string)$user->ID,'reason'=>'خطا در ساخت سفارش WooCommerce'], 'cancel-'.$key);
        wp_send_json_error(['message' => 'ساخت سفارش ووکامرس ناموفق بود: '.$e->getMessage()], 500);
    }
});

add_action('wp_ajax_ensha_my_appointments', function () {
    ensha_check_portal_nonce();
    $path = '/portal/appointments?'.http_build_query(['wordpress_user_id' => (string) get_current_user_id()], '', '&', PHP_QUERY_RFC3986);
    wp_send_json_success(ensha_api_payload(ensha_proxy('GET', $path)));
});

add_action('wp_ajax_ensha_reschedule_slots', function () {
    ensha_check_portal_nonce();
    $query = ['from' => gmdate('Y-m-d'), 'to' => gmdate('Y-m-d', time() + 30 * DAY_IN_SECONDS), 'topic_id' => absint($_POST['topic_id'] ?? 0)];
    wp_send_json_success(ensha_api_payload(ensha_proxy('GET', '/availability?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986))));
});

add_action('wp_ajax_ensha_cancel_appointment', function () {
    ensha_check_portal_nonce();
    $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_POST['appointment_id'] ?? ''));
    $key = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_POST['idempotency_key'] ?? ''));
    $body = ['wordpress_user_id' => (string) get_current_user_id(), 'reason' => sanitize_textarea_field(wp_unslash($_POST['reason'] ?? ''))];
    wp_send_json_success(ensha_api_payload(ensha_proxy('POST', '/portal/appointments/'.$id.'/cancel', $body, $key)));
});

add_action('wp_ajax_ensha_reschedule_appointment', function () {
    ensha_check_portal_nonce();
    $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_POST['appointment_id'] ?? ''));
    $key = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_POST['idempotency_key'] ?? ''));
    $body = ['wordpress_user_id' => (string) get_current_user_id(), 'slot_id' => absint($_POST['slot_id'] ?? 0), 'reason' => 'جابجایی توسط مراجع در پرتال'];
    wp_send_json_success(ensha_api_payload(ensha_proxy('POST', '/portal/appointments/'.$id.'/reschedule', $body, $key)));
});

add_action('wp_ajax_ensha_get_intake', function () {
    ensha_check_portal_nonce();
    $path = '/portal/intake?'.http_build_query(['wordpress_user_id' => (string) get_current_user_id()], '', '&', PHP_QUERY_RFC3986);
    wp_send_json_success(ensha_api_payload(ensha_proxy('GET', $path)));
});

add_action('wp_ajax_ensha_save_intake', function () {
    ensha_check_portal_nonce();
    $key = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_POST['idempotency_key'] ?? ''));
    $body = ['wordpress_user_id' => (string) get_current_user_id()];
    foreach (['status', 'referral_source', 'preferred_contact', 'presenting_concern', 'medical_notes', 'emergency_name', 'emergency_phone'] as $field) {
        $body[$field] = in_array($field, ['presenting_concern', 'medical_notes'], true)
            ? sanitize_textarea_field(wp_unslash($_POST[$field] ?? ''))
            : sanitize_text_field(wp_unslash($_POST[$field] ?? ''));
    }
    wp_send_json_success(ensha_api_payload(ensha_proxy('POST', '/portal/intake', $body, $key)));
});

add_action('wp_ajax_ensha_get_credits', function () {
    ensha_check_portal_nonce();
    $path = '/portal/credits?'.http_build_query(['wordpress_user_id' => (string) get_current_user_id()], '', '&', PHP_QUERY_RFC3986);
    wp_send_json_success(ensha_api_payload(ensha_proxy('GET', $path)));
});

add_action('wp_ajax_ensha_my_tests', function () {
    ensha_check_portal_nonce();
    $path='/portal/assessments?'.http_build_query(['wordpress_user_id'=>(string)get_current_user_id()],'','&',PHP_QUERY_RFC3986);
    wp_send_json_success(ensha_api_payload(ensha_proxy('GET',$path)));
});

add_action('wp_ajax_ensha_test_show', function () {
    ensha_check_portal_nonce(); $id=preg_replace('/[^A-Za-z0-9-]/','',(string)($_POST['assignment_id']??''));
    $path='/portal/assessments/'.$id.'?'.http_build_query(['wordpress_user_id'=>(string)get_current_user_id()],'','&',PHP_QUERY_RFC3986);
    wp_send_json_success(ensha_api_payload(ensha_proxy('GET',$path)));
});

function ensha_save_test_ajax($submit) {
    ensha_check_portal_nonce(); $id=preg_replace('/[^A-Za-z0-9-]/','',(string)($_POST['assignment_id']??''));
    $answers=json_decode(wp_unslash((string)($_POST['answers']??'{}')),true);
    if(!is_array($answers)) wp_send_json_error(['message'=>'پاسخ‌های آزمون معتبر نیست.'],422);
    $key=preg_replace('/[^A-Za-z0-9_-]/','',(string)($_POST['idempotency_key']??''));
    $body=['wordpress_user_id'=>(string)get_current_user_id(),'answers'=>$answers];
    wp_send_json_success(ensha_api_payload(ensha_proxy('POST','/portal/assessments/'.$id.'/'.($submit?'submit':'save'),$body,$key)));
}
add_action('wp_ajax_ensha_test_save', fn()=>ensha_save_test_ajax(false));
add_action('wp_ajax_ensha_test_submit', fn()=>ensha_save_test_ajax(true));

add_action('woocommerce_product_options_general_product_data', function () {
    echo '<div class="options_group">';
    woocommerce_wp_text_input(['id' => '_ensha_topic_id', 'label' => 'شناسه خدمت انشا', 'type' => 'number', 'custom_attributes' => ['min' => '1', 'step' => '1'], 'description' => 'شناسه موضوع خدمت در سامانه مرکز؛ برای اعتبار عمومی خالی بگذارید.', 'desc_tip' => true]);
    woocommerce_wp_text_input(['id' => '_ensha_credit_units', 'label' => 'واحد اعتبار انشا', 'type' => 'number', 'custom_attributes' => ['min' => '1', 'max' => '1000000', 'step' => '1'], 'description' => 'تعداد اعتبار اعطاشده به ازای هر عدد از این محصول.', 'desc_tip' => true]);
    woocommerce_wp_text_input(['id' => '_ensha_credit_expiry_days', 'label' => 'اعتبار تا چند روز', 'type' => 'number', 'custom_attributes' => ['min' => '1', 'max' => '3650', 'step' => '1'], 'description' => 'اختیاری؛ اگر خالی باشد اعتبار تاریخ انقضا ندارد.', 'desc_tip' => true]);
    woocommerce_wp_text_input(['id' => '_ensha_assessment_id', 'label' => 'شناسه آزمون انشا', 'description' => 'UUID آزمون منتشرشده از پنل Laravel؛ با خرید محصول، آزمون برای مراجع فعال می‌شود.', 'desc_tip' => true]);
    woocommerce_wp_text_input(['id' => '_ensha_assessment_access_days', 'label' => 'مهلت انجام آزمون (روز)', 'type' => 'number', 'custom_attributes' => ['min' => '1', 'max' => '3650', 'step' => '1']]);
    echo '</div>';
});

add_action('woocommerce_process_product_meta', function ($product_id) {
    foreach (['_ensha_topic_id', '_ensha_credit_units', '_ensha_credit_expiry_days'] as $key) {
        $value = isset($_POST[$key]) ? absint(wp_unslash($_POST[$key])) : 0;
        if ($value > 0) update_post_meta($product_id, $key, $value);
        else delete_post_meta($product_id, $key);
    }
    $assessment_id=sanitize_text_field(wp_unslash($_POST['_ensha_assessment_id']??''));
    if(preg_match('/^[0-9a-f-]{36}$/i',$assessment_id)) update_post_meta($product_id,'_ensha_assessment_id',$assessment_id); else delete_post_meta($product_id,'_ensha_assessment_id');
    $access_days=absint($_POST['_ensha_assessment_access_days']??0);
    if($access_days) update_post_meta($product_id,'_ensha_assessment_access_days',$access_days); else delete_post_meta($product_id,'_ensha_assessment_access_days');
});

function ensha_product_credit_value($product, $key) {
    $value = absint($product->get_meta($key, true));
    if (! $value && $product->is_type('variation')) {
        $value = absint(get_post_meta($product->get_parent_id(), $key, true));
    }
    return $value;
}

function ensha_sync_woocommerce_order_credits($order_id) {
    if (! function_exists('wc_get_order')) return;
    $order = wc_get_order($order_id);
    if (! $order || ! $order->is_paid()) return;
    $wordpress_user_id = (int) $order->get_user_id();
    if ($wordpress_user_id < 1) {
        if (! $order->get_meta('_ensha_guest_credit_notice', true)) {
            $order->add_order_note('اعتبار انشا ثبت نشد: سفارش مهمان به حساب WordPress متصل نیست.');
            $order->update_meta_data('_ensha_guest_credit_notice', '1');
            $order->save();
        }
        return;
    }

    foreach ($order->get_items('line_item') as $item_id => $item) {
        if ($item->get_meta('_ensha_credit_account_id', true)) continue;
        $product = $item->get_product();
        if (! $product) continue;
        $per_item_units = ensha_product_credit_value($product, '_ensha_credit_units');
        if ($per_item_units < 1) continue;
        $topic_id = ensha_product_credit_value($product, '_ensha_topic_id');
        $expiry_days = ensha_product_credit_value($product, '_ensha_credit_expiry_days');
        $body = [
            'wordpress_user_id' => (string) $wordpress_user_id,
            'first_name' => $order->get_billing_first_name() ?: 'مراجع',
            'last_name' => $order->get_billing_last_name() ?: '-',
            'phone' => $order->get_billing_phone() ?: 'ثبت‌نشده',
            'email' => $order->get_billing_email(),
            'order_id' => (string) $order->get_id(),
            'order_item_id' => (string) $item_id,
            'product_id' => (int) $product->get_id(),
            'product_name' => $item->get_name(),
            'units' => $per_item_units * max(1, (int) $item->get_quantity()),
        ];
        if ($topic_id) $body['topic_id'] = $topic_id;
        if ($expiry_days) $body['expiry_days'] = $expiry_days;
        $idempotency_key = 'wc-credit-'.hash('sha256', $order->get_id().':'.$item_id);
        $result = ensha_api_response(ensha_proxy('POST', '/commerce/credits', $body, $idempotency_key));
        if ($result['ok'] && ! empty($result['payload']['credit']['id'])) {
            $item->update_meta_data('_ensha_credit_account_id', sanitize_text_field($result['payload']['credit']['id']));
            $item->delete_meta_data('_ensha_credit_last_error');
            $item->save();
            $order->add_order_note(sprintf('اعتبار انشا برای «%s» ثبت شد: %d واحد.', $item->get_name(), $body['units']));
        } else {
            $error = sanitize_text_field('HTTP '.$result['status'].' — '.$result['message']);
            if ($item->get_meta('_ensha_credit_last_error', true) !== $error) {
                $item->update_meta_data('_ensha_credit_last_error', $error);
                $item->save();
                $order->add_order_note('ثبت اعتبار انشا ناموفق بود: '.$error);
            }
        }
    }
}

function ensha_sync_woocommerce_order_assessments($order_id) {
    if(!function_exists('wc_get_order')) return; $order=wc_get_order($order_id);
    if(!$order||!$order->is_paid()||(int)$order->get_user_id()<1) return;
    foreach($order->get_items('line_item') as $item_id=>$item){
        if($item->get_meta('_ensha_assessment_assignment_id',true)) continue;
        $product=$item->get_product(); if(!$product) continue;
        $assessment=(string)$item->get_meta('_ensha_order_assessment_id',true);if(!$assessment)$assessment=(string)$product->get_meta('_ensha_assessment_id',true);
        if(!$assessment&&$product->is_type('variation')) $assessment=(string)get_post_meta($product->get_parent_id(),'_ensha_assessment_id',true);
        if(!$assessment) continue;
        $days=(int)$item->get_meta('_ensha_order_assessment_access_days',true);if(!$days)$days=ensha_product_credit_value($product,'_ensha_assessment_access_days');
        $body=['wordpress_user_id'=>(string)$order->get_user_id(),'first_name'=>$order->get_billing_first_name()?:'مراجع','last_name'=>$order->get_billing_last_name()?:'-','phone'=>$order->get_billing_phone()?:'ثبت‌نشده','email'=>$order->get_billing_email(),'assessment_id'=>$assessment,'order_id'=>(string)$order->get_id(),'order_item_id'=>(string)$item_id,'product_id'=>(int)$product->get_id(),'product_name'=>$item->get_name()];
        if($days)$body['expiry_days']=$days;
        $result=ensha_api_response(ensha_proxy('POST','/commerce/assessments',$body,'wc-test-v38-'.hash('sha256',$order->get_id().':'.$item_id)));
        if($result['ok']&&!empty($result['payload']['assignment']['id'])){$item->update_meta_data('_ensha_assessment_assignment_id',sanitize_text_field($result['payload']['assignment']['id']));$item->save();$order->add_order_note('دسترسی آزمون انشا برای «'.$item->get_name().'» فعال شد.');}
        else{$order->add_order_note('فعال‌سازی آزمون انشا ناموفق بود: HTTP '.$result['status'].' — '.$result['message']);if(function_exists('ensha_schedule_test_retry'))ensha_schedule_test_retry($order_id);}
    }
}

function ensha_confirm_paid_booking_order($order_id) {
    if(!function_exists('wc_get_order'))return; $order=wc_get_order($order_id); if(!$order||!$order->is_paid())return;
    $intent=(string)$order->get_meta('_ensha_booking_intent_id',true); if(!$intent||$order->get_meta('_ensha_booking_confirmed',true))return;
    $uid=(string)$order->get_meta('_ensha_booking_wordpress_user_id',true);
    $body=['wordpress_user_id'=>$uid,'order_id'=>(string)$order->get_id(),'payment_method'=>$order->get_payment_method(),'payment_reference'=>$order->get_transaction_id()];
    $result=ensha_api_response(ensha_proxy('POST','/commerce/bookings/'.rawurlencode($intent).'/confirm',$body,'wc-booking-confirm-'.hash('sha256',(string)$order->get_id())));
    if($result['ok']){$order->update_meta_data('_ensha_booking_confirmed','1');$order->save();$order->add_order_note('نوبت انشا پس از پرداخت تأیید شد.');}
    else{$order->add_order_note('هشدار: تأیید نوبت انشا ناموفق بود: HTTP '.$result['status'].' — '.$result['message']);}
}

function ensha_cancel_unpaid_booking_order($order_id) {
    if(!function_exists('wc_get_order'))return; $order=wc_get_order($order_id); if(!$order||$order->is_paid())return;
    $intent=(string)$order->get_meta('_ensha_booking_intent_id',true); if(!$intent)return;
    $body=['wordpress_user_id'=>(string)$order->get_meta('_ensha_booking_wordpress_user_id',true),'reason'=>'لغو یا شکست سفارش WooCommerce'];
    ensha_proxy('POST','/commerce/bookings/'.rawurlencode($intent).'/cancel',$body,'wc-booking-cancel-'.hash('sha256',(string)$order->get_id()));
}

add_action('woocommerce_payment_complete', 'ensha_sync_woocommerce_order_credits', 10, 1);
add_action('woocommerce_order_status_completed', 'ensha_sync_woocommerce_order_credits', 10, 1);
add_action('woocommerce_payment_complete','ensha_sync_woocommerce_order_assessments',12,1);
add_action('woocommerce_order_status_completed','ensha_sync_woocommerce_order_assessments',12,1);
add_action('woocommerce_payment_complete','ensha_confirm_paid_booking_order',8,1);
add_action('woocommerce_order_status_processing','ensha_confirm_paid_booking_order',8,1);
add_action('woocommerce_order_status_completed','ensha_confirm_paid_booking_order',8,1);
add_action('woocommerce_order_status_cancelled','ensha_cancel_unpaid_booking_order',10,1);
add_action('woocommerce_order_status_failed','ensha_cancel_unpaid_booking_order',10,1);

add_action('init',function(){add_rewrite_endpoint('ensha-appointments',EP_ROOT|EP_PAGES);add_rewrite_endpoint('ensha-assessments',EP_ROOT|EP_PAGES);});
add_filter('woocommerce_account_menu_items',function($items){$logout=$items['customer-logout']??null;unset($items['customer-logout']);$items['ensha-appointments']='نوبت‌های من';$items['ensha-assessments']='همه تست‌های من';if($logout)$items['customer-logout']=$logout;return $items;});
add_action('woocommerce_account_ensha-appointments_endpoint',fn()=>print(do_shortcode('[ensha_appointments]')));
add_action('woocommerce_account_ensha-assessments_endpoint',fn()=>print(do_shortcode('[ensha_my_tests]')));

function ensha_register_elementor_widgets($widgets_manager) {
    static $registered = false;
    if ($registered) return;
    if (! class_exists('Elementor\\Widget_Base')) return;
    if (! class_exists('Ensha_Booking_Elementor_Widget')) {
        class Ensha_Booking_Elementor_Widget extends \Elementor\Widget_Base {
            public function get_name() { return 'ensha_booking'; }
            public function get_title() { return 'رزرو نوبت انشا'; }
            public function get_icon() { return 'eicon-calendar'; }
            public function get_categories() { return ['ensha']; }
            protected function render() { echo do_shortcode('[ensha_booking]'); }
        }
        class Ensha_Appointments_Elementor_Widget extends \Elementor\Widget_Base {
            public function get_name() { return 'ensha_appointments'; }
            public function get_title() { return 'نوبت‌های من انشا'; }
            public function get_icon() { return 'eicon-post-list'; }
            public function get_categories() { return ['ensha']; }
            protected function render() { echo do_shortcode('[ensha_appointments]'); }
        }
        class Ensha_Intake_Elementor_Widget extends \Elementor\Widget_Base {
            public function get_name() { return 'ensha_intake'; }
            public function get_title() { return 'فرم پذیرش انشا'; }
            public function get_icon() { return 'eicon-form-horizontal'; }
            public function get_categories() { return ['ensha']; }
            protected function render() { echo do_shortcode('[ensha_intake]'); }
        }
        class Ensha_Credits_Elementor_Widget extends \Elementor\Widget_Base {
            public function get_name() { return 'ensha_credits'; }
            public function get_title() { return 'اعتبار خدمات انشا'; }
            public function get_icon() { return 'eicon-price-table'; }
            public function get_categories() { return ['ensha']; }
            protected function render() { echo do_shortcode('[ensha_credits]'); }
        }
        class Ensha_Counselors_Elementor_Widget extends \Elementor\Widget_Base {
            public function get_name(){return 'ensha_counselors';} public function get_title(){return 'مشاوران انشا (اسلایدر/شبکه)';} public function get_icon(){return 'eicon-person';} public function get_categories(){return ['ensha'];}
            protected function register_controls(){
                $this->start_controls_section('content',['label'=>'نمایش مشاوران']);
                $this->add_control('view',['label'=>'چیدمان','type'=>\Elementor\Controls_Manager::SELECT,'default'=>'slider','options'=>['slider'=>'اسلایدر حرفه‌ای','grid'=>'شبکه']]);
                $this->add_control('featured',['label'=>'فقط مشاوران منتخب','type'=>\Elementor\Controls_Manager::SWITCHER,'return_value'=>'1','default'=>'']);
                $this->add_control('limit',['label'=>'تعداد','type'=>\Elementor\Controls_Manager::NUMBER,'default'=>12,'min'=>1,'max'=>100]);
                $this->add_control('columns',['label'=>'ستون‌های شبکه','type'=>\Elementor\Controls_Manager::NUMBER,'default'=>3,'min'=>1,'max'=>6]);
                $this->add_control('slides',['label'=>'تعداد در اسلایدر','type'=>\Elementor\Controls_Manager::NUMBER,'default'=>3,'min'=>1,'max'=>6]);
                $this->add_control('autoplay',['label'=>'سرعت حرکت خودکار (میلی‌ثانیه)','type'=>\Elementor\Controls_Manager::NUMBER,'default'=>5000,'min'=>0,'step'=>500]);
                $this->add_control('loop',['label'=>'حلقه بی‌نهایت','type'=>\Elementor\Controls_Manager::SWITCHER,'return_value'=>'yes','default'=>'yes']);
                $this->add_control('profile_url',['label'=>'نشانی صفحه پروفایل','type'=>\Elementor\Controls_Manager::URL,'placeholder'=>'https://example.com/counselor/']);
                $this->add_control('filters',['label'=>'نمایش جست‌وجو و فیلتر','type'=>\Elementor\Controls_Manager::SWITCHER,'return_value'=>'yes','default'=>'yes']);
                foreach(['columns_tablet'=>'ستون شبکه تبلت','columns_mobile'=>'ستون شبکه موبایل','slides_tablet'=>'اسلاید تبلت','slides_mobile'=>'اسلاید موبایل'] as $key=>$label)$this->add_control($key,['label'=>$label,'type'=>\Elementor\Controls_Manager::NUMBER,'default'=>strpos($key,'mobile')!==false?1:2,'min'=>1,'max'=>6]);
                $this->end_controls_section();
                $this->start_controls_section('appearance',['label'=>'ظاهر کارت‌ها','tab'=>\Elementor\Controls_Manager::TAB_STYLE]);
                foreach(['gap'=>['فاصله کارت‌ها دسکتاپ',20],'gap_tablet'=>['فاصله کارت‌ها تبلت',16],'gap_mobile'=>['فاصله کارت‌ها موبایل',12],'radius'=>['گردی گوشه‌ها دسکتاپ',20],'radius_tablet'=>['گردی گوشه‌ها تبلت',16],'radius_mobile'=>['گردی گوشه‌ها موبایل',16],'font_size'=>['اندازه متن دسکتاپ',16],'font_size_tablet'=>['اندازه متن تبلت',16],'font_size_mobile'=>['اندازه متن موبایل',14]] as $key=>$definition)$this->add_control($key,['label'=>$definition[0],'type'=>\Elementor\Controls_Manager::NUMBER,'default'=>$definition[1],'min'=>str_starts_with($key,'font_size')?12:0,'max'=>str_starts_with($key,'font_size')?30:80]);
                $this->add_control('primary',['label'=>'رنگ اصلی','type'=>\Elementor\Controls_Manager::COLOR,'default'=>'#0f766e']);
                $this->add_control('card_bg',['label'=>'پس‌زمینه کارت','type'=>\Elementor\Controls_Manager::COLOR,'default'=>'#ffffff']);
                $this->add_control('font',['label'=>'فونت','type'=>\Elementor\Controls_Manager::SELECT,'default'=>'inherit','options'=>['inherit'=>'فونت قالب','Vazirmatn'=>'وزیرمتن (در صورت نصب در قالب)','Tahoma'=>'Tahoma']]);
                $this->end_controls_section();
            }
            protected function render(){$s=$this->get_settings_for_display();$url=$s['profile_url']['url']??'';$atts='';foreach(['view','featured','limit','columns','slides','autoplay','loop','filters','columns_tablet','columns_mobile','slides_tablet','slides_mobile','gap','gap_tablet','gap_mobile','radius','radius_tablet','radius_mobile','font_size','font_size_tablet','font_size_mobile','primary','card_bg','font'] as $key){if(isset($s[$key]))$atts.=' '.$key.'="'.esc_attr($s[$key]).'"';}echo do_shortcode('[ensha_counselors'.$atts.' profile_url="'.esc_url($url).'"]');}
        }
        class Ensha_Counselor_Profile_Elementor_Widget extends \Elementor\Widget_Base {
            public function get_name(){return 'ensha_counselor_profile';} public function get_title(){return 'پروفایل مشاور انشا';} public function get_icon(){return 'eicon-single-page';} public function get_categories(){return ['ensha'];}
            protected function register_controls(){$this->start_controls_section('content',['label'=>'پروفایل']);$this->add_control('id',['label'=>'شناسه مشاور (اختیاری)','type'=>\Elementor\Controls_Manager::NUMBER]);$this->add_control('name',['label'=>'نام کامل مشاور (اختیاری)','type'=>\Elementor\Controls_Manager::TEXT]);$this->add_control('slug',['label'=>'نامک ثابت (اختیاری)','type'=>\Elementor\Controls_Manager::TEXT,'description'=>'اگر خالی باشد از پارامتر آدرس ensha_counselor خوانده می‌شود.']);$this->add_control('booking_url',['label'=>'صفحه نوبت‌گیری','type'=>\Elementor\Controls_Manager::URL]);$this->end_controls_section();}
            protected function render(){$s=$this->get_settings_for_display();echo do_shortcode('[ensha_counselor_profile id="'.absint($s['id']??0).'" name="'.esc_attr($s['name']??'').'" slug="'.esc_attr($s['slug']).'" booking_url="'.esc_url($s['booking_url']['url']??'').'"]');}
        }
        class Ensha_Tests_Elementor_Widget extends \Elementor\Widget_Base {public function get_name(){return 'ensha_tests';}public function get_title(){return 'همه آزمون‌های انشا';}public function get_icon(){return 'eicon-form-vertical';}public function get_categories(){return ['ensha'];}protected function render(){echo do_shortcode('[ensha_tests]');}}
        class Ensha_My_Tests_Elementor_Widget extends \Elementor\Widget_Base {public function get_name(){return 'ensha_my_tests';}public function get_title(){return 'آزمون‌های من انشا';}public function get_icon(){return 'eicon-check-circle-o';}public function get_categories(){return ['ensha'];}protected function render(){echo do_shortcode('[ensha_my_tests]');}}
        class Ensha_Client_Dashboard_Elementor_Widget extends \Elementor\Widget_Base {public function get_name(){return 'ensha_client_dashboard';}public function get_title(){return 'داشبورد مراجع انشا';}public function get_icon(){return 'eicon-dashboard';}public function get_categories(){return ['ensha'];}protected function render(){echo do_shortcode('[ensha_client_dashboard]');}}
    }
    ensha_register_widget($widgets_manager, new Ensha_Booking_Elementor_Widget());
    ensha_register_widget($widgets_manager, new Ensha_Appointments_Elementor_Widget());
    ensha_register_widget($widgets_manager, new Ensha_Intake_Elementor_Widget());
    ensha_register_widget($widgets_manager, new Ensha_Credits_Elementor_Widget());
    ensha_register_widget($widgets_manager, new Ensha_Counselors_Elementor_Widget());
    ensha_register_widget($widgets_manager, new Ensha_Counselor_Profile_Elementor_Widget());
    ensha_register_widget($widgets_manager, new Ensha_Tests_Elementor_Widget());
    ensha_register_widget($widgets_manager, new Ensha_My_Tests_Elementor_Widget());
    ensha_register_widget($widgets_manager, new Ensha_Client_Dashboard_Elementor_Widget());
    $registered = true;
}
add_action('elementor/widgets/register', 'ensha_register_elementor_widgets');
add_action('elementor/widgets/widgets_registered', function () {
    if (class_exists('Elementor\\Plugin')) ensha_register_elementor_widgets(\Elementor\Plugin::instance()->widgets_manager);
});

require_once __DIR__.'/ensha-enhancements.php';

add_action('wp_ajax_ensha_test_upload',function(){
    ensha_check_portal_nonce();$id=preg_replace('/[^A-Za-z0-9-]/','',(string)($_POST['assignment_id']??''));
    $question=preg_replace('/[^A-Za-z0-9-]/','',(string)($_POST['question_id']??''));
    if(empty($_FILES['file'])||!is_uploaded_file($_FILES['file']['tmp_name'])||$_FILES['file']['size']>10*1024*1024)wp_send_json_error(['message'=>'فایل معتبر یا در محدوده حجم مجاز نیست.'],422);
    $body=['wordpress_user_id'=>(string)get_current_user_id(),'question_id'=>$question,'file_name'=>sanitize_file_name($_FILES['file']['name']),'file_base64'=>base64_encode(file_get_contents($_FILES['file']['tmp_name']))];
    wp_send_json_success(ensha_api_payload(ensha_proxy('POST','/portal/assessments/'.$id.'/upload',$body,wp_generate_uuid4())));
});

require_once __DIR__.'/ensha-assessment-commerce.php';
require_once __DIR__.'/ensha-assessment-admin.php';
require_once __DIR__.'/ensha-public-test.php';
