<?php

namespace App\Http\Controllers\Team;

use App\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use App\Http\Requests\Team\StoreStaffInvitationRequest;
use App\Models\Branch;
use App\Models\Role;
use App\Models\StaffBranchAssignment;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Services\Billing\AddOnCheckoutService;
use App\Services\Billing\GrowthStaffBillingCalculator;
use App\Services\Entitlements\EntitlementService;
use App\Services\Team\StaffInvitationService;
use App\Support\Tenancy\ActiveBranch;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StaffInvitationController extends Controller
{
    public function __construct(
        private readonly StaffInvitationService $invitations,
        private readonly EntitlementService $entitlements,
        private readonly GrowthStaffBillingCalculator $staffBilling,
        private readonly AddOnCheckoutService $addOnCheckouts,
        private readonly ActiveBranch $activeBranch,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('invite', User::class);

        $user = $request->user();
        $company = $user?->company;
        abort_unless($company !== null, 403);

        $managerBranchId = $user->hasRole(RoleSlug::BranchManager) ? $user->branch_id : null;
        abort_if($user->hasRole(RoleSlug::BranchManager) && $managerBranchId === null, 403);

        // Owners viewing a single branch see that branch's staff only;
        // Branch Managers are always pinned to their own branch.
        $staffBranchId = $managerBranchId ?? ($user->isShopOwner() ? $this->activeBranch->idFor($user) : null);

        $membersQuery = User::query()
            ->with('role')
            ->where('company_id', $company->id)
            ->orderBy('name');

        if ($staffBranchId !== null) {
            $membersQuery->where('branch_id', $staffBranchId);
        }

        $members = $membersQuery->get();

        $pendingQuery = StaffInvitation::query()
            ->with(['role', 'branch'])
            ->where('tenant_id', $company->id)
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->orderByDesc('created_at');

        if ($staffBranchId !== null) {
            $pendingQuery->where('branch_id', $staffBranchId);
        }

        $pending = $pendingQuery->get();

        $inactiveAssignmentsQuery = StaffBranchAssignment::query()
            ->with(['user', 'branch', 'role'])
            ->where('tenant_id', $company->id)
            ->where('is_active', false)
            ->whereNull('deactivated_at')
            ->orderByDesc('id');

        if ($staffBranchId !== null) {
            $inactiveAssignmentsQuery->where('branch_id', $staffBranchId);
        }

        $inactiveAssignments = $inactiveAssignmentsQuery->get();

        $branchesQuery = Branch::withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->orderBy('name');

        if ($managerBranchId !== null) {
            $branchesQuery->whereKey($managerBranchId);
        }

        return view('team.index', [
            'company' => $company,
            'members' => $members,
            'pending' => $pending,
            'roles' => $this->assignableRoles($user),
            'branches' => $branchesQuery->get(),
            'staffLimit' => $this->entitlements->staffLimitFor($company),
            'staffUsed' => $members->filter(fn (User $m) => ! $m->isShopOwner())->count(),
            'displayRoles' => RoleSlug::relataDisplayRoles(),
            'hasGrowth' => $this->entitlements->hasGrowth($company),
            'billingSummary' => $user->isShopOwner() && $this->entitlements->hasGrowth($company)
                ? $this->staffBilling->summarize($company)
                : null,
            'inactiveAssignments' => $inactiveAssignments,
            'managerScoped' => $managerBranchId !== null,
        ]);
    }

    public function payAssignment(Request $request, StaffBranchAssignment $assignment): RedirectResponse
    {
        abort_unless($request->user()?->isShopOwner(), 403);
        $company = $request->user()->company;
        abort_unless($company !== null && (int) $assignment->tenant_id === (int) $company->id, 404);
        abort_unless(! $assignment->is_active && $assignment->deactivated_at === null, 422);

        $assignment->loadMissing('role');
        $roleSlug = (string) ($assignment->role?->slug ?? '');
        $result = $this->addOnCheckouts->startStaffExtraCheckout(
            $company,
            $assignment,
            $request->user(),
            $roleSlug,
            1,
        );

        return redirect()->away($result['authorization_url']);
    }

    public function deactivateAssignment(Request $request, StaffBranchAssignment $assignment): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor?->isShopOwner() || $actor?->hasRole(RoleSlug::BranchManager), 403);
        $company = $actor->company;
        abort_unless($company !== null && (int) $assignment->tenant_id === (int) $company->id, 404);

        if ($actor->hasRole(RoleSlug::BranchManager) && ! $actor->isShopOwner()) {
            abort_unless((int) $assignment->branch_id === (int) $actor->branch_id, 403);
        }

        $assignment->deactivate($actor);

        return back()->with('success', 'Assignment deactivated. History is preserved and seats free for future billing.');
    }

    public function store(StoreStaffInvitationRequest $request): RedirectResponse
    {
        $company = $request->user()?->company;
        abort_unless($company !== null, 403);

        $this->invitations->create($request->user(), $company, $request->validated());

        return back()->with('success', 'Invitation sent.');
    }

    public function resend(Request $request, StaffInvitation $invitation): RedirectResponse
    {
        $this->authorize('invite', User::class);
        abort_unless((int) $invitation->tenant_id === (int) $request->user()?->company_id, 404);

        $this->invitations->resend($request->user(), $invitation);

        return back()->with('success', 'Invitation resent.');
    }

    public function destroy(Request $request, StaffInvitation $invitation): RedirectResponse
    {
        $this->authorize('invite', User::class);
        abort_unless((int) $invitation->tenant_id === (int) $request->user()?->company_id, 404);

        $this->invitations->revoke($request->user(), $invitation);

        return back()->with('success', 'Invitation revoked.');
    }

    /**
     * @return Collection<int, Role>
     */
    private function assignableRoles(?User $actor)
    {
        if ($actor === null || $actor->company_id === null) {
            return Role::query()->whereRaw('1 = 0')->get();
        }

        if ($actor->isShopOwner()) {
            $slugs = collect(
                $this->entitlements->hasGrowth($actor->company)
                    ? RoleSlug::growthAssignable()
                    : RoleSlug::relataAssignable()
            )->map->value;

            return Role::query()->whereIn('slug', $slugs->all())->orderBy('name')->get();
        }

        if ($actor->hasRole(RoleSlug::BranchManager)) {
            return Role::query()
                ->whereIn('slug', collect(RoleSlug::managerInviteable())->map->value->all())
                ->orderBy('name')
                ->get();
        }

        return Role::query()->whereRaw('1 = 0')->get();
    }
}
