<?php

use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\OrderProof;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Messaging\WhatsAppLinkBuilder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('tenant_files');
});

test('shop assistant cannot open shop settings', function (): void {
    $company = Company::factory()->create(['setup_completed' => true]);
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create([
        'company_id' => $company->id,
    ]);

    $this->actingAs($assistant)
        ->get(route('shop.settings.edit'))
        ->assertForbidden();
});

test('owner can manage customers and open order again', function (): void {
    $company = Company::factory()->create(['setup_completed' => true]);
    Branch::factory()->create(['tenant_id' => $company->id, 'is_primary' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $company->id]);
    $customer = Customer::factory()->create(['tenant_id' => $company->id, 'name' => 'Kojo']);

    $this->actingAs($owner)
        ->get(route('customers.index'))
        ->assertOk()
        ->assertSee('Kojo');

    $this->actingAs($owner)
        ->post(route('customers.order-again', $customer))
        ->assertRedirect();

    expect(PrintOrder::withoutGlobalScopes()->where('tenant_id', $company->id)->count())->toBe(1);
});

test('starter shop assistant can view customer list, profiles and order history', function (): void {
    $company = Company::factory()->create(['setup_completed' => true]);
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create(['company_id' => $company->id]);
    $customer = Customer::factory()->create(['tenant_id' => $company->id, 'name' => 'Ama Assistant']);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $company->id,
        'customer_id' => $customer->id,
        'reference' => 'ASSISTANT-ORDER-1',
    ]);

    $this->actingAs($assistant)->get(route('customers.index'))->assertOk()->assertSee('Ama Assistant');
    $this->actingAs($assistant)->get(route('customers.show', $customer))->assertOk()->assertSee('ASSISTANT-ORDER-1');
    $this->actingAs($assistant)->get(route('today'))->assertOk()->assertSee(route('customers.index'), false);

    expect($order->fresh()->customer_id)->toBe($customer->id);
});

test('shop assistant cannot view another tenants customer profile', function (): void {
    $company = Company::factory()->create(['setup_completed' => true]);
    $other = Company::factory()->create();
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create(['company_id' => $company->id]);
    $customer = Customer::factory()->create(['tenant_id' => $other->id, 'name' => 'Private Customer']);

    $this->actingAs($assistant)->get(route('customers.show', $customer))->assertNotFound();
});

test('starter assistant can manage personal profile password and existing mfa but not owner settings', function (): void {
    $company = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($company);
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create([
        'company_id' => $company->id,
        'password' => 'CurrentPassword123',
    ]);

    $this->actingAs($assistant)
        ->get(route('account.settings.edit'))
        ->assertOk()
        ->assertSee($assistant->email)
        ->assertSee(route('mfa.edit'), false)
        ->assertDontSee(route('billing.index'), false)
        ->assertDontSee(route('branches.index'), false);

    $this->actingAs($assistant)
        ->put(route('account.settings.profile.update'), ['name' => 'Assistant Name'])
        ->assertRedirect();

    $this->actingAs($assistant)
        ->put(route('account.settings.password.update'), [
            'current_password' => 'CurrentPassword123',
            'password' => 'NewSecurePassword123',
            'password_confirmation' => 'NewSecurePassword123',
        ])
        ->assertRedirect();

    $this->actingAs($assistant)->get(route('mfa.edit'))->assertOk();
    $this->actingAs($assistant)->get(route('shop.settings.edit'))->assertForbidden();
    expect($assistant->fresh()->name)->toBe('Assistant Name')
        ->and(Hash::check('NewSecurePassword123', $assistant->fresh()->password))->toBeTrue();
});

test('customer can respond to a proof on the tracking page', function (): void {
    $shop = Company::factory()->create(['slug' => 'proof-shop', 'setup_completed' => true]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'tracking_token' => 'proof-tok',
    ]);
    $proof = OrderProof::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'status' => 'pending',
    ]);

    $this->post(route('public.orders.proofs.respond', [
        'shop' => $shop->slug,
        'token' => 'proof-tok',
        'proof' => $proof->id,
    ]), [
        'decision' => 'approved',
        'comment' => 'Looks good',
    ])->assertRedirect();

    expect($proof->fresh()->status)->toBe('approved');
});

test('whatsapp link builder returns wa.me url', function (): void {
    $shop = Company::factory()->create(['slug' => 'wa-shop']);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id]);
    $order->load('customer');

    $url = app(WhatsAppLinkBuilder::class)->forOrder($order, '0241234567');

    expect($url)->toStartWith('https://wa.me/');
});

test('platform admin can list companies without shop company_id', function (): void {
    $admin = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'company_id' => null,
    ]);
    Company::factory()->create(['name' => 'Listed Press']);

    $this->actingAs($admin)
        ->get(route('platform.companies.index'))
        ->assertOk()
        ->assertSee('Listed Press');
});

test('owner can upload a proof file', function (): void {
    $company = Company::factory()->create();
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $company->id]);
    $order = PrintOrder::factory()->create(['tenant_id' => $company->id]);

    $this->actingAs($owner)
        ->post(route('orders.proofs.store', $order), [
            'proof' => UploadedFile::fake()->image('proof.jpg'),
        ])
        ->assertRedirect();

    expect(OrderProof::withoutGlobalScopes()->where('print_order_id', $order->id)->count())->toBe(1);
});
