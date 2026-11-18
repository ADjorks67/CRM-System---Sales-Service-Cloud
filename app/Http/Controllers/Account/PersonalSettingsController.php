<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\NotRecentPassword;
use App\Rules\PasswordComplexity;
use App\Services\Entitlements\EntitlementService;
use App\Services\PasswordHistoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class PersonalSettingsController extends Controller
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly PasswordHistoryService $passwordHistory,
    ) {}

    public function edit(Request $request): View
    {
        $user = $request->user();
        $this->authorizePersonalSettings($user);

        return view('account.settings', [
            'user' => $user,
            'passwordChangedAt' => $user->passwordHistories()->latest('created_at')->value('created_at'),
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->authorizePersonalSettings($user);
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $user->forceFill(['name' => $data['name']])->save();

        return back()->with('success', 'Your name has been updated.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->authorizePersonalSettings($user);
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', new PasswordComplexity, new NotRecentPassword($user)],
        ]);

        $this->passwordHistory->store($user, $data['password']);
        $user->forceFill([
            'password' => Hash::make($data['password']),
            'must_change_password' => false,
        ])->save();

        return back()->with('success', 'Your password has been changed.');
    }

    private function authorizePersonalSettings(User $user): void
    {
        abort_unless(
            $user->isShopAssistant()
                && $user->company !== null
                && ! $this->entitlements->hasGrowth($user->company),
            403
        );
    }
}
