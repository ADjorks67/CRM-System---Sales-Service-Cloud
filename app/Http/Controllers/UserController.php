<?php

namespace App\Http\Controllers;

use App\Enums\RoleSlug;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Notifications\UserAccountCreatedNotification;
use App\Services\Entitlements\EntitlementService;
use App\Services\PasswordHistoryService;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(
        private readonly PasswordHistoryService $passwordHistory,
        private readonly EntitlementService $entitlements,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', User::class);

        $query = User::query()->with('role');

        if ($request->user()?->company_id !== null) {
            $query->where('company_id', $request->user()->company_id);
        }

        $applied = ListQuery::apply(
            $query,
            $request,
            allowedSorts: ['name', 'email', 'created_at'],
            defaultSort: 'name',
            defaultColumns: ['name', 'email', 'role', 'status'],
            availableColumns: ['name', 'email', 'role', 'status', 'created_at'],
        );

        return view('users.index', [
            'users' => ListQuery::paginate($applied),
            'columns' => $applied['columns'],
            'sort' => $applied['sort'],
            'direction' => $applied['direction'],
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', User::class);

        return view('users.create', [
            'roles' => $this->assignableRoles($request->user()),
            'branches' => $this->shopBranches($request->user()),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validated();
        $plainPassword = $data['password'];
        $data['is_active'] = $request->boolean('is_active', true);
        $data['can_decide_payments'] = $request->boolean('can_decide_payments');
        $data['can_reverse_payments'] = $request->boolean('can_reverse_payments');

        if ($actor?->company_id !== null) {
            $data['company_id'] = $actor->company_id;
            $company = $actor->company;
            if ($company === null) {
                abort(403);
            }
            $role = Role::query()->find((int) ($data['role_id'] ?? 0));
            $slug = RoleSlug::tryFrom((string) ($role?->slug ?? ''));
            $this->entitlements->assertCanCreateStaff($company, $slug);
            $this->assertBranchBelongsToShop($company->id, $data['branch_id'] ?? null);
        } else {
            unset($data['branch_id']);
        }

        $user = User::query()->create($data);
        $user->forceFill(['must_change_password' => true])->save();
        $this->passwordHistory->store($user, $plainPassword);

        $token = Password::broker()->createToken($user);
        $user->notify(new UserAccountCreatedNotification($token, $plainPassword));

        return redirect()
            ->route('users.index')
            ->with('success', 'User created. A password setup email was sent.');
    }

    public function show(User $user): View
    {
        $this->authorize('view', $user);
        $user->load('role');

        return view('users.show', compact('user'));
    }

    public function edit(Request $request, User $user): View
    {
        $this->authorize('update', $user);

        return view('users.edit', [
            'user' => $user,
            'roles' => $this->assignableRoles($request->user(), $user),
            'branches' => $this->shopBranches($request->user()),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        unset($data['clear_lock']);

        if ($request->boolean('clear_lock')) {
            $user->clearLoginFailures();
        }

        if (empty($data['password'])) {
            unset($data['password']);
        } else {
            $this->passwordHistory->store($user, $data['password']);
        }

        $data['is_active'] = $request->boolean('is_active');
        $data['can_decide_payments'] = $request->boolean('can_decide_payments');
        $data['can_reverse_payments'] = $request->boolean('can_reverse_payments');

        if ($request->user()?->company_id !== null) {
            $this->assertBranchBelongsToShop((int) $request->user()->company_id, $data['branch_id'] ?? null);
        } else {
            unset($data['branch_id']);
        }

        $user->update($data);

        return redirect()
            ->route('users.index')
            ->with('success', 'User updated successfully.');
    }

    public function destroy(User $user): RedirectResponse
    {
        $this->authorize('delete', $user);

        $user->delete();

        return redirect()
            ->route('users.index')
            ->with('success', 'User deleted successfully.');
    }

    /**
     * @return Collection<int, Role>
     */
    private function assignableRoles(?User $actor, ?User $editing = null)
    {
        if ($actor === null) {
            return Role::query()->whereRaw('1 = 0')->get();
        }

        if ($actor->isShopOwner()) {
            $company = $actor->company;
            $slugs = collect(
                $company && $this->entitlements->hasGrowth($company)
                    ? RoleSlug::growthAssignable()
                    : RoleSlug::relataAssignable()
            )->map->value;

            // Keep the current role visible when editing an owner account.
            if ($editing?->hasRole(RoleSlug::ShopOwner)) {
                $slugs = $slugs->push(RoleSlug::ShopOwner->value);
            }

            return Role::query()
                ->whereIn('slug', $slugs->unique()->all())
                ->orderBy('name')
                ->get();
        }

        return Role::query()
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, Branch>
     */
    private function shopBranches(?User $actor)
    {
        if ($actor?->company_id === null) {
            return Branch::query()->whereRaw('1 = 0')->get();
        }

        return Branch::query()
            ->where('tenant_id', $actor->company_id)
            ->where(function ($q): void {
                $q->where('status', 'live')->orWhereNull('status');
            })
            ->orderBy('name')
            ->get();
    }

    private function assertBranchBelongsToShop(int $tenantId, mixed $branchId): void
    {
        if ($branchId === null || $branchId === '') {
            return;
        }

        $ok = Branch::query()
            ->where('tenant_id', $tenantId)
            ->whereKey((int) $branchId)
            ->exists();

        abort_unless($ok, 422, 'Branch does not belong to this shop.');
    }
}
