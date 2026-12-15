<?php
/** Independent Laravel centre connections. The first legacy centre remains the default for old portal endpoints. */
defined('ABSPATH') || exit;

function ensha_centres_all(): array {
    $saved=get_option('ensha_centre_connections',null);
    if(is_array($saved))return $saved;
    $id=absint(get_option('ensha_booking_centre_id'));
    $key=(string)get_option('ensha_booking_api_key');
    if(!$id||!$key)return [];
    return [1=>['local_id'=>1,'name'=>'مرکز '.$id,'base_url'=>(string)get_option('ensha_booking_base_url'),
        'centre_id'=>$id,'api_key'=>$key,'profile_url'=>(string)get_option('ensha_counselor_profile_url'),
        'price_divisor'=>(int)get_option('ensha_booking_price_divisor',1),'enabled'=>true,
        'booking_branch_id'=>0,'timezone'=>'Asia/Tehran']];
}
function ensha_centres_store(array $centres): void {update_option('ensha_centre_connections',$centres,false);}
function ensha_centres_get(int $id,bool $historical=false): ?array {
    $all=ensha_centres_all();$c=$all[$id]??null;
    return $c&&($historical||!empty($c['enabled']))?$c:null;
}
function ensha_centres_active(): array {return array_filter(ensha_centres_all(),fn($c)=>!empty($c['enabled']));}
function ensha_centres_default(): ?array {
    $all=ensha_centres_active();$id=absint(get_option('ensha_default_centre_local_id'));
    return $all[$id] ?? (reset($all) ?: null);
}
function ensha_centres_migrate(): void {
    if(get_option('ensha_centre_connections',null)!==null)return;
    $all=ensha_centres_all();ensha_centres_store($all);
    if($all)update_option('ensha_default_centre_local_id',1,false);
}
function ensha_centres_legacy_default(array $c): void {
    foreach(['ensha_booking_base_url'=>'base_url','ensha_booking_centre_id'=>'centre_id',
        'ensha_booking_api_key'=>'api_key','ensha_counselor_profile_url'=>'profile_url',
        'ensha_booking_price_divisor'=>'price_divisor'] as $option=>$field)
        update_option($option,$c[$field]??'',false);
    update_option('ensha_default_centre_local_id',(int)$c['local_id'],false);
}
function ensha_centres_notice(string $text): void {
    set_transient('ensha_manage_notice_'.get_current_user_id(),$text,30);
    wp_safe_redirect(admin_url('admin.php?page=ensha-suite&view=connection'));exit;
}
add_action('admin_init',function(){if(current_user_can('manage_options'))ensha_centres_migrate();},20);
add_action('admin_post_ensha_centre_save',function(){
    if(!current_user_can('manage_options'))wp_die('دسترسی مجاز نیست.','',['response'=>403]);
    check_admin_referer('ensha_centre_save');
    $all=ensha_centres_all();$local=absint($_POST['local_id']??0);$old=$all[$local]??[];
    $base=untrailingslashit(esc_url_raw(wp_unslash($_POST['base_url']??'')));
    $id=absint($_POST['centre_id']??0);
    $secret=trim((string)wp_unslash($_POST['api_key']??''));
    if($secret==='')$secret=$old['api_key']??'';
    if(!$base||!wp_http_validate_url($base)||wp_parse_url($base,PHP_URL_SCHEME)!=='https'
        ||wp_parse_url($base,PHP_URL_QUERY)||wp_parse_url($base,PHP_URL_FRAGMENT)||!$id||strlen($secret)<32)
        ensha_centres_notice('نشانی HTTPS، شناسهٔ مرکز یا کلید اتصال معتبر نیست.');
    foreach($all as $key=>$row)if((int)$key!==$local && $row['base_url']===$base && (int)$row['centre_id']===$id)
        ensha_centres_notice('این مرکز قبلاً به همین نشانی متصل شده است.');
    $candidate=['base_url'=>$base,'centre_id'=>$id,'api_key'=>$secret];
    $identity=Ensha_Unified_Phone_Booking::bridge('GET','/telephone/admin/identity',[],[],'',$candidate);
    if(is_wp_error($identity))ensha_centres_notice('اتصال مرکز تأیید نشد: '.$identity->get_error_message());
    if(empty($identity['name']))ensha_centres_notice('نام مرکز از لاراول دریافت نشد.');
    if(!$local)$local=$all?max(array_keys($all))+1:1;
    $all[$local]=['local_id'=>$local,'name'=>sanitize_text_field($identity['name']),
        'base_url'=>$base,'centre_id'=>$id,'api_key'=>$secret,
        'profile_url'=>esc_url_raw(wp_unslash($_POST['profile_url']??($old['profile_url']??''))),
        'price_divisor'=>in_array((int)($_POST['price_divisor']??1),[1,10],true)?(int)$_POST['price_divisor']:1,
        'booking_branch_id'=>absint($identity['booking_branch_id']??0),
        'timezone'=>sanitize_text_field($identity['timezone']??'Asia/Tehran'),
        'enabled'=>!empty($_POST['enabled'])||!$old];
    ensha_centres_store($all);
    if(!empty($all[$local]['enabled']) && (!get_option('ensha_default_centre_local_id')||!ensha_centres_default()
        ||!empty($_POST['make_default'])||(int)get_option('ensha_default_centre_local_id')===$local))
        ensha_centres_legacy_default($all[$local]);
    elseif(empty($all[$local]['enabled']) && (int)get_option('ensha_default_centre_local_id')===$local){
        $next=ensha_centres_default();if($next)ensha_centres_legacy_default($next);
    }
    ensha_centres_notice('اتصال «'.$all[$local]['name'].'» ذخیره و تأیید شد.');
});
add_action('admin_post_ensha_centre_toggle',function(){
    if(!current_user_can('manage_options'))wp_die('دسترسی مجاز نیست.','',['response'=>403]);
    check_admin_referer('ensha_centre_toggle');
    $all=ensha_centres_all();$id=absint($_POST['local_id']??0);
    if(empty($all[$id]))ensha_centres_notice('مرکز پیدا نشد.');
    $all[$id]['enabled']=empty($all[$id]['enabled']);ensha_centres_store($all);
    if(!empty($all[$id]['enabled'])&&!ensha_centres_default())ensha_centres_legacy_default($all[$id]);
    if(empty($all[$id]['enabled']) && (int)get_option('ensha_default_centre_local_id')===$id){
        $next=ensha_centres_default();if($next)ensha_centres_legacy_default($next);
    }
    ensha_centres_notice(empty($all[$id]['enabled'])?'اتصال مرکز از فرم‌ها برداشته شد؛ سوابق آن حفظ می‌شوند.':'مرکز دوباره به فرم‌ها متصل شد.');
});

function ensha_centres_form(array $c=[]): void {
    echo '<form class="ensha-branch-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
    wp_nonce_field('ensha_centre_save');
    echo '<input type="hidden" name="action" value="ensha_centre_save"><input type="hidden" name="local_id" value="'.absint($c['local_id']??0).'">';
    foreach(['base_url'=>['نشانی HTTPS لاراول','url'],'centre_id'=>['شناسهٔ مرکز در لاراول','number'],
        'api_key'=>['کلید امضای API؛ خالی یعنی کلید قبلی','password'],
        'profile_url'=>['صفحهٔ پروفایل مشاور','url']] as $field=>[$label,$type])
        echo '<label>'.esc_html($label).'<input class="regular-text" type="'.esc_attr($type).'" name="'.esc_attr($field).'" value="'.($type==='password'?'':esc_attr($c[$field]??'')).'" '.($type==='password'?'autocomplete="new-password"':'').' '.(in_array($field,['base_url','centre_id'],true)?'required':'').'></label>';
    echo '<label>واحد قیمت ووکامرس<select name="price_divisor"><option value="1" '.selected((int)($c['price_divisor']??1),1,false).'>ریال</option><option value="10" '.selected((int)($c['price_divisor']??1),10,false).'>تومان</option></select></label>';
    echo '<label class="ensha-check"><input type="checkbox" name="enabled" value="1" '.checked($c['enabled']??true,true,false).'> اتصال فعال</label>';
    echo '<label class="ensha-check"><input type="checkbox" name="make_default" value="1"> پیش‌فرض پرتال و آزمون‌های قبلی</label>';
    echo '<button class="button button-primary" type="submit">'.($c?'ذخیره اتصال مرکز':'افزودن مرکز جدید').'</button></form>';
}

function ensha_centres_page(): void {
    echo '<div class="ensha-section-head"><h2>اتصال مراکز به لاراول</h2><p>هر مرکز یک نشانی، شناسه و کلید امضای مستقل دارد. نام مرکز از خود لاراول خوانده می‌شود.</p></div>';
    $all=ensha_centres_all();$changed=false;
    foreach($all as $c){$id=(int)$c['local_id'];
        $identity=Ensha_Unified_Phone_Booking::bridge('GET','/telephone/admin/identity',[],[],'',$c);
        $catalog=is_wp_error($identity)?$identity:Ensha_Unified_Phone_Booking::bridge('GET','/telephone/admin/catalog',[],[],'',$c);
        $name=is_wp_error($identity)?$c['name']:($identity['name']??$c['name']);
        if(!is_wp_error($identity) && $name!==$c['name']){
            $all[$id]['name']=sanitize_text_field($name);$changed=true;
        }
        echo '<section class="ensha-card"><div class="ensha-table-head"><h3>'.esc_html($name).'</h3><span>'.(!empty($c['enabled'])?'متصل':'قطع‌شده').' · شناسهٔ اتصال '.number_format_i18n($id).'</span></div>';
        echo '<p>'.esc_html($c['base_url']).' · مرکز لاراول '.number_format_i18n((int)$c['centre_id']).'</p>';
        if(!is_wp_error($identity) && (empty($identity['is_active'])||empty($identity['booking_branch_id'])))
            echo '<p class="ensha-notice">برای این مرکز، نوبت‌دهی تلفنی فعال نیست؛ وضعیت مرکز و مسیر رزرو را در لاراول بررسی کنید.</p>';
        if(is_wp_error($catalog))echo '<p class="ensha-notice">'.esc_html($catalog->get_error_message()).'</p>';
        else {
            $groups=array_values(array_filter($catalog['categories']??[],fn($group)=>empty($group['is_general'])));
            if(!$groups)echo '<p>برای این مرکز هنوز دستهٔ مشاوره تعریف نشده است.</p>';
            foreach($groups as $group){echo '<details class="ensha-centre-category"><summary>'.esc_html($group['name']).' · '.number_format_i18n(count($group['topics']??[])).' نوع مشاوره</summary><ul>';
                foreach($group['topics']??[] as $topic){echo '<li><strong>'.esc_html(trim((string)($topic['name']??''))?:'مشاورهٔ شماره '.(int)$topic['id']).'</strong>'.(empty($topic['telephone'])?' (غیرتلفنی)':'');
                    $people=array_column($topic['counselors']??[],'name');
                    echo '<br><small>مشاوران: '.esc_html($people?implode('، ',$people):'تعیین نشده').'</small></li>';
                }echo '</ul></details>';
            }
        }
        echo '<details><summary>ویرایش اتصال</summary>';ensha_centres_form($c);echo '</details>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';wp_nonce_field('ensha_centre_toggle');
        echo '<input type="hidden" name="action" value="ensha_centre_toggle"><input type="hidden" name="local_id" value="'.$id.'"><button class="button" type="submit">'.(!empty($c['enabled'])?'حذف اتصال از فرم‌ها':'اتصال دوباره').'</button></form></section>';
    }
    if($changed)ensha_centres_store($all);
    echo '<section class="ensha-card"><h3>افزودن مرکز جدید</h3>';ensha_centres_form();echo '</section>';
}
