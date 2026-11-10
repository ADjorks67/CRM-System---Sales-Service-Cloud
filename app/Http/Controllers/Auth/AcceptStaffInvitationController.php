<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AcceptStaffInvitationRequest;
use App\Services\Team\StaffInvitationService;
use App\Support\RelataHome;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AcceptStaffInvitationController extends Controller
{
    public function __construct(private readonly StaffInvitationService $invitations) {}

    public function create(string $token): View|RedirectResponse
    {
        $invitation = $this->invitations->findPendingByToken($token);

        if ($invitation === null) {
            return redirect()
                ->route('login')
                ->with('error', 'This invitation link is invalid.');
        }

        if ($invitation->isRevoked() || $invitation->isAccepted() || $invitation->isExpired()) {
            return view('auth.accept-invitation-invalid', [
                'invitation' => $invitation,
            ]);
        }

        return view('auth.accept-invitation', [
            'invitation' => $invitation,
            'token' => $token,
        ]);
    }

    public function store(AcceptStaffInvitationRequest $request, string $token): RedirectResponse
    {
        $invitation = $this->invitations->findPendingByToken($token);

        if ($invitation === null) {
            return redirect()
                ->route('login')
                ->with('error', 'This invitation link is invalid.');
        }

        $user = $this->invitations->accept($invitation, $request->validated());

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()
            ->intended(RelataHome::url($user))
            ->with('success', 'Welcome to '.$invitation->tenant?->name.'. Your account is ready.');
    }
}
