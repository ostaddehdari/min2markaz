<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Check persistent super-admin authority, not the session's centre-scoped role.
 * Never grant deployment privileges to impersonated accounts or ordinary managers.
 */
class AuthorizeDeployment
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && ! $request->session()->has('impersonator_id'), 403);

        // ApplyActiveRole can temporarily present the underlying super-admin as a manager.
        // Fetch the stored identity, rather than trusting request-time role attributes.
        $original = User::query()->whereKey($user->getKey())->first();
        abort_unless($original && $original->isActive(), 403);
        $hasGlobalAssignment = $original->roleAssignments()
            ->whereHas('role', fn ($query) => $query->where('slug', 'super_admin')->where('is_active', true))
            ->whereNull('centre_id')
            ->exists();
        $isStoredSuperAdmin = $original->role === 'super_admin'
            && $original->assignedRole?->slug === 'super_admin';
        abort_unless($hasGlobalAssignment || $isStoredSuperAdmin, 403);

        return $next($request);
    }
}
