<?php

namespace Database\Factories;

use App\Enums\RoleSlug;
use App\Models\Company;
use App\Models\Role;
use App\Models\StaffInvitation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<StaffInvitation>
 */
class StaffInvitationFactory extends Factory
{
    protected $model = StaffInvitation::class;

    public function definition(): array
    {
        $raw = Str::random(64);

        return [
            'tenant_id' => Company::factory(),
            'branch_id' => null,
            'invited_by_user_id' => User::factory(),
            'email' => fake()->unique()->safeEmail(),
            'name' => fake()->name(),
            'role_id' => fn () => Role::query()->where('slug', RoleSlug::ShopAssistant->value)->value('id'),
            'token_hash' => hash('sha256', $raw),
            'expires_at' => now()->addDays(7),
            'accepted_at' => null,
            'revoked_at' => null,
            'accepted_user_id' => null,
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'expires_at' => now()->subDay(),
        ]);
    }

    public function revoked(): static
    {
        return $this->state(fn (): array => [
            'revoked_at' => now(),
        ]);
    }
}
