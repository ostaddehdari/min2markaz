<?php
/** Isolated regression using actual service; not Laravel integration. */
namespace Illuminate\Support\Facades {
    class Cache {
        public static array $data=[];
        public static bool $fail=false;
        public static function put($key,$value,$ttl){if(self::$fail)throw new \RuntimeException('cache unavailable');self::$data[$key]=[$value,$ttl];}
        public static function get($key){if(self::$fail)throw new \RuntimeException('cache unavailable');return self::$data[$key][0]??null;}
    }
}
namespace {
    use App\Services\AuthOtpDiagnostics as Diagnostic;
    use Illuminate\Support\Facades\Cache;
    function config($key){return 'test-secret-not-production';}
    function now(){return new class {function toIso8601String(){return '2026-12-06T00:00:00+00:00';}};}
    function ok($condition,$name){if(!$condition)throw new \RuntimeException($name);echo "PASS $name\n";}
    require __DIR__.'/../app/Support/PhoneNormalizer.php';
    require __DIR__.'/../app/Services/AuthOtpDiagnostics.php';
    Diagnostic::record('09123456789','centre_not_ready','policy','abc123abc123');
    $entry=Diagnostic::latest('+۹۸۹۱۲۳۴۵۶۷۸۹');
    ok($entry['reference']==='abc123abc123' && $entry['reason']==='centre_not_ready','canonical lookup');
    ok(Diagnostic::latest('09111111111')===null,'number isolation');
    ok(!str_contains(json_encode(Cache::$data),'09123456789'),'no raw phone in cache');
    ok(array_values(Cache::$data)[0][1]===86400,'24-hour TTL');
    Diagnostic::record('invalid','invalid_phone','identity','x');
    ok(count(Cache::$data)===1,'invalid phone ignored');
    Diagnostic::record('09123456789','send_exception','provider_send','abc123abc124',new \RuntimeException('sensitive provider token 123456'));
    ok(!str_contains(json_encode(Cache::$data),'sensitive provider token'),'exception message excluded');
    ok(Diagnostic::latest('09123456789')['exception_type']===\RuntimeException::class,'exception type retained');
    Diagnostic::record('09123456789','sent','session_save',null);
    ok(Diagnostic::latest('09123456789')['reason']==='sent','successful send replaces prior failure');
    Cache::$fail=true;Diagnostic::record('09123456789','sent','session_save',null);
    ok(Diagnostic::latest('09123456789')===null,'cache failure does not interrupt flow');
}
