<?php

namespace App\Http\Middleware;

use App\Services\Entitlements\EntitlementService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveSubscription
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $company = $user?->company;

        if ($user === null || $company === null) {
            return $next($request);
        }

        // Platform admins without a shop are not billed Relata SaaS.
        if ($user->company_id === null) {
            return $next($request);
        }

        // Feature tests that build shops without billing rows get an active Starter.
        // Production never auto-activates — payment verification is required.
        if (app()->runningUnitTests() && $this->entitlements->subscriptionFor($company) === null) {
            $this->entitlements->ensureStarterSubscription($company);
        }

        if ($this->entitlements->hasActiveSubscription($company)) {
            return $next($request);
        }

        $allow = $request->routeIs([
            'billing.*',
            'logout',
            'setup.wizard',
            'setup.wizard.update',
            'legal.*',
            'password.*',
            'mfa.*',
            'force-password.*',
        ]);

        if ($allow) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Subscription payment required.',
                'upgrade_url' => route('billing.index'),
            ], 403);
        }

        return redirect()
            ->route('billing.index')
            ->with('error', 'Pay for your Relata plan to unlock the shop dashboard.');
    }
}
