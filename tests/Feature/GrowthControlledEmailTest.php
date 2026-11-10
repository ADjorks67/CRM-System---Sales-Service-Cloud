<?php

use App\Enums\RoleSlug;
use App\Mail\RelataShopMail;
use App\Models\Company;
use App\Models\Customer;
use App\Models\OrderProof;
use App\Models\OrderStatusHistory;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Entitlements\PlanCatalog;
use App\Services\Messaging\ControlledEmailService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    config([
        'relata.plans.growth.price_ghs' => 300,
        'relata.plans.growth.checkout_enabled' => true,
        'mail.default' => 'smtp',
    ]);
    app(PlanCatalog::class)->syncFromConfig();
    Storage::fake('tenant_files');
    Mail::fake();
});

test('controlled email requires opt-in', function (): void {
    $shop = Company::factory()->create(['settings' => []]);
    expect(app(ControlledEmailService::class)->canSend($shop))->toBeFalse();
});

test('proof upload can email customer tracking link without attachments', function (): void {
    $shop = Company::factory()->create([
        'setup_completed' => true,
        'slug' => 'email-shop',
        'settings' => ['email_notifications_enabled' => true],
    ]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $plan = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create(['tenant_id' => $shop->id, 'plan_id' => $plan->id]);
    $customer = Customer::factory()->create([
        'tenant_id' => $shop->id,
        'email' => 'customer@example.com',
    ]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'customer_id' => $customer->id,
        'job_type' => 'design',
        'tracking_token' => 'proof-mail-token',
    ]);

    $this->actingAs($owner)
        ->post(route('orders.proofs.store', $order), [
            'proof' => UploadedFile::fake()->create('proof.pdf', 100, 'application/pdf'),
            'notify_customer' => '1',
        ])
        ->assertRedirect();

    Mail::assertSent(RelataShopMail::class, function (RelataShopMail $mail) use ($customer): bool {
        return $mail->hasTo($customer->email)
            && str_contains($mail->emailSubject, 'Proof ready')
            && ! str_contains(strtolower($mail->bodyText), 'attachment');
    });
});

test('staff can approve proof on behalf with audit note', function (): void {
    $shop = Company::factory()->create(['setup_completed' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    $plan = Plan::query()->where('code', 'growth')->firstOrFail();
    Subscription::factory()->active()->create(['tenant_id' => $shop->id, 'plan_id' => $plan->id]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'job_type' => 'design',
    ]);
    $proof = OrderProof::query()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'version' => 1,
        'disk' => 'tenant_files',
        'path' => 'proofs/x.pdf',
        'original_name' => 'proof.pdf',
        'status' => 'pending',
    ]);

    $this->actingAs($owner)
        ->post(route('orders.proofs.respond', [$order, $proof]), [
            'decision' => 'approved',
            'comment' => 'Customer approved by phone',
        ])
        ->assertRedirect();

    expect($proof->fresh()->status)->toBe('approved')
        ->and(OrderStatusHistory::withoutGlobalScopes()
            ->where('print_order_id', $order->id)
            ->where('note', 'like', '%Staff recorded proof%')
            ->exists())->toBeTrue();
});
