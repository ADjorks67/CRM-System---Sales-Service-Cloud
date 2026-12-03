<?php

use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\OrderPayment;
use App\Models\OrderReceipt;
use App\Models\Plan;
use App\Models\PrintOrder;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Receipts\ReceiptDocument;
use App\Services\Receipts\ReceiptLogoService;
use App\Support\BrandColour;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    Notification::fake();
    Storage::fake('tenant_files');
});

function brandShop(bool $growth = false): Company
{
    $shop = Company::factory()->create(['setup_completed' => true]);
    if ($growth) {
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        Subscription::factory()->active()->create([
            'tenant_id' => $shop->id,
            'plan_id' => $plan->id,
        ]);
    }

    return $shop;
}

function brandStaff(Company $shop, RoleSlug $role): User
{
    return User::factory()->withRole($role->value)->create(['company_id' => $shop->id]);
}

function brandOrder(Company $shop, float $quoted = 100): PrintOrder
{
    return PrintOrder::factory()->create([
        'tenant_id' => $shop->id,
        'quoted_amount' => $quoted,
        'amount_paid' => 0,
        'payment_status' => 'unpaid',
    ]);
}

function payBrandOrder(TestCase $test, PrintOrder $order, User $staff, float $amount, array $extra = []): void
{
    $test->actingAs($staff)
        ->post(route('payments.record.store', $order), [
            'amount' => $amount,
            'method' => 'cash',
            'reference' => 'BR-'.$amount,
            ...$extra,
        ])
        ->assertRedirect();
}

/** A small PNG with dark "ink" strokes on white, like a real signature. */
function signaturePngBytes(string $seed = 'a'): string
{
    $img = imagecreatetruecolor(420, 140);
    $white = imagecolorallocate($img, 255, 255, 255);
    imagefilledrectangle($img, 0, 0, 420, 140, $white);
    $ink = imagecolorallocate($img, 25, 30, 60);

    $offset = $seed === 'b' ? 20 : 0;
    for ($i = 0; $i < 260; $i++) {
        $x1 = 40 + $i * 1.4;
        $y1 = 90 - (int) (38 * sin(($i + $offset) / 18));
        $x2 = 40 + ($i + 1) * 1.4;
        $y2 = 90 - (int) (38 * sin(($i + 1 + $offset) / 18));
        imageline($img, (int) $x1, $y1, (int) $x2, $y2, $ink);
        imageline($img, (int) $x1, $y1 + 14, (int) $x2, $y2 + 10, $ink);
    }

    ob_start();
    imagepng($img);
    $png = (string) ob_get_clean();
    imagedestroy($img);

    return $png;
}

function signatureUpload(string $seed = 'a'): UploadedFile
{
    return UploadedFile::fake()->createWithContent('signature.png', signaturePngBytes($seed));
}

function saveSignature(TestCase $test, User $user, string $seed = 'a'): void
{
    $test->actingAs($user)
        ->post(route('account.signature.update'), ['signature' => signatureUpload($seed)])
        ->assertRedirect();
}

test('only owner, branch manager and cashier may manage a signature', function (): void {
    $shop = brandShop(growth: true);
    $owner = brandStaff($shop, RoleSlug::ShopOwner);
    $manager = brandStaff($shop, RoleSlug::BranchManager);
    $cashier = brandStaff($shop, RoleSlug::Cashier);
    $assistant = brandStaff($shop, RoleSlug::ShopAssistant);
    $designer = brandStaff($shop, RoleSlug::Designer);

    foreach ([$owner, $manager, $cashier] as $user) {
        $this->actingAs($user)->get(route('account.signature.edit'))->assertOk();
    }

    foreach ([$assistant, $designer] as $user) {
        $this->actingAs($user)->get(route('account.signature.edit'))->assertForbidden();
        $this->actingAs($user)
            ->post(route('account.signature.update'), ['signature' => signatureUpload()])
            ->assertForbidden();
    }

    // Assistants are refused server-side even with a crafted request.
    expect($assistant->fresh()->signature_path)->toBeNull();
});

test('signature roles work on starter shops too', function (): void {
    $shop = brandShop();
    $owner = brandStaff($shop, RoleSlug::ShopOwner);

    $this->actingAs($owner)->get(route('account.signature.edit'))->assertOk();
    saveSignature($this, $owner);
    expect($owner->fresh()->signature_path)->not->toBeNull();
});

test('the receipt snapshots the signature at issue and ignores later changes', function (): void {
    $shop = brandShop();
    $owner = brandStaff($shop, RoleSlug::ShopOwner);
    saveSignature($this, $owner, 'a');

    $order = brandOrder($shop, 100);
    payBrandOrder($this, $order, $owner, 100);

    $receipt = OrderReceipt::withoutGlobalScopes()->sole();
    expect($receipt->signature_path)->not->toBeNull()
        ->and($receipt->signed_by_user_id)->toBe($owner->id)
        ->and(Storage::disk('tenant_files')->exists($receipt->signature_path))->toBeTrue();

    $snapshotContents = Storage::disk('tenant_files')->get($receipt->signature_path);

    // Owner replaces then deletes their signature — the issued receipt
    // keeps its snapshot.
    saveSignature($this, $owner, 'b');
    $this->actingAs($owner)->delete(route('account.signature.destroy'))->assertRedirect();
    expect($owner->fresh()->signature_path)->toBeNull();

    $receipt->refresh();
    expect($receipt->signature_path)->not->toBeNull()
        ->and(Storage::disk('tenant_files')->get($receipt->signature_path))->toBe($snapshotContents);

    // And the rendered receipt still embeds the snapshot.
    $this->get(route('public.orders.receipts.show', ['shop' => $shop->slug, 'token' => $order->tracking_token]))
        ->assertOk()
        ->assertSee('<img class="rc-sigimg"', false);
});

test('a voided receipt keeps its signature snapshot', function (): void {
    $shop = brandShop();
    $owner = brandStaff($shop, RoleSlug::ShopOwner, ['can_reverse_payments' => true]);
    saveSignature($this, $owner);

    $order = brandOrder($shop, 100);
    payBrandOrder($this, $order, $owner, 100);
    $receipt = OrderReceipt::withoutGlobalScopes()->sole();
    $path = $receipt->signature_path;

    $payment = OrderPayment::withoutGlobalScopes()
        ->where('print_order_id', $order->id)
        ->where('entry_type', 'payment')
        ->sole();

    $this->actingAs($owner)
        ->post(route('payments.reverse', $payment), ['reason' => 'Customer dispute'])
        ->assertRedirect();

    $receipt->refresh();
    expect($receipt->status)->toBe('void')
        ->and($receipt->signature_path)->toBe($path)
        ->and(Storage::disk('tenant_files')->exists($path))->toBeTrue();
});

test('receipts without a signature print the signer name only', function (): void {
    $shop = brandShop();
    $owner = brandStaff($shop, RoleSlug::ShopOwner);
    $order = brandOrder($shop, 60);
    payBrandOrder($this, $order, $owner, 60);

    $receipt = OrderReceipt::withoutGlobalScopes()->sole();
    expect($receipt->signature_path)->toBeNull()
        ->and($receipt->signed_by_user_id)->toBe($owner->id);

    $this->get(route('public.orders.receipts.show', ['shop' => $shop->slug, 'token' => $order->tracking_token]))
        ->assertOk()
        ->assertSee('Authorized signature')
        ->assertDontSee('<img class="rc-sigimg"', false);
});

test('signature files are never directly URL-addressable', function (): void {
    $shop = brandShop();
    $owner = brandStaff($shop, RoleSlug::ShopOwner);
    saveSignature($this, $owner);

    $path = $owner->fresh()->signature_path;
    expect($path)->toContain('tenants/'.$shop->storage_hash.'/signatures/');

    // The private tenant disk has no public route; guessing the path 404s.
    $this->get('/'.ltrim($path, '/'))->assertNotFound();

    // The signature only ever appears embedded inside the receipt document.
    $order = brandOrder($shop, 50);
    payBrandOrder($this, $order, $owner, 50);
    $html = $this->get(route('public.orders.receipts.show', ['shop' => $shop->slug, 'token' => $order->tracking_token]))
        ->assertOk()
        ->getContent();
    expect($html)->toContain('data:image/png;base64,')
        ->not->toContain($path);
});

test('owners may remove another staff member signature but staff cannot', function (): void {
    $shop = brandShop(growth: true);
    $owner = brandStaff($shop, RoleSlug::ShopOwner);
    $cashier = brandStaff($shop, RoleSlug::Cashier);
    saveSignature($this, $cashier);

    // Cashier cannot remove the owner's (empty) or anyone else's signature.
    $this->actingAs($cashier)
        ->delete(route('account.signatures.destroy', $owner))
        ->assertForbidden();

    $this->actingAs($owner)
        ->delete(route('account.signatures.destroy', $cashier))
        ->assertRedirect();
    expect($cashier->fresh()->signature_path)->toBeNull();
});

test('logo processing preserves aspect ratio for square, wide and tall images', function (): void {
    $service = app(ReceiptLogoService::class);

    $make = function (int $w, int $h): string {
        $img = imagecreatetruecolor($w, $h);
        $red = imagecolorallocate($img, 180, 40, 40);
        imagefilledrectangle($img, 0, 0, $w, $h, $red);
        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();
        imagedestroy($img);

        return $png;
    };

    $cases = [
        'square' => [400, 400, 1.0],
        'wide' => [800, 200, 4.0],
        'tall' => [200, 800, 0.25],
    ];

    foreach ($cases as $name => [$w, $h, $ratio]) {
        $out = $service->process($make($w, $h));
        $outRatio = $out['width'] / $out['height'];
        expect($out['width'])->toBeLessThanOrEqual(560)
            ->and($out['height'])->toBeLessThanOrEqual(560)
            ->and(abs($outRatio - $ratio))->toBeLessThan(0.02);
    }
});

test('logo upload rejects svg and tiny images', function (): void {
    $shop = brandShop();
    $owner = brandStaff($shop, RoleSlug::ShopOwner);

    $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10"/></svg>');
    $this->actingAs($owner)
        ->post(route('shop.settings.logo.store'), ['logo' => $svg])
        ->assertSessionHasErrors('logo');

    // 100x100 PNG is below the 200px minimum.
    $tiny = imagecreatetruecolor(100, 100);
    imagefilledrectangle($tiny, 0, 0, 100, 100, imagecolorallocate($tiny, 200, 0, 0));
    ob_start();
    imagepng($tiny);
    $tinyPng = (string) ob_get_clean();
    imagedestroy($tiny);

    $this->actingAs($owner)
        ->post(route('shop.settings.logo.store'), ['logo' => UploadedFile::fake()->createWithContent('logo.png', $tinyPng)])
        ->assertSessionHasErrors('logo');

    expect($shop->fresh()->settings['receipt_logo_path'] ?? null)->toBeNull();
});

test('watermark renders only when a logo exists', function (): void {
    $shop = brandShop();
    $owner = brandStaff($shop, RoleSlug::ShopOwner);
    $order = brandOrder($shop, 80);
    payBrandOrder($this, $order, $owner, 80);
    $receipt = OrderReceipt::withoutGlobalScopes()->sole();

    $document = app(ReceiptDocument::class);
    $data = $document->data($order->fresh(), $receipt, 'https://example.test/track');
    expect($data['watermarkDataUri'])->toBeNull()
        ->and($data['logoDataUri'])->toBeNull();

    // Upload a logo.
    $img = imagecreatetruecolor(400, 200);
    imagefilledrectangle($img, 0, 0, 400, 200, imagecolorallocate($img, 30, 90, 60));
    ob_start();
    imagepng($img);
    $logoPng = (string) ob_get_clean();
    imagedestroy($img);
    $this->actingAs($owner)
        ->post(route('shop.settings.logo.store'), ['logo' => UploadedFile::fake()->createWithContent('logo.png', $logoPng)])
        ->assertRedirect();

    $data = $document->data($order->fresh(), $receipt, 'https://example.test/track');
    expect($data['watermarkDataUri'])->toStartWith('data:image/png;base64,')
        ->and($data['logoDataUri'])->toStartWith('data:image/png;base64,')
        ->and($data['logoSize'][0])->toBeLessThanOrEqual(140)
        ->and($data['logoSize'][1])->toBeLessThanOrEqual(44);
});

test('the receipt html contains an inline svg qr and the pdf renders', function (): void {
    $shop = brandShop();
    $owner = brandStaff($shop, RoleSlug::ShopOwner);
    $order = brandOrder($shop, 70);
    payBrandOrder($this, $order, $owner, 70);

    $html = $this->get(route('public.orders.receipts.show', ['shop' => $shop->slug, 'token' => $order->tracking_token]))
        ->assertOk()
        ->assertSee('Paid in full')
        ->assertSee('Payment history')
        ->getContent();

    expect($html)->toContain('<svg')
        ->toContain('Powered by Relata');

    $response = $this->actingAs($owner)->get(route('orders.receipts.pdf', $order));
    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF');
});

test('a voided receipt renders the void variant', function (): void {
    $shop = brandShop();
    $owner = brandStaff($shop, RoleSlug::ShopOwner, ['can_reverse_payments' => true]);
    $order = brandOrder($shop, 90);
    payBrandOrder($this, $order, $owner, 90);

    $payment = OrderPayment::withoutGlobalScopes()
        ->where('print_order_id', $order->id)
        ->where('entry_type', 'payment')
        ->sole();
    $this->actingAs($owner)
        ->post(route('payments.reverse', $payment), ['reason' => 'Duplicate entry'])
        ->assertRedirect();

    $this->get(route('public.orders.receipts.show', ['shop' => $shop->slug, 'token' => $order->tracking_token]))
        ->assertOk()
        ->assertSee('VOID', false)
        ->assertSee('Voided')
        ->assertSee('Duplicate entry');
});

test('brand colour is validated and applied to the receipt', function (): void {
    $shop = brandShop();
    $owner = brandStaff($shop, RoleSlug::ShopOwner);

    // Too light for AA white text.
    $this->actingAs($owner)
        ->put(route('shop.settings.update'), ['name' => $shop->name, 'receipt_brand_color' => '#FFFFFF'])
        ->assertSessionHasErrors('receipt_brand_color');

    // Invalid hex.
    $this->actingAs($owner)
        ->put(route('shop.settings.update'), ['name' => $shop->name, 'receipt_brand_color' => 'blue'])
        ->assertSessionHasErrors('receipt_brand_color');

    $this->actingAs($owner)
        ->put(route('shop.settings.update'), ['name' => $shop->name, 'receipt_brand_color' => '#1B4332'])
        ->assertRedirect();

    expect(BrandColour::normalize($shop->fresh()->settings['receipt_brand_color'] ?? null))->toBe('#1B4332');

    $order = brandOrder($shop, 40);
    payBrandOrder($this, $order, $owner, 40);

    $this->get(route('public.orders.receipts.show', ['shop' => $shop->slug, 'token' => $order->tracking_token]))
        ->assertOk()
        ->assertSee('background:#1B4332', false);
});

test('signatures and logos stay inside their tenant', function (): void {
    $shopA = brandShop();
    $shopB = brandShop();
    $ownerA = brandStaff($shopA, RoleSlug::ShopOwner);
    $ownerB = brandStaff($shopB, RoleSlug::ShopOwner);
    saveSignature($this, $ownerA);

    $pathA = $ownerA->fresh()->signature_path;
    expect($pathA)->toContain($shopA->storage_hash)
        ->not->toContain($shopB->storage_hash);

    // Tenant B's owner cannot remove tenant A's signature.
    $this->actingAs($ownerB)
        ->delete(route('account.signatures.destroy', $ownerA))
        ->assertNotFound();
    expect(Storage::disk('tenant_files')->exists($pathA))->toBeTrue();

    // A receipt in shop B has no logo or watermark from shop A.
    $img = imagecreatetruecolor(400, 200);
    imagefilledrectangle($img, 0, 0, 400, 200, imagecolorallocate($img, 10, 10, 200));
    ob_start();
    imagepng($img);
    $logoPng = (string) ob_get_clean();
    imagedestroy($img);
    $this->actingAs($ownerA)
        ->post(route('shop.settings.logo.store'), ['logo' => UploadedFile::fake()->createWithContent('logo.png', $logoPng)])
        ->assertRedirect();

    $orderB = brandOrder($shopB, 30);
    payBrandOrder($this, $orderB, $ownerB, 30);
    $receiptB = OrderReceipt::withoutGlobalScopes()->where('tenant_id', $shopB->id)->sole();

    $data = app(ReceiptDocument::class)->data($orderB->fresh(), $receiptB, 'https://example.test/x');
    expect($data['logoDataUri'])->toBeNull()
        ->and($data['watermarkDataUri'])->toBeNull();
});
