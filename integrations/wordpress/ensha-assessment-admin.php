<?php
/** WordPress staff workspace for assessment assignment and participant history. */
if (! defined('ABSPATH')) exit;

function ensha_can_manage_assessments(): bool {
    return current_user_can('ensha_manage_assessments') || current_user_can('manage_woocommerce') || current_user_can('manage_options');
}

add_action('admin_menu', function () {
    if (! ensha_can_manage_assessments()) return;
    add_submenu_page('ensha-suite','مراجعین و آزمون‌ها','مراجعین و آزمون‌ها','ensha_manage_assessments','ensha-assessment-people','ensha_assessment_people_admin');
}, 25);

function ensha_assessment_people_admin(): void {
    if (! ensha_can_manage_assessments()) wp_die('دسترسی ندارید.', '', ['response' => 403]);
    wp_enqueue_style('ensha-assessment-admin', plugins_url('assets/assessment-admin.css', __FILE__), [], '0.43.0');
    wp_enqueue_script('ensha-assessment-admin', plugins_url('assets/assessment-admin.js', __FILE__), [], '0.43.0', true);
    $config = ['ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('ensha_assessment_admin'),'user'=>['id'=>(string)get_current_user_id(),'name'=>wp_get_current_user()->display_name]];
    ?>
    <div class="wrap ensha-assessment-admin" dir="rtl" data-ensha-assessment-admin="<?php echo esc_attr(wp_json_encode($config)); ?>">
        <header class="ensha-admin-hero"><div><span>ENSHA / ASSESSMENT DESK</span><h1>مراجعین و آزمون‌ها</h1><p>فعال‌سازی آزمون برای مراجعه‌کننده و مشاهده همه افرادی که آزمون انجام داده‌اند.</p></div><div class="ensha-admin-stats"><b data-total-participants>—</b><small>مراجعه‌کننده دارای آزمون</small></div></header>
        <nav class="ensha-admin-tabs" aria-label="مدیریت آزمون"><button type="button" aria-selected="true" data-tab="assign">فعال‌سازی آزمون</button><button type="button" aria-selected="false" data-tab="participants">کسانی که آزمون زده‌اند</button></nav>
        <section data-panel="assign" class="ensha-admin-panel"><div class="ensha-admin-grid">
            <article class="ensha-admin-card"><span class="ensha-step">۱</span><h2>انتخاب مراجعه‌کننده</h2><label>جست‌وجو با نام، کد ملی یا شماره تلفن<input type="search" data-client-query autocomplete="off" placeholder="حداقل دو کاراکتر وارد کنید"></label><button type="button" class="button button-primary" data-client-search>جست‌وجو</button><div data-client-results class="ensha-client-results"><p>برای شروع، مراجعه‌کننده را جست‌وجو کنید.</p></div></article>
            <article class="ensha-admin-card"><span class="ensha-step">۲</span><h2>انتخاب آزمون</h2><div data-selected-client class="ensha-selected-client">هنوز مراجعه‌کننده انتخاب نشده است.</div><label>آزمون منتشرشده<select data-assessment-select><option value="">در حال دریافت آزمون‌ها…</option></select></label><label>مهلت انجام؛ روز<input type="number" data-expiry min="1" max="3650" value="30"></label><button type="button" class="button button-primary button-hero" data-assign disabled>فعال‌سازی و ارسال به فهرست آزمون‌های مراجع</button><p data-assign-status role="status"></p></article>
        </div></section>
        <section data-panel="participants" class="ensha-admin-panel" hidden><article class="ensha-admin-card"><div class="ensha-participant-filters"><label>جست‌وجوی مراجعه‌کننده<input type="search" data-participant-query placeholder="نام، کد ملی یا شماره تلفن"></label><label>وضعیت<select data-participant-status><option value="all">همه وضعیت‌ها</option><option value="submitted">تکمیل‌شده</option><option value="in_progress">در حال انجام</option><option value="not_started">شروع‌نشده</option><option value="expired">منقضی‌شده</option></select></label><button type="button" class="button button-primary" data-participant-search>جست‌وجو</button></div><div data-participant-results class="ensha-participant-results"><p>در حال دریافت فهرست…</p></div><div class="ensha-pagination"><button type="button" data-prev disabled>صفحه قبل</button><span data-page-label></span><button type="button" data-next disabled>صفحه بعد</button></div></article></section>
    </div>
    <?php
}

function ensha_assessment_admin_guard(): void {
    if (! ensha_can_manage_assessments()) wp_send_json_error(['message' => 'دسترسی ندارید.'], 403);
    check_ajax_referer('ensha_assessment_admin', 'nonce');
}

add_action('wp_ajax_ensha_admin_assessment_options', function () {
    ensha_assessment_admin_guard(); $result=ensha_api_response(ensha_proxy('GET','/admin/assessment-options'));
    if(!$result['ok'])wp_send_json_error(['message'=>$result['message']],$result['status']); wp_send_json_success($result['payload']);
});
add_action('wp_ajax_ensha_admin_assessment_clients', function () {
    ensha_assessment_admin_guard();$q=mb_substr(sanitize_text_field(wp_unslash($_POST['q']??'')),0,100);if(mb_strlen($q)<2)wp_send_json_error(['message'=>'حداقل دو کاراکتر وارد کنید.'],422);
    $result=ensha_api_response(ensha_proxy('GET','/admin/assessment-clients?'.http_build_query(['q'=>$q,'limit'=>20],'','&',PHP_QUERY_RFC3986)));if(!$result['ok'])wp_send_json_error(['message'=>$result['message']],$result['status']);wp_send_json_success($result['payload']);
});
add_action('wp_ajax_ensha_admin_assessment_participants', function () {
    ensha_assessment_admin_guard();$status=in_array($_POST['status']??'all',['all','submitted','in_progress','not_started','expired'],true)?$_POST['status']:'all';$params=['q'=>mb_substr(sanitize_text_field(wp_unslash($_POST['q']??'')),0,100),'status'=>$status,'page'=>max(1,absint($_POST['page']??1)),'per_page'=>20];
    $result=ensha_api_response(ensha_proxy('GET','/admin/assessment-participants?'.http_build_query($params,'','&',PHP_QUERY_RFC3986)));if(!$result['ok'])wp_send_json_error(['message'=>$result['message']],$result['status']);wp_send_json_success($result['payload']);
});
add_action('wp_ajax_ensha_admin_assessment_assign', function () {
    ensha_assessment_admin_guard();$user=wp_get_current_user();$body=['client_id'=>absint($_POST['client_id']??0),'assessment_id'=>sanitize_text_field(wp_unslash($_POST['assessment_id']??'')),'expires_days'=>max(1,min(3650,absint($_POST['expires_days']??30))),'idempotency_key'=>preg_replace('/[^A-Za-z0-9-]/','',(string)($_POST['idempotency_key']??wp_generate_uuid4())),'wordpress_staff_id'=>(string)get_current_user_id(),'wordpress_staff_name'=>$user->display_name];
    $result=ensha_api_response(ensha_proxy('POST','/admin/assessment-assign',$body,$body['idempotency_key']));if(!$result['ok'])wp_send_json_error(['message'=>$result['message']],$result['status']);wp_send_json_success($result['payload']);
});
