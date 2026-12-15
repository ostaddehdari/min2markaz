<?php
if (!defined('ABSPATH')) exit;
function ensha_front_assets() {
    wp_enqueue_style('ensha-front',plugins_url('assets/ensha-front.css',__FILE__),[], '0.35.0');
    wp_enqueue_script('ensha-front',plugins_url('assets/ensha-front.js',__FILE__),[], '0.35.0',true);
}
add_action('elementor/frontend/after_enqueue_styles','ensha_front_assets');
function ensha_trim_query($text,$start,$length) { return implode('',array_slice(preg_split('//u',$text,-1,PREG_SPLIT_NO_EMPTY)?:[],$start,$length)); }
function ensha_directory_api() {
    check_ajax_referer('ensha_directory','nonce');
    $data=['q'=>ensha_trim_query(sanitize_text_field(wp_unslash($_POST['q']??'')),0,100),'topic_id'=>absint($_POST['topic_id']??0),'mode'=>ensha_trim_query(sanitize_text_field(wp_unslash($_POST['mode']??'')),0,60),'available'=>empty($_POST['available'])?0:1,'featured'=>empty($_POST['featured'])?0:1,'limit'=>max(1,min(100,absint($_POST['limit']??24)))];
    wp_send_json_success(ensha_api_payload(ensha_proxy('GET','/counselors?'.http_build_query($data,'','&',PHP_QUERY_RFC3986))));
}
add_action('wp_ajax_ensha_directory_query','ensha_directory_api');
add_action('wp_ajax_nopriv_ensha_directory_query','ensha_directory_api');
function ensha_directory_card($row,$profile_url='') {
    return ensha_counselor_card($row,$profile_url);
}
add_shortcode('ensha_counselors',function($atts){
    $atts=shortcode_atts(['view'=>'grid','featured'=>'0','limit'=>'24','columns'=>'3','slides'=>'3','columns_tablet'=>'2','columns_mobile'=>'1','slides_tablet'=>'2','slides_mobile'=>'1','autoplay'=>'5000','loop'=>'yes','profile_url'=>'','filters'=>'yes','gap'=>'20','gap_tablet'=>'16','gap_mobile'=>'12','radius'=>'20','radius_tablet'=>'16','radius_mobile'=>'16','font_size'=>'16','font_size_tablet'=>'16','font_size_mobile'=>'14','primary'=>'#0f766e','card_bg'=>'#ffffff','font'=>'inherit'],$atts,'ensha_counselors');
    $query=http_build_query(['featured'=>in_array($atts['featured'],['1','yes','true'],true)?1:0,'limit'=>max(1,min(100,absint($atts['limit'])))],'','&',PHP_QUERY_RFC3986);
    $payload=ensha_public_api('/counselors?'.$query,'directory33:'.$query,60);
    if(is_wp_error($payload))return '<div class="ensha-widget">'.esc_html($payload->get_error_message()).'</div>';
    ensha_front_assets();$rows=$payload['data']??[];$topics=[];$modes=[];
    foreach($rows as $row){foreach($row['topics']??[] as $t)$topics[$t['id']]=$t['name'];foreach($row['session_modes']??[] as $mode)$modes[$mode]=$mode;}
    foreach($payload['meta']['topics']??[] as $topic)$topics[$topic['id']]=$topic['name'];foreach($payload['meta']['session_modes']??[] as $mode)$modes[$mode]=$mode;
    $vars=[];foreach(['columns','slides','columns_tablet','columns_mobile','slides_tablet','slides_mobile'] as $key)$vars[]='--ensha-'.str_replace('_','-',$key).':'.max(1,min(6,absint($atts[$key])));
    foreach(['gap'=>[0,80],'gap_tablet'=>[0,80],'gap_mobile'=>[0,80],'radius'=>[0,80],'radius_tablet'=>[0,80],'radius_mobile'=>[0,80],'font_size'=>[12,30],'font_size_tablet'=>[12,30],'font_size_mobile'=>[12,30]] as $key=>$range)$vars[]='--ensha-'.str_replace('_','-',$key).(in_array($key,['gap','radius','font_size'],true)?'-desktop':'').':'.max($range[0],min($range[1],absint($atts[$key]))).'px';
    $vars[]='--ensha-primary:'.(sanitize_hex_color($atts['primary'])?:'#0f766e');$vars[]='--ensha-card-bg:'.(sanitize_hex_color($atts['card_bg'])?:'#ffffff');
    $font=in_array($atts['font'],['inherit','Vazirmatn','Tahoma'],true)?$atts['font']:'inherit';$vars[]='font-family:'.$font;
    $config=['ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('ensha_directory'),'featured'=>in_array($atts['featured'],['1','yes','true'],true)?1:0,'limit'=>max(1,min(100,absint($atts['limit']))),'view'=>$atts['view'],'loop'=>$atts['loop']==='yes','autoplay'=>max(0,absint($atts['autoplay'])),'profile_url'=>$atts['profile_url']?:get_option('ensha_counselor_profile_url')];
    ob_start();echo ensha_widget_style(); ?>
    <section class="ensha-widget ensha-directory33" style="<?php echo esc_attr(implode(';',$vars)); ?>" data-ensha-directory="<?php echo esc_attr(wp_json_encode($config)); ?>">
    <?php if($atts['filters']==='yes'): ?><form class="ensha-directory-filters"><input name="q" type="search" placeholder="نام مشاور" aria-label="نام مشاور"><select name="topic_id" aria-label="تخصص"><option value="">همه تخصص‌ها</option><?php foreach($topics as $id=>$name): ?><option value="<?php echo esc_attr($id); ?>"><?php echo esc_html($name); ?></option><?php endforeach; ?></select><select name="mode" aria-label="شیوه جلسه"><option value="">همه شیوه‌ها</option><?php foreach($modes as $mode): ?><option><?php echo esc_html($mode); ?></option><?php endforeach; ?></select><label class="ensha-available"><input type="checkbox" name="available" value="1"> دارای زمان آزاد</label><button type="submit">جست‌وجو</button><button type="reset" data-secondary>پاک‌کردن</button></form><?php endif; ?>
    <p data-directory-status role="status"><?php if(!$rows)echo 'هنوز مشاور عمومی ثبت نشده است.'; ?></p>
    <?php if($atts['view']==='slider'): ?><div class="ensha-slider-nav"><button type="button" data-carousel-prev aria-label="مشاور قبلی">›</button><button type="button" data-carousel-next aria-label="مشاور بعدی">‹</button></div><?php endif; ?>
    <div class="<?php echo $atts['view']==='slider'?'ensha-carousel33':'ensha-grid33'; ?>" data-directory-track aria-label="مشاوران"><?php foreach($rows as $row)echo ensha_directory_card($row,$atts['profile_url']); ?></div></section>
    <?php return ob_get_clean();
});
add_shortcode('ensha_booking',function(){
    if(!is_user_logged_in())return ensha_login_message();ensha_front_assets();
    $config=['ajax'=>admin_url('admin-ajax.php'),'nonce'=>ensha_portal_nonce(),'key'=>str_replace('-','',wp_generate_uuid4())];
    $payload=ensha_public_api('/counselors?limit=100','booking-counselors33',60);
    ob_start();echo ensha_widget_style(); ?>
    <form class="ensha-widget ensha-booking33" data-ensha-booking="<?php echo esc_attr(wp_json_encode($config)); ?>"><ol class="ensha-booking-steps"><li data-step="1" aria-current="step">۱. مشاور</li><li data-step="2">۲. زمان</li><li data-step="3">۳. پرداخت</li><li>۴. تأیید نوبت</li></ol>
    <label>مشاور<select name="counselor_id"><option value="">همه مشاوران</option><?php if(!is_wp_error($payload))foreach($payload['data']??[] as $c): ?><option value="<?php echo absint($c['id']); ?>"><?php echo esc_html($c['name']); ?></option><?php endforeach; ?></select></label>
    <?php if(is_wp_error($payload)): ?><p role="alert"><?php echo esc_html($payload->get_error_message()); ?></p><?php endif; ?>
    <div class="ensha-booking-dates"><label>از تاریخ<input type="date" name="from" required></label><label>تا تاریخ<input type="date" name="to" required></label></div><button type="button" data-load-slots>نمایش زمان‌های آزاد</button>
    <label>زمان مشاوره<select name="slot_id" required><option value="">ابتدا زمان‌ها را دریافت کنید</option></select></label><p data-slot-summary></p><label>شماره همراه<input type="tel" name="phone" required maxlength="20" value="<?php echo esc_attr(get_user_meta(get_current_user_id(),'billing_phone',true)); ?>"></label><label>توضیحات<textarea name="notes" maxlength="2000"></textarea></label>
    <button type="submit" data-checkout disabled>ادامه و پرداخت</button><p data-booking-status role="status">مبلغ معتبر هنگام ساخت سفارش از سامانه مرکز دریافت می‌شود؛ نوبت پس از پرداخت و تأیید سامانه قطعی خواهد شد.</p></form>
    <?php return ob_get_clean();
});
add_shortcode('ensha_client_dashboard',function(){
    if(!is_user_logged_in())return ensha_login_message();ensha_front_assets();$config=['ajax'=>admin_url('admin-ajax.php'),'nonce'=>ensha_portal_nonce()];ob_start();echo ensha_widget_style(); ?>
    <section class="ensha-widget ensha-dashboard33" data-ensha-dashboard="<?php echo esc_attr(wp_json_encode($config)); ?>"><h2>پنل خدمات من</h2><div class="ensha-dashboard-metrics"><article><small>نوبت آینده</small><strong data-next-appointment>در حال دریافت…</strong></article><article><small>آزمون‌های قابل انجام</small><strong data-open-tests>…</strong></article></div><p data-dashboard-status role="status"></p><div class="ensha-dashboard-links">
    <?php foreach(['appointments'=>'نوبت‌های من','my_tests'=>'آزمون‌های من','booking'=>'رزرو نوبت','tests'=>'خرید آزمون','credits'=>'اعتبار خدمات','intake'=>'فرم پذیرش'] as $key=>$title): ?><a href="<?php echo esc_url(ensha_page_url($key)); ?>"><?php echo esc_html($title); ?></a><?php endforeach; ?>
    <?php if(function_exists('wc_get_account_endpoint_url')): ?><a href="<?php echo esc_url(wc_get_account_endpoint_url('orders')); ?>">پرداخت‌ها و رسید سفارش‌های من</a><?php endif; ?></div>
    <?php if(function_exists('wc_get_orders')):
    $orders=wc_get_orders(['customer_id'=>get_current_user_id(),'limit'=>5,'orderby'=>'date','order'=>'DESC']); ?><h3>آخرین سفارش‌ها و وضعیت پرداخت</h3><div class="ensha-recent-orders"><?php foreach($orders as $order): ?><article><a href="<?php echo esc_url($order->get_view_order_url()); ?>">سفارش #<?php echo esc_html($order->get_order_number()); ?></a><span><?php echo esc_html(wc_get_order_status_name($order->get_status())); ?></span><strong><?php echo wp_kses_post($order->get_formatted_order_total()); ?></strong><small><?php echo esc_html(ensha_order_sync_status($order)); ?></small></article><?php endforeach; ?><?php if(!$orders)echo '<p>هنوز سفارشی ندارید.</p>'; ?></div><?php endif; ?></section>
    <?php return ob_get_clean();
});
function ensha_order_sync_status($order) {
    $needed=0;$completed=0;
    if($order->get_meta('_ensha_booking_intent_id',true)){$needed++;if($order->get_meta('_ensha_booking_confirmed',true))$completed++;}
    foreach($order->get_items('line_item') as $item){$product=$item->get_product();if(!$product)continue;
        if(ensha_product_credit_value($product,'_ensha_credit_units')){$needed++;if($item->get_meta('_ensha_credit_account_id',true))$completed++;}
        $assessment=$product->get_meta('_ensha_assessment_id',true);if(!$assessment&&$product->is_type('variation'))$assessment=get_post_meta($product->get_parent_id(),'_ensha_assessment_id',true);
        if($assessment){$needed++;if($item->get_meta('_ensha_assessment_assignment_id',true))$completed++;}
    }
    if(!$needed)return 'سفارش بدون خدمت انشا';if(!$order->is_paid())return 'در انتظار پرداخت';return $completed===$needed?'خدمات با سامانه مرکز همگام شدند':'پرداخت شده؛ همگام‌سازی خدمات نیازمند بررسی';
}
function ensha_order_filter_args() {
    $args=['type'=>'shop_order','orderby'=>'date','order'=>'DESC'];
    $status=sanitize_text_field(wp_unslash($_GET['ensha_status']??''));
    $allowed=array_map(fn($key)=>substr($key,3),array_keys(wc_get_order_statuses()));if(in_array($status,$allowed,true))$args['status']=$status;
    $customer=sanitize_text_field(wp_unslash($_GET['ensha_customer']??''));if(ctype_digit($customer)&&absint($customer)>0)$args['customer_id']=absint($customer);elseif(is_email($customer))$args['billing_email']=$customer;
    $dates=[];foreach(['ensha_from','ensha_to'] as $key){$value=sanitize_text_field(wp_unslash($_GET[$key]??''));$date=\DateTimeImmutable::createFromFormat('!Y-m-d',$value,wp_timezone());if($date&&$date->format('Y-m-d')===$value)$dates[$key]=$date;}
    if(isset($dates['ensha_from'],$dates['ensha_to']))$args['date_created']=$dates['ensha_from']->getTimestamp().'...'.$dates['ensha_to']->setTime(23,59,59)->getTimestamp();
    elseif(isset($dates['ensha_from']))$args['date_created']='>='.$dates['ensha_from']->getTimestamp();elseif(isset($dates['ensha_to']))$args['date_created']='<='.$dates['ensha_to']->setTime(23,59,59)->getTimestamp();
    return $args;
}
function ensha_csv_cell($value) { $text=(string)$value;return preg_match('/^[\s]*[=+@-]/u',$text)?"'".$text:$text; }
add_action('admin_post_ensha_export_payments',function(){
    if(!current_user_can('manage_woocommerce'))wp_die('دسترسی ندارید.','',['response'=>403]);check_admin_referer('ensha_export_payments');
    if(!function_exists('wc_get_orders'))wp_die('ووکامرس فعال نیست.');
    nocache_headers();header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="ensha-payments.csv"');$out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['سفارش','مراجع','تاریخ','مبلغ','واحد','وضعیت','درگاه','مرجع','همگام‌سازی']);
    $args=ensha_order_filter_args();$page=1;do{$batch=wc_get_orders($args+['limit'=>100,'page'=>$page,'paginate'=>true]);foreach($batch->orders as $o)fputcsv($out,array_map('ensha_csv_cell',[$o->get_order_number(),$o->get_formatted_billing_full_name(),$o->get_date_created()?->date('Y-m-d H:i'),$o->get_total(),$o->get_currency(),wc_get_order_status_name($o->get_status()),$o->get_payment_method_title(),$o->get_transaction_id(),ensha_order_sync_status($o)]));$page++;}while($page<=$batch->max_num_pages);fclose($out);exit;
});
function ensha_payments_table() {
    if(!current_user_can('manage_woocommerce'))return '<div class="ensha-widget">این گزارش فقط برای مدیر مجاز فروشگاه قابل مشاهده است.</div>';
    if(!function_exists('wc_get_orders'))return '<div class="ensha-widget">ووکامرس فعال نیست.</div>';
    $page=max(1,absint($_GET['ensha_payment_page']??1));$result=wc_get_orders(ensha_order_filter_args()+['limit'=>25,'page'=>$page,'paginate'=>true]);ob_start();echo ensha_widget_style(); ?>
    <section class="ensha-widget"><h2>همه سفارش‌ها و پرداخت‌های ووکامرس</h2><form method="get" style="display:flex;flex-wrap:wrap;gap:12px">
    <?php if(is_admin()): ?><input type="hidden" name="page" value="ensha-payments"><?php endif; ?><label>از تاریخ<input type="date" name="ensha_from" value="<?php echo esc_attr($_GET['ensha_from']??''); ?>"></label><label>تا تاریخ<input type="date" name="ensha_to" value="<?php echo esc_attr($_GET['ensha_to']??''); ?>"></label><label>وضعیت<select name="ensha_status"><option value="">همه</option><?php foreach(wc_get_order_statuses() as $key=>$label): ?><option value="<?php echo esc_attr(substr($key,3)); ?>" <?php selected($_GET['ensha_status']??'',substr($key,3)); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label><label>مراجع<input name="ensha_customer" placeholder="شناسه مشتری یا ایمیل" value="<?php echo esc_attr($_GET['ensha_customer']??''); ?>"></label><button>اعمال فیلتر</button></form>
    <p><a class="ensha-button" href="<?php echo esc_url(wp_nonce_url(add_query_arg(['action'=>'ensha_export_payments','ensha_from'=>sanitize_text_field($_GET['ensha_from']??''),'ensha_to'=>sanitize_text_field($_GET['ensha_to']??''),'ensha_status'=>sanitize_text_field($_GET['ensha_status']??''),'ensha_customer'=>sanitize_text_field($_GET['ensha_customer']??'')],admin_url('admin-post.php')),'ensha_export_payments')); ?>">دانلود CSV همین فیلتر</a></p>
    <div style="overflow:auto"><table style="width:100%;text-align:right"><thead><tr><?php foreach(['سفارش','مراجع','تاریخ','مبلغ','وضعیت','درگاه','مرجع','همگام‌سازی خدمات'] as $label)echo '<th style="padding:12px">'.esc_html($label).'</th>'; ?></tr></thead><tbody><?php foreach($result->orders as $order): ?><tr><td><a href="<?php echo esc_url($order->get_edit_order_url()); ?>">#<?php echo esc_html($order->get_order_number()); ?></a></td><td><?php echo esc_html($order->get_formatted_billing_full_name()); ?></td><td><?php echo esc_html($order->get_date_created()?->date_i18n('Y/m/d H:i')); ?></td><td><?php echo wp_kses_post($order->get_formatted_order_total()); ?></td><td><?php echo esc_html(wc_get_order_status_name($order->get_status())); ?></td><td><?php echo esc_html($order->get_payment_method_title()); ?></td><td><?php echo esc_html($order->get_transaction_id()); ?></td><td><?php echo esc_html(ensha_order_sync_status($order)); ?></td></tr><?php endforeach; ?><?php if(!$result->orders): ?><tr><td colspan="8">سفارشی یافت نشد.</td></tr><?php endif; ?></tbody></table></div><nav><?php if($page>1): ?><a class="ensha-button" href="<?php echo esc_url(add_query_arg('ensha_payment_page',$page-1)); ?>">قبلی</a><?php endif; ?> <?php echo esc_html($page.' / '.max(1,$result->max_num_pages)); ?> <?php if($page<$result->max_num_pages): ?><a class="ensha-button" href="<?php echo esc_url(add_query_arg('ensha_payment_page',$page+1)); ?>">بعدی</a><?php endif; ?></nav></section>
    <?php return ob_get_clean();
}
function ensha_connection_message($result) {
    if($result['ok'])return 'اتصال امضاشده به سامانه مرکز برقرار است.';
    return match($result['status']){401,403=>'کلید API، شناسه مرکز یا اختلاف ساعت سرور را بررسی کنید.',404=>'نشانی سامانه، شناسه مرکز یا نصب نسخه جدید لاراول را بررسی کنید.',429=>'تعداد درخواست‌ها زیاد است؛ کمی بعد دوباره بررسی کنید.',default=>'ارتباط برقرار نشد؛ SSL، DNS و دسترسی هاست وردپرس به سامانه مرکز را بررسی کنید.'};
}
add_action('admin_menu',function(){add_submenu_page('ensha-suite','بررسی اتصال','بررسی اتصال','manage_options','ensha-connection',function(){
    if(!current_user_can('manage_options'))return;echo '<div class="wrap" dir="rtl"><h1>بررسی اتصال انشا</h1><p>با این دکمه، یک درخواست خواندنی و امضاشده به API مرکز ارسال می‌شود.</p>';
    if($_SERVER['REQUEST_METHOD']==='POST'){check_admin_referer('ensha_check_connection');if(!get_option('ensha_booking_api_key')||!get_option('ensha_booking_centre_id'))echo '<div class="notice notice-error"><p>ابتدا شناسه مرکز و کلید API را در تنظیمات وارد کنید.</p></div>';else{$result=ensha_api_response(ensha_proxy('GET','/counselors?limit=1'));echo '<div class="notice '.($result['ok']?'notice-success':'notice-error').'"><p>'.esc_html(ensha_connection_message($result)).' — HTTP '.absint($result['status']).'</p></div>';}}
    echo '<form method="POST">';wp_nonce_field('ensha_check_connection');submit_button('بررسی اتصال به markaz.min2.ir');echo '</form><p><a href="'.esc_url(admin_url('options-general.php?page=ensha-booking')).'">تنظیمات اتصال</a></p></div>';
});});
