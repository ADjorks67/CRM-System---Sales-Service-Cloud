<?php

namespace App\Http\Controllers\Auth;

use App\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ShopRegistrationRequest;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Services\PasswordHistoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ShopRegistrationController extends Controller
{
    public function __construct(private readonly PasswordHistoryService $passwordHistory) {}

    public function create(): View
    {
        return view('auth.register-shop');
    }

    public function store(ShopRegistrationRequest $request): RedirectResponse
    {
        $plainPassword = $request->string('password')->toString();

        $user = DB::transaction(function () use ($request, $plainPassword): User {
            $role = Role::query()->where('slug', RoleSlug::SystemAdministrator->value)->first()
                ?? Role::query()->orderBy('id')->firstOrFail();

            $company = Company::query()->create([
                'name' => $request->string('shop_name')->toString(),
                'phone' => $request->string('phone')->toString(),
                'setup_completed' => false,
            ]);

            Branch::withoutGlobalScopes()->create([
                'tenant_id' => $company->id,
                'name' => 'Main',
                'slug' => 'main',
                'is_primary' => true,
                'phone' => $request->string('phone')->toString(),
            ]);

            $user = User::query()->create([
                'company_id' => $company->id,
                'name' => $request->string('name')->toString(),
                'email' => $request->string('email')->toString(),
                'password' => $plainPassword,
                'role_id' => $role->id,
                'is_active' => true,
                'must_change_password' => false,
            ]);

            $this->passwordHistory->store($user, $plainPassword);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()
            ->route('setup.wizard')
            ->with('success', 'Your shop account is ready. Finish the short setup to publish your order link.');
    }
}
