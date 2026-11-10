<?php

use App\Enums\RoleSlug;
use App\Enums\SubscriptionStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Plan;
use App\Models\Role;
use App\Models\StaffInvitation;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\StaffInvitationNotification;
use App\Services\Entitlements\PlanCatalog;
use App\Services\Team\StaffInvitationService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    config([
        'relata.plans.starter.staff_limit' => 2,
        'relata.plans.growth.staff_limit' => 25,
        'relata.plans.growth.price_ghs' => 300,
        'relata.plans.growth.checkout_enabled' => true,
    ]);
    app(PlanCatalog::class)->syncFromConfig();
});

function inviteShop(string $tier = 'starter'): array
{
    $plan = Plan::query()->where('code', $tier)->firstOrFail();
    $shop = Company::factory()->create(['setup_completed' => true]);
    $branch = Branch::factory()->create(['tenant_id' => $shop->id, 'is_primary' => true]);
    $owner = User::factory()->withRole(RoleSlug::ShopOwner->value)->create(['company_id' => $shop->id]);
    Subscription::factory()->create([
        'tenant_id' => $shop->id,
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::Active->value,
    ]);

    return compact('shop', 'branch', 'owner', 'plan');
}

test('owner can invite assistant and accept sets password for login', function (): void {
    Notification::fake();
    ['shop' => $shop, 'owner' => $owner] = inviteShop();
    $assistantRole = Role::query()->where('slug', RoleSlug::ShopAssistant->value)->firstOrFail();

    $created = app(StaffInvitationService::class)->create($owner, $shop, [
        'name' => 'Aide',
        'email' => 'aide@example.com',
        'role_id' => $assistantRole->id,
    ]);

    $invitation = $created['invitation'];
    $token = $created['plain_token'];

    Notification::assertSentTo($invitation, StaffInvitationNotification::class);

    $service = app(StaffInvitationService::class);
    expect($service->findPendingByToken($token))->not->toBeNull();

    $staff = $service->accept($invitation->fresh(), [
        'password' => 'Password1!',
        'password_confirmation' => 'Password1!',
    ]);

    expect($staff->email)->toBe('aide@example.com')
        ->and($staff->email_verified_at)->not->toBeNull()
        ->and($staff->must_change_password)->toBeFalse()
        ->and((int) $staff->company_id)->toBe((int) $shop->id)
        ->and($invitation->fresh()->accepted_at)->not->toBeNull();

    $this->post(route('login.store'), [
        'email' => 'aide@example.com',
        'password' => 'Password1!',
    ])->assertRedirect();
});

test('expired and revoked invitations cannot be accepted', function (): void {
    ['shop' => $shop, 'owner' => $owner] = inviteShop();
    $roleId = Role::query()->where('slug', RoleSlug::ShopAssistant->value)->value('id');
    $raw = 'expiredtokenrawvalue0123456789abcdef0123456789ab';

    $expired = StaffInvitation::factory()->expired()->create([
        'tenant_id' => $shop->id,
        'invited_by_user_id' => $owner->id,
        'role_id' => $roleId,
        'email' => 'expired@example.com',
        'token_hash' => hash('sha256', $raw),
    ]);

    $this->post(route('invitations.accept.store', ['token' => $raw]), [
        'password' => 'Password1!',
        'password_confirmation' => 'Password1!',
    ])->assertSessionHasErrors('token');

    $revokedRaw = 'revokedtokenrawvalue0123456789abcdef0123456789abc';
    StaffInvitation::factory()->revoked()->create([
        'tenant_id' => $shop->id,
        'invited_by_user_id' => $owner->id,
        'role_id' => $roleId,
        'email' => 'revoked@example.com',
        'token_hash' => hash('sha256', $revokedRaw),
    ]);

    $this->post(route('invitations.accept.store', ['token' => $revokedRaw]), [
        'password' => 'Password1!',
        'password_confirmation' => 'Password1!',
    ])->assertSessionHasErrors('token');

    expect(User::query()->whereIn('email', ['expired@example.com', 'revoked@example.com'])->count())->toBe(0)
        ->and($expired->fresh()->accepted_at)->toBeNull();
});

test('duplicate active member email and staff limit are rejected', function (): void {
    Notification::fake();
    ['shop' => $shop, 'owner' => $owner] = inviteShop('starter');
    $assistantRole = Role::query()->where('slug', RoleSlug::ShopAssistant->value)->firstOrFail();

    User::factory()->withRole(RoleSlug::ShopAssistant->value)->create([
        'company_id' => $shop->id,
        'email' => 'taken@example.com',
    ]);

    $this->actingAs($owner)
        ->post(route('team.invitations.store'), [
            'name' => 'Dup',
            'email' => 'taken@example.com',
            'role_id' => $assistantRole->id,
        ])
        ->assertSessionHasErrors('email');

    User::factory()->withRole(RoleSlug::ShopAssistant->value)->create([
        'company_id' => $shop->id,
        'email' => 'seat2@example.com',
    ]);

    $this->actingAs($owner)
        ->post(route('team.invitations.store'), [
            'name' => 'Extra',
            'email' => 'extra@example.com',
            'role_id' => $assistantRole->id,
        ])
        ->assertSessionHasErrors('email');
});

test('assistant cannot open billing; growth manager cannot either', function (): void {
    ['shop' => $shop] = inviteShop('growth');
    $assistant = User::factory()->withRole(RoleSlug::ShopAssistant->value)->create(['company_id' => $shop->id]);
    $manager = User::factory()->withRole(RoleSlug::BranchManager->value)->create(['company_id' => $shop->id]);

    $this->actingAs($assistant)->get(route('billing.index'))->assertForbidden();
    $this->actingAs($manager)->get(route('billing.index'))->assertForbidden();
});

test('cross-tenant invitation token cannot create user on another shop', function (): void {
    ['shop' => $shopA, 'owner' => $ownerA] = inviteShop();
    ['shop' => $shopB] = inviteShop();
    $roleId = Role::query()->where('slug', RoleSlug::ShopAssistant->value)->value('id');
    $raw = 'crosstenanttokenvalue0123456789abcdef0123456789';

    StaffInvitation::factory()->create([
        'tenant_id' => $shopA->id,
        'invited_by_user_id' => $ownerA->id,
        'role_id' => $roleId,
        'email' => 'cross@example.com',
        'token_hash' => hash('sha256', $raw),
    ]);

    $this->post(route('invitations.accept.store', ['token' => $raw]), [
        'password' => 'Password1!',
        'password_confirmation' => 'Password1!',
    ])->assertRedirect();

    $user = User::query()->where('email', 'cross@example.com')->first();
    expect($user)->not->toBeNull()
        ->and((int) $user->company_id)->toBe((int) $shopA->id)
        ->and((int) $user->company_id)->not->toBe((int) $shopB->id);
});

test('starter cannot invite growth-only roles', function (): void {
    ['owner' => $owner] = inviteShop('starter');
    $managerRole = Role::query()->where('slug', RoleSlug::BranchManager->value)->firstOrFail();

    $this->actingAs($owner)
        ->post(route('team.invitations.store'), [
            'name' => 'Bossy',
            'email' => 'bossy@example.com',
            'role_id' => $managerRole->id,
        ])
        ->assertSessionHasErrors('role_id');
});
