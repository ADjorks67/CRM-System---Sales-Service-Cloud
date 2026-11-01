<?php

use App\Contracts\PaymentGateway;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordingStatus;
use App\Models\Company;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Payments\ManualPaymentGateway;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

test('manual payment gateway records cash payment for the active tenant', function (): void {
    $shop = Company::factory()->create();
    $user = User::factory()->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => 100,
        'amount_paid' => 0,
        'currency' => 'GHS',
    ]);

    $payment = app(TenantContext::class)->runAs($shop->id, function () use ($order, $user) {
        /** @var ManualPaymentGateway $gateway */
        $gateway = app(PaymentGateway::class);

        return $gateway->recordPayment($order, [
            'amount' => 40,
            'method' => PaymentMethod::Cash->value,
            'reference' => 'RCPT-1',
        ], $user);
    });

    expect($payment->gateway)->toBe('manual')
        ->and($payment->recording_status)->toBe(PaymentRecordingStatus::Recorded)
        ->and((float) $payment->amount)->toBe(40.0);

    $order->refresh();
    expect((float) $order->amount_paid)->toBe(40.0)
        ->and($order->payment_status)->toBe('partial');
});

test('manual payment gateway rejects zero amounts', function (): void {
    $shop = Company::factory()->create();
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id]);

    expect(fn () => app(TenantContext::class)->runAs($shop->id, function () use ($order) {
        return app(PaymentGateway::class)->recordPayment($order, [
            'amount' => 0,
            'method' => PaymentMethod::MobileMoney->value,
        ]);
    }))->toThrow(ValidationException::class);
});
