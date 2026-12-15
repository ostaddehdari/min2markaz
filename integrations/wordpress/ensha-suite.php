<?php
if (! defined('ABSPATH')) exit;

function ensha_register_widget($manager, $widget) {
    if (method_exists($manager, 'register')) $manager->register($widget);
    elseif (method_exists($manager, 'register_widget_type')) $manager->register_widget_type($widget);
}
add_action('elementor/elements/categories_registered', function ($manager) {
    $manager->add_category('ensha', ['title' => 'انشا | مرکز مشاوره', 'icon' => 'fa fa-calendar']);
});
function ensha_page_definitions() {
    return [
        'counselors'=>['مشاوران انشا','ensha-counselors','[ensha_counselors view="grid"]'],
        'profile'=>['پروفایل مشاور انشا','ensha-counselor','[ensha_counselor_profile]'],
        'booking'=>['نوبت‌گیری انشا','ensha-booking','[ensha_booking]'],
        'phone_booking'=>['نوبت تلفنی همه مراکز','ensha-phone-booking','[ensha_phone_booking_all]'],
        'phone_appointments'=>['نوبت‌های تلفنی من','ensha-phone-appointments','[ensha_phone_my_appointments]'],
        'test_categories'=>['دسته‌بندی آزمون‌ها','ensha-test-categories','[ensha_test_categories]'],
        'tests'=>['همه آزمون‌ها و بسته‌ها','ensha-tests','[ensha_assessment_catalog]'],
        'test_runner'=>['صفحه پاسخ‌گویی آزمون','ensha-test-runner','[ensha_test_runner]'],
        'public_test'=>['آزمون اختصاصی بدون ورود','testpage','[ensha_public_test]'],
        'test_analysis'=>['تحلیل آزمون‌های من','ensha-test-analysis','[ensha_test_analysis]'],
        'my_tests'=>['همه تست‌های من','ensha-my-tests','[ensha_my_tests]'],
        'appointments'=>['نوبت‌های من','ensha-my-appointments','[ensha_appointments]'],
        'intake'=>['پذیرش مراجع','ensha-intake','[ensha_intake]'],
        'credits'=>['اعتبار خدمات من','ensha-credits','[ensha_credits]'],
        'dashboard'=>['پنل خدمات مراجع','ensha-dashboard','[ensha_client_dashboard]'],
        'payments'=>['گزارش همه پرداخت‌های ووکامرس','ensha-payments','[ensha_payments]'],
    ];
}
function ensha_install_pages() {
    $ids = (array) get_option('ensha_page_ids', []);
    foreach (ensha_page_definitions() as $key => $definition) {
        if (!empty($ids[$key]) && get_post_status($ids[$key]) && get_post_status($ids[$key]) !== 'trash') continue;
        $existing = get_page_by_path($definition[1]);
        // Reuse a page at the same path without replacing user content.
        if ($existing && $existing->post_status !== 'trash') { $ids[$key] = $existing->ID; continue; }
        $id = wp_insert_post(['post_type'=>'page','post_title'=>$definition[0], 'post_name'=>$definition[1], 'post_content'=>$definition[2], 'post_status'=>$key==='payments'?'private':'publish'], true);
        if (!is_wp_error($id) && $id) $ids[$key] = $id;
    }
    // Existing /testpage/ content must never be overwritten by an update.
    $public_id = (int) ($ids['public_test'] ?? 0);
    $public_page = $public_id ? get_post($public_id) : null;
    if ($public_page && !has_shortcode((string)$public_page->post_content,'ensha_public_test')) {
        update_option('ensha_public_test_shortcode_missing',1);
    } else {
        delete_option('ensha_public_test_shortcode_missing');
    }
    update_option('ensha_page_ids', $ids);
    if (empty(get_option('ensha_booking_base_url'))) update_option('ensha_booking_base_url', 'https://markaz.min2.ir');
    if (empty(get_option('ensha_counselor_profile_url')) && !empty($ids['profile'])) update_option('ensha_counselor_profile_url', get_permalink($ids['profile']));
    if (!array_diff_key(ensha_page_definitions(), $ids)) update_option('ensha_suite_version', '0.45.8');
}

function ensha_install_assessment_capabilities() {
    foreach (['administrator','shop_manager','manager','ensha_manager','secretary','ensha_secretary'] as $slug) {
        $role = get_role($slug); if ($role) $role->add_cap('ensha_manage_assessments');
    }
}

add_action('admin_notices',function () {
    if (!current_user_can('manage_options') || !get_option('ensha_public_test_shortcode_missing')) return;
    $ids = (array) get_option('ensha_page_ids', []);
    $id = (int) ($ids['public_test'] ?? 0);
    if (!$id || !get_post_status($id)) return;
    echo '<div class="notice notice-warning"><p>برگه <strong>/testpage/</strong> قبلاً وجود داشت، اما شورت‌کد <code>[ensha_public_test]</code> در آن نیست. برای اجرای لینک‌های اختصاصی، شورت‌کد را به برگه اضافه کنید. <a href="'.esc_url(get_edit_post_link($id)).'">ویرایش برگه</a></p></div>';
});
function ensha_page_url($key) { $ids=(array)get_option('ensha_page_ids',[]); return !empty($ids[$key])?get_permalink($ids[$key]):''; }
add_action('admin_init', function () {
    if (current_user_can('manage_options') && get_option('ensha_suite_version') !== '0.45.8') {
        ensha_install_assessment_capabilities();
        ensha_install_pages();
        add_rewrite_endpoint('ensha-appointments', EP_ROOT | EP_PAGES);
        add_rewrite_endpoint('ensha-assessments', EP_ROOT | EP_PAGES);
        flush_rewrite_rules();
    }
});
add_action('admin_post_ensha_repair_pages', function () {
    if (!current_user_can('manage_options')) wp_die('دسترسی ندارید.', '', ['response'=>403]);
    check_admin_referer('ensha_repair_pages'); ensha_install_assessment_capabilities(); ensha_install_pages(); flush_rewrite_rules();
    wp_safe_redirect(admin_url('admin.php?page=ensha-suite')); exit;
});
add_shortcode('ensha_payments','ensha_payments_table');
add_action('admin_menu', function () {
    add_menu_page('مدیریت انشا','مدیریت انشا','ensha_manage_assessments','ensha-suite','ensha_unified_admin','dashicons-calendar-alt',56);
    add_submenu_page('ensha-suite','همه پرداخت‌ها','همه پرداخت‌ها','manage_woocommerce','ensha-payments',function(){echo '<div class="wrap">'.ensha_payments_table().'</div>';});
});
function ensha_suite_admin() {
    if (!current_user_can('manage_options')) {
        if (current_user_can('ensha_manage_assessments')) echo '<div class="wrap" dir="rtl"><h1>مدیریت آزمون‌های انشا</h1><p><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=ensha-assessment-people')).'">فعال‌سازی آزمون و مشاهده مراجعه‌کنندگان</a></p></div>';
        return;
    }
    echo '<div class="wrap" dir="rtl"><h1>انشا — برگه‌ها و ویجت‌های نسخهٔ ۰٫۴۵٫۶</h1><p>همه صفحات آزمون، نوبت و پنل مراجع از همین صفحه ساخته یا ترمیم می‌شوند. ویجت‌ها نیز در دسته «انشا | مرکز مشاوره» قرار دارند.</p>';
    $elementor=class_exists('Elementor\\Plugin'); $count=0;
    if ($elementor) { foreach (\Elementor\Plugin::instance()->widgets_manager->get_widget_types() as $name=>$widget) if (strpos($name,'ensha_')===0) $count++; }
    echo '<p>المنتور: '.($elementor?'فعال':'فعال نیست').' | ویجت‌های ثبت‌شده: '.esc_html($count).' | ووکامرس: '.(class_exists('WooCommerce')?'فعال':'فعال نیست').'</p>';
    if($elementor && !$count) echo '<div class="notice notice-error"><p>ویجت‌ها ثبت نشده‌اند؛ نسخه قبلی افزونه را غیرفعال کنید و تنها همین نسخه را فعال نگه دارید.</p></div>';
    echo '<h2>نصب صفحات</h2><table class="widefat striped"><thead><tr><th>برگه</th><th>وضعیت</th><th>شورت‌کد</th><th>نمایش</th><th>ویرایش</th></tr></thead><tbody>';
    $ids=(array)get_option('ensha_page_ids',[]);
    foreach(ensha_page_definitions() as $key=>$def) { $ready=!empty($ids[$key])&&get_post_status($ids[$key])&&get_post_status($ids[$key])!=='trash'; echo '<tr><td>'.esc_html($def[0]).'</td><td>'.($ready?'<strong style="color:#08754d">نصب است</strong>':'<strong style="color:#b42318">نصب نیست</strong>').'</td><td><code>'.esc_html($def[2]).'</code></td><td>'.($ready?'<a href="'.esc_url(ensha_page_url($key)).'">بازکردن</a>':'—').'</td><td>'; if($ready) echo '<a href="'.esc_url(get_edit_post_link($ids[$key])).'">ویرایش برگه</a>';echo '</td></tr>'; }
    echo '</tbody></table><h2>ویجت‌های المنتور آزمون</h2><p><code>فروشگاه آزمون و بسته</code> · <code>دسته‌بندی آزمون‌ها</code> · <code>آزمون‌های تکی</code> · <code>بسته‌های آزمون</code> · <code>همه تست‌های من</code> · <code>پاسخ‌گویی آزمون</code> · <code>تحلیل آزمون</code> · <code>داشبورد مراجع</code></p><p>نمونه پروفایل: <code>'.esc_html(ensha_page_url('profile').'?ensha_counselor_id=123').'</code> یا <code>?ensha_counselor_name=نام کامل مشاور</code>.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';wp_nonce_field('ensha_repair_pages');echo '<input type="hidden" name="action" value="ensha_repair_pages">';submit_button('نصب یا ترمیم همه صفحات انشا');echo '</form></div>';
}
add_action('wp_dashboard_setup',function(){
    if(current_user_can('ensha_manage_assessments') || current_user_can('manage_woocommerce') || current_user_can('manage_options')) wp_add_dashboard_widget('ensha_dashboard_links','خدمات انشا',function(){
        echo '<p><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=ensha-assessment-people')).'">فعال‌سازی آزمون و مشاهده نتایج مراجعین</a></p>';
        if(current_user_can('manage_options')) echo '<p><a href="'.esc_url(admin_url('admin.php?page=ensha-suite')).'">نصب صفحات، ویجت‌ها و وضعیت اتصال</a></p>';
        if(current_user_can('manage_woocommerce')) echo '<p><a href="'.esc_url(admin_url('admin.php?page=ensha-payments')).'">جدول همه پرداخت‌ها</a></p>';
    });
});
add_action('woocommerce_account_dashboard',function(){echo do_shortcode('[ensha_client_dashboard]');});
function ensha_register_payments_widget($manager) {
    static $registered = false; if ($registered) return;
    if (!class_exists('Elementor\\Widget_Base')) return;
    if (!class_exists('Ensha_Payments_Elementor_Widget')) {
        class Ensha_Payments_Elementor_Widget extends \Elementor\Widget_Base {
            public function get_name(){return 'ensha_payments';} public function get_title(){return 'جدول پرداخت‌های انشا (مدیر)';}
            public function get_icon(){return 'eicon-table';} public function get_categories(){return ['ensha'];}
            protected function render(){echo do_shortcode('[ensha_payments]');}
        }
    }
    ensha_register_widget($manager,new Ensha_Payments_Elementor_Widget());
    $registered = true;
}
add_action('elementor/widgets/register','ensha_register_payments_widget',20);
add_action('elementor/widgets/widgets_registered',function(){
    if(class_exists('Elementor\\Plugin')) ensha_register_payments_widget(\Elementor\Plugin::instance()->widgets_manager);
},20);
