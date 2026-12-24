<?php
namespace App\Services\Mind2;

use App\Models\Centre;
use App\Models\CentreSite;
use App\Models\User;

final class CentreSiteAccess
{
    public function manage(User $user, Centre $centre): bool {
        if (!$user->isActive() || !$centre->is_active ) return false;
        if(data_get($user->metadata,'demo_account') && (!$centre->is_demo || $user->centre_id!=$centre->id || !CentreSite::publiclyVisible()->where('centre_id',$centre->id)->exists()))return false;
        // Reuse the current role selected by ApplyActiveRole; never accept a browser-asserted role.
        return $user->isSuperAdmin() || ((int)$user->centre_id === (int)$centre->id
            && $user->role === 'manager');
    }
    public function belongs(User $user,CentreSite $site): bool {
        if (!$user->isActive() || !$site->centre->is_active) return false;
        if (($user->metadata['demo_account']??false) && (int)$user->centre_id !== (int)$site->centre_id) return false;
        return $user->roleAssignments()->where('centre_id',$site->centre_id)
            ->whereHas('role',fn($q)=>$q->where('is_active',true))->exists()
            || $user->client()->where('centre_id',$site->centre_id)->exists();
    }
}
