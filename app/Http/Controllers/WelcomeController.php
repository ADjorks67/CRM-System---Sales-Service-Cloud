<?php

namespace App\Http\Controllers;

use App\Enums\RoleSlug;
use App\Models\User;
use Illuminate\View\View;

class WelcomeController extends Controller
{
    public function __invoke(): View
    {
        $adminExists = User::query()
            ->whereHas('role', fn ($query) => $query->where('slug', RoleSlug::SystemAdministrator->value))
            ->exists();

        return view('welcome', [
            'adminExists' => $adminExists,
        ]);
    }
}
