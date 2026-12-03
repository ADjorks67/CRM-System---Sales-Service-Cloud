<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class UserPaymentPermissionsController extends Controller
{
    /**
     * Per-user payment flags (can_decide_payments / can_reverse_payments).
     * Owners manage any staff account; branch managers only staff in their
     * own branch. Every change is logged.
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorize('managePaymentPermissions', $user);

        $data = $request->validate([
            'can_decide_payments' => ['sometimes', 'boolean'],
            'can_reverse_payments' => ['sometimes', 'boolean'],
        ]);

        $before = [
            'can_decide_payments' => (bool) $user->can_decide_payments,
            'can_reverse_payments' => (bool) $user->can_reverse_payments,
        ];
        $after = [
            'can_decide_payments' => $request->boolean('can_decide_payments'),
            'can_reverse_payments' => $request->boolean('can_reverse_payments'),
        ];

        if ($before === $after) {
            return back()->with('success', 'Payment permissions unchanged.');
        }

        $user->forceFill($after)->save();

        Log::info('staff.payment_permissions.updated', [
            'actor_id' => $request->user()->id,
            'actor_company_id' => $request->user()->company_id,
            'target_user_id' => $user->id,
            'before' => $before,
            'after' => $after,
        ]);

        return back()->with('success', 'Payment permissions updated for '.$user->name.'.');
    }
}
