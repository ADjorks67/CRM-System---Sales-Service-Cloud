<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Baseline browser-security headers for every web response, plus a
     * report-only Content-Security-Policy so violations can be collected
     * before enforcement is turned on.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // Microphone stays same-origin for voice-note style features; camera,
        // geolocation and payment APIs are disabled.
        $response->headers->set('Permissions-Policy', 'camera=(), geolocation=(), payment=(), microphone=(self)');

        if ($request->secure() && app()->isProduction()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $response->headers->set(
            'Content-Security-Policy-Report-Only',
            $this->contentSecurityPolicy($request)
        );

        // Token-private customer pages (tracking, proof and file downloads,
        // payment claims) must never be cached or indexed.
        $routeName = $request->route()?->getName();
        if (is_string($routeName) && str_starts_with($routeName, 'public.orders.')) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }

    private function contentSecurityPolicy(Request $request): string
    {
        $reportUri = route('csp.report');

        return implode('; ', [
            "default-src 'self'",
            // Inline scripts and styles are used across Blade pages; tighten
            // once report-only data shows what can move to nonces/hashes.
            "script-src 'self' 'unsafe-inline'",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "font-src 'self' https://fonts.gstatic.com",
            "img-src 'self' data: blob:",
            "connect-src 'self'",
            // Proof/file previews are embedded in same-origin iframes.
            "frame-src 'self'",
            "frame-ancestors 'none'",
            "form-action 'self' https:",
            "base-uri 'self'",
            "object-src 'none'",
            'upgrade-insecure-requests',
            "report-uri {$reportUri}",
        ]);
    }
}
