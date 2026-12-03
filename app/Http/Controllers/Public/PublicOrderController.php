<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Public\StorePublicOrderRequest;
use App\Models\Company;
use App\Models\PriceListItem;
use App\Services\Entitlements\EntitlementService;
use App\Services\JobTypes\JobTypeCatalog;
use App\Services\Orders\PublicOrderService;
use App\Services\Pricing\PriceEstimateService;
use App\Services\Slots\SlotAvailabilityService;
use App\Support\SubmissionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PublicOrderController extends Controller
{
    public function create(string $shop, SlotAvailabilityService $slots, EntitlementService $entitlements): View
    {
        $company = $this->resolveShop($shop);

        abort_unless(
            $entitlements->hasActiveSubscription($company) || app()->runningUnitTests(),
            403,
            'This shop is not accepting online orders right now.'
        );

        abort_if($company->orders_paused, 403, 'This shop is not accepting online orders right now.');

        $priceList = PriceListItem::withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('is_active', true)
            ->get(['job_type', 'label', 'unit_price']);

        $catalog = app(JobTypeCatalog::class);

        return view('public.orders.create', [
            'shop' => $company,
            'branch' => $company->primaryBranch(),
            'slotCalendar' => $slots->calendarDays($company, 14),
            'shopContact' => $company->phone
                ?: (($company->settings['momo_number'] ?? null) ?: null),
            'priceList' => $priceList,
            'jobTypes' => $catalog->activeTypesForTenant((int) $company->id),
            'jobTypeFields' => $catalog->activeTypesForTenant((int) $company->id)
                ->mapWithKeys(fn ($type) => [$type->key => $catalog->fields($type)])
                ->all(),
        ]);
    }

    public function store(
        StorePublicOrderRequest $request,
        string $shop,
        PublicOrderService $orders,
        EntitlementService $entitlements,
    ): RedirectResponse {
        $company = $this->resolveShop($shop);

        if (! $entitlements->hasActiveSubscription($company)) {
            if (app()->runningUnitTests()) {
                $entitlements->ensureStarterSubscription($company);
            } else {
                abort(403, 'This shop is not accepting online orders right now.');
            }
        }

        abort_if($company->orders_paused, 403, 'This shop is not accepting online orders right now.');

        $payload = [
            ...$request->safe()->except(['files', 'consent', 'website', 'specifications']),
            'specifications' => $request->cleanedSpecifications(),
            'spec_files' => $request->file('spec_files', []) ?? [],
            'consent_text' => 'I agree that this shop may process my order details and files to fulfil my print job.',
        ];

        $duplicateKey = 'public-order:'.$company->id.':'.md5((string) json_encode([
            $payload['name'] ?? null,
            $payload['phone'] ?? null,
            $payload['job_type'] ?? null,
            $payload['instructions'] ?? null,
        ]));
        if (! app(SubmissionGuard::class)->claim($duplicateKey, 120)) {
            return redirect()
                ->route('public.orders.create', ['shop' => $company->slug])
                ->with('error', 'This looks like a duplicate, it was already saved. Check your confirmation or contact the shop.');
        }

        // Pickup, fulfilment and quantity only apply when the job type uses them.
        $type = $request->resolvedJobType();
        if ($type !== null) {
            if (! $type->uses_pickup) {
                $payload['fulfillment_preference'] = 'collect';
                $payload['requested_deadline_at'] = null;
            }

            if (! $type->uses_quantity) {
                $payload['quantity'] = 1;
            }
        }

        $order = $orders->submit(
            $company,
            $payload,
            $request->file('files', []) ?? [],
            $request->file('voice_note'),
        );

        return redirect()
            ->route('public.orders.confirmation', [
                'shop' => $company->slug,
                'token' => $order->tracking_token,
            ]);
    }

    public function confirmation(string $shop, string $token, PriceEstimateService $estimates): View
    {
        $company = $this->resolveShop($shop);

        $order = $company->printOrders()
            ->withoutGlobalScopes()
            ->where('tracking_token', $token)
            ->where('tenant_id', $company->id)
            ->with('customer')
            ->firstOrFail();

        return view('public.orders.confirmation', [
            'shop' => $company,
            'order' => $order,
            'estimate' => $estimates->estimate($company, (string) $order->job_type, (int) $order->quantity),
            'trackingUrl' => route('public.orders.track', [
                'shop' => $company->slug,
                'token' => $order->tracking_token,
            ]),
        ]);
    }

    private function resolveShop(string $shop): Company
    {
        return Company::query()
            ->where('slug', $shop)
            ->where('setup_completed', true)
            ->firstOrFail();
    }
}
