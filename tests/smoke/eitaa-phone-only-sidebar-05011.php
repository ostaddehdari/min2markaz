<?php

declare(strict_types=1);
require __DIR__.'/../../app/Services/Messengers/EitaaGateway.php';
require __DIR__.'/../../app/Support/SidebarNavigation.php';

use App\Services\Messengers\EitaaGateway;
use App\Support\SidebarNavigation;
use Ostaddehdari\EitaaClient\Transport\BinaryTransport;
use Ostaddehdari\EitaaClient\Protocol\SendCodeCodec;

$count = 0;
function checkSame(mixed $expected, mixed $actual, string $label): void {
    global $count;
    if ($expected !== $actual) throw new RuntimeException('FAIL '.$label);
    ++$count;
    echo "PASS $label\n";
}
$transport = new class implements BinaryTransport {
    public string $request = '';
    public function post(string $body): string {
        $this->request = $body;
        return hex2bin('0225005e00000000a2bb00c0050000000e73796e7468657469632d6861736800');
    }
};
$gateway = new EitaaGateway();
$phone = '+989000000000';
$webId = 'abcdefgh012ij3k__web';
// The default public web identity from eitaa-notifications 0.3.2 Connection.php.
$expectedId = 1025907;
$expectedHash = '452b0359b988148995f22ff0f4229750';
$challenge = $gateway->client($gateway->defaultCredentials(), $transport)->requestCode($phone, $webId);
checkSame((new SendCodeCodec())->encode($phone,$expectedId,$expectedHash,$webId),$transport->request,'default identity used in real request encoder');
checkSame($phone,$challenge->phone,'phone-only challenge');
checkSame(5,$challenge->codeLength,'verification code length from provider');
checkSame('synthetic-hash',$gateway->challenge($gateway->packChallenge($challenge))->phoneCodeHash,'pending challenge restored');
// Already connected accounts and in-flight challenges keep their stored credentials.
$old = ['api_id'=>12345,'api_hash'=>str_repeat('a',32)];
$gateway->client($old,$transport)->requestCode($phone,$webId);
checkSame((new SendCodeCodec())->encode($phone,12345,str_repeat('a',32),$webId),$transport->request,'existing custom identity remains usable');
$view = file_get_contents(__DIR__.'/../../resources/views/messengers/index.blade.php');
$controller = file_get_contents(__DIR__.'/../../app/Http/Controllers/MessengerAccountController.php');
checkSame(false,str_contains($view,'name="api_id"')||str_contains($view,'name="api_hash"'),'API fields removed from shared view');
checkSame(true,str_contains($controller,"only(['phone','confirm_owner'])")&&str_contains($controller,'$creds=$gateway->defaultCredentials();'),'controller uses server defaults, not form values');
checkSame(false,str_contains($controller,"'api_id'=>'required")||str_contains($controller,"'api_hash'=>'required"),'no required API identity form validation');
$menus = require __DIR__.'/../../config/panels.php';
$base = array_merge($menus['menus']['common'],$menus['menus']['manager'],[
    ['section'=>'اتصالات مرکز'], ['slug'=>'auth-sms','label'=>'duplicate'],
    ['slug'=>'centre-messengers','label'=>'duplicate'], ['slug'=>'integrations','label'=>'duplicate'],
    ['section'=>'دسترسی‌های مجاز'], ['slug'=>'users','label'=>'duplicate'],
    ['slug'=>'audit-logs','label'=>'لاگ‌ها'],
]);
$manager = SidebarNavigation::arrange($base,'manager',true);
checkSame(['اتصالات مرکز','auth-sms','centre-messengers','integrations'],array_map(fn($x)=>$x['slug']??$x['section'],array_slice($manager,-4)),'centre integrations at bottom in canonical order');
$slugs = array_values(array_filter(array_column($manager,'slug')));
checkSame(count($slugs),count(array_unique($slugs)),'no duplicate slugs');
checkSame(1,count(array_filter($manager,fn($x)=>($x['section']??null)==='اتصالات مرکز')),'single centre integration heading');
checkSame(false,in_array('auth-sms',array_column(SidebarNavigation::arrange($base,'manager',false),'slug'),true),'no SMS menu without centre integration permission');
checkSame(false,in_array('integrations',array_column(SidebarNavigation::arrange($base,'manager',false),'slug'),true),'no integration menu without permission');
checkSame(false,in_array('centre-messengers',array_column(SidebarNavigation::arrange($base,'secretary',true),'slug'),true),'no messenger management for secretary');
$admin = SidebarNavigation::arrange(array_merge($menus['menus']['common'],$menus['menus']['super_admin']),'super_admin',false);
checkSame(['اتصالات سامانه','global-messengers'],array_map(fn($x)=>$x['slug']??$x['section'],array_slice($admin,-2)),'global messenger grouped separately');
checkSame(false,in_array('sms-centres',array_column($admin,'slug'),true),'duplicate admin redirect removed from sidebar');
checkSame(true,in_array('centres',array_column($admin,'slug'),true),'centre management and SMS access retained');
checkSame(true,in_array('appointments',array_column($manager,'slug'),true),'unrelated operational menu preserved');
echo "PASS $count assertions\n";
