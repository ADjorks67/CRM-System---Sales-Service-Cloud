<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForcePasswordChangeRequest;
use App\Services\PasswordHistoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ForcePasswordChangeController extends Controller
{
    public function __construct(private readonly PasswordHistoryService $passwordHistory) {}

    public function create(): View
    {
        return view('auth.force-password');
    }

    public function store(ForcePasswordChangeRequest $request): RedirectResponse
    {
        $password = $request->validated()['password'];
        $user = $request->user();

        $user->forceFill([
            'password' => $password,
            'must_change_password' => false,
        ])->save();

        $this->passwordHistory->store($user, $password);

        $request->session()->regenerate();

        return redirect()
            ->route('welcome')
            ->with('success', 'Password updated. You can continue.');
    }
}
