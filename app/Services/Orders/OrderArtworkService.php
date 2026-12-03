<?php

namespace App\Services\Orders;

use App\Models\Company;
use App\Models\OrderFile;
use App\Models\PrintOrder;
use App\Services\Entitlements\EntitlementService;
use App\Support\Storage\TenantFilePath;
use App\Support\Uploads\FileContentValidator;
use App\Support\Uploads\HeicConverter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderArtworkService
{
    /**
     * @var list<string>
     */
    private const ALLOWED_EXTENSIONS = [
        'pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx',
        'jpg', 'jpeg', 'png', 'webp', 'heic', 'heif',
        'cdr', 'psd', 'ai', 'eps', 'svg',
        'txt', 'csv', 'mp3', 'wav', 'm4a', 'aac', 'ogg', 'webm',
    ];

    /**
     * @var list<string>
     */
    private const VOICE_NOTE_EXTENSIONS = ['mp3', 'wav', 'm4a', 'aac', 'ogg', 'webm'];

    public function __construct(
        private readonly TenantFilePath $paths,
        private readonly FileContentValidator $fileValidator,
        private readonly EntitlementService $entitlements,
        private readonly HeicConverter $heic,
    ) {}

    /**
     * @param  array<int, UploadedFile>  $files
     * @return list<OrderFile>
     */
    public function attachMany(
        Company $shop,
        PrintOrder $order,
        array $files,
        string $source = 'shop',
        ?string $visibility = null,
        ?string $customerLabel = null,
    ): array {
        if ((int) $order->tenant_id !== (int) $shop->id) {
            throw ValidationException::withMessages([
                'files' => 'Order does not belong to this shop.',
            ]);
        }

        $uploads = collect($files)->filter(fn ($f) => $f instanceof UploadedFile)->values();

        $incomingBytes = $uploads->sum(fn (UploadedFile $f) => (int) ($f->getSize() ?: 0));
        $this->entitlements->assertCanAcceptUpload($shop, (int) $incomingBytes);

        $stored = [];

        foreach ($uploads as $upload) {
            $stored[] = $this->attachOne($shop, $order, $upload, $source, $visibility, $customerLabel);
        }

        return $stored;
    }

    public function attachOne(
        Company $shop,
        PrintOrder $order,
        UploadedFile $upload,
        string $source = 'shop',
        ?string $visibility = null,
        ?string $customerLabel = null,
    ): OrderFile {
        $this->fileValidator->assertAllowed($upload);

        $converted = $this->heic->convertIfNeeded($upload);
        $extension = $converted['extension'] ?? $this->safeExtension($upload);
        $detectedMime = $converted['mime'] ?? $this->detectMime($upload);
        $originalName = $converted['original_name']
            ?? Str::limit($upload->getClientOriginalName() ?: ('artwork.'.$extension), 255, '');
        $sizeBytes = $converted !== null
            ? strlen($converted['contents'])
            : ($upload->getSize() ?: 0);
        $source = in_array($source, ['customer', 'shop'], true) ? $source : 'shop';
        $kind = in_array($extension, self::VOICE_NOTE_EXTENSIONS, true) ? 'voice_note' : 'artwork';

        if ($kind === 'voice_note') {
            if ($sizeBytes > 15 * 1024 * 1024) {
                throw ValidationException::withMessages([
                    'files' => 'Voice notes must be 15 MB or smaller. Please record a shorter note.',
                ]);
            }

            if ($order->files()->where('kind', 'voice_note')->exists()) {
                throw ValidationException::withMessages([
                    'files' => 'This order already has a voice note. Remove it before adding another.',
                ]);
            }
        }

        $visibility = $source === 'customer'
            ? 'customer_upload'
            : (in_array($visibility, ['internal', 'shared_with_customer'], true) ? $visibility : 'internal');
        $customerLabel = $source === 'shop'
            ? (in_array($customerLabel, ['finished_work', 'proof', 'receipt', 'other'], true) ? $customerLabel : 'other')
            : null;

        $file = OrderFile::query()->create([
            'tenant_id' => $shop->id,
            'print_order_id' => $order->id,
            'disk' => 'tenant_files',
            'path' => 'pending',
            'original_name' => $originalName,
            'mime_type' => $detectedMime,
            'size_bytes' => $sizeBytes,
            'kind' => $kind,
            'source' => $source,
            'visibility' => $visibility,
            'customer_label' => $customerLabel,
        ]);

        $path = $this->paths->forOrderFile($shop, $order, $file->id);
        $stored = $path.($extension !== '' ? '.'.$extension : '');

        if ($converted !== null) {
            Storage::disk('tenant_files')->put($stored, $converted['contents']);
        } else {
            Storage::disk('tenant_files')->putFileAs(
                dirname($stored),
                $upload,
                basename($stored),
            );
        }

        $file->forceFill(['path' => $stored])->save();

        return $file;
    }

    private function safeExtension(UploadedFile $upload): string
    {
        $extension = strtolower($upload->getClientOriginalExtension());

        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw ValidationException::withMessages([
                'files' => 'This file type is not allowed.',
            ]);
        }

        return $extension;
    }

    private function detectMime(UploadedFile $upload): string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $detected = $finfo ? (string) finfo_file($finfo, $upload->getRealPath()) : '';
        if ($finfo) {
            finfo_close($finfo);
        }

        return $detected !== '' ? $detected : (string) ($upload->getMimeType() ?: 'application/octet-stream');
    }
}
