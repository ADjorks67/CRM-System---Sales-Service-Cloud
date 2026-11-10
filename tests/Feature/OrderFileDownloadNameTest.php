<?php

use App\Models\Company;
use App\Models\Customer;
use App\Models\OrderFile;
use App\Models\PrintOrder;
use App\Support\Uploads\OrderFileDownloadName;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('download filename includes customer order number and document type', function (): void {
    $shop = Company::factory()->create();
    $customer = Customer::factory()->create([
        'tenant_id' => $shop->id,
        'name' => 'Ama Mensah',
    ]);
    $order = PrintOrder::factory()->create([
        'customer_id' => $customer->id,
        'tenant_id' => $shop->id,
        'reference' => 'ORDER-1042',
    ]);
    $file = OrderFile::factory()->create([
        'tenant_id' => $shop->id,
        'print_order_id' => $order->id,
        'original_name' => 'scan.pdf',
        'kind' => 'business_card',
    ]);

    $name = app(OrderFileDownloadName::class)->for($order->fresh(['customer']), $file);

    expect($name)->toBe('Ama_Mensah_ORDER-1042_Business-Card_Artwork.pdf');
});
