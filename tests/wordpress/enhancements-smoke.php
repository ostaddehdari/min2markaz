<?php
require __DIR__.'/suite-smoke.php';
require dirname(__DIR__,2).'/app/Services/AssessmentScoreCalculator.php';
$calculator=new \App\Services\AssessmentScoreCalculator;
$options=[['value'=>'a','score'=>1],['value'=>'b','score'=>3],['value'=>'c','score'=>5]];
check($calculator->calculate($options,['a'],'scale',2,true)===10.0,'reverse scoring uses min + max - score, then weight');
check($calculator->calculate($options,['c'],'single_choice',1,true)===1.0,'highest choice reverses to minimum');
check($calculator->calculate($options,['a','c'],'multiple_choice',1,false)===6.0,'multi choice sums selected options');
check($calculator->calculate($options,[],'scale',1,true)===0.0,'unanswered optional reversed question scores zero');
check($calculator->calculate($options,['a'],'text',1,true)===0.0,'free text does not receive fabricated scores');
check($calculator->calculate($options,['missing'],'scale',1,true)===0.0,'unknown option does not score');
check(ensha_csv_cell('=HYPERLINK("bad")')[0]==="'",'CSV formula protected');
check(ensha_csv_cell('  +formula')[0]==="'",'CSV whitespace formula protected');
check(ensha_csv_cell('محمد')==='محمد','CSV preserves Persian names');
function sanitize_text_field($s){return strip_tags($s);}function wp_unslash($s){return $s;}function absint($s){return abs((int)$s);}function wc_get_order_statuses(){return ['wc-completed'=>'تکمیل','wc-processing'=>'در حال انجام'];}function is_email($s){return filter_var($s,FILTER_VALIDATE_EMAIL);}function wp_timezone(){return new DateTimeZone('Asia/Tehran');}
$_GET=['ensha_status'=>'completed','ensha_customer'=>'12','ensha_from'=>'2026-10-01','ensha_to'=>'2026-10-11'];$args=ensha_order_filter_args();check($args['customer_id']===12&&$args['status']==='completed','valid payment filters use WooCommerce CRUD arguments');check(str_contains($args['date_created'],'...'),'date range inclusive');
$_GET=['ensha_status'=>'invalid','ensha_customer'=>'email@example.test','ensha_from'=>'2026-02-31'];$args=ensha_order_filter_args();check(!isset($args['date_created'],$args['status'])&&$args['billing_email']==='email@example.test','invalid date/status excluded and email accepted');
$order=new class {public $paid=true;public $confirmed=false;function get_meta($key,$single){return $key==='_ensha_booking_intent_id'?'intent':($key==='_ensha_booking_confirmed'?$this->confirmed:'');}function get_items($type){return [];}function is_paid(){return $this->paid;}};
check(str_contains(ensha_order_sync_status($order),'نیازمند بررسی'),'paid unsynced booking marked for review');$order->confirmed=true;check(str_contains(ensha_order_sync_status($order),'همگام شدند'),'confirmed booking marked synced');$order->paid=false;check(ensha_order_sync_status($order)==='در انتظار پرداخت','unpaid booking marked pending');
check(str_contains(ensha_connection_message(['ok'=>false,'status'=>403]),'کلید API'),'diagnostic distinguishes authentication failure');
