<?php

namespace Database\Seeders;

use App\Enums\RoleSlug;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    /** @var list<string> */
    private array $entities = [
        'users',
    ];

    /** @var list<string> */
    private array $actions = ['view', 'create', 'update', 'delete'];

    public function run(): void
    {
        $permissions = collect();

        foreach ($this->entities as $entity) {
            foreach ($this->actions as $action) {
                $name = "{$entity}.{$action}";
                $permissions->push(Permission::query()->updateOrCreate(
                    ['name' => $name],
                    ['label' => ucfirst($action).' '.ucfirst($entity)],
                ));
            }
        }

        $permissionIds = $permissions->pluck('id', 'name');

        foreach (RoleSlug::cases() as $slug) {
            $role = Role::query()->updateOrCreate(
                ['slug' => $slug->value],
                ['name' => $slug->label()],
            );

            $names = $this->permissionsFor($slug);
            $role->permissions()->sync(
                collect($names)->map(fn (string $name) => $permissionIds[$name])->all()
            );
        }
    }

    /**
     * @return list<string>
     */
    private function permissionsFor(RoleSlug $slug): array
    {
        $all = $this->allPermissionNames();

        return match ($slug) {
            RoleSlug::SystemAdministrator, RoleSlug::ShopOwner => $all,
            default => [],
        };
    }

    /**
     * @return list<string>
     */
    private function allPermissionNames(): array
    {
        $names = [];
        foreach ($this->entities as $entity) {
            foreach ($this->actions as $action) {
                $names[] = "{$entity}.{$action}";
            }
        }

        return $names;
    }
}
