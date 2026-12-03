<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\OrderProof;
use App\Models\PrintOrder;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderTrackingProofFileController extends Controller
{
    public function __invoke(string $shop, string $token, int $proof): StreamedResponse
    {
        $company = Company::query()->where('slug', $shop)->firstOrFail();
        $order = PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('tracking_token', $token)
            ->firstOrFail();

        $proofModel = OrderProof::withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->whereKey($proof)
            ->firstOrFail();

        abort_unless((int) $proofModel->print_order_id === (int) $order->id, 404);
        abort_if(in_array($proofModel->path, ['', 'pending', 'preview-only'], true), 404);

        $disk = Storage::disk($proofModel->disk ?: 'tenant_files');
        abort_unless($disk->exists($proofModel->path), 404);

        return $disk->download($proofModel->path, basename($proofModel->original_name));
    }
}
