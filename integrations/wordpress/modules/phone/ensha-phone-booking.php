<?php
/** Telephone module of Ensha Unified Portal 0.45.8. */
defined('ABSPATH') || exit;

final class Ensha_Unified_Phone_Booking {
    const OPTION = 'ensha_phone_stage01_settings';
    const REST = 'ensha-phone/v1';

    public static function init(): void {
        add_action('rest_api_init', [__CLASS__, 'routes']);
        add_shortcode('ensha_phone_booking_stage1', [__CLASS__, 'shortcode']);
        add_shortcode('ensha_phone_booking', [__CLASS__, 'shortcode']);
        add_shortcode('ensha_phone_booking_all', [__CLASS__, 'shortcode']);
        add_shortcode('ensha_phone_booking_centre', [__CLASS__, 'shortcode']);
        add_shortcode('ensha_phone_booking_branch', [__CLASS__, 'shortcode']);
        add_shortcode('ensha_phone_my_appointments', [__CLASS__, 'portal_shortcode']);
    }

    public static function options(): array {
        $centre=function_exists('ensha_centres_default')?ensha_centres_default():null;
        if($centre)return $centre;
        $old=(array)get_option(self::OPTION,[]);
        return [
            'base_url'=>(string)(get_option('ensha_booking_base_url') ?: ($old['base_url']??'')),
            'centre_id'=>(int)(get_option('ensha_booking_centre_id') ?: ($old['centre_id']??0)),
            'api_key'=>(string)(get_option('ensha_booking_api_key') ?: ($old['api_key']??'')),
            'profile_url'=>(string)(get_option('ensha_counselor_profile_url') ?: ($old['profile_url']??'')),
        ];
    }

    private static function sort_query(array $values): array {
        ksort($values);
        foreach ($values as &$value) if (is_array($value)) $value = self::sort_query($value);
        return $values;
    }

    public static function bridge(string $method, string $path, array $query = [], array $body = [], string $idempotency = '', ?array $connection=null) {
        $o = $connection??self::options(); $base = rtrim((string)($o['base_url']??''),'/');
        if (!$base || empty($o['centre_id']) || strlen((string)($o['api_key'] ?? '')) < 32
            || !wp_http_validate_url($base) || wp_parse_url($base, PHP_URL_SCHEME) !== 'https') {
            return new WP_Error('ensha_not_configured', 'اتصال امن به سامانه انشاء تنظیم نشده است.', ['status'=>503]);
        }
        $target = '/api/v1/centres/'.(int)$o['centre_id'].$path;
        $query_string = http_build_query(self::sort_query($query), '', '&', PHP_QUERY_RFC3986);
        $body_string = $method === 'GET' ? '' : http_build_query($body, '', '&', PHP_QUERY_RFC3986);
        $timestamp = (string)time(); $nonce = str_replace('-', '', wp_generate_uuid4());
        $canonical = implode("\n", [$method, $target, $query_string, $timestamp, $nonce, hash('sha256', $body_string)]);
        $headers = ['Accept'=>'application/json', 'X-Ensha-Timestamp'=>$timestamp,
            'X-Ensha-Nonce'=>$nonce, 'X-Ensha-Signature'=>hash_hmac('sha256', $canonical, $o['api_key'])];
        if ($method !== 'GET') {
            $headers['Content-Type'] = 'application/x-www-form-urlencoded';
            $headers['X-Ensha-Idempotency-Key'] = $idempotency;
        }
        $url = $base.$target.($query_string ? '?'.$query_string : '');
        $response = wp_safe_remote_request($url, ['method'=>$method, 'headers'=>$headers,
            'body'=>$body_string, 'timeout'=>20, 'redirection'=>0, 'sslverify'=>true]);
        if (is_wp_error($response)) return new WP_Error('ensha_unavailable', 'ارتباط با سامانه انشاء برقرار نشد.', ['status'=>502]);
        $status = (int)wp_remote_retrieve_response_code($response);
        $payload = json_decode(wp_remote_retrieve_body($response), true);
        if ($status < 200 || $status >= 300 || !is_array($payload)) return new WP_Error('ensha_api_error',
            $status === 401 ? 'اتصال وردپرس به لاراول تأیید نشد؛ کلید API و شناسه مرکز را در «اتصال لاراول» بررسی کنید.'
                : ($status === 404 ? 'مرکز یا شعبه انتخاب‌شده در لاراول پیدا نشد.' : 'دریافت اطلاعات از سامانه انشاء ناموفق بود.'),
            ['status'=>in_array($status,[401,403,404,409,422,429],true) ? $status : 502]);
        return $payload;
    }

    public static function routes(): void {
        register_rest_route(self::REST, '/catalog/(?P<kind>branches|categories|counselors|availability|profile)', [
            'methods'=>'GET', 'callback'=>[__CLASS__, 'catalog'], 'permission_callback'=>'__return_true',
        ]);
        // Contract endpoint for the next stage: requires an authenticated WP user and REST nonce.
        register_rest_route(self::REST, '/hold', [
            'methods'=>'POST', 'callback'=>[__CLASS__, 'hold'],
            'permission_callback'=>fn()=>is_user_logged_in(),
        ]);
        register_rest_route(self::REST, '/checkout', [
            'methods'=>'POST','callback'=>[__CLASS__, 'checkout'],
            'permission_callback'=>fn()=>is_user_logged_in(),
        ]);
        register_rest_route(self::REST, '/cancel-hold', [
            'methods'=>'POST','callback'=>[__CLASS__, 'cancel_hold'],
            'permission_callback'=>fn()=>is_user_logged_in(),
        ]);
        register_rest_route(self::REST, '/receipt', [
            'methods'=>'GET','callback'=>[__CLASS__, 'receipt'],
            'permission_callback'=>fn()=>is_user_logged_in(),
        ]);
        register_rest_route(self::REST, '/portal', ['methods'=>'GET', 'callback'=>[__CLASS__,'portal'],
            'permission_callback'=>fn()=>is_user_logged_in()]);
        register_rest_route(self::REST, '/portal/(?P<booking>[0-9a-f-]{36})/(?P<action>cancel|reschedule)', [
            'methods'=>'POST', 'callback'=>[__CLASS__,'portal_action'],
            'permission_callback'=>fn()=>is_user_logged_in(),
        ]);
    }

    public static function catalog(WP_REST_Request $request) {
        $kind = $request['kind'];
        if($kind==='branches'){
            $rows=[];$error=null;
            foreach(ensha_centres_active() as $c){
                $identity=self::bridge('GET','/telephone/admin/identity',[],[],'',$c);
                if(is_wp_error($identity)){$error=$identity;continue;}
                if(empty($identity['is_active']))continue;
                $rows[]=['id'=>(int)$c['local_id'],'name'=>$identity['name'],
                    'timezone'=>$identity['timezone']??'Asia/Tehran',
                    'profile_url'=>$c['profile_url']??''];
            }
            if(!$rows&&$error)return $error;
            return rest_ensure_response(['data'=>$rows]);
        }
        $local=filter_var($request->get_param('branch_id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $centre=$local?ensha_centres_get((int)$local):null;
        if(!$centre)return new WP_Error('ensha_centre','مرکز انتخاب‌شده متصل نیست.',['status'=>403]);
        $identity=self::bridge('GET','/telephone/admin/identity',[],[],'',$centre);
        if(is_wp_error($identity))return $identity;
        if($kind==='profile'){
            $id=filter_var($request->get_param('counselor_id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if(!$id)return new WP_Error('ensha_parameter','شناسه مشاور معتبر نیست.',['status'=>422]);
            $profile=self::bridge('GET','/counselors/'.(int)$id,[],[],'',$centre);
            if(is_wp_error($profile))return $profile;
            foreach(['short_bio','biography','education','experience','therapeutic_approach','booking_notice'] as $field)
                if(isset($profile['data'][$field]))$profile['data'][$field]=wp_kses_post($profile['data'][$field]);
            return rest_ensure_response($profile);
        }
        if($kind==='categories'){
            $cache_key='ensha_dir_0453_'.md5(($centre['base_url']??'').':'.($centre['centre_id']??'').':'.hash('sha256',$centre['api_key']??''));
            $saved=get_transient($cache_key);
            if($saved!==false)return rest_ensure_response($saved);
            $directory=self::bridge('GET','/telephone/admin/catalog',[],[],'',$centre);
            if(is_wp_error($directory))return $directory;
            $groups=array_values(array_filter($directory['categories']??[],fn($group)=>empty($group['is_general'])));
            $data=array_map(fn($group)=>['id'=>(int)$group['id'],'name'=>trim((string)$group['name'])?:'دستهٔ شماره '.(int)$group['id'],
                'parent_id'=>empty($group['parent_id'])?null:(int)$group['parent_id'],
                'topics'=>array_map(fn($topic)=>['id'=>(int)$topic['id'],
                    'name'=>trim((string)$topic['name'])?:'مشاورهٔ شماره '.(int)$topic['id'],
                    'telephone'=>!empty($topic['telephone']),
                    'counselors'=>$topic['counselors']??[]],$group['topics']??[])],$groups);
            $payload=['data'=>$data];set_transient($cache_key,$payload,MINUTE_IN_SECONDS);
            return rest_ensure_response($payload);
        }
        $backendBranch=absint($identity['booking_branch_id']??0);
        if(!$backendBranch)return new WP_Error('ensha_centre_booking','برای این مرکز مسیر فعال رزرو تلفنی تنظیم نشده است.',['status'=>422]);
        $query = ['branch_id'=>$backendBranch];
        foreach (['category_id','topic_id','counselor_id'] as $key) {
            if ($request->get_param($key) !== null) {
                $id = filter_var($request->get_param($key), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
                if (!$id) return new WP_Error('ensha_parameter', 'شناسه انتخاب‌شده معتبر نیست.', ['status'=>422]);
                $query[$key] = $id;
            }
        }
        foreach (['from','to'] as $key) if ($request->get_param($key) !== null) {
            $value = (string)$request->get_param($key);
            if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value)) return new WP_Error('ensha_date', 'تاریخ معتبر نیست.', ['status'=>422]);
            $query[$key] = $value;
        }
        // Availability is always fresh: only non-bookable directory data is cached.
        $cacheable = in_array($kind, ['categories','counselors'], true);
        $cache_key = 'ensha_tel_0450_'.md5(($centre['base_url']??'').':'.($centre['centre_id']??'').':'.hash('sha256',$centre['api_key']??'').':'.$kind.':'.wp_json_encode($query));
        if ($cacheable && ($cached = get_transient($cache_key)) !== false) {
            return rest_ensure_response($cached);
        }
        $payload = self::bridge('GET', '/telephone/'.$kind, $query, [], '', $centre);
        if (is_wp_error($payload)) return $payload;
        if ($cacheable) set_transient($cache_key, $payload, MINUTE_IN_SECONDS);
        return rest_ensure_response($payload);
    }

    private static function booking_centre(string $booking): ?array {
        $map=(array)get_user_meta(get_current_user_id(),'ensha_phone_centre_bookings',true);
        $id=absint($map[$booking]??0);
        return $id?ensha_centres_get($id,true):ensha_centres_default();
    }

    public static function hold(WP_REST_Request $request) {
        $u = wp_get_current_user();
        $body = ['wordpress_user_id'=>(string)$u->ID,
            'first_name'=>$u->first_name ?: $u->display_name, 'last_name'=>$u->last_name ?: '-',
            'email'=>$u->user_email,
            'phone'=>sanitize_text_field($request->get_param('phone') ?: get_user_meta($u->ID,'billing_phone',true)),
            'notes'=>sanitize_textarea_field($request->get_param('notes') ?: '')];
        foreach (['branch_id','category_id','topic_id','counselor_id','slot_id'] as $key) {
            $id = filter_var($request->get_param($key), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if (!$id) return new WP_Error('ensha_parameter', 'شناسه انتخاب‌شده معتبر نیست.', ['status'=>422]);
            $body[$key] = $id;
        }
        $centre=ensha_centres_get((int)$body['branch_id']);
        if(!$centre)return new WP_Error('ensha_centre','مرکز انتخاب‌شده متصل نیست.',['status'=>403]);
        $identity=self::bridge('GET','/telephone/admin/identity',[],[],'',$centre);
        if(is_wp_error($identity))return $identity;
        $body['branch_id']=absint($identity['booking_branch_id']??0);
        if(!$body['branch_id'])return new WP_Error('ensha_centre_booking','این مرکز مسیر رزرو تلفنی فعال ندارد.',['status'=>422]);
        $key = (string)$request->get_param('idempotency_key');
        if (!preg_match('/\A[A-Za-z0-9_-]{16,128}\z/', $key))
            return new WP_Error('ensha_idempotency', 'کلید درخواست معتبر نیست.', ['status'=>422]);
        if (!preg_match('/\A\+?[0-9]{7,15}\z/', $body['phone']))
            return new WP_Error('ensha_phone', 'شماره همراه معتبر وارد کنید.', ['status'=>422]);
        $result=self::bridge('POST', '/telephone/holds', [], $body, $key,$centre);
        if(!is_wp_error($result)&&!empty($result['booking']['id'])){
            $map=(array)get_user_meta($u->ID,'ensha_phone_centre_bookings',true);
            $map[$result['booking']['id']]=(int)$centre['local_id'];
            update_user_meta($u->ID,'ensha_phone_centre_bookings',$map);
        }
        return $result;
    }

    public static function checkout(WP_REST_Request $request) {
        $id = (string)$request->get_param('booking_id');
        $url = esc_url_raw((string)$request->get_param('return_url'));
        $key = (string)$request->get_param('idempotency_key');
        if (!preg_match('/\A[0-9a-f-]{36}\z/i', $id) ||
            !preg_match('/\A[A-Za-z0-9_-]{16,128}\z/', $key))
            return new WP_Error('ensha_invalid_booking','درخواست پرداخت معتبر نیست.',['status'=>422]);
        if (!wp_http_validate_url($url) || wp_parse_url($url,PHP_URL_SCHEME)!=='https' ||
            strcasecmp((string)wp_parse_url($url,PHP_URL_HOST), (string)wp_parse_url(home_url(),PHP_URL_HOST)) !== 0 ||
            wp_parse_url($url, PHP_URL_FRAGMENT))
            return new WP_Error('ensha_return_url','نشانی بازگشت امن نیست.',['status'=>422]);
        $centre=self::booking_centre($id);
        if(!$centre)return new WP_Error('ensha_centre','مرکز این نوبت پیدا نشد.',['status'=>404]);
        return self::bridge('POST','/telephone/checkout',[],[
            'booking_id'=>$id,'wordpress_user_id'=>(string)get_current_user_id(), 'return_url'=>$url,
        ],$key,$centre);
    }

    public static function cancel_hold(WP_REST_Request $request) {
        $id=(string)$request->get_param('booking_id');
        $key=(string)$request->get_param('idempotency_key');
        if (!preg_match('/\A[0-9a-f-]{36}\z/i',$id) ||
            !preg_match('/\A[A-Za-z0-9_-]{16,128}\z/',$key))
            return new WP_Error('ensha_invalid_booking','شناسه رزرو معتبر نیست.',['status'=>422]);
        $centre=self::booking_centre($id);
        if(!$centre)return new WP_Error('ensha_centre','مرکز این نوبت پیدا نشد.',['status'=>404]);
        return self::bridge('POST','/telephone/holds/'.$id.'/cancel',[],[
            'wordpress_user_id'=>(string)get_current_user_id(),
        ],$key,$centre);
    }

    public static function receipt(WP_REST_Request $request) {
        $id = (string)$request->get_param('booking_id');
        if (!preg_match('/\A[0-9a-f-]{36}\z/i', $id))
            return new WP_Error('ensha_invalid_booking','شناسه رسید معتبر نیست.',['status'=>422]);
        $centre=self::booking_centre($id);
        if(!$centre)return new WP_Error('ensha_centre','مرکز این نوبت پیدا نشد.',['status'=>404]);
        $result = self::bridge('GET','/telephone/receipt',[
            'booking_id'=>$id,'wordpress_user_id'=>(string)get_current_user_id(),
        ],[],'',$centre);
        if (is_wp_error($result)) return $result;
        if(isset($result['data'])&&is_array($result['data']))$result['data']['centre']=$centre['name'];
        return rest_ensure_response($result);
    }

    public static function portal(WP_REST_Request $request) {
        $id=(string)get_current_user_id();$rows=[];$legacy=[];$errors=[];
        $map=(array)get_user_meta((int)$id,'ensha_phone_centre_bookings',true);
        foreach(ensha_centres_all() as $centre){
            $telephone=self::bridge('GET','/telephone/portal',['wordpress_user_id'=>$id],[],'',$centre);
            if(is_wp_error($telephone)){$errors[]=$centre['name'];continue;}
            $phoneIds=array_column($telephone['data']??[],'id');
            foreach($telephone['data']??[] as $item){
                $item['centre']=$centre['name'];$item['centre_local_id']=(int)$centre['local_id'];
                if(!empty($item['booking_id']))$map[$item['booking_id']]=(int)$centre['local_id'];
                $rows[]=$item;
            }
            $historical=self::bridge('GET','/portal/appointments',['wordpress_user_id'=>$id],[],'',$centre);
            if(is_wp_error($historical)){$errors[]=$centre['name'];continue;}
            foreach($historical['data']??[] as $item)if(!in_array($item['id']??null,$phoneIds,true)){
                $item['centre']=$centre['name'];$legacy[]=$item;
            }
        }
        update_user_meta((int)$id,'ensha_phone_centre_bookings',$map);
        if(!$rows&&!$legacy&&$errors)return new WP_Error('ensha_centres_unavailable','دریافت نوبت‌ها از مراکز انجام نشد.',['status'=>502]);
        return rest_ensure_response(['data'=>$rows,'historical'=>$legacy,'warnings'=>array_values(array_unique($errors))]);
    }

    public static function portal_action(WP_REST_Request $request) {
        $booking=(string)$request['booking']; $action=(string)$request['action'];
        if (!preg_match('/\A[0-9a-f-]{36}\z/i',$booking) || !in_array($action,['cancel','reschedule'],true))
            return new WP_Error('ensha_booking','شناسه نوبت معتبر نیست.',['status'=>422]);
        $body=['wordpress_user_id'=>(string)get_current_user_id()];
        if ($action==='reschedule') {
            $slot=filter_var($request->get_param('slot_id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if (!$slot) return new WP_Error('ensha_slot','زمان جدید معتبر نیست.',['status'=>422]);
            $body['slot_id']=$slot;
        }
        $key=(string)$request->get_param('idempotency_key');
        if (!preg_match('/\A[A-Za-z0-9_-]{16,128}\z/',$key))
            return new WP_Error('ensha_idempotency','کلید درخواست معتبر نیست.',['status'=>422]);
        $centre=self::booking_centre($booking);
        if(!$centre)return new WP_Error('ensha_centre','مرکز این نوبت پیدا نشد.',['status'=>404]);
        return self::bridge('POST','/telephone/portal/'.$booking.'/'.$action,[],$body,$key,$centre);
    }

    public static function portal_shortcode(): string {
        wp_enqueue_style('ensha-phone-stage01',plugins_url('assets/catalog.css',__FILE__),[],'0.45.8');
        wp_enqueue_script('ensha-phone-portal',plugins_url('assets/portal.js',__FILE__),[],'0.45.8',true);
        wp_add_inline_script('ensha-phone-portal','window.EnshaPhonePortal='.wp_json_encode([
            'rest'=>esc_url_raw(rest_url(self::REST.'/')),
            'nonce'=>wp_create_nonce('wp_rest'), 'login'=>wp_login_url(get_permalink()),
            'logged'=>is_user_logged_in(),
        ]).';','before');
        return '<section class="ensha-phone" dir="rtl" data-ensha-portal><h2>نوبت‌های من</h2><div data-portal-rows></div><p role="status" aria-live="polite" data-portal-status></p></section>';
    }

    public static function shortcode($attributes=[],$content=null,$tag='ensha_phone_booking'): string {
        wp_enqueue_style('ensha-phone-stage01', plugins_url('assets/catalog.css', __FILE__), [], '0.45.8');
        wp_enqueue_script('ensha-phone-stage01', plugins_url('assets/catalog.js', __FILE__), [], '0.45.8', true);
        $o = self::options();
        $display=(array)get_option('ensha_management_booking_settings',[]);
        $a=shortcode_atts(['centre_id'=>0,'branch_id'=>0,'id'=>0],(array)$attributes,$tag);
        $centreId=$tag==='ensha_phone_booking_all'?0:absint($a['centre_id'] ?: ($a['id'] ?: $a['branch_id']));
        if(in_array($tag,['ensha_phone_booking_centre','ensha_phone_booking_branch'],true)&&!$centreId)
            return '<p>شناسهٔ اتصال مرکز را وارد کنید: [ensha_phone_booking_centre id="1"]</p>';
        if($centreId&&!ensha_centres_get($centreId))return '<p>این مرکز به نوبت‌دهی سایت متصل نیست.</p>';
        wp_add_inline_script('ensha-phone-stage01', 'window.EnshaPhoneStage01='.wp_json_encode([
            'rest'=>esc_url_raw(rest_url(self::REST.'/')),
            'nonce'=>wp_create_nonce('wp_rest'),
            'logged'=>is_user_logged_in(),
            'login'=>wp_login_url(get_permalink()),
            'profile'=>esc_url_raw(($o['profile_url'] ?? '') ?: (string)get_option('ensha_counselor_profile_url', '')),
            'maxPages'=>max(1,min(4,(int)ceil((int)($display['max_days']??120)/30))),
            'defaultBranch'=>absint($display['default_centre']??0),
            'showProfiles'=>($display['show_profiles']??'1')==='1',
        ]).';', 'before');
        return '<section class="ensha-phone" dir="rtl" style="--ensha-phone-accent:'.esc_attr($display['primary_color']??'#116c56').'" data-ensha-phone-catalog data-branch-id="'.esc_attr($centreId).'"><h2>'.esc_html($display['title']??'نوبت مشاوره تلفنی').'</h2>'
            .'<p>'.esc_html(($display['intro']??'')?:'مرکز، دسته مشاوره و مشاور را انتخاب کنید؛ سپس زمان مناسب را در تقویم شمسی برگزینید.').'</p>'
            .'<nav class="ensha-phone-controls" aria-label="مسیر انتخاب مشاوره"><div class="ensha-phone-crumbs" data-crumbs></div><div class="ensha-phone-tiles" data-tiles></div></nav>'
            .'<div class="ensha-phone-counselors" data-counselors></div>'
            .'<div data-calendar></div><div class="ensha-phone-slots" data-slots></div>'
            .'<form data-booking-form hidden><h3>اطلاعات تماس و پرداخت</h3>'
            .'<label>شماره همراه <input name="phone" type="tel" inputmode="tel" required pattern="09[0-9]{9}" maxlength="11" placeholder="09123456789"></label>'
            .'<label>یادداشت اختیاری <textarea name="notes" maxlength="2000" rows="2"></textarea></label>'
            .'<p data-summary></p><button type="submit">ادامه و پرداخت امن</button></form>'
            .'<div data-receipt hidden></div><p role="status" aria-live="polite" data-status></p></section>';
    }
}

Ensha_Unified_Phone_Booking::init();
