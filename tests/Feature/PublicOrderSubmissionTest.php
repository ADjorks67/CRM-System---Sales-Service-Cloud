<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\PrintOrder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('tenant_files');
});

test('public customer can submit an order without an account', function (): void {
    $shop = Company::factory()->create([
        'slug' => 'accra-press',
        'setup_completed' => true,
        'orders_paused' => false,
    ]);

    Branch::factory()->create([
        'tenant_id' => $shop->id,
        'slug' => 'main',
        'is_primary' => true,
    ]);

    $response = $this->post(route('public.orders.store', $shop->slug), [
        'name' => 'Ama Mensah',
        'phone' => '0241234567',
        'job_type' => 'document_printing',
        'quantity' => 20,
        'specifications' => [
            'pages' => 10,
            'copies' => 2,
            'size' => 'a4',
            'color' => 'full_colour',
            'sides' => 'double',
        ],
        'instructions' => 'Colour, double sided',
        'consent' => '1',
        'files' => [UploadedFile::fake()->create('flyer.pdf', 100, 'application/pdf')],
    ]);

    $order = PrintOrder::withoutGlobalScopes()->where('tenant_id', $shop->id)->first();
    $customer = Customer::withoutGlobalScopes()->find($order?->customer_id);

    expect($order)->not->toBeNull()
        ->and($order->reference)->toStartWith('RL-')
        ->and($order->tracking_token)->not->toBeEmpty()
        ->and($customer?->phone_normalized)->toBe('+233241234567');

    $response->assertRedirect(route('public.orders.confirmation', [
        'shop' => $shop->slug,
        'token' => $order->tracking_token,
    ]));
});

test('public form does not accept an arbitrary tenant id', function (): void {
    $shop = Company::factory()->create(['slug' => 'legit-shop', 'setup_completed' => true]);
    Branch::factory()->create(['tenant_id' => $shop->id, 'is_primary' => true]);
    $other = Company::factory()->create(['slug' => 'other-shop', 'setup_completed' => true]);

    $this->post(route('public.orders.store', $shop->slug), [
        'name' => 'Kojo',
        'phone' => '0541112233',
        'job_type' => 'photocopy',
        'quantity' => 1,
        'specifications' => [
            'pages' => 5,
            'copies' => 1,
            'size' => 'a4',
            'color' => 'black_white',
            'sides' => 'single',
        ],
        'consent' => '1',
        'tenant_id' => $other->id,
    ])->assertRedirect();

    $order = PrintOrder::withoutGlobalScopes()->where('tenant_id', $shop->id)->first();
    expect($order)->not->toBeNull()
        ->and((int) $order->tenant_id)->toBe((int) $shop->id);

    expect(PrintOrder::withoutGlobalScopes()->where('tenant_id', $other->id)->count())->toBe(0);
});
