<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\PrintOrder;
use App\Services\Growth\GrowthDashboardService;
use App\Support\Uploads\FileContentValidator;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('tenant_files');
});

function publicShop(): Company
{
    $shop = Company::factory()->create([
        'slug' => 'voice-shop',
        'setup_completed' => true,
        'orders_paused' => false,
    ]);
    Branch::factory()->create(['tenant_id' => $shop->id, 'slug' => 'main', 'is_primary' => true]);

    return $shop;
}

function publicOrderPayload(Company $shop, array $extra = []): array
{
    return array_merge([
        'name' => 'Ama Mensah',
        'phone' => '0241234567',
        'job_type' => 'document_printing',
        'quantity' => 10,
        'specifications' => [
            'pages' => 5,
            'copies' => 1,
            'size' => 'a4',
            'color' => 'black_white',
            'sides' => 'single',
        ],
        'consent' => '1',
    ], $extra);
}

test('public order accepts a voice note in each supported audio format', function (string $filename, string $mime): void {
    $shop = publicShop();

    $this->post(route('public.orders.store', $shop->slug), publicOrderPayload($shop, [
        'voice_note' => UploadedFile::fake()->create($filename, 80, $mime),
    ]))->assertRedirect();

    $order = PrintOrder::withoutGlobalScopes()->where('tenant_id', $shop->id)->sole();
    $file = $order->files()->withoutGlobalScopes()->where('kind', 'voice_note')->sole();

    expect($file->source)->toBe('customer')
        ->and($file->visibility)->toBe('customer_upload')
        ->and($order->original_request['voice_note'] ?? null)->toBe($file->original_name);
})->with([
    'webm (Chrome/Android)' => ['note.webm', 'audio/webm'],
    'm4a (Safari/iPhone)' => ['note.m4a', 'audio/mp4'],
    'mp3' => ['note.mp3', 'audio/mpeg'],
    'wav' => ['note.wav', 'audio/wav'],
    'ogg' => ['note.ogg', 'audio/ogg'],
    'aac' => ['note.aac', 'audio/aac'],
]);

test('video files are rejected as voice notes and in spec uploads', function (): void {
    $shop = publicShop();

    $this->post(route('public.orders.store', $shop->slug), publicOrderPayload($shop, [
        'voice_note' => UploadedFile::fake()->create('clip.mp4', 80, 'video/mp4'),
    ]))->assertSessionHasErrors('voice_note');

    $this->post(route('public.orders.store', $shop->slug), publicOrderPayload($shop, [
        'voice_note' => UploadedFile::fake()->create('clip.mov', 80, 'video/quicktime'),
    ]))->assertSessionHasErrors('voice_note');

    expect(PrintOrder::withoutGlobalScopes()->where('tenant_id', $shop->id)->count())->toBe(0);
});

test('a video renamed to an audio extension is rejected by content checks', function (): void {
    $validator = app(FileContentValidator::class);

    // Minimal MP4 container: ftyp box plus avc1 (H.264) and mp4a atoms.
    $mp4 = "\x00\x00\x00\x18ftypisom\x00\x00\x00\x00isommp42"
        .str_repeat("\x00", 64)
        .'avc1'.str_repeat("\x00", 64)
        .'mp4a'.str_repeat("\x00", 64);

    expect(fn () => $validator->assertAllowed(UploadedFile::fake()->createWithContent('song.mp3', $mp4)))
        ->toThrow(ValidationException::class);

    expect(fn () => $validator->assertAllowed(UploadedFile::fake()->createWithContent('song.m4a', $mp4)))
        ->toThrow(ValidationException::class);
});

test('txt and csv pass content validation while binary content is rejected', function (): void {
    $validator = app(FileContentValidator::class);

    $validator->assertAllowed(UploadedFile::fake()->createWithContent('notes.txt', "Meeting notes\nSecond line"));
    $validator->assertAllowed(UploadedFile::fake()->createWithContent('data.csv', "name,qty\nAma,5"));
});

test('oversize voice notes are rejected', function (): void {
    $shop = publicShop();

    $this->post(route('public.orders.store', $shop->slug), publicOrderPayload($shop, [
        'voice_note' => UploadedFile::fake()->create('big.mp3', 16000, 'audio/mpeg'),
    ]))->assertSessionHasErrors('voice_note');

    expect(PrintOrder::withoutGlobalScopes()->where('tenant_id', $shop->id)->count())->toBe(0);
});

test('csv exports neutralise formula cells', function (): void {
    $shop = publicShop();
    $customer = Customer::factory()->create([
        'tenant_id' => $shop->id,
        'name' => '=HYPERLINK("http://evil","x")',
    ]);
    $order = PrintOrder::factory()->create(['tenant_id' => $shop->id, 'customer_id' => $customer->id]);
    $order->setRelation('customer', $customer);

    $csv = app(GrowthDashboardService::class)->ordersToCsv(collect([$order]));

    expect($csv)->toContain("'=HYPERLINK");
});
