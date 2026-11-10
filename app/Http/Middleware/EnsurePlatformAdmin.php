<?php

namespace App\Http\Middleware;

use App\Enums\RoleSlug;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Platform admins are system administrators without a shop company_id.
        if ($user === null || $user->company_id !== null || ! $user->hasRole(RoleSlug::SystemAdministrator)) {
            abort(403);
        }

        return $next($request);
    }
}
