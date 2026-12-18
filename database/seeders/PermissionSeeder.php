<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use InvalidArgumentException;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $all = [];

        foreach (config('permissions.permissions') as $module => $actions) {
            foreach ($actions as $action => $description) {
                $slug = "{$module}.{$action}";
                $all[] = $slug;

                Permission::updateOrCreate(
                    ['slug' => $slug],
                    ['name' => $description, 'module' => $module]
                );
            }
        }

        // The config file decides each role's permissions.
        foreach (config('permissions.roles') as $roleSlug => $rules) {
            $role = Role::where('slug', $roleSlug)->first();

            if (! $role) {
                $this->command?->warn("Role '{$roleSlug}' not found. Run RoleSeeder first.");
                continue;
            }

            $granted = $this->expand($rules, $all);

            $role->permissions()->sync(
                Permission::whereIn('slug', $granted)->pluck('id')->all()
            );
        }

        $stale = Permission::whereNotIn('slug', $all)->pluck('slug');

        if ($stale->isNotEmpty()) {
            $this->command?->warn('Permissions in the database but not in config: '.$stale->implode(', '));
        }
    }

    /** @return array<int, string> */
    private function expand(array $rules, array $all): array
    {
        $granted = [];

        foreach ($rules as $rule) {
            $remove = str_starts_with($rule, '!');
            $matches = $this->matching(ltrim($rule, '!'), $all);

            $granted = $remove
                ? array_values(array_diff($granted, $matches))
                : array_values(array_unique(array_merge($granted, $matches)));
        }

        return $granted;
    }

    /** @return array<int, string> */
    private function matching(string $pattern, array $all): array
    {
        if ($pattern === '*') {
            return $all;
        }

        if (str_ends_with($pattern, '.*')) {
            $prefix = substr($pattern, 0, -1);

            return array_values(array_filter($all, fn ($slug) => str_starts_with($slug, $prefix)));
        }

        if (! in_array($pattern, $all, true)) {
            // Catches typos in the config file.
            throw new InvalidArgumentException("Unknown permission in config: {$pattern}");
        }

        return [$pattern];
    }
}