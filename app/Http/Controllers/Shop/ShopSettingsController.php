<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\BlockedPhone;
use App\Services\Entitlements\EntitlementService;
use App\Services\JobTypes\JobTypeCatalog;
use App\Services\Messaging\ControlledEmailService;
use App\Services\Receipts\ReceiptLogoService;
use App\Support\BrandColour;
use App\Support\OpeningHours;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class ShopSettingsController extends Controller
{
    public function edit(ReceiptLogoService $logos, EntitlementService $entitlements): View
    {
        $company = auth()->user()->company;
        $settings = $company->settings ?? [];
        $hours = OpeningHours::forForm($settings);

        return view('shop.settings', [
            'company' => $company,
            'settings' => $settings,
            'hasGrowth' => $entitlements->hasGrowth($company),
            'logoDataUri' => $logos->dataUri($company),
            'brandColor' => BrandColour::normalize($settings['receipt_brand_color'] ?? null),
            'brandSwatches' => [
                '#16181A', '#1B4332', '#2D6A4F', '#40916C', '#1D4ED8',
                '#1E40AF', '#6D28D9', '#7C3AED', '#9D174D', '#BE185D',
                '#7F1D1D', '#B45309',
            ],
            'openingHoursSchedule' => old('opening_hours_schedule', $hours['schedule']),
            'openingHourDays' => OpeningHours::dayLabels(),
            'blockedPhones' => BlockedPhone::query()->latest()->get(),
            'jobTypes' => app(JobTypeCatalog::class)
                ->typesForTenant((int) $company->id)
                ->pluck('name', 'key'),
            'jobTypeList' => app(JobTypeCatalog::class)
                ->typesForTenant((int) $company->id),
            'orderUrl' => $company->slug
                ? route('public.orders.create', $company->slug)
                : null,
        ]);
    }

    public function update(Request $request, EntitlementService $entitlements): RedirectResponse
    {
        $company = auth()->user()->company;
        $hasGrowth = $entitlements->hasGrowth($company);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'orders_paused' => ['sometimes', 'boolean'],
            'momo_network' => ['nullable', 'string', 'max:40'],
            'momo_number' => ['nullable', 'string', 'max:40'],
            'momo_account_name' => ['nullable', 'string', 'max:120'],
            'bank_details' => ['nullable', 'string', 'max:2000'],
            'paystack_payment_link' => ['nullable', 'url', 'max:500'],
            'paystack_payment_label' => ['nullable', 'string', 'max:120'],
            'accept_cash' => ['sometimes', 'boolean'],
            'accept_momo' => ['sometimes', 'boolean'],
            'accept_bank' => ['sometimes', 'boolean'],
            'accept_paystack_link' => ['sometimes', 'boolean'],
            'deposit_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'deposit_rules' => ['nullable', 'array'],
            'deposit_rules.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'email_notifications_enabled' => ['sometimes', 'boolean'],
            'daily_summary_enabled' => ['sometimes', 'boolean'],
            'daily_summary_recipient' => ['nullable', 'email', 'max:255'],
            'send_test_email' => ['sometimes', 'boolean'],
            'test_email' => ['nullable', 'email', 'max:255'],
            'opening_hours_schedule' => ['nullable', 'array'],
            'opening_hours_schedule.*' => ['nullable', 'array'],
            'opening_hours_schedule.*.open' => ['nullable'],
            'opening_hours_schedule.*.opens_at' => ['nullable', 'date_format:H:i'],
            'opening_hours_schedule.*.closes_at' => ['nullable', 'date_format:H:i'],
            'block_phone' => ['nullable', 'string', 'max:40'],
            'whatsapp_template' => ['nullable', 'string', 'max:1000'],
            'require_proof_approval_before_production' => ['sometimes', 'boolean'],
            'receipt_brand_color' => ['nullable', 'string', 'regex:/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
        ]);

        $brandColor = trim((string) ($data['receipt_brand_color'] ?? ''));
        if ($brandColor !== '' && ! BrandColour::passesOnWhiteText($brandColor)) {
            throw ValidationException::withMessages([
                'receipt_brand_color' => 'This colour is too light for white text on receipts. Try '.BrandColour::suggestionForWhiteText($brandColor).' or a darker shade.',
            ]);
        }

        $hours = OpeningHours::fromRequest($request->all());

        $settings = $company->settings ?? [];
        $settings['momo_network'] = $data['momo_network'] ?? null;
        $settings['momo_number'] = $data['momo_number'] ?? null;
        $settings['momo_account_name'] = $data['momo_account_name'] ?? null;
        if ($hasGrowth) {
            // Starter shops never see these fields; posted values are ignored
            // and any previously saved bank/link details are preserved.
            $settings['bank_details'] = $data['bank_details'] ?? null;
            $settings['paystack_payment_link'] = $data['paystack_payment_link'] ?? null;
            $settings['paystack_payment_label'] = $data['paystack_payment_label'] ?? 'Pay online';
        }
        $settings['payment_methods'] = [
            'cash' => $request->boolean('accept_cash', true),
            'mobile_money' => $request->boolean('accept_momo', true),
            'bank_transfer' => $hasGrowth
                ? $request->boolean('accept_bank', false)
                : ($settings['payment_methods']['bank_transfer'] ?? false),
            'paystack_link' => $hasGrowth
                ? $request->boolean('accept_paystack_link', false)
                : ($settings['payment_methods']['paystack_link'] ?? false),
        ];
        $settings['deposit_percent'] = $data['deposit_percent'] ?? null;
        $settings['deposit_rules'] = collect($data['deposit_rules'] ?? [])
            ->map(fn ($v) => $v === null || $v === '' ? null : (float) $v)
            ->filter(fn ($v) => $v !== null)
            ->all();
        $settings['opening_hours_schedule'] = $hours['schedule'];
        // opening_hours_notes is kept for legacy data but no longer collected or used;
        // the readable summary is always built from the hours table.
        $settings['opening_hours'] = $hours['summary'];
        $settings['receipt_brand_color'] = $brandColor !== '' ? BrandColour::normalize($brandColor) : BrandColour::DEFAULT;
        $settings['require_proof_approval_before_production'] = $request->boolean('require_proof_approval_before_production');
        $settings['slot_length_minutes'] = $settings['slot_length_minutes'] ?? 30;
        $settings['slot_lead_time_hours'] = $settings['slot_lead_time_hours'] ?? 2;
        $settings['slot_max_orders'] = $settings['slot_max_orders'] ?? 3;
        $settings['open_sundays'] = (bool) ($hours['schedule']['sunday']['open'] ?? false);

        if ($hasGrowth) {
            $settings['email_notifications_enabled'] = $request->boolean('email_notifications_enabled');
            $settings['whatsapp_template'] = $data['whatsapp_template'] ?? null;
            $settings['daily_summary_enabled'] = $request->boolean('daily_summary_enabled');
            $settings['daily_summary_recipient'] = $data['daily_summary_recipient'] ?? null;
        } else {
            // Starter: Growth-only messaging settings are never persisted.
            $settings['email_notifications_enabled'] = false;
            $settings['daily_summary_enabled'] = false;
        }

        $openHours = collect($hours['schedule'])
            ->filter(fn (array $row) => $row['open'])
            ->map(fn (array $row) => (int) substr((string) $row['opens_at'], 0, 2));
        $closeHours = collect($hours['schedule'])
            ->filter(fn (array $row) => $row['open'])
            ->map(fn (array $row) => (int) substr((string) $row['closes_at'], 0, 2));

        if ($openHours->isNotEmpty()) {
            $settings['open_hour'] = $openHours->min();
            $settings['close_hour'] = max($openHours->min() + 1, $closeHours->max());
        }

        $company->fill([
            'name' => $data['name'],
            'phone' => $data['phone'] ?? $company->phone,
            'orders_paused' => $request->boolean('orders_paused'),
            'settings' => $settings,
        ])->save();

        if (! blank($data['block_phone'] ?? null)) {
            BlockedPhone::query()->firstOrCreate([
                'tenant_id' => $company->id,
                'phone_normalized' => Phone::normalizeGhana($data['block_phone']),
            ], [
                'reason' => 'Blocked by shop owner',
            ]);
        }

        $message = 'Shop settings saved.';
        if ($hasGrowth && $request->boolean('send_test_email')) {
            $to = $data['test_email'] ?? $request->user()?->email;
            try {
                app(ControlledEmailService::class)->sendTest($company->fresh(), (string) $to);
                $message .= ' Test email sent to '.$to.'.';
            } catch (Throwable $e) {
                return back()->with('error', 'Settings saved, but test email failed: '.$e->getMessage());
            }
        }

        return back()->with('success', $message);
    }
}
