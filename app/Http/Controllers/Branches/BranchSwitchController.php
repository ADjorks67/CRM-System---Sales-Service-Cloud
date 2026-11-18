<?php

namespace App\Http\Controllers\Branches;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BranchSwitchController extends Controller
{
    public const SESSION_KEY = 'relata.active_branch_id';

    public function __invoke(Request $request): RedirectResponse
    {
        $company = $request->user()?->company;
        abort_unless($company !== null, 403);
        abort_unless($request->user()->isShopOwner(), 403);

        $data = $request->validate([
            'branch_id' => ['nullable', 'integer'],
        ]);

        $branchId = $data['branch_id'] ?? null;

        if ($branchId === null || $branchId === '') {
            $request->session()->forget(self::SESSION_KEY);

            return back()->with('success', 'Showing all branches.');
        }

        $ok = Branch::query()
            ->where('tenant_id', $company->id)
            ->whereKey((int) $branchId)
            ->where(function ($q): void {
                $q->where('status', 'live')->orWhereNull('status');
            })
            ->exists();

        abort_unless($ok, 422, 'Branch is not available.');

        $request->session()->put(self::SESSION_KEY, (int) $branchId);

        return back()->with('success', 'Branch filter updated.');
    }
}
