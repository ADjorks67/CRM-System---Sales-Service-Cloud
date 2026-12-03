<?php

namespace App\Http\Controllers\Orders;

use App\Http\Controllers\Controller;
use App\Models\OrderFile;
use App\Models\PrintOrder;
use App\Support\Uploads\OrderFileDownloadName;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderFileDownloadController extends Controller
{
    public function __invoke(
        Request $request,
        PrintOrder $order,
        OrderFile $file,
        OrderFileDownloadName $names,
    ): StreamedResponse {
        abort_unless((int) $file->print_order_id === (int) $order->id, 404);
        abort_unless((int) $file->tenant_id === (int) $order->tenant_id, 404);

        if ($file->kind === 'voice_note') {
            $this->authorize('accessVoiceNote', $order);
        } else {
            $this->authorize('downloadFiles', $order);
        }

        $disk = Storage::disk($file->disk ?: 'tenant_files');
        abort_unless($disk->exists($file->path), 404);

        // Voice notes stream inline so the staff player can use them;
        // everything else keeps the attachment download behaviour.
        if ($request->boolean('stream')
            && str_starts_with(strtolower((string) $file->mime_type), 'audio/')) {
            return $disk->response($file->path, $file->original_name, [
                'Content-Type' => $file->mime_type,
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return $disk->download($file->path, $names->for($order, $file));
    }
}
