<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Receipts\SignatureImageProcessor;
use App\Services\Receipts\UserSignatureStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class SignatureController extends Controller
{
    public function __construct(
        private readonly UserSignatureStore $signatures,
        private readonly SignatureImageProcessor $processor,
    ) {}

    public function edit(Request $request): View
    {
        $user = $request->user();
        $this->authorizeSigner($user);

        return view('account.signature', [
            'user' => $user,
            'signatureDataUri' => $this->signatures->dataUriFor($user),
            'staffSignatures' => $user->isShopOwner() && $user->company
                ? $user->company->users()
                    ->whereNotNull('signature_path')
                    ->orderBy('name')
                    ->get(['id', 'name', 'role_id'])
                : collect(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeSigner($user);

        $data = $request->validate([
            'signature' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'signature_data' => ['nullable', 'string', 'max:1000000'],
            'threshold' => ['nullable', 'integer', 'min:50', 'max:100'],
        ]);

        $source = $data['signature'] ?? null;
        $dataUrl = trim((string) ($data['signature_data'] ?? ''));

        if ($source === null && $dataUrl === '') {
            throw ValidationException::withMessages([
                'signature' => 'Draw your signature or upload an image first.',
            ]);
        }

        // Canvas exports arrive as a data URL; uploads as a file.
        $binary = $source !== null
            ? (string) $source->get()
            : $this->processor->decodeDataUrl($dataUrl);

        $threshold = isset($data['threshold'])
            ? ((int) $data['threshold']) / 100
            : SignatureImageProcessor::DEFAULT_THRESHOLD;

        try {
            $this->signatures->store($user, $binary, $threshold);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['signature' => $e->getMessage()]);
        }

        return back()->with('success', 'Your signature was saved. It will appear on receipts you sign.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeSigner($user);

        $this->signatures->delete($user);

        return back()->with('success', 'Your signature was removed.');
    }

    /**
     * Shop owners may remove any staff member's signature; everyone
     * else can only manage their own (handled by destroy()).
     */
    public function destroyFor(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->isShopOwner(), 403);
        abort_unless($actor->company_id !== null && (int) $actor->company_id === (int) $user->company_id, 404);

        $this->signatures->delete($user);

        return back()->with('success', 'Signature removed for '.Str::title(Str::lower($user->name)).'.');
    }

    private function authorizeSigner(User $user): void
    {
        abort_unless($user->canSignReceipts(), 403);
    }
}
