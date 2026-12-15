<?php
namespace App\Voip;

use App\Models\Centre;
use Illuminate\Http\Request;

final class VoipAuthorizer
{
    public static function manage(Request $request, Centre $centre): void
    {
        $user = $request->user();
        abort_unless($user && $user->hasPermission('integrations.manage') &&
            ($user->isSuperAdmin() || (int)$user->centre_id === (int)$centre->id),403);
    }
}
