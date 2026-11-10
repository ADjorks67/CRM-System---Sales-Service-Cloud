<?php

namespace App\Support\Uploads;

use App\Models\OrderFile;
use App\Models\PrintOrder;
use Illuminate\Support\Str;

class OrderFileDownloadName
{
    public function for(PrintOrder $order, OrderFile $file): string
    {
        $customerModel = $order->customer()
            ->withoutGlobalScopes()
            ->first();

        $customerRaw = trim((string) ($customerModel?->name ?: 'Customer'));
        $customer = trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', $customerRaw), '_') ?: 'Customer';

        $orderNo = preg_replace('/[^A-Za-z0-9\-]/', '', (string) ($order->reference ?: 'ORDER-'.$order->id)) ?: 'ORDER-'.$order->id;

        $docParts = preg_split('/[_\\-\\s]+/', (string) ($file->kind ?: $file->source ?: 'Artwork')) ?: [];
        $docType = collect($docParts)
            ->filter()
            ->map(fn (string $part): string => Str::studly($part))
            ->implode('-');
        $docType = $docType !== '' ? $docType : 'Artwork';

        $extension = pathinfo((string) $file->original_name, PATHINFO_EXTENSION);
        if ($extension === '' && filled($file->path)) {
            $extension = pathinfo((string) $file->path, PATHINFO_EXTENSION);
        }
        $extension = strtolower((string) preg_replace('/[^a-z0-9]/', '', (string) $extension)) ?: 'bin';

        return "{$customer}_{$orderNo}_{$docType}_Artwork.{$extension}";
    }
}
