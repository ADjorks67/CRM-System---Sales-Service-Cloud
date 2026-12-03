<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Services\Receipts\ReceiptLogoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ShopLogoController extends Controller
{
    public function __construct(private readonly ReceiptLogoService $logos) {}

    public function store(Request $request): RedirectResponse
    {
        $company = $request->user()->company;
        abort_if($company === null, 403);

        $data = $request->validate([
            'logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);

        try {
            $this->logos->store($company, $data['logo']);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['logo' => $e->getMessage()]);
        }

        return back()->with('success', 'Shop logo updated. It now appears on receipts.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $company = $request->user()->company;
        abort_if($company === null, 403);

        $this->logos->remove($company);

        return back()->with('success', 'Shop logo removed. Receipts will show your shop initials instead.');
    }
}
