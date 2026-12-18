<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

class Access
{
    /**
     * One gate per permission in config/permissions.php.
     * Suspended users are denied everything.
     */
    public static function registerGates(): void
    {
        foreach (config('permissions.permissions') as $module => $actions) {
            foreach (array_keys($actions) as $action) {
                $slug = "{$module}.{$action}";

                Gate::define(
                    $slug,
                    fn (User $user) => $user->isActive() && $user->hasPermission($slug)
                );
            }
        }
    }
}