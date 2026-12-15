<?php
namespace Elementor { class Widget_Base {} class Plugin {} }
namespace {
define('ABSPATH','/');define('EP_ROOT',1);define('EP_PAGES',2);
$hooks=[];$shortcodes=[];$options=[];$posts=[];$permissions=[];
function add_action($hook,$callback,$priority=10,$args=1){global $hooks;$hooks[$hook][$priority][]=$callback;}
function add_filter($hook,$callback,$priority=10,$args=1){add_action($hook,$callback,$priority,$args);}
function add_shortcode($name,$callback){global $shortcodes;$shortcodes[$name]=$callback;}
function register_activation_hook($file,$callback){}
function register_deactivation_hook($file,$callback){}
function get_option($key,$default=false){global $options;return $options[$key]??$default;}
function update_option($key,$value){global $options;$options[$key]=$value;}
function get_post_status($id){global $posts;return $posts[$id]['post_status']??false;}
function get_page_by_path($slug){global $posts;foreach($posts as $id=>$post)if($post['post_name']===$slug)return (object)($post+['ID'=>$id]);return null;}
function wp_insert_post($post,$error=false){global $posts;$id=count($posts)+1;$posts[$id]=$post;return $id;}
function is_wp_error($value){return false;}
function get_permalink($id){global $posts;return 'https://wp.test/'.$posts[$id]['post_name'].'/';}
function current_user_can($cap){global $permissions;return in_array($cap,$permissions,true);}
function check($value,$message){if(!$value)throw new \Exception($message);echo 'PASS '.$message."\n";}
require dirname(__DIR__, 2).'/integrations/wordpress/ensha-booking.php';
$categoryManager=new class {public $categories=[];public function add_category($name,$data){$this->categories[$name]=$data;}};
foreach($hooks['elementor/elements/categories_registered'][10] as $callback)$callback($categoryManager);
check(isset($categoryManager->categories['ensha']),'dedicated Elementor category');
$manager=new class {public $widgets=[];public function register($widget){$this->widgets[$widget->get_name()]=$widget;}};
ksort($hooks['elementor/widgets/register']);foreach($hooks['elementor/widgets/register'] as $callbacks)foreach($callbacks as $callback)$callback($manager);
check(count($manager->widgets)===13,'all thirteen widgets register');
foreach($manager->widgets as $widget)check($widget->get_categories()===['ensha'],$widget->get_name().' category');
ensha_install_pages();check(count($posts)===10,'automatic creation of ten pages');
$profile=$options['ensha_page_ids']['profile'];$posts[$profile]['post_content']='custom layout';ensha_install_pages();check(count($posts)===10&&$posts[$profile]['post_content']==='custom layout','repeat installation preserves page IDs and custom content');
check($posts[$options['ensha_page_ids']['payments']]['post_status']==='private','payments page is private');
check($options['ensha_booking_base_url']==='https://markaz.enshaa.ir','default API host');
check(str_contains(ensha_payments_table(),'مدیر مجاز'),'unauthorized visitors cannot read payments');
check(isset($shortcodes['ensha_counselor_profile'])&&isset($shortcodes['ensha_payments']),'standalone profile and payment shortcodes');
}
