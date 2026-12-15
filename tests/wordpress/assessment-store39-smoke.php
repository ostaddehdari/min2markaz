<?php
require __DIR__.'/assessment-commerce-smoke.php';
class WooCommerce {}
class StoreCart {public $added=[];function generate_cart_id($id){return 'cart-'.$id;}function find_product_in_cart($key){return false;}function add_to_cart($id){$this->added[]=$id;return 'cart-'.$id;}}
function WC(){static $wc;if(!$wc)$wc=(object)['cart'=>new StoreCart];return $wc;}
function wc_get_checkout_url(){return 'https://wp.test/checkout/';}
function check_ajax_referer($a,$b,$c=true){return true;}
function wp_get_current_user(){return (object)['display_name'=>'مراجع','user_email'=>'user@example.com'];}
function get_user_meta($id,$key,$single=true){return ['billing_phone'=>'09120000099','first_name'=>'سارا','last_name'=>'نمونه'][$key]??'';}
function home_url($p=''){return 'https://wp.test'.$p;}
function add_query_arg($args,$url){return $url.'?'.http_build_query($args);}
function wp_send_json_error($data,$status=400){throw new RuntimeException('AJAX error '.$status.': '.json_encode($data,JSON_UNESCAPED_UNICODE));}
function wp_send_json_success($data){global $scenario,$products,$apiGrants,$test;if($scenario==='free'){check(str_contains($data['url'],'/ensha-my-tests/?ensha_test='),'free start opens my-tests runner, not store');$grants=array_filter($apiGrants,fn($x)=>isset($x['id'])&&$x['id']===$test['id']);check(count($grants)===1,'free CTA calls signed free endpoint for current user');check(count(WC()->cart->added)===0,'free start bypasses Woo cart');}else{check($products[1]->price==='180000','buy CTA synchronizes current Laravel price before checkout');check(WC()->cart->added===[1]&&$data['url']==='https://wp.test/checkout/','buy CTA adds correct product and redirects checkout');}echo "STORE AJAX SCENARIO COMPLETE\n";exit(0);}
$scenario=getenv('STORE_SCENARIO')?:'paid';$test['price']=$scenario==='free'?0:180000;$test['active']=true;$_POST=['id'=>$test['id'],'kind'=>'test','nonce'=>'ok'];$callback=$hooks['wp_ajax_ensha_store_start'][10][0];$callback();throw new RuntimeException('No JSON response');
