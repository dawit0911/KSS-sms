<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_seeder_creates_seven_roles_and_is_repeatable(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->assertSame(7, Role::count());
    }

    public function test_user_gets_a_uuid_automatically(): void
    {
        $user = User::factory()->create();

        $this->assertSame(36, strlen($user->uuid));
        $this->assertSame('active', $user->status);
    }

    public function test_user_can_have_multiple_roles(): void
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create();

        $user->roles()->attach([
            Role::where('slug', 'teacher')->value('id'),
            Role::where('slug', 'parent')->value('id'),
        ]);

        $this->assertTrue($user->hasRole('teacher'));
        $this->assertTrue($user->hasRole('parent'));
        $this->assertFalse($user->hasRole('registrar'));
    }

    public function test_permissions_come_from_the_users_roles(): void
    {
        $this->seed(RoleSeeder::class);

        $view = Permission::create([
            'slug' => 'students.view',
            'name' => 'View students',
            'module' => 'students',
        ]);

        $teacher = Role::where('slug', 'teacher')->first();
        $teacher->permissions()->attach($view->id);

        $user = User::factory()->create();
        $user->roles()->attach($teacher->id);

        $this->assertTrue($user->hasPermission('students.view'));
        $this->assertFalse($user->hasPermission('students.delete'));
    }

    public function test_a_role_assigned_to_a_user_cannot_be_deleted(): void
    {
        $this->seed(RoleSeeder::class);

        $role = Role::where('slug', 'teacher')->first();
        User::factory()->create()->roles()->attach($role->id);

        $this->expectException(QueryException::class);

        $role->delete();
    }
}