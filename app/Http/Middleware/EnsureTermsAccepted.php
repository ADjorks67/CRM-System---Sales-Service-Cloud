<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTermsAccepted
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->company_id === null) {
            return $next($request);
        }

        if ($user->accepted_terms_version === config('relata.legal.terms.version')) {
            return $next($request);
        }

        if ($request->routeIs(
            'terms.accept',
            'terms.accept.store',
            'logout',
            'legal.privacy',
            'legal.terms',
            'legal.data-requests',
            'verification.notice',
            'verification.verify',
            'verification.verify.link',
            'verification.send',
            'password.force',
            'password.force.store',
        )) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Please accept the current Terms and Privacy Policy before continuing.',
            ], 403);
        }

        return redirect()->route('terms.accept');
    }
}
