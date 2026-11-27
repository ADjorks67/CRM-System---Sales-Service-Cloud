<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\OrderFile;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function makeTinyDocxUpload(string $name = 'report.docx'): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'relata-docx-');
    @unlink($path);
    $path .= '.docx';

    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE);
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types></Types>');
    $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document></w:document>');
    $zip->close();

    return new UploadedFile($path, $name, 'application/zip', null, true);
}

test('public order accepts a small docx artwork upload', function (): void {
    Storage::fake('tenant_files');

    $shop = Company::factory()->create([
        'slug' => 'docx-shop',
        'setup_completed' => true,
        'orders_paused' => false,
    ]);
    Branch::factory()->create([
        'tenant_id' => $shop->id,
        'is_primary' => true,
        'status' => 'live',
    ]);
    app(EntitlementService::class)->ensureStarterSubscription($shop);

    $this->post(route('public.orders.store', $shop->slug), [
        'name' => 'Ama',
        'phone' => '0247778899',
        'job_type' => 'document_printing',
        'quantity' => 1,
        'specifications' => [
            'pages' => 12,
            'copies' => 1,
            'size' => 'a4',
            'color' => 'full_colour',
            'sides' => 'double',
        ],
        'consent' => '1',
        'files' => [makeTinyDocxUpload('Npuntu_Technologies_Progress_Report.docx')],
    ])->assertRedirect();

    expect(OrderFile::withoutGlobalScopes()->where('tenant_id', $shop->id)->count())->toBe(1);
});
