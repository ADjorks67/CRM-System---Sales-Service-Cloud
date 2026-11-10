<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureShopOwner
{
    /**
     * Billing and shop settings are owner-only. Never trust client-supplied role names.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isShopOwner()) {
            abort(403, 'Only the shop owner can change company or subscription settings.');
        }

        return $next($request);
    }
}
