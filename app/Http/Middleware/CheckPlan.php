<?php

namespace App\Http\Middleware;

use App\Services\Entitlements\EntitlementService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPlan
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $tier = 'growth'): Response
    {
        $user = $request->user();
        $company = $user?->company;

        if ($user === null || $company === null) {
            abort(403, 'Shop context required.');
        }

        if (! $this->entitlements->hasActiveSubscription($company)) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'An active Relata subscription is required.',
                    'upgrade_url' => route('billing.index'),
                ], 403);
            }

            return redirect()
                ->route('billing.index')
                ->with('error', 'Complete payment to activate your Relata subscription.');
        }

        if ($tier === 'growth' && ! $this->entitlements->hasGrowth($company)) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'This feature requires Growth.',
                    'upgrade_url' => route('billing.index'),
                ], 403);
            }

            return redirect()
                ->route('billing.index')
                ->with('error', 'Upgrade to Growth to unlock this feature.');
        }

        return $next($request);
    }
}
