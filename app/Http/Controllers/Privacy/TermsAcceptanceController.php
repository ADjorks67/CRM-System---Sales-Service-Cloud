<?php

namespace App\Http\Controllers\Privacy;

use App\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use App\Support\RelataHome;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TermsAcceptanceController extends Controller
{
    public function edit(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->accepted_terms_version === config('relata.legal.terms.version')) {
            return redirect(RelataHome::url($user));
        }

        return view('auth.terms-accept', [
            'termsVersion' => config('relata.legal.terms.version'),
            'termsUpdatedOn' => config('relata.legal.terms.updated_on'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'accept' => ['accepted'],
        ]);

        $user = $request->user();
        $now = now();
        $version = config('relata.legal.terms.version');

        $user->forceFill([
            'accepted_terms_version' => $version,
            'accepted_terms_at' => $now,
        ])->save();

        if ($user->role?->slug === RoleSlug::ShopOwner->value && $user->company !== null) {
            $user->company->forceFill([
                'accepted_terms_version' => $version,
                'accepted_terms_at' => $now,
            ])->save();
        }

        return redirect()
            ->intended(RelataHome::url($user))
            ->with('success', 'Thanks — you accepted the current Terms and Privacy Policy.');
    }
}
