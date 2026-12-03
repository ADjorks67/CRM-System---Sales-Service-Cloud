<?php

use App\Enums\PrintOrderStatus;
use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\OrderFile;
use App\Models\OrderProof;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('tenant_files');
});

function nextStepFixtures(): array
{
    $shop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);

    return [$shop, $owner];
}

test('each order status shows the correct next step action', function (): void {
    [$shop, $owner] = nextStepFixtures();

    $cases = [
        ['new_request', 'document_printing', 'Review and accept order'],
        ['needs_information', 'document_printing', 'Mark information received'],
        ['confirmed', 'document_printing', 'Start production'],
        ['confirmed', 'design', 'Start design and proof'],
        ['awaiting_approval', 'design', 'Send proof to customer'],
        ['production', 'design', 'Mark ready for collection'],
        ['ready_for_collection', 'design', 'Complete order'],
        ['on_hold', 'document_printing', 'Resume order'],
    ];

    foreach ($cases as [$status, $jobType, $expected]) {
        $order = PrintOrder::factory()->create([
            'tenant_id' => $shop->id,
            'status' => $status,
            'job_type' => $jobType,
            'quoted_amount' => 100,
            'amount_paid' => 40,
        ]);

        $this->actingAs($owner)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee($expected, false);
    }
});

test('ready for collection prompts about the outstanding balance', function (): void {
    [$shop, $owner] = nextStepFixtures();
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::ReadyForCollection,
        'job_type' => 'document_printing',
        'quoted_amount' => 100,
        'amount_paid' => 40,
    ]);

    $this->actingAs($owner)
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee('Balance due GH₵ 60.00', false);
});

test('assistants cannot skip workflow steps but owners can with a logged reason', function (): void {
    [$shop, $owner] = nextStepFixtures();
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::Confirmed,
        'job_type' => 'document_printing',
        'quoted_amount' => 100,
    ]);

    $this->actingAs($assistant)
        ->post(route('orders.status', $order), ['status' => PrintOrderStatus::ReadyForCollection->value])
        ->assertSessionHasErrors('status');

    expect($order->fresh()->status)->toBe(PrintOrderStatus::Confirmed);

    $this->actingAs($owner)
        ->post(route('orders.status', $order), ['status' => PrintOrderStatus::ReadyForCollection->value])
        ->assertSessionHasErrors('override_reason');

    $this->actingAs($owner)
        ->post(route('orders.status', $order), [
            'status' => PrintOrderStatus::ReadyForCollection->value,
            'override_reason' => 'Customer collecting today, printing done off-system',
        ])
        ->assertRedirect();

    expect($order->fresh()->status)->toBe(PrintOrderStatus::ReadyForCollection)
        ->and(OrderStatusHistory::withoutGlobalScopes()
            ->where('print_order_id', $order->id)
            ->latest('id')->first()->note)
        ->toContain('Skipped steps');
});

test('design job cannot enter production without an approved proof unless an owner overrides', function (): void {
    [$shop, $owner] = nextStepFixtures();
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create(['company_id' => $shop->id]);
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::AwaitingApproval,
        'job_type' => 'design',
        'quoted_amount' => 100,
        'amount_paid' => 100,
        'payment_status' => 'paid',
    ]);

    $this->actingAs($assistant)
        ->post(route('orders.status', $order), [
            'status' => PrintOrderStatus::Production->value,
            'override_reason' => 'Trying to bypass',
        ])
        ->assertSessionHasErrors('status');

    expect($order->fresh()->status)->toBe(PrintOrderStatus::AwaitingApproval);

    $this->actingAs($owner)
        ->post(route('orders.status', $order), ['status' => PrintOrderStatus::Production->value])
        ->assertSessionHasErrors('status');

    $this->actingAs($owner)
        ->post(route('orders.status', $order), [
            'status' => PrintOrderStatus::Production->value,
            'override_reason' => 'Customer approved the design by phone',
        ])
        ->assertRedirect();

    expect($order->fresh()->status)->toBe(PrintOrderStatus::Production)
        ->and(OrderStatusHistory::withoutGlobalScopes()
            ->where('print_order_id', $order->id)
            ->latest('id')->first()->note)
        ->toContain('without an approved proof');
});

test('approved latest proof lets a design job enter production', function (): void {
    [$shop, $owner] = nextStepFixtures();
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::AwaitingApproval,
        'job_type' => 'design',
        'quoted_amount' => 100,
        'amount_paid' => 100,
        'payment_status' => 'paid',
    ]);
    OrderProof::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'version' => 1,
        'status' => 'approved',
    ]);

    $this->actingAs($owner)
        ->post(route('orders.status', $order), ['status' => PrintOrderStatus::Production->value])
        ->assertRedirect();

    expect($order->fresh()->status)->toBe(PrintOrderStatus::Production);
});

test('staff can send a multi-file proof with note and preview link and the customer can respond', function (): void {
    [$shop, $owner] = nextStepFixtures();
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::AwaitingApproval,
        'job_type' => 'design',
        'tracking_token' => 'proof-flow-token',
    ]);
    OrderFile::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'original_name' => 'internal-only.pdf',
        'visibility' => 'internal',
    ]);

    $this->actingAs($owner)
        ->post(route('orders.proofs.store', $order), [
            'files' => [
                UploadedFile::fake()->image('proof-v1.png'),
                UploadedFile::fake()->create('proof-v1.pdf', 100, 'application/pdf'),
            ],
            'note' => 'First pass — please check the hero section',
            'preview_url' => 'https://staging.example.com',
        ])
        ->assertRedirect();

    $proof = OrderProof::withoutGlobalScopes()->where('print_order_id', $order->id)->sole();
    expect($proof->version)->toBe(1)
        ->and($proof->status)->toBe('pending')
        ->and($proof->sent_at)->not->toBeNull()
        ->and($proof->note)->toBe('First pass — please check the hero section')
        ->and($proof->preview_url)->toBe('https://staging.example.com');

    $files = OrderFile::withoutGlobalScopes()->where('order_proof_id', $proof->id)->get();
    expect($files)->toHaveCount(2)
        ->and($files->every(fn ($file) => $file->visibility === 'shared_with_customer' && $file->kind === 'proof'))->toBeTrue();

    $this->get(route('public.orders.track', ['shop' => $shop->slug, 'token' => $order->tracking_token]))
        ->assertOk()
        ->assertSee('Proof v1')
        ->assertSee('proof-v1.png')
        ->assertSee('View preview')
        ->assertSee('staging.example.com')
        ->assertSee('Approve')
        ->assertDontSee('internal-only.pdf');

    $this->post(route('public.orders.proofs.respond', [
        'shop' => $shop->slug,
        'token' => $order->tracking_token,
        'proof' => $proof->id,
    ]), [
        'decision' => 'approved',
        'comment' => 'Looks great',
    ])->assertRedirect();

    expect($proof->fresh()->status)->toBe('approved')
        ->and($proof->fresh()->responded_at)->not->toBeNull()
        ->and($proof->fresh()->customer_comment)->toBe('Looks great')
        ->and(OrderStatusHistory::withoutGlobalScopes()
            ->where('print_order_id', $order->id)
            ->where('note', 'like', '%Customer approved proof v1%')
            ->exists())->toBeTrue();
});

test('customer change requests are stored and a second send creates the next version', function (): void {
    [$shop, $owner] = nextStepFixtures();
    $order = PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'status' => PrintOrderStatus::AwaitingApproval,
        'job_type' => 'design',
        'tracking_token' => 'proof-v2-token',
    ]);

    foreach ([1, 2] as $version) {
        $this->actingAs($owner)
            ->post(route('orders.proofs.store', $order), [
                'files' => [UploadedFile::fake()->image("proof-v{$version}.png")],
            ])
            ->assertRedirect();
    }

    $proofs = OrderProof::withoutGlobalScopes()->where('print_order_id', $order->id)->orderBy('version')->get();
    expect($proofs->pluck('version')->all())->toBe([1, 2]);

    $this->post(route('public.orders.proofs.respond', [
        'shop' => $shop->slug,
        'token' => $order->tracking_token,
        'proof' => $proofs[1]->id,
    ]), [
        'decision' => 'changes_requested',
        'comment' => 'Logo is too small',
    ])->assertRedirect();

    expect($proofs[1]->fresh()->status)->toBe('changes_requested')
        ->and($proofs[1]->fresh()->customer_comment)->toBe('Logo is too small');
});

test('proof files cannot be downloaded across orders or tenants', function (): void {
    [$shop, $owner] = nextStepFixtures();
    $otherShop = Company::factory()->create(['setup_completed' => true]);
    app(EntitlementService::class)->ensureStarterSubscription($otherShop);

    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'status' => PrintOrderStatus::AwaitingApproval]);
    $otherOrder = PrintOrder::factory()->create(['tenant_id' => $otherShop->id]);

    $proof = OrderProof::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'status' => 'approved',
    ]);
    $proofFile = OrderFile::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'order_proof_id' => $proof->id,
        'visibility' => 'shared_with_customer',
        'path' => 'proof-file.pdf',
    ]);
    Storage::disk('tenant_files')->put('proof-file.pdf', 'pdf-bytes');

    $foreignProof = OrderProof::factory()->create([
        'tenant_id' => $otherShop->id,
        'print_order_id' => $otherOrder->id,
        'status' => 'approved',
        'path' => 'foreign-proof.pdf',
        'original_name' => 'foreign-proof.pdf',
    ]);
    Storage::disk('tenant_files')->put('foreign-proof.pdf', 'foreign-bytes');
    $foreignFile = OrderFile::factory()->create([
        'tenant_id' => $otherShop->id,
        'print_order_id' => $otherOrder->id,
        'order_proof_id' => $foreignProof->id,
        'visibility' => 'shared_with_customer',
        'path' => 'foreign.pdf',
    ]);
    Storage::disk('tenant_files')->put('foreign.pdf', 'foreign-bytes');

    // Staff download: a file from another order 404s even in the same shop.
    $siblingOrder = PrintOrder::factory()->create(['tenant_id' => $shop->id]);
    $this->actingAs($owner)
        ->get(route('orders.files.download', [$siblingOrder, $proofFile]))
        ->assertNotFound();

    $order->forceFill(['tracking_token' => 'proof-route-token'])->save();

    // Public proof file route rejects proofs belonging to another order/token.
    $this->get(route('public.orders.proofs.file', [
        'shop' => $shop->slug,
        'token' => 'wrong-token',
        'proof' => $proof->id,
    ]))->assertNotFound();

    $this->get(route('public.orders.proofs.file', [
        'shop' => $shop->slug,
        'token' => $order->tracking_token,
        'proof' => $foreignProof->id,
    ]))->assertNotFound();

    $this->get(route('public.orders.proofs.file', [
        'shop' => $otherShop->slug,
        'token' => $otherOrder->tracking_token,
        'proof' => $foreignProof->id,
    ]))->assertOk();
});
