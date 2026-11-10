<?php

namespace App\Http\Controllers\Auth;

use App\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SetupAdministratorRequest;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Services\PasswordHistoryService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SetupAdministratorController extends Controller
{
    public function __construct(private readonly PasswordHistoryService $passwordHistory) {}

    public function create(): View|RedirectResponse
    {
        if ($this->administratorExists()) {
            return redirect()
                ->route('login')
                ->with('error', 'An administrator account already exists. Sign in to continue.');
        }

        return view('auth.setup');
    }

    public function store(SetupAdministratorRequest $request): RedirectResponse
    {
        $plainPassword = $request->string('password')->toString();

        $user = DB::transaction(function () use ($request, $plainPassword): User {
            // First Relata setup creates the shop owner (billing + company settings).
            $role = Role::query()
                ->where('slug', RoleSlug::ShopOwner->value)
                ->lockForUpdate()
                ->first();

            if ($role === null) {
                throw new HttpResponseException(
                    back()->with('error', 'System roles are not ready. Seed the database before setting up Relata.')
                );
            }

            $alreadyExists = User::query()
                ->whereNotNull('company_id')
                ->where('role_id', $role->id)
                ->lockForUpdate()
                ->exists();

            if ($alreadyExists) {
                throw new HttpResponseException(
                    redirect()
                        ->route('login')
                        ->with('error', 'An administrator account already exists. Sign in to continue.')
                );
            }

            $company = Company::query()->create([
                'name' => $request->string('company_name')->toString(),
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

            $user->forceFill(['email_verified_at' => now()])->save();

            $this->passwordHistory->store($user, $plainPassword);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()
            ->route('billing.index')
            ->with('success', 'Relata is ready. Complete billing to activate your shop.');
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
