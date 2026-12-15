<?php
namespace App\Voip;

final class PhoneNumbers
{
    public static function variants(string $input): array
    {
        $input = str_replace(['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹','٠','١','٢','٣','٤','٥','٦','٧','٨','٩'], ['0','1','2','3','4','5','6','7','8','9','0','1','2','3','4','5','6','7','8','9'], $input);
        $digits = preg_replace('/\D+/', '', $input);
        if (!$digits) return [];
        if (str_starts_with($digits, '00')) $digits = substr($digits, 2);
        if (str_starts_with($digits, '98')) $local = '0'.substr($digits, 2);
        elseif (str_starts_with($digits, '0')) $local = $digits;
        else $local = '0'.$digits;
        if (!preg_match('/^0\d{9,11}$/', $local)) return [];
        $country = '98'.substr($local, 1);
        return array_values(array_unique([$local, $country, '+'.$country, '00'.$country]));
    }
}
