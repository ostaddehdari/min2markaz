<?php
namespace App\Support;
use App\Models\User;
use App\Models\Client;
use Illuminate\Support\Facades\DB;
final class CounselorPrivacy
{
    public static function isCounselor(User $user): bool { return ($user->assignedRole?->slug ?? $user->role) === 'counselor'; }
    public static function name(?User $user): string { return trim(($user?->first_name ?? '').' '.($user?->last_name ?? '')) ?: 'مراجع'; }
    public static function fields(Client $client, User $actor)
    {
        $permissions = DB::table('client_profile_field_permissions')->where('centre_id',$client->centre_id)->where('role','counselor')->pluck('can_view','profile_field_id');
        $values = $client->user->profileValues()->pluck('value','profile_field_id');
        return ProfileForm::fields('client')->filter(function ($field) use ($permissions) {
            // Contact and identity fields remain private even if an old field rule grants them.
            $identity = preg_match('/phone|mobile|contact|national|identity|passport|telephone|tel$|email|تلفن|تماس|موبایل|همراه|کد\s*ملی|ایمیل|پست\s*الکترونیک|شناسنامه|پاسپورت/iu', $field->key.' '.$field->label);
            return ! $identity && ! in_array($field->field_type,['tel','email'],true)
                && ! ($field->settings['sensitive'] ?? false)
                && (bool) ($permissions[$field->id] ?? true);
        })->map(function ($field) use ($values) {
            $raw=$values[$field->id] ?? null;
            $options=ProfileOptions::normalized($field->options);
            if (in_array($field->field_type,['multi_select','checkbox_group'],true)) {
                $value=collect(json_decode($raw ?? '[]',true) ?: [])->map(fn($v)=>collect($options)->firstWhere('value',$v)['label'] ?? $v)->join('، ');
            } elseif (in_array($field->field_type,['select','radio'],true)) $value=collect($options)->firstWhere('value',$raw)['label'] ?? $raw;
            elseif ($field->field_type==='boolean') $value=$raw==='1'?'بله':'خیر';
            else $value=$raw;
            return ['label'=>$field->label,'type'=>$field->field_type,'value'=>$value];
        })->values();
    }
}
