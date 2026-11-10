<?php

namespace App\Http\Requests;

use App\Enums\RoleSlug;
use App\Models\Role;
use App\Models\User;
use App\Rules\NotRecentPassword;
use App\Rules\PasswordComplexity;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User $user */
        $user = $this->route('user');

        return $this->user()?->can('update', $user) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'confirmed', new PasswordComplexity, new NotRecentPassword($user)],
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'is_active' => ['sometimes', 'boolean'],
            'clear_lock' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $actor = $this->user();
            /** @var User $target */
            $target = $this->route('user');
            $role = Role::query()->find((int) $this->input('role_id'));

            if ($role === null || $actor === null) {
                return;
            }

            if ($actor->isShopOwner()) {
                $company = $actor->company;
                $hasGrowth = $company !== null && app(EntitlementService::class)->hasGrowth($company);
                $allowed = collect(
                    $hasGrowth ? RoleSlug::growthAssignable() : RoleSlug::relataAssignable()
                )->map->value->all();
                if ($target->hasRole(RoleSlug::ShopOwner)) {
                    $allowed[] = RoleSlug::ShopOwner->value;
                }
                if (! in_array($role->slug, $allowed, true)) {
                    $validator->errors()->add('role_id', 'That role is not available for Relata staff.');
                }
            }

            if ($actor->isPlatformAdmin()) {
                $slug = RoleSlug::tryFrom((string) $role->slug);
                if ($slug?->isLegacyCrmRole()) {
                    $validator->errors()->add('role_id', 'Legacy CRM roles are no longer assignable.');
                }
            }
        });
    }
}
