<?php
namespace App\Services\Mind2;
use InvalidArgumentException;

class DomainChallenge
{
    public function normalize(string $input): string {
        $domain=strtolower(rtrim(trim($input),'.'));
        if (strlen($domain)>253 || !str_contains($domain,'.') || filter_var($domain,FILTER_VALIDATE_IP)
            || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,62}$/D',$domain)
            || str_ends_with($domain,'-') || str_ends_with($domain,'.local') || str_ends_with($domain,'.localhost'))
            throw new InvalidArgumentException('Invalid destination hostname');
        return $domain;
    }
    public function randomSecret(): string { return bin2hex(random_bytes(32)); }
    public function digest(string $value): string { return hash('sha256',$value); }
    public function recordName(string $domain): string { return '_mind2-site.'.$this->normalize($domain); }
    /** DNS TXT only; no user-supplied HTTP target or redirect is fetched. */
    public function txtRecords(string $domain): array {
        $records=@dns_get_record($this->recordName($domain),DNS_TXT);
        return array_values(array_filter(array_map(fn($record)=>$record['txt']??null,$records?:[]),'is_string'));
    }
    public function matches(string $domain,string $digest): bool {
        foreach($this->txtRecords($domain) as $txt) {
            if (str_starts_with($txt,'mind2-site=') && hash_equals($digest,$this->digest(substr($txt,11)))) return true;
        }
        return false;
    }
}
