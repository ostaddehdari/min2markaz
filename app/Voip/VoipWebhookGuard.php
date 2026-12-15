<?php
namespace App\Voip;

use Illuminate\Http\Request;

/** No token in the URL. Restrict source IPs (including CIDR) BEFORE performing any action. */
final class VoipWebhookGuard
{
    public static function ipAllowed(string $source, ?string $list): bool
    {
        if (!filter_var($source, FILTER_VALIDATE_IP) || !is_string($list) || trim($list)==='') return false;
        $entries=preg_split('/[\s,;]+/', trim($list));
        foreach ($entries as $entry) {
            if ($entry==='') continue;
            [$ip,$mask] = array_pad(explode('/',$entry,2),2,null);
            $binary=inet_pton($ip);
            $from=inet_pton($source);
            if ($binary===false || $from===false || strlen($binary)!==strlen($from)) continue;
            $bits=$mask===null ? strlen($binary)*8 : (ctype_digit($mask) ? (int)$mask : -1);
            if ($bits<0 || $bits>strlen($binary)*8) continue;
            $full=intdiv($bits,8); $partial=$bits%8;
            if (substr($binary,0,$full)!==substr($from,0,$full)) continue;
            if (!$partial || ((ord($binary[$full]) ^ ord($from[$full])) & (0xff << (8-$partial)))===0) return true;
        }
        return false;
    }
    public static function allows(Request $request, object $line): bool
    {
        return (bool)$line->enabled && self::ipAllowed((string)$request->ip(),$line->allowed_ips);
    }
    public static function validList(string $list): bool
    {
        if (trim($list)==='') return false;
        foreach (preg_split('/[\s,;]+/',trim($list)) as $entry) {
            if (!$entry) continue;
            [$ip,$mask]=array_pad(explode('/',$entry,2),2,null);
            if (!filter_var($ip,FILTER_VALIDATE_IP)) return false;
            if ($mask!==null && (!ctype_digit($mask) || (int)$mask===0 || (int)$mask>(str_contains($ip,':')?128:32))) return false;
        }
        return true;
    }
}
