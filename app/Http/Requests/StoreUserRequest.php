<?php

namespace App\Http\Requests;

use App\Enums\RoleSlug;
use App\Models\Role;
use App\Models\User;
use App\Rules\PasswordComplexity;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', new PasswordComplexity],
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $actor = $this->user();
            $roleId = (int) $this->input('role_id');
            $role = Role::query()->find($roleId);

            if ($role === null) {
                return;
            }

            if ($actor?->isShopOwner()) {
                $company = $actor->company;
                $hasGrowth = $company !== null && app(EntitlementService::class)->hasGrowth($company);
                $allowed = collect(
                    $hasGrowth ? RoleSlug::growthAssignable() : RoleSlug::relataAssignable()
                )->map->value->all();
                if (! in_array($role->slug, $allowed, true)) {
                    $validator->errors()->add(
                        'role_id',
                        $hasGrowth
                            ? 'That role is not available for Relata staff.'
                            : 'Starter shops may only add Shop Assistant accounts. Upgrade to Growth for more roles.'
                    );
                }
            }

            if ($actor?->isPlatformAdmin()) {
                $slug = RoleSlug::tryFrom((string) $role->slug);
                if ($slug?->isLegacyCrmRole()) {
                    $validator->errors()->add('role_id', 'Legacy CRM roles are no longer assignable.');
                }
            }
        });
    }
}
