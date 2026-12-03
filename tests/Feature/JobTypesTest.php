<?php

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\JobType;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\JobTypes\JobTypeCatalog;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('tenant_files');
});

function jobTypeShop(string $slug = 'jt-shop'): array
{
    $shop = Company::factory()->create([
        'slug' => $slug,
        'setup_completed' => true,
        'orders_paused' => false,
    ]);
    Branch::factory()->create(['tenant_id' => $shop->id, 'is_primary' => true, 'status' => 'live']);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    app(JobTypeCatalog::class)->ensureDefaults((int) $shop->id);

    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    return [$shop, $owner];
}

function documentSpecs(array $overrides = []): array
{
    return $overrides + [
        'pages' => 10,
        'copies' => 2,
        'size' => 'a4',
        'color' => 'full_colour',
        'sides' => 'double',
    ];
}

function flyerSpecs(array $overrides = []): array
{
    return $overrides + [
        'size' => 'a5',
        'has_artwork' => 'ready',
    ];
}

test('website order needs no print fields and stores launch date instead of pickup', function (): void {
    [$shop] = jobTypeShop();

    $this->post(route('public.orders.store', $shop->slug), [
        'name' => 'Efua',
        'phone' => '0241110001',
        'job_type' => 'design',
        'specifications' => [
            'business_name' => 'Efua Bakery',
            'site_type' => 'business_site',
            'content_ready' => 'yes',
            'launch_date' => '2026-12-01',
        ],
        'fulfillment_preference' => 'delivery',
        'delivery_address' => 'Should be ignored for digital',
        'requested_deadline_at' => '2026-12-05T10:00',
        'consent' => '1',
    ])->assertRedirect();

    $order = PrintOrder::withoutGlobalScopes()->where('tenant_id', $shop->id)->firstOrFail();

    expect($order->job_type)->toBe('design')
        ->and($order->specifications['business_name'] ?? null)->toBe('Efua Bakery')
        ->and($order->specifications['launch_date'] ?? null)->toBe('2026-12-01')
        ->and($order->specifications)->not->toHaveKeys(['size', 'material', 'sides', 'finishing', 'paper_type'])
        ->and($order->fulfillment_preference)->toBe('collect')
        ->and($order->requested_deadline_at)->toBeNull()
        ->and($order->original_request['source'] ?? null)->toBe('public');
});

test('flyer order requires its required fields', function (): void {
    [$shop] = jobTypeShop('jt-flyers');

    $this->post(route('public.orders.store', $shop->slug), [
        'name' => 'Kojo',
        'phone' => '0241110002',
        'job_type' => 'flyers',
        'quantity' => 100,
        'specifications' => ['size' => 'a5'],
        'consent' => '1',
    ])->assertSessionHasErrors(['specifications.has_artwork']);

    $this->post(route('public.orders.store', $shop->slug), [
        'name' => 'Kojo',
        'phone' => '0241110003',
        'job_type' => 'flyers',
        'quantity' => 100,
        'specifications' => ['has_artwork' => 'ready'],
        'consent' => '1',
    ])->assertSessionHasErrors(['specifications.size']);
});

test('unknown specification keys and invalid option values are rejected', function (): void {
    [$shop] = jobTypeShop('jt-unknown');

    $this->post(route('public.orders.store', $shop->slug), [
        'name' => 'Ama',
        'phone' => '0241110004',
        'job_type' => 'flyers',
        'quantity' => 50,
        'specifications' => flyerSpecs(['bogus_key' => 'x']),
        'consent' => '1',
    ])->assertSessionHasErrors('specifications');

    $this->post(route('public.orders.store', $shop->slug), [
        'name' => 'Ama',
        'phone' => '0241110005',
        'job_type' => 'flyers',
        'quantity' => 50,
        'specifications' => flyerSpecs(['color' => 'purple']),
        'consent' => '1',
    ])->assertSessionHasErrors('specifications.color');

    expect(PrintOrder::withoutGlobalScopes()->where('tenant_id', $shop->id)->count())->toBe(0);
});

test('orders created before the snapshot column still display their specs', function (): void {
    [$shop, $owner] = jobTypeShop('jt-legacy');

    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'job_type' => 'photocopy',
        'specifications' => ['size' => 'a4', 'color' => 'black_white', 'sides' => 'single'],
        'original_request' => null,
    ]);

    $snapshot = $order->originalRequest();
    expect($snapshot['source'] ?? null)->toBe('legacy')
        ->and($snapshot['specifications']['size'] ?? null)->toBe('a4');

    $this->actingAs($owner)
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee('Paper size')
        ->assertSee('A4');
});

test('staff edits update agreed details and log them without touching the original request', function (): void {
    [$shop, $owner] = jobTypeShop('jt-edit');

    $this->post(route('public.orders.store', $shop->slug), [
        'name' => 'Yaw',
        'phone' => '0241110006',
        'job_type' => 'flyers',
        'quantity' => 100,
        'specifications' => flyerSpecs(['wording' => 'Grand opening']),
        'consent' => '1',
    ])->assertRedirect();

    $order = PrintOrder::withoutGlobalScopes()->where('tenant_id', $shop->id)->firstOrFail();
    $original = $order->original_request;

    $this->actingAs($owner)
        ->put(route('orders.details.update', $order), [
            'job_type' => 'flyers',
            'quantity' => 250,
            'specifications' => flyerSpecs(['size' => 'a4', 'has_artwork' => 'design', 'wording' => 'Grand reopening']),
            'instructions' => null,
            'fulfillment_preference' => 'collect',
        ])
        ->assertRedirect();

    $order->refresh();

    expect($order->original_request)->toBe($original)
        ->and($order->specifications['size'] ?? null)->toBe('a4')
        ->and((int) $order->quantity)->toBe(250);

    $log = OrderStatusHistory::withoutGlobalScopes()
        ->where('print_order_id', $order->id)
        ->where('note', 'like', 'Agreed details updated%')
        ->latest('id')
        ->first();

    expect($log)->not->toBeNull()
        ->and($log->note)->toContain('Size')
        ->and($log->note)->toContain('Quantity')
        ->and((int) $log->changed_by_user_id)->toBe((int) $owner->id);
});

test('owner can create a custom job type and it appears on the public form', function (): void {
    [$shop, $owner] = jobTypeShop('jt-custom');

    $this->actingAs($owner)
        ->post(route('shop.job-types.store'), [
            'name' => 'Menu cards',
            'is_active' => '1',
            'uses_pickup' => '1',
            'uses_quantity' => '1',
            'needs_design_review' => '1',
            'fields' => [
                ['label' => 'Menu items', 'type' => 'number', 'required' => '1'],
                ['label' => 'Finish', 'type' => 'select', 'options' => "glossy|Glossy\nmatte|Matte"],
            ],
        ])
        ->assertRedirect(route('shop.job-types.index'));

    $type = JobType::withoutGlobalScopes()
        ->where('tenant_id', $shop->id)
        ->where('key', 'menu_cards')
        ->firstOrFail();

    expect($type->is_system)->toBeFalse()
        ->and($type->fields)->toHaveCount(2);

    $this->get(route('public.orders.create', $shop->slug))
        ->assertOk()
        ->assertSee('Menu cards');
});

test('assistant cannot manage job types and other tenants cannot see them', function (): void {
    [$shop, $owner] = jobTypeShop('jt-perms');
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create(['company_id' => $shop->id]);

    $type = JobType::withoutGlobalScopes()
        ->where('tenant_id', $shop->id)
        ->where('key', 'flyers')
        ->firstOrFail();

    $this->actingAs($assistant)
        ->get(route('shop.job-types.index'))
        ->assertForbidden();

    $this->actingAs($assistant)
        ->post(route('shop.job-types.store'), ['name' => 'Nope'])
        ->assertForbidden();

    // A different tenant's owner cannot open this shop's job type.
    [$otherShop, $otherOwner] = jobTypeShop('jt-other');

    $this->actingAs($otherOwner)
        ->get(route('shop.job-types.edit', $type))
        ->assertNotFound();
});

test('deactivated job type is hidden publicly but existing orders still open', function (): void {
    [$shop, $owner] = jobTypeShop('jt-deactivate');

    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'job_type' => 'flyers',
        'status' => PrintOrderStatus::NewRequest,
    ]);

    $type = JobType::withoutGlobalScopes()
        ->where('tenant_id', $shop->id)
        ->where('key', 'flyers')
        ->firstOrFail();
    $type->update(['is_active' => false]);

    $this->get(route('public.orders.create', $shop->slug))
        ->assertOk()
        ->assertDontSee('Flyers & posters');

    $this->actingAs($owner)
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee('Flyers & posters');
});
