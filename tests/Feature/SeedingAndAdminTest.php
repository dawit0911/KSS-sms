<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SeedingAndAdminTest extends TestCase
{
    use RefreshDatabase;

    private function slugsOf(string $role): array
    {
        return Role::where('slug', $role)->first()->permissions()->pluck('slug')->all();
    }

    public function test_seeder_creates_roles_and_permissions_but_no_users(): void
    {
        $this->seed();

        $this->assertSame(7, Role::count());
        $this->assertGreaterThan(40, Permission::count());
        $this->assertSame(0, User::count());
    }

    public function test_seeding_twice_changes_nothing(): void
    {
        $this->seed();
        $counts = [Role::count(), Permission::count(), DB::table('permission_role')->count()];

        $this->seed();

        $this->assertSame(
            $counts,
            [Role::count(), Permission::count(), DB::table('permission_role')->count()]
        );
    }

    public function test_super_admin_has_every_permission(): void
    {
        $this->seed();

        $this->assertCount(Permission::count(), $this->slugsOf('super-admin'));
    }

    public function test_school_admin_cannot_manage_roles_or_view_the_audit_log(): void
    {
        $this->seed();
        $slugs = $this->slugsOf('school-admin');

        $this->assertContains('students.update', $slugs);
        $this->assertNotContains('roles.manage', $slugs);
        $this->assertNotContains('roles.assign_admin', $slugs);
        $this->assertNotContains('audit.view', $slugs);
    }

    public function test_teacher_parent_and_student_get_least_privilege(): void
    {
        $this->seed();

        $teacher = $this->slugsOf('teacher');
        $this->assertContains('marks.enter', $teacher);
        $this->assertNotContains('users.create', $teacher);
        $this->assertNotContains('students.update', $teacher);
        $this->assertNotContains('results.publish', $teacher);

        foreach (['parent', 'student'] as $role) {
            $slugs = $this->slugsOf($role);
            $this->assertContains('results.view_own', $slugs);
            $this->assertNotContains('marks.enter', $slugs);
            $this->assertNotContains('students.update', $slugs);
            $this->assertNotContains('attendance.record', $slugs);
        }
    }

    public function test_command_creates_the_first_super_admin(): void
    {
        $this->seed();

        $this->artisan('kss:create-super-admin')
            ->expectsQuestion('Full name', 'Dawit Admin')
            ->expectsQuestion('Username (letters, numbers, dot, dash, underscore)', 'dawit.admin')
            ->expectsQuestion('Email (optional, press Enter to skip)', '')
            ->expectsQuestion('Password (at least 12 characters)', 'Str0ng-Passw0rd!')
            ->expectsQuestion('Confirm password', 'Str0ng-Passw0rd!')
            ->expectsOutputToContain('created')
            ->assertSuccessful();

        $user = User::where('username', 'dawit.admin')->first();

        $this->assertTrue($user->hasRole('super-admin'));
        $this->assertTrue(Hash::check('Str0ng-Passw0rd!', $user->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.super_admin_created']);
    }

    public function test_command_rejects_a_weak_password(): void
    {
        $this->seed();

        $this->artisan('kss:create-super-admin')
            ->expectsQuestion('Full name', 'Dawit Admin')
            ->expectsQuestion('Username (letters, numbers, dot, dash, underscore)', 'dawit.admin')
            ->expectsQuestion('Email (optional, press Enter to skip)', '')
            ->expectsQuestion('Password (at least 12 characters)', 'short')
            ->expectsQuestion('Confirm password', 'short')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }

    public function test_command_refuses_when_a_super_admin_already_exists(): void
    {
        $this->seed();

        User::factory()->create()->roles()->attach(
            Role::where('slug', 'super-admin')->value('id')
        );

        $this->artisan('kss:create-super-admin')
            ->expectsOutputToContain('already exists')
            ->assertFailed();

        $this->assertSame(1, User::count());
    }
}