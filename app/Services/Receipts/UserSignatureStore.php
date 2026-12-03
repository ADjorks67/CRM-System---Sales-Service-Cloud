<?php

namespace App\Services\Receipts;

use App\Models\Company;
use App\Models\OrderReceipt;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Stores processed signature PNGs on the private tenant disk. Files
 * are never URL-addressable: they are only ever embedded into receipt
 * renders as data URIs. Each receipt snapshots its signer's signature
 * at issue time so later changes never alter an issued receipt.
 */
class UserSignatureStore
{
    private const DISK = 'tenant_files';

    public function __construct(private readonly SignatureImageProcessor $processor) {}

    public function pathFor(User $user): string
    {
        return sprintf('tenants/%s/signatures/%d.png', $this->tenantHash($user->company), $user->id);
    }

    public function receiptSnapshotPath(Company $tenant, OrderReceipt $receipt): string
    {
        return sprintf('tenants/%s/receipts/%d/signature.png', $this->tenantHash($tenant), $receipt->id);
    }

    /**
     * Process and store a signature for the user, replacing any
     * previous one.
     *
     * @param  string|UploadedFile  $source  raw bytes or upload
     * @return array{contents: string, width: int, height: int}
     */
    public function store(User $user, mixed $source, float $threshold = SignatureImageProcessor::DEFAULT_THRESHOLD): array
    {
        abort_unless($user->company_id !== null, 403);

        $binary = $source instanceof UploadedFile
            ? (string) $source->get()
            : (is_string($source) && str_starts_with($source, 'data:')
                ? $this->processor->decodeDataUrl($source)
                : (string) $source);

        $processed = $this->processor->process($binary, $threshold);

        Storage::disk(self::DISK)->put($this->pathFor($user), $processed['contents']);
        $user->forceFill(['signature_path' => $this->pathFor($user)])->save();

        return $processed;
    }

    public function delete(User $user): void
    {
        if ($user->signature_path) {
            Storage::disk(self::DISK)->delete($user->signature_path);
        }
        if ($user->signature_path !== null) {
            $user->forceFill(['signature_path' => null])->save();
        }
    }

    public function exists(User $user): bool
    {
        return $user->signature_path !== null
            && Storage::disk(self::DISK)->exists($user->signature_path);
    }

    /**
     * PNG data URI for embedding in a receipt, or null when the user
     * has no signature on file.
     */
    public function dataUriFor(User $user): ?string
    {
        if (! $this->exists($user)) {
            return null;
        }

        $contents = Storage::disk(self::DISK)->get($user->signature_path);

        return $contents === null ? null : 'data:image/png;base64,'.base64_encode($contents);
    }

    /**
     * Copies the signer's current signature onto the receipt row so the
     * issued receipt is immutable. Safe to call inside a transaction:
     * file writes are not rolled back, but the copy is keyed by the
     * receipt id so it is written exactly once.
     */
    public function snapshotFor(OrderReceipt $receipt, User $signer): void
    {
        $tenant = $signer->company ?? $receipt->printOrder?->tenant;

        $receipt->forceFill(['signed_by_user_id' => $signer->id]);

        if ($tenant === null || ! $this->exists($signer)) {
            $receipt->save();

            return;
        }

        $path = $this->receiptSnapshotPath($tenant, $receipt);
        Storage::disk(self::DISK)->copy($signer->signature_path, $path);
        $receipt->forceFill(['signature_path' => $path])->save();
    }

    /**
     * Data URI for the signature snapshotted on the receipt, or null.
     */
    public function receiptDataUri(OrderReceipt $receipt): ?string
    {
        return $this->dataUriForPath($receipt->signature_path);
    }

    /**
     * Copies the signer's current signature into a tenant folder for a
     * non-receipt document (quotation, invoice). Returns the stored path,
     * or null when the signer has no signature on file.
     */
    public function snapshotDocument(Company $tenant, string $directory, int $id, User $signer): ?string
    {
        if (! $this->exists($signer)) {
            return null;
        }

        $path = sprintf('tenants/%s/%s/%d/signature.png', $this->tenantHash($tenant), $directory, $id);
        Storage::disk(self::DISK)->copy($signer->signature_path, $path);

        return $path;
    }

    /**
     * PNG data URI for any stored signature path, or null.
     */
    public function dataUriForPath(?string $path): ?string
    {
        if ($path === null || ! Storage::disk(self::DISK)->exists($path)) {
            return null;
        }

        $contents = Storage::disk(self::DISK)->get($path);

        return $contents === null ? null : 'data:image/png;base64,'.base64_encode($contents);
    }

    private function tenantHash(?Company $tenant): string
    {
        if ($tenant === null) {
            throw new RuntimeException('Signature storage requires a tenant.');
        }

        return $tenant->storage_hash ?: hash('sha256', 'tenant-'.$tenant->id);
    }
}
