<?php
/** Anonymous, capability-token-based single assessment runner. Loaded by the Ensha Client Portal plugin. */
if (!defined('ABSPATH')) exit;

add_action('wp_enqueue_scripts',function(){
    wp_register_script('ensha-public-test',plugins_url('assets/ensha-public-test.js',__FILE__),['ensha-assessment-runtime'],'0.45.8',true);
    wp_register_style('ensha-public-test',plugins_url('assets/ensha-public-test.css',__FILE__),['ensha-assessment-studio'],'0.45.8');
});
add_action('wp_enqueue_scripts',function(){if(function_exists('is_page')&&is_page('testpage')){wp_enqueue_style('ensha-assessment-studio');wp_enqueue_style('ensha-public-test');wp_enqueue_script('ensha-assessment-runtime');wp_enqueue_script('ensha-public-test');}},20);
add_shortcode('ensha_public_test',function(){
    wp_enqueue_script('ensha-assessment-runtime');
    wp_enqueue_script('ensha-public-test');
    wp_enqueue_style('ensha-assessment-studio');
    wp_enqueue_style('ensha-public-test');
    return '<main class="ensha-public-app" data-ensha-public-test data-config="'.esc_attr(wp_json_encode([
        'ajax'=>admin_url('admin-ajax.php'), 'nonce'=>wp_create_nonce('ensha_public_test')
    ])).'"><div class="ep-head"><span class="ep-eyebrow">مرکز مشاوره انشا</span><h1>آزمون اختصاصی شما</h1><p>پاسخ‌ها محرمانه و فقط برای پرونده‌ای که این لینک برای آن صادر شده ثبت می‌شوند.</p></div><div class="ep-status" role="status" aria-live="polite">در حال بررسی لینک اختصاصی…</div><div class="ep-content" hidden></div><section class="ep-identity" hidden aria-live="polite"><span>این آزمون برای پروندهٔ زیر صادر شده است:</span><strong class="ep-examinee-name"></strong><small class="ep-examinee-case" hidden></small><p>نام را بررسی کنید. اگر این آزمون متعلق به شما نیست، پاسخ‌گویی را آغاز نکنید و با مرکز تماس بگیرید.</p><button type="button" class="ep-begin">نام را تأیید می‌کنم؛ شروع آزمون</button></section><form class="ep-form" hidden><div class="ep-questions"></div><div class="ep-actions"><button type="button" class="ep-save">ذخیره موقت</button><button type="submit" class="ep-submit">ثبت نهایی آزمون</button></div><p class="ep-feedback" role="alert" aria-live="assertive" hidden></p></form><section class="ep-success" role="status" aria-live="polite" hidden></section><div class="ep-remaining" hidden></div></main>';
});

add_action('template_redirect',function(){
    if(!isset($_GET['ensha_test']) && !(function_exists('is_page') && is_page('testpage')))return;
    if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);
    nocache_headers();
    if (!headers_sent()) header('Referrer-Policy: no-referrer');
    if (!headers_sent()) header('X-Robots-Tag: noindex, nofollow, noarchive');
    if (!headers_sent()) header('Cache-Control: no-store, private, max-age=0');
});

function ensha_public_gateway(){
    if(!check_ajax_referer('ensha_public_test','nonce',false))wp_send_json_error(['message'=>'صفحه منقضی شده است. دوباره لینک آزمون را باز کنید.'],403);
    $mode=sanitize_key(wp_unslash($_POST['mode']??''));
    if(!in_array($mode,['resolve','save','submit','upload'],true))wp_send_json_error(['message'=>'عملیات معتبر نیست.'],400);
    $token=sanitize_text_field(wp_unslash($_POST['token']??''));
    if(!preg_match('/\A[a-f0-9]{64}\z/D',$token))wp_send_json_error(['message'=>'کد این آزمون معتبر نیست.'],404);
    if(!get_option('ensha_booking_api_key')||!get_option('ensha_booking_base_url'))wp_send_json_error(['message'=>'اتصال امن افزونه به مرکز تنظیم نشده است.'],503);
    $data=['token'=>$token];
    if(in_array($mode,['save','submit'],true)){
        $raw=wp_unslash($_POST['answers']??'');
        if(!is_string($raw)||strlen($raw)>250000)wp_send_json_error(['message'=>'حجم پاسخ‌ها بیش از حد مجاز است.'],422);
        $answers=json_decode($raw,true);
        if(!is_array($answers))wp_send_json_error(['message'=>'ساختار پاسخ‌ها معتبر نیست.'],422);
        $data['answers']=$answers;
    }
    if($mode==='upload'){
        if(empty($_FILES['file'])||($_FILES['file']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file($_FILES['file']['tmp_name']??''))wp_send_json_error(['message'=>'فایل بارگذاری نشد.'],422);
        $file=$_FILES['file'];
        if((int)$file['size']>10*1024*1024)wp_send_json_error(['message'=>'فایل بزرگ‌تر از ۱۰ مگابایت است.'],422);
        $data['question_id']=sanitize_text_field(wp_unslash($_POST['question_id']??''));
        $data['file_name']=sanitize_file_name($file['name']);
        $data['file_base64']=base64_encode(file_get_contents($file['tmp_name']));
    }
    $r=ensha_api_response(ensha_proxy('POST','/public-assessments/'.$mode,$data,wp_generate_uuid4()));
    if(!$r['ok'])wp_send_json_error(['message'=>$r['message'],'errors'=>is_array($r['payload']['errors']??null)?$r['payload']['errors']:[]],$r['status']>=400&&$r['status']<=599?$r['status']:502);
    nocache_headers();wp_send_json_success($r['payload']);
}
add_action('wp_ajax_ensha_public_test_gateway','ensha_public_gateway');
add_action('wp_ajax_nopriv_ensha_public_test_gateway','ensha_public_gateway');
