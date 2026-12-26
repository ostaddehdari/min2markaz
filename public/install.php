<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
$root=dirname(__DIR__);
$keyPath=$root.'/INSTALL-KEY.txt';
$lockPath=$root.'/storage/app/install-in-progress.lock';
$installedPath=$root.'/storage/app/installed.lock';
if(is_file($root.'/.env') || is_file($installedPath)) { http_response_code(404); exit('Not found'); }
if(realpath($_SERVER['DOCUMENT_ROOT']??'')!==realpath(__DIR__)) { http_response_code(403); exit('Document root must be the Laravel public folder.'); }
if(empty($_SERVER['HTTPS']) || strtolower((string)$_SERVER['HTTPS'])==='off') { http_response_code(403); exit('HTTPS is required.'); }
$key=is_file($keyPath)?trim((string)file_get_contents($keyPath)):'';
$keyReady=strlen($key)>=32 && strlen($key)<=256 && $key!=='CREATE YOUR OWN PRIVATE RANDOM KEY (at least 32 characters)';
$err=''; $done=false; $demoSite=null; $stage='preflight';
$runtimeDirs=['storage/app','storage/app/private','storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/logs','bootstrap/cache'];
$missing=[];foreach($runtimeDirs as $dir){if(!is_dir($root.'/'.$dir)){@mkdir($root.'/'.$dir,0755,true);}if(!is_dir($root.'/'.$dir)||!is_writable($root.'/'.$dir))$missing[]=$dir;}
$checks=[
    'PHP 8.3 یا بالاتر'=>PHP_VERSION_ID>=80300,
    'Composer vendor'=>is_file($root.'/vendor/autoload.php'),
    'PDO MySQL'=>extension_loaded('pdo_mysql'),
    'mbstring'=>extension_loaded('mbstring'),'openssl'=>extension_loaded('openssl'),
    'DOM'=>extension_loaded('dom'),'curl'=>extension_loaded('curl'),'ZipArchive'=>class_exists('ZipArchive'),
    'fileinfo'=>extension_loaded('fileinfo'),'session'=>extension_loaded('session'),
    'کلید نصب خصوصی'=> $keyReady,
    'پوشه‌های اجرایی'=>!$missing,'پوشه اصلی قابل نوشتن'=>is_writable($root),
    'بدون کش تنظیمات قبلی'=>!is_file($root.'/bootstrap/cache/config.php'),
    'فرانت React آماده'=>is_file($root.'/public/mind2-build/manifest.json'),
    'قالب خروجی مستقل'=>is_file($root.'/storage/app/private/mind2-standalone-template.zip'),
    'داده و طرح دمو'=>is_file($root.'/resources/mind2-builder/demo/tarannom.json'),
];
function h(string $value):string{return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function writePrivateEnv(string $path,string $env):void {
    $temp=$path.'.new-'.bin2hex(random_bytes(8));$old=umask(0077);
    try {
        if(file_put_contents($temp,$env,LOCK_EX)===false||!chmod($temp,0600)||is_file($path)||!rename($temp,$path))throw new RuntimeException('Cannot save environment');
    } finally {umask($old);if(is_file($temp))@unlink($temp);}
}
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!$keyReady||!hash_equals($key,(string)($_POST['install_key']??''))) {http_response_code(403);$err='کلید نصب نامعتبر است.';}
    elseif(in_array(false,$checks,true)) {$err='ابتدا پیش‌نیازها را کامل کنید.';}
    else {
        $db=(string)($_POST['db']??'');$dbUser=(string)($_POST['db_user']??'');$dbPass=(string)($_POST['db_pass']??'');
        $host=(string)($_POST['db_host']??'localhost');$appUrl=rtrim(trim((string)($_POST['app_url']??'')),'/');
        $phone=strtr(trim((string)($_POST['phone']??'')),array_combine(preg_split('//u','۰۱۲۳۴۵۶۷۸۹',-1,PREG_SPLIT_NO_EMPTY),str_split('0123456789')));
        $password=(string)($_POST['password']??'');$adminName=trim((string)($_POST['admin_name']??''));
        $withDemo=($_POST['with_demo']??'')==='1';$demoPassword=$withDemo?(string)($_POST['demo_password']??''):null;
        $parts=parse_url($appUrl);
        if(!preg_match('/^[a-zA-Z0-9_]{1,64}$/D',$db)||!preg_match('/^[a-zA-Z0-9_]{1,64}$/D',$dbUser)
            ||!preg_match('/^[a-zA-Z0-9.-]{1,253}$/D',$host)||$dbPass===''||strlen($dbPass)>255||preg_match("/['\\\\\r\n\x00]/",$dbPass)
            ||!is_array($parts)||!preg_match('~^https://[a-zA-Z0-9.-]+(?::[0-9]{1,5})?$~D',$appUrl)||!filter_var($appUrl,FILTER_VALIDATE_URL)
            ||!preg_match('/^09[0-9]{9}$/D',$phone)||strlen($password)<8||strlen($password)>72
            ||$adminName===''||mb_strlen($adminName)>100
            ||($withDemo&&(strlen($demoPassword)<12||strlen($demoPassword)>72||hash_equals($password,$demoPassword)||preg_match('/^0912000000[0-7]$/D',$phone)))) {
            $err='اطلاعات معتبر وارد کنید. رمز موقت مدیر حداقل ۸ نویسه، رمز دمو حداقل ۱۲ نویسه و متفاوت از رمز مدیر باشد. رمز دیتابیس نباید شامل نقل‌قول تکی، بک‌اسلش یا خط جدید باشد.';
        } else {
            $lock=@fopen($lockPath,'c');
            if(!$lock || !flock($lock,LOCK_EX|LOCK_NB)){if($lock)fclose($lock);$err='نصب دیگری در حال انجام است.';}
            else {
                try {
                    if(is_file($root.'/.env')||is_file($installedPath)||!is_file($keyPath)||!hash_equals($key,trim((string)file_get_contents($keyPath))))throw new RuntimeException('Already installed or installer key changed');
                    $stage='database';
                    $pdo=new PDO("mysql:host={$host};port=3306;dbname={$db};charset=utf8mb4",$dbUser,$dbPass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
                    if($pdo->query('SHOW FULL TABLES')->fetchColumn()!==false){$err='پایگاه داده باید کاملاً جدید و خالی باشد. هیچ جدول یا داده‌ای حذف نشده است.';}
                    else {
                        $pdo=null;$stage='environment';
                        $env=(string)file_get_contents($root.'/.env.example');
                        $vals=['APP_KEY'=>'base64:'.base64_encode(random_bytes(32)),'APP_URL'=>$appUrl,'DB_HOST'=>$host,'DB_DATABASE'=>$db,'DB_USERNAME'=>$dbUser,'DB_PASSWORD'=>"'".$dbPass."'"];
                        foreach($vals as $k=>$v){$env=preg_replace_callback('/^'.preg_quote($k,'/').'=.*$/m',static fn()=> $k.'='.$v,$env,-1,$count);
                            if($count!==1||!is_string($env))throw new RuntimeException('Invalid environment template');}
                        writePrivateEnv($root.'/.env',$env);
                        $stage='migration'; @set_time_limit(240);
                        require $root.'/vendor/autoload.php';
                        $app=require $root.'/bootstrap/app.php';
                        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
                        // A host-level env or cached config must never redirect migrations to an old database.
                        $dbConfig=config('database.connections.mysql');
                        if(config('database.default')!=='mysql'||!empty($dbConfig['url'])
                            ||($dbConfig['database']??null)!==$db||($dbConfig['username']??null)!==$dbUser
                            ||($dbConfig['host']??null)!==$host||($dbConfig['password']??null)!==$dbPass
                            ||config('app.url')!==$appUrl)throw new RuntimeException('Effective runtime settings differ from selected fresh database');
                        if(Illuminate\Support\Facades\DB::select('SHOW FULL TABLES'))throw new RuntimeException('Effective database no longer empty');

                        if(Illuminate\Support\Facades\Artisan::call('migrate',['--force'=>true])!==0)throw new RuntimeException('Migration failed');
                        $stage='seed';
                        $seed=$app->make(App\Services\FreshInstallProvisioner::class)->provision($adminName,$phone,$password,$demoPassword);
                        $demoSite=$seed['site']?->slug;
                        $stage='finish';
                        try {Illuminate\Support\Facades\Artisan::call('storage:link');} catch(Throwable $e){error_log('MIN2 storage link: '.get_class($e));}
                        if(file_put_contents($installedPath,date('c'),LOCK_EX)===false)throw new RuntimeException('Unable to mark installation');
                        @chmod($installedPath,0600);
                        @unlink($keyPath);$done=true;
                    }
                }catch(Throwable $e){
                    // Never echo exception messages or SQL, which can contain credentials or other sensitive values.
                    $err=is_file($root.'/.env')?'نصب در مرحله '.$stage.' متوقف شد. اطلاعات حساس نمایش داده نمی‌شود. دیتابیس جدید و خالی و پوشه نصب تمیز برای تلاش بعدی لازم است.':'نصب در مرحله '.$stage.' متوقف شد؛ اتصال دیتابیس و دسترسی نوشتن را بررسی کنید.';
                    error_log('MIN2 installer failed stage='.$stage.' class='.get_class($e));
                }finally{flock($lock,LOCK_UN);fclose($lock);if($done||!is_file($root.'/.env'))@unlink($lockPath);}
            }
        }
    }
}
?><!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>نصب مغز دوم | ۱.۰.۱</title>
<style>body{font:16px/1.8 Tahoma,sans-serif;background:#eff5f1;color:#173e35;margin:24px}main{max-width:760px;margin:auto;background:#fff;padding:28px;border-radius:20px}h1,h2{line-height:1.5}h2{font-size:20px;margin-top:30px}label{display:block;margin-top:12px}input:not([type=checkbox]){display:block;width:100%;box-sizing:border-box;padding:10px;border:1px solid #abc5b8;border-radius:8px;font:inherit}button,a.btn{background:#176757;color:white;padding:11px;border:0;border-radius:8px;display:inline-block;margin-top:15px;text-decoration:none;font:inherit}button:disabled{opacity:.5}.checks{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));list-style:none;padding:0;gap:8px}.checks li{padding:6px 12px;background:#f4f7f5;border-radius:8px}.ok{color:#176757}.bad,.error{color:#b32929}.hint{background:#f6f2e9;padding:14px;border-radius:8px}code{direction:ltr;unicode-bidi:embed}small{color:#526961}.two{display:grid;grid-template-columns:1fr 1fr;gap:16px}@media(max-width:650px){main{padding:16px}.two{grid-template-columns:1fr}}</style>
<main><h1>نصب سامانه مغز دوم</h1>
<?php if($done):?>
<h2>نصب و ایجاد مدیر کل انجام شد.</h2><p>پس از ورود با رمز موقت، رمز جدید خود را انتخاب کنید. فایل نصب را از پوشه public حذف کنید.</p>
<a class="btn" href="/login?method=password">ورود مدیر کل</a>
<?php if($demoSite):?><h2>دموی ترنم بهشت آماده است</h2><p>تمام حساب‌های نمونه با رمز دمو که در همین فرم انتخاب کردید قابل ورود هستند. داده یا پرداخت واقعی ایجاد نشده است.</p><a class="btn" href="/sites/<?=h($demoSite)?>">مشاهده سایت مرکز</a> <a class="btn" href="/sites/<?=h($demoSite)?>/account">حساب مراجعه‌کننده</a>
<ul><li>مدیر: <code>09120000000</code></li><li>مشاوران: <code>09120000001 – 09120000004</code></li><li>منشی: <code>09120000005</code></li><li>مراجعه‌کنندگان: <code>09120000006</code> و <code>09120000007</code></li></ul>
<?php endif; ?>
<?php else:?>
<p>نصب تازه روی یک دیتابیس مستقل و کاملاً خالی. این فرم هیچ جدولی را پاک نمی‌کند.</p>
<h2>بررسی پیش‌نیازها</h2><ul class="checks"><?php foreach($checks as $label=>$ok):?><li class="<?=$ok?'ok':'bad'?>"><?=h($label)?>: <?=$ok?'آماده':'نیازمند بررسی'?></li><?php endforeach?></ul>
<?php if(!$keyReady):?><p class="hint">در پوشه اصلی برنامه (یک سطح بالاتر از پوشه public)، فایل <code>INSTALL-KEY.txt</code> را با یک مقدار تصادفی خصوصی ۳۲ نویسه یا بیشتر ایجاد کنید؛ سپس این صفحه را تازه‌سازی کنید.</p><?php endif;?>
<?php if($missing):?><p class="error">پوشه‌های غیرقابل نوشتن: <?=h(implode('، ',$missing))?></p><?php endif;?>
<?php if($err):?><p role="alert" class="error"><?=h($err)?></p><?php endif;?>
<form method="post" autocomplete="off">
<h2>اتصال امن و دیتابیس جدید</h2>
<label>کلید نصب خصوصی<input name="install_key" type="password" required></label>
<label>نشانی HTTPS سامانه<input name="app_url" value="https://markaz.mind2.ir" required dir="ltr" type="url"></label>
<div class="two"><label>میزبان MySQL<input name="db_host" value="localhost" required dir="ltr"></label><label>نام کامل دیتابیس<input name="db" required dir="ltr"></label></div>
<div class="two"><label>نام کامل کاربر دیتابیس<input name="db_user" required dir="ltr"></label><label>رمز دیتابیس<input name="db_pass" type="password" required></label></div>
<h2>مدیر کل</h2>
<label>نام مدیر کل<input name="admin_name" required value="مدیر کل" maxlength="100"></label>
<label>شماره موبایل مدیر کل<input name="phone" required dir="ltr" inputmode="tel" minlength="11" maxlength="11"></label>
<label>رمز موقت مدیر کل (حداقل ۸ نویسه، تغییر اجباری بعد از ورود)<input name="password" type="password" minlength="8" maxlength="72" required></label>
<h2>داده نمایشی ترنم بهشت</h2>
<label><input name="with_demo" type="checkbox" value="1" checked> ساخت مرکز نمونه، ۸ حساب، ۴ حوزه مشاوره، ۸ نوبت، ۲ آزمون و ۱۴ سند برگه‌ساز</label>
<label>رمز مشترک حساب‌های نمایشی (۱۲ نویسه یا بیشتر، متفاوت با رمز مدیر؛ اگر گزینه دمو خاموش است خالی بگذارید)<input name="demo_password" type="password" minlength="12" maxlength="72"></label>
<small>داده‌های نمونه از پیامک، تماس و پرداخت واقعی جدا هستند.</small><br>
<button type="submit" <?=in_array(false,$checks,true)?'disabled':''?>>نصب و ایجاد داده‌ها</button>
</form>
<?php endif?>
</main></html>
