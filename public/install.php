<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$root=dirname(__DIR__);
$keyPath=$root.'/INSTALL-KEY.txt';
if(is_file($root.'/.env') || is_file($root.'/storage/app/installed.lock') || !is_file($keyPath)) { http_response_code(404); exit('Not found'); }
if(realpath($_SERVER['DOCUMENT_ROOT']??'')!==realpath(__DIR__)) { http_response_code(403); exit('Document root must be the Laravel public folder.'); }
if(empty($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off') { http_response_code(403); exit('HTTPS is required.'); }
$key=trim((string)file_get_contents($keyPath));
if(strlen($key)<32) { http_response_code(403); exit('Invalid installer key.'); }
$err=''; $done=false;
$checks=[ 'PHP 8.3+' => PHP_VERSION_ID>=80300, 'Composer vendor' => is_file($root.'/vendor/autoload.php'), 'PDO MySQL'=>extension_loaded('pdo_mysql'), 'mbstring'=>extension_loaded('mbstring'), 'openssl'=>extension_loaded('openssl'), 'DOM'=>extension_loaded('dom'), 'curl'=>extension_loaded('curl'), 'storage'=>is_writable($root.'/storage'), 'bootstrap/cache'=>is_writable($root.'/bootstrap/cache'), 'app folder'=>is_writable($root)];
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!hash_equals($key,(string)($_POST['install_key']??''))) { http_response_code(403); $err='کلید نصب نامعتبر است.'; }
    elseif(in_array(false,$checks,true)) $err='ابتدا پیش‌نیازها را کامل کنید.';
    else {
        $db=(string)($_POST['db']??''); $dbUser=(string)($_POST['db_user']??''); $dbPass=(string)($_POST['db_pass']??''); $host=(string)($_POST['db_host']??'localhost');
        $phone=strtr((string)($_POST['phone']??''),array_combine(preg_split('//u','۰۱۲۳۴۵۶۷۸۹',-1,PREG_SPLIT_NO_EMPTY),str_split('0123456789')));
        $password=(string)($_POST['password']??''); $adminName=trim((string)($_POST['admin_name']??''));
        if(!preg_match('/^[a-zA-Z0-9_]+$/D',$db)||!preg_match('/^[a-zA-Z0-9_]+$/D',$dbUser)||!preg_match('/^[a-zA-Z0-9.:-]+$/D',$host)||preg_match("/['\\\\\r\n\x00]/",$dbPass)||!preg_match('/^09[0-9]{9}$/D',$phone)||strlen($password)<12||strlen($password)>72||$adminName===''||strlen($adminName)>250) {
            $err='اطلاعات نصب نامعتبر است. رمز مدیر حداقل ۱۲ کاراکتر باشد. در رمز پایگاه داده از نقل قول تکی، بک‌اسلش یا خط جدید استفاده نکنید.';
        } else {
            $lock=fopen($root.'/storage/app/install-in-progress.lock','c');
            if(!$lock || !flock($lock,LOCK_EX|LOCK_NB)) { $err='نصب دیگری در حال انجام است.'; }
            else {
                try {
                    if(is_file($root.'/.env')) throw new RuntimeException('Already installed');
                    $pdo=new PDO("mysql:host={$host};port=3306;dbname={$db};charset=utf8mb4",$dbUser,$dbPass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
                    if($pdo->query('SHOW TABLES')->fetchColumn()!==false){ $err='پایگاه داده باید کاملاً خالی و مستقل باشد.'; }
                    else {
                        $pdo=null;
                        $env=(string)file_get_contents($root.'/.env.example');
                        $vals=['APP_KEY'=>'base64:'.base64_encode(random_bytes(32)),'APP_URL'=>'https://markaz.min2.ir','DB_HOST'=>$host,'DB_DATABASE'=>$db,'DB_USERNAME'=>$dbUser,'DB_PASSWORD'=>"'".$dbPass."'"];
                        foreach($vals as $k=>$v) $env=preg_replace_callback('/^'.preg_quote($k,'/').'=.*$/m',static fn()=> $k.'='.$v,$env);
                        if(file_put_contents($root.'/.env',$env,LOCK_EX)===false) throw new RuntimeException('Cannot save config');
                        chmod($root.'/.env',0600);
                        require $root.'/vendor/autoload.php';
                        $app=require $root.'/bootstrap/app.php';
                        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
                        if(Illuminate\Support\Facades\Artisan::call('migrate',['--force'=>true])!==0) throw new RuntimeException('Migration failed');
                        Illuminate\Support\Facades\DB::transaction(function()use($phone,$password,$adminName){
                            $role=App\Models\Role::where('slug','super_admin')->firstOrFail();
                            $u=App\Models\User::create(['first_name'=>$adminName,'last_name'=>'','name'=>$adminName,'phone'=>$phone,'password'=>$password,'role'=>'super_admin','role_id'=>$role->id,'is_active'=>true,'status'=>'active','password_changed_at'=>now(),'must_change_password'=>false]);
                            $u->roleAssignments()->create(['role_id'=>$role->id,'centre_id'=>null]);
                        });
                        Illuminate\Support\Facades\Artisan::call('storage:link');
                        file_put_contents($root.'/storage/app/installed.lock',date('c'));
                        unlink($keyPath); $done=true;
                    }
                } catch(Throwable $e) {
                    $err=is_file($root.'/.env')?'نصب پس از ایجاد تنظیمات متوقف شد. از پایگاه داده جدید و خالی و نصب مجدد استفاده کنید؛ اطلاعات حساس نمایش داده نمی‌شود.':'اتصال به پایگاه داده برقرار نشد یا تنظیمات قابل ذخیره نبود.';
                    error_log('MIN2 installer failed: '.get_class($e));
                } finally { flock($lock,LOCK_UN); fclose($lock); }
            }
        }
    }
}
?><!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>نصب مغز دوم</title><style>body{font:16px/1.8 Tahoma,sans-serif;background:#eff5f1;color:#173e35;margin:25px}main{max-width:600px;margin:auto;background:#fff;padding:28px;border-radius:20px}label{display:block;margin-top:12px}input{display:block;width:100%;box-sizing:border-box;padding:10px;border:1px solid #abc5b8;border-radius:8px;font:inherit}button,a{background:#176757;color:white;padding:11px;border:0;border-radius:8px;display:inline-block;margin-top:15px;text-decoration:none}li{margin:3px}.error{color:#b32929}</style><main><h1>نصب سامانه مغز دوم</h1>
<?php if($done):?><p>نصب انجام شد. فایل install.php را از پوشه public حذف کنید.</p><a href="/login?method=password">ورود مدیر کل</a><?php else:?>
<p>فقط روی پایگاه داده خالی نصب کنید. پیش‌نیازها:</p><ul><?php foreach($checks as $label=>$ok):?><li><?=htmlspecialchars($label)?>: <?=$ok?'آماده':'نیازمند بررسی'?></li><?php endforeach?></ul>
<?php if($err):?><p class="error"><?=htmlspecialchars($err)?></p><?php endif?>
<form method="post" autocomplete="off"><label>کلید نصب (از فایل INSTALL-KEY.txt)<input name="install_key" type="password" required></label><label>میزبان پایگاه داده<input name="db_host" value="localhost" required dir="ltr"></label><label>نام پایگاه داده<input name="db" required dir="ltr"></label><label>نام کاربر پایگاه داده<input name="db_user" required dir="ltr"></label><label>رمز پایگاه داده<input name="db_pass" type="password" required></label><label>نام مدیر کل<input name="admin_name" required></label><label>موبایل مدیر کل<input name="phone" required dir="ltr" inputmode="tel"></label><label>رمز مدیر کل (حداقل ۱۲ نویسه)<input name="password" type="password" minlength="12" maxlength="72" required></label><button type="submit" <?=in_array(false,$checks,true)?'disabled':''?>>نصب و ایجاد مدیر کل</button></form><?php endif?></main></html>
