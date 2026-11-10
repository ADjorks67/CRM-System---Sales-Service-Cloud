<?php

namespace App\Http\Controllers\Orders;

use App\Http\Controllers\Controller;
use App\Models\OrderFile;
use App\Models\PrintOrder;
use App\Support\Uploads\OrderFileDownloadName;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderFileDownloadController extends Controller
{
    public function __invoke(PrintOrder $order, OrderFile $file, OrderFileDownloadName $names): StreamedResponse
    {
        $this->authorize('downloadFiles', $order);
        abort_unless((int) $file->print_order_id === (int) $order->id, 404);
        abort_unless((int) $file->tenant_id === (int) $order->tenant_id, 404);

        $disk = Storage::disk($file->disk ?: 'tenant_files');
        abort_unless($disk->exists($file->path), 404);

        return $disk->download($file->path, $names->for($order, $file));
    }
}
