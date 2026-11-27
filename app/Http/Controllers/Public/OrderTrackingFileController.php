<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\OrderFile;
use App\Support\Uploads\OrderFileDownloadName;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderTrackingFileController extends Controller
{
    public function __invoke(
        Request $request,
        string $shop,
        string $token,
        int $file,
        OrderFileDownloadName $names,
    ): StreamedResponse {
        $company = Company::query()->where('slug', $shop)->firstOrFail();
        $order = $company->printOrders()
            ->withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('tracking_token', $token)
            ->firstOrFail();

        $orderFile = OrderFile::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('print_order_id', $order->id)
            ->whereKey($file)
            ->whereIn('visibility', ['customer_upload', 'shared_with_customer'])
            ->firstOrFail();

        $disk = Storage::disk($orderFile->disk ?: 'tenant_files');
        abort_unless($disk->exists($orderFile->path), 404);

        if ($request->boolean('download')) {
            return $disk->download($orderFile->path, $names->for($order, $orderFile));
        }

        $previewableTypes = ['application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (! in_array(strtolower((string) $orderFile->mime_type), $previewableTypes, true)) {
            return $disk->download($orderFile->path, $names->for($order, $orderFile));
        }

        return $disk->response($orderFile->path, $orderFile->original_name, [
            'Content-Type' => $orderFile->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
