<?php

use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\OrderFile;
use App\Models\OrderStatusHistory;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Entitlements\PlanCatalog;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('tenant_files');
});

function voiceNoteShop(bool $growth = false): array
{
    if ($growth) {
        config([
            'relata.plans.growth.price_ghs' => 300,
            'relata.plans.growth.checkout_enabled' => true,
        ]);
        app(PlanCatalog::class)->syncFromConfig();
    }

    $shop = Company::factory()->create(['setup_completed' => true]);
    $branch = Branch::factory()->create(['tenant_id' => $shop->id, 'is_primary' => true, 'status' => 'live']);

    if ($growth) {
        Subscription::factory()->active()->create([
            'tenant_id' => $shop->id,
            'plan_id' => Plan::query()->where('code', 'growth')->firstOrFail()->id,
        ]);
    }

    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    return [$shop, $owner, $branch];
}

function orderWithVoiceNote(Company $shop, ?int $branchId = null, ?int $assignedTo = null): array
{
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'branch_id' => $branchId,
        'assigned_to_user_id' => $assignedTo,
    ]);
    $path = 'tenants/'.$shop->id.'/orders/'.$order->tracking_token.'/files/voice.webm';
    Storage::disk('tenant_files')->put($path, 'AUDIO-CONTENT');
    $file = OrderFile::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'disk' => 'tenant_files',
        'path' => $path,
        'original_name' => 'Voice note.webm',
        'mime_type' => 'audio/webm',
        'kind' => 'voice_note',
        'source' => 'customer',
        'visibility' => 'customer_upload',
    ]);

    return [$order, $file];
}

test('staff order page shows the voice note player and summary saves with an activity entry', function (): void {
    [$shop, $owner] = voiceNoteShop();
    [$order, $file] = orderWithVoiceNote($shop);

    $this->actingAs($owner)
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee('Voice note')
        ->assertSee('Summary of voice note');

    $this->actingAs($owner)
        ->get(route('orders.files.download', [$order, $file]).'?stream=1')
        ->assertOk()
        ->assertHeader('content-type', 'audio/webm');

    $this->actingAs($owner)
        ->post(route('orders.files.voice-note-summary', [$order, $file]), [
            'voice_note_summary' => 'Customer wants 50 flyers, A5, double-sided.',
        ])
        ->assertRedirect();

    expect($order->fresh()->voice_note_summary)->toBe('Customer wants 50 flyers, A5, double-sided.')
        ->and(OrderStatusHistory::withoutGlobalScopes()
            ->where('print_order_id', $order->id)
            ->where('note', 'Voice note summary updated')
            ->exists())->toBeTrue();
});

test('voice note route enforces order file tenant and role binding on a growth tenant', function (): void {
    [$shop, $owner, $branchA] = voiceNoteShop(growth: true);
    $branchB = Branch::factory()->create(['tenant_id' => $shop->id, 'name' => 'B', 'status' => 'live']);
    [$order, $file] = orderWithVoiceNote($shop, $branchA->id);

    $designerOther = User::factory()->withRole(RoleSlug::Designer->value)->create(['company_id' => $shop->id]);
    $designerAssigned = User::factory()->withRole(RoleSlug::Designer->value)->create(['company_id' => $shop->id]);
    $production = User::factory()->withRole(RoleSlug::Production->value)->create(['company_id' => $shop->id]);
    $productionAssigned = User::factory()->withRole(RoleSlug::Production->value)->create(['company_id' => $shop->id]);
    $managerA = User::factory()->withRole(RoleSlug::BranchManager->value)->create([
        'company_id' => $shop->id,
        'branch_id' => $branchA->id,
    ]);
    $managerB = User::factory()->withRole(RoleSlug::BranchManager->value)->create([
        'company_id' => $shop->id,
        'branch_id' => $branchB->id,
    ]);
    $cashier = User::factory()->withRole(RoleSlug::Cashier->value)->create([
        'company_id' => $shop->id,
        'branch_id' => $branchA->id,
    ]);

    // Assign designer + production to this order.
    $order->forceFill(['assigned_to_user_id' => $designerAssigned->id])->save();
    // Production gets a second order so both roles have an assigned job.
    [$prodOrder, $prodFile] = orderWithVoiceNote($shop, $branchA->id, $productionAssigned->id);

    $url = route('orders.files.download', [$order, $file]).'?stream=1';

    $this->actingAs($designerOther)->get($url)->assertForbidden();
    $this->actingAs($designerAssigned)->get($url)->assertOk();
    $this->actingAs($production)->get($url)->assertForbidden();
    $this->actingAs($managerA)->get($url)->assertOk();
    $this->actingAs($managerB)->get($url)->assertForbidden();
    $this->actingAs($cashier)->get($url)->assertForbidden();
    $this->actingAs($owner)->get($url)->assertOk();

    // Assigned production can stream their own order's voice note.
    $this->actingAs($productionAssigned)
        ->get(route('orders.files.download', [$prodOrder, $prodFile]).'?stream=1')
        ->assertOk();

    // A file belonging to a different order is a 404 even for the owner.
    $this->actingAs($owner)
        ->get(route('orders.files.download', [$prodOrder, $file]).'?stream=1')
        ->assertNotFound();

    // Cross-tenant access is a 404.
    [$otherShop] = voiceNoteShop();
    $otherOwner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $otherShop->id]);
    $this->actingAs($otherOwner)->get($url)->assertNotFound();
});
