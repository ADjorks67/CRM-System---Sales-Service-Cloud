<?php

namespace App\Services\Team;

use App\Enums\RoleSlug;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Role;
use App\Models\StaffBranchAssignment;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Notifications\StaffInvitationNotification;
use App\Services\Billing\GrowthStaffBillingCalculator;
use App\Services\Entitlements\EntitlementService;
use App\Services\PasswordHistoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StaffInvitationService
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly PasswordHistoryService $passwordHistory,
        private readonly GrowthStaffBillingCalculator $staffBilling,
    ) {}

    /**
     * @param  array{name: string, email: string, role_id: int, branch_id?: int|null}  $data
     * @return array{invitation: StaffInvitation, plain_token: string}
     */
    public function create(User $inviter, Company $company, array $data): array
    {
        $this->assertInviterAuthorized($inviter, $company);

        $role = Role::query()->find((int) $data['role_id']);
        $roleSlug = RoleSlug::tryFrom((string) ($role?->slug ?? ''));
        if ($role === null || $roleSlug === null) {
            throw ValidationException::withMessages([
                'role_id' => 'Choose a valid staff role.',
            ]);
        }

        $this->assertRoleAllowed($inviter, $company, $roleSlug);
        $this->entitlements->assertCanInviteStaff($company, $roleSlug);
        $this->assertEmailAvailable($company, (string) $data['email']);

        $branchId = $this->resolveInviteBranchId($inviter, $company, $data['branch_id'] ?? null);

        $plainToken = Str::random(64);

        $invitation = new StaffInvitation;
        $invitation->forceFill([
            'tenant_id' => $company->id,
            'branch_id' => $branchId,
            'invited_by_user_id' => $inviter->id,
            'email' => strtolower(trim((string) $data['email'])),
            'name' => trim((string) $data['name']),
            'role_id' => $role->id,
            'token_hash' => hash('sha256', $plainToken),
            'expires_at' => now()->addDays(7),
        ])->save();

        $invitation->load(['role', 'tenant', 'invitedBy']);
        $invitation->notify(new StaffInvitationNotification($plainToken));

        return ['invitation' => $invitation, 'plain_token' => $plainToken];
    }

    /**
     * @return array{invitation: StaffInvitation, plain_token: string}
     */
    public function resend(User $actor, StaffInvitation $invitation): array
    {
        $company = $invitation->tenant;
        if ($company === null) {
            throw ValidationException::withMessages([
                'invitation' => 'Invitation shop was not found.',
            ]);
        }

        $this->assertInviterAuthorized($actor, $company);

        if ($invitation->isAccepted() || $invitation->isRevoked()) {
            throw ValidationException::withMessages([
                'invitation' => 'This invitation can no longer be resent.',
            ]);
        }

        $roleSlug = RoleSlug::tryFrom((string) ($invitation->role?->slug ?? ''));
        $this->entitlements->assertCanInviteStaff($company, $roleSlug);
        $this->assertEmailAvailable($company, $invitation->email, $invitation->id);

        $plainToken = Str::random(64);

        $invitation->forceFill([
            'token_hash' => hash('sha256', $plainToken),
            'expires_at' => now()->addDays(7),
            'revoked_at' => null,
        ])->save();

        $invitation->load(['role', 'tenant', 'invitedBy']);
        $invitation->notify(new StaffInvitationNotification($plainToken));

        return ['invitation' => $invitation, 'plain_token' => $plainToken];
    }

    public function revoke(User $actor, StaffInvitation $invitation): void
    {
        $company = $invitation->tenant;
        if ($company === null) {
            abort(404);
        }

        $this->assertInviterAuthorized($actor, $company);

        if ($invitation->isAccepted()) {
            throw ValidationException::withMessages([
                'invitation' => 'Accepted invitations cannot be revoked.',
            ]);
        }

        $invitation->forceFill([
            'revoked_at' => now(),
            'token_hash' => hash('sha256', Str::random(64)),
        ])->save();
    }

    public function findPendingByToken(string $plainToken): ?StaffInvitation
    {
        $hash = hash('sha256', $plainToken);

        return StaffInvitation::query()
            ->with(['role', 'tenant', 'branch'])
            ->where('token_hash', $hash)
            ->first();
    }

    /**
     * @param  array{password: string, password_confirmation?: string}  $data
     */
    public function accept(StaffInvitation $invitation, array $data): User
    {
        if ($invitation->isRevoked()) {
            throw ValidationException::withMessages([
                'token' => 'This invitation has been revoked.',
            ]);
        }

        if ($invitation->isAccepted()) {
            throw ValidationException::withMessages([
                'token' => 'This invitation has already been used.',
            ]);
        }

        if ($invitation->isExpired()) {
            throw ValidationException::withMessages([
                'token' => 'This invitation has expired. Ask your shop admin to resend it.',
            ]);
        }

        $company = $invitation->tenant;
        if ($company === null) {
            throw ValidationException::withMessages([
                'token' => 'Shop not found for this invitation.',
            ]);
        }

        $roleSlug = RoleSlug::tryFrom((string) ($invitation->role?->slug ?? ''));
        $this->entitlements->assertCanInviteStaff($company, $roleSlug);
        $this->assertEmailAvailable($company, $invitation->email, $invitation->id);

        $plainPassword = (string) $data['password'];

        return DB::transaction(function () use ($invitation, $company, $plainPassword): User {
            /** @var StaffInvitation $locked */
            $locked = StaffInvitation::query()
                ->with('role')
                ->whereKey($invitation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isPending()) {
                throw ValidationException::withMessages([
                    'token' => 'This invitation is no longer valid.',
                ]);
            }

            $user = User::query()->create([
                'company_id' => $company->id,
                'branch_id' => $locked->branch_id,
                'name' => $locked->name,
                'email' => $locked->email,
                'password' => $plainPassword,
                'role_id' => $locked->role_id,
                'is_active' => true,
                'must_change_password' => false,
            ]);

            $user->forceFill([
                'email_verified_at' => now(),
                'must_change_password' => false,
            ])->save();

            $this->passwordHistory->store($user, $plainPassword);

            $assignedRoleSlug = (string) ($locked->role?->slug ?? '');
            $assignmentActive = true;
            if ($locked->branch_id && in_array($assignedRoleSlug, [RoleSlug::Designer->value, RoleSlug::Production->value], true)) {
                $price = $this->staffBilling->extraPriceForRole($assignedRoleSlug);
                $chargeableAfter = $this->staffBilling->chargeableCountForBranchRole(
                    $company,
                    (int) $locked->branch_id,
                    $assignedRoleSlug,
                    1,
                );
                $chargeableBefore = $this->staffBilling->chargeableCountForBranchRole(
                    $company,
                    (int) $locked->branch_id,
                    $assignedRoleSlug,
                    0,
                );
                if ($price !== null && $chargeableAfter > $chargeableBefore) {
                    $assignmentActive = false;
                }
            }

            if ($locked->branch_id !== null) {
                StaffBranchAssignment::query()->create([
                    'tenant_id' => $company->id,
                    'user_id' => $user->id,
                    'branch_id' => $locked->branch_id,
                    'role_id' => $locked->role_id,
                    'is_active' => $assignmentActive,
                    'activated_at' => $assignmentActive ? now() : null,
                ]);
            }

            $locked->forceFill([
                'accepted_at' => now(),
                'accepted_user_id' => $user->id,
                'token_hash' => hash('sha256', Str::random(64)),
            ])->save();

            return $user;
        });
    }

    private function assertInviterAuthorized(User $inviter, Company $company): void
    {
        if ((int) $inviter->company_id !== (int) $company->id) {
            abort(403);
        }

        $slug = RoleSlug::tryFrom((string) ($inviter->role?->slug ?? ''));
        if ($slug === null || ! $slug->canInviteStaff()) {
            abort(403, 'You cannot manage team invitations.');
        }

        if ($slug === RoleSlug::BranchManager && ! $this->entitlements->hasGrowth($company)) {
            abort(403, 'Team invitations require Growth.');
        }
    }

    private function assertRoleAllowed(User $inviter, Company $company, RoleSlug $role): void
    {
        if ($role === RoleSlug::ShopOwner || $role === RoleSlug::SystemAdministrator) {
            throw ValidationException::withMessages([
                'role_id' => 'That role cannot be invited.',
            ]);
        }

        if ($inviter->isShopOwner()) {
            $allowed = $this->entitlements->hasGrowth($company)
                ? RoleSlug::growthAssignable()
                : RoleSlug::relataAssignable();

            if (! in_array($role, $allowed, true)) {
                throw ValidationException::withMessages([
                    'role_id' => 'That role is not available on your plan.',
                ]);
            }

            return;
        }

        if ($inviter->hasRole(RoleSlug::BranchManager)) {
            if (! in_array($role, RoleSlug::managerInviteable(), true)) {
                throw ValidationException::withMessages([
                    'role_id' => 'Managers may invite assistants, designers, production staff, and cashiers only.',
                ]);
            }

            return;
        }

        abort(403);
    }

    private function assertEmailAvailable(Company $company, string $email, ?int $ignoreInvitationId = null): void
    {
        $normalized = strtolower(trim($email));

        $exists = User::query()
            ->where('company_id', $company->id)
            ->whereRaw('lower(email) = ?', [$normalized])
            ->where('is_active', true)
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'email' => 'That email already belongs to an active member of this shop.',
            ]);
        }

        $pending = StaffInvitation::query()
            ->where('tenant_id', $company->id)
            ->whereRaw('lower(email) = ?', [$normalized])
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->when($ignoreInvitationId, fn ($q) => $q->whereKeyNot($ignoreInvitationId))
            ->exists();

        if ($pending) {
            throw ValidationException::withMessages([
                'email' => 'An open invitation already exists for that email.',
            ]);
        }
    }

    private function resolveInviteBranchId(User $inviter, Company $company, mixed $branchId): ?int
    {
        if ($inviter->hasRole(RoleSlug::BranchManager)) {
            if ($inviter->branch_id === null) {
                throw ValidationException::withMessages([
                    'branch_id' => 'Your account is not assigned to a branch, so you cannot invite staff.',
                ]);
            }

            return (int) $inviter->branch_id;
        }

        return $this->resolveBranchId($company, $branchId);
    }

    private function resolveBranchId(Company $company, mixed $branchId): ?int
    {
        if ($branchId === null || $branchId === '') {
            return null;
        }

        $branch = Branch::withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->whereKey((int) $branchId)
            ->first();

        if ($branch === null) {
            throw ValidationException::withMessages([
                'branch_id' => 'Choose a branch that belongs to this shop.',
            ]);
        }

        return (int) $branch->id;
    }
}
