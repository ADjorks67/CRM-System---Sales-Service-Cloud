<?php

use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\JobType;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\JobTypes\JobTypeCatalog;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('tenant_files');
});

function artworkShop(string $slug = 'artwork-shop'): array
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

function submitFlyer(Company $shop, string $hasArtwork): PrintOrder
{
    test()->post(route('public.orders.store', $shop->slug), [
        'name' => 'Kwame',
        'phone' => '024'.random_int(1000000, 9999999),
        'job_type' => 'flyers',
        'quantity' => 100,
        'specifications' => [
            'size' => 'a5',
            'has_artwork' => $hasArtwork,
        ],
        'consent' => '1',
    ])->assertRedirect();

    return PrintOrder::withoutGlobalScopes()
        ->where('tenant_id', $shop->id)
        ->latest('id')
        ->firstOrFail();
}

test('public form asks the design question with three answers', function (): void {
    [$shop] = artworkShop();

    $this->get(route('public.orders.create', $shop->slug))
        ->assertOk()
        ->assertSee('Do you have a design ready?', false)
        ->assertSee('Yes, I have my design ready', false)
        ->assertSee('I have a draft, please tidy it up', false)
        ->assertSee('No, please design it for me', false)
        ->assertDontSee('print-ready artwork', false);
});

test('each design answer is stored and shown with the same wording to staff and customer', function (string $value, string $wording): void {
    [$shop, $owner] = artworkShop('art-'.e($value));
    $order = submitFlyer($shop, $value);

    expect($order->specifications['has_artwork'])->toBe($value);

    $this->actingAs($owner)
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee('Do you have a design ready?', false)
        ->assertSee($wording, false);

    $this->get(route('public.orders.track', ['shop' => $shop->slug, 'token' => $order->tracking_token]))
        ->assertOk()
        ->assertSee('Do you have a design ready?', false)
        ->assertSee($wording, false);
})->with([
    'ready' => ['ready', 'Yes, I have my design ready'],
    'draft' => ['draft', 'I have a draft, please tidy it up'],
    'design' => ['design', 'No, please design it for me'],
]);

test('only the ready answer skips the design proof', function (string $value, bool $needsProof): void {
    [$shop] = artworkShop('art-proof-'.e($value));
    // A job type without a mandatory design review, so the artwork
    // answer itself decides whether a proof is needed.
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'job_type' => 'photocopy',
        'specifications' => ['has_artwork' => $value],
    ]);

    expect($order->requiresDesignProof())->toBe($needsProof);
})->with([
    'ready needs no proof' => ['ready', false],
    'draft needs a proof' => ['draft', true],
    'design needs a proof' => ['design', true],
]);

test('legacy yes and no answers keep their meaning', function (string $legacy, bool $needsProof): void {
    [$shop] = artworkShop('art-legacy-'.e($legacy));
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'job_type' => 'photocopy',
        'specifications' => ['has_artwork' => $legacy],
    ]);

    expect($order->requiresDesignProof())->toBe($needsProof);
})->with([
    'yes meant ready' => ['yes', false],
    'no meant design it' => ['no', true],
]);

test('migration converts stored answers and job type fields and is safe to run twice', function (): void {
    [$shop] = artworkShop('art-migrate');
    $migration = require database_path('migrations/2026_12_01_002958_convert_has_artwork_question_to_design_ready.php');

    // Simulate pre-change rows: old field definition plus old answers.
    $type = JobType::withoutGlobalScopes()->where('tenant_id', $shop->id)->where('key', 'flyers')->firstOrFail();
    $fields = $type->fields;
    foreach ($fields as $index => $field) {
        if (($field['key'] ?? null) === 'has_artwork') {
            $fields[$index] = [
                'key' => 'has_artwork',
                'label' => 'Do you have print-ready artwork, or do you need a design?',
                'type' => 'yes_no',
                'options' => [],
                'required' => true,
                'help' => null,
                'show_if' => null,
            ];
        }
    }
    DB::table('job_types')->where('id', $type->id)->update(['fields' => json_encode($fields)]);

    $yesOrder = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'job_type' => 'flyers',
        'specifications' => ['has_artwork' => 'yes'],
        'original_request' => ['job_type' => 'flyers', 'specifications' => ['has_artwork' => 'yes']],
    ]);
    $noOrder = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'job_type' => 'flyers',
        'specifications' => ['has_artwork' => 'no'],
        'original_request' => ['job_type' => 'flyers', 'specifications' => ['has_artwork' => 'no']],
    ]);

    $migration->up();
    $migration->up(); // must be safe to run twice

    $fields = json_decode(DB::table('job_types')->where('id', $type->id)->value('fields'), true);
    $artworkField = collect($fields)->firstWhere('key', 'has_artwork');
    expect($artworkField['type'])->toBe('select')
        ->and($artworkField['label'])->toBe('Do you have a design ready?')
        ->and(collect($artworkField['options'])->pluck('value')->all())->toBe(['ready', 'draft', 'design']);

    expect($yesOrder->fresh()->specifications['has_artwork'])->toBe('ready')
        ->and($yesOrder->fresh()->original_request['specifications']['has_artwork'])->toBe('ready')
        ->and($noOrder->fresh()->specifications['has_artwork'])->toBe('design')
        ->and($noOrder->fresh()->original_request['specifications']['has_artwork'])->toBe('design');
});
