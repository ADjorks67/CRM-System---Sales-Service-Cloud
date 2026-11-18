<?php

use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Orders\OrderArtworkService;
use App\Support\Uploads\HeicConverter;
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

test('heic upload is rejected with a clear message when conversion is unavailable', function (): void {
    $converter = Mockery::mock(HeicConverter::class);
    $converter->shouldReceive('convertIfNeeded')
        ->once()
        ->andThrow(ValidationException::withMessages([
            'files' => 'HEIC photos need converting to JPEG on this server. Please export the photo as JPEG or PNG from your phone and upload that instead.',
        ]));
    app()->instance(HeicConverter::class, $converter);

    $company = Company::factory()->create(['setup_completed' => true]);
    $order = PrintOrder::factory()->create(['tenant_id' => $company->id]);
    $upload = UploadedFile::fake()->create('iphone.heic', 100, 'image/heic');

    expect(fn () => app(OrderArtworkService::class)->attachOne($company, $order, $upload, 'customer'))
        ->toThrow(ValidationException::class);
});

test('heic upload is stored as jpeg when converter returns jpeg bytes', function (): void {
    $converter = Mockery::mock(HeicConverter::class);
    $converter->shouldReceive('convertIfNeeded')
        ->once()
        ->andReturn([
            'contents' => 'fake-jpeg-bytes',
            'extension' => 'jpg',
            'mime' => 'image/jpeg',
            'original_name' => 'iphone.jpg',
        ]);
    app()->instance(HeicConverter::class, $converter);

    $company = Company::factory()->create(['setup_completed' => true]);
    $order = PrintOrder::factory()->create(['tenant_id' => $company->id]);
    $upload = UploadedFile::fake()->create('iphone.heic', 100, 'image/heic');

    $file = app(OrderArtworkService::class)->attachOne($company, $order, $upload, 'customer');

    expect($file->mime_type)->toBe('image/jpeg')
        ->and($file->original_name)->toBe('iphone.jpg')
        ->and($file->path)->toEndWith('.jpg');

    Storage::disk('tenant_files')->assertExists($file->path);
});

test('owner can open printable qr poster', function (): void {
    $company = Company::factory()->create([
        'setup_completed' => true,
        'slug' => 'poster-shop',
        'name' => 'Poster Press',
    ]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create([
        'company_id' => $company->id,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($owner)
        ->get(route('shop.qr-poster'))
        ->assertOk()
        ->assertSee('Poster Press')
        ->assertSee(route('public.orders.create', 'poster-shop'), false)
        ->assertSee('Print poster');
});

test('platform admin can record dpc registration status', function (): void {
    $admin = User::factory()->withRole(RoleSlug::SystemAdministrator->value)->create([
        'company_id' => null,
        'email_verified_at' => now(),
    ]);
    $company = Company::factory()->create(['name' => 'DPC Shop']);

    $this->actingAs($admin)
        ->post(route('platform.companies.compliance', $company), [
            'dpc_registration_status' => 'confirmed',
            'dpc_registration_note' => 'Certificate on file',
        ])
        ->assertRedirect();

    $settings = $company->fresh()->settings;
    expect($settings['dpc_registration_status'] ?? null)->toBe('confirmed')
        ->and($settings['dpc_registration_note'] ?? null)->toBe('Certificate on file');
});
