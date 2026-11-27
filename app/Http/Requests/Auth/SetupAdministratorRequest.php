<?php

namespace App\Http\Requests\Auth;

use App\Enums\RoleSlug;
use App\Models\User;
use App\Rules\PasswordComplexity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class SetupAdministratorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ! $this->administratorExists();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', new PasswordComplexity],
        ];
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(
            redirect()
                ->route('login')
                ->with('error', 'An administrator account already exists. Sign in to continue.')
        );
    }

    private function administratorExists(): bool
    {
        return User::query()
            ->whereNotNull('company_id')
            ->whereHas('role', fn ($query) => $query->whereIn('slug', [
                RoleSlug::ShopOwner->value,
                RoleSlug::SystemAdministrator->value,
            ]))
            ->exists();
    }
}
