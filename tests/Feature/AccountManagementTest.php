<?php

namespace Tests\Feature;

use App\Models\ActivationCode;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AccountManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function userWithRole(string $role, string $username, ?string $name = null): User
    {
        $user = User::factory()->create([
            'username' => $username,
            'name' => $name ?? ucfirst($username),
        ]);

        $user->roles()->attach(Role::where('slug', $role)->value('id'));

        return $user;
    }

    public function test_a_teacher_cannot_open_the_user_list(): void
    {
        $teacher = $this->userWithRole('teacher', 'teacher1');

        $this->actingAs($teacher)->get('/users')->assertForbidden();
    }

    public function test_registrar_creates_a_parent_account_as_pending(): void
    {
        $registrar = $this->userWithRole('registrar', 'registrar1');

        $this->actingAs($registrar)->post('/users', [
            'name' => 'Sara Parent',
            'username' => 'sara.parent',
            'email' => '',
            'roles' => ['parent'],
        ])->assertRedirect()->assertSessionHas('activation_code');

        $new = User::where('username', 'sara.parent')->first();

        $this->assertSame('pending', $new->status);
        $this->assertTrue($new->hasRole('parent'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.created',
            'actor_user_id' => $registrar->id,
        ]);
    }

    public function test_registrar_cannot_create_a_teacher_account(): void
    {
        $registrar = $this->userWithRole('registrar', 'registrar1');

        $this->actingAs($registrar)->post('/users', [
            'name' => 'New Teacher',
            'username' => 't.new',
            'roles' => ['teacher'],
        ])->assertSessionHasErrors('roles.0');

        $this->assertDatabaseMissing('users', ['username' => 't.new']);
    }

    public function test_user_list_shows_only_accounts_the_actor_may_manage(): void
    {
        $registrar = $this->userWithRole('registrar', 'registrar1');
        $this->userWithRole('parent', 'p1', 'Paula Parent');
        $this->userWithRole('teacher', 't1', 'Tomas Teacher');

        $this->actingAs($registrar)->get('/users')
            ->assertOk()
            ->assertSee('Paula Parent')
            ->assertDontSee('Tomas Teacher');
    }

    public function test_school_admin_creates_a_teacher_but_not_another_school_admin(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');

        $this->actingAs($admin)->post('/users', [
            'name' => 'Teacher One',
            'username' => 'teacher.one',
            'roles' => ['teacher'],
        ])->assertSessionHas('activation_code');

        $this->actingAs($admin)->post('/users', [
            'name' => 'Admin Two',
            'username' => 'admin.two',
            'roles' => ['school-admin'],
        ])->assertSessionHasErrors('roles.0');

        $this->assertDatabaseMissing('users', ['username' => 'admin.two']);
    }

    public function test_super_admin_can_create_a_school_admin(): void
    {
        $boss = $this->userWithRole('super-admin', 'boss');

        $this->actingAs($boss)->post('/users', [
            'name' => 'Admin Two',
            'username' => 'admin.two',
            'roles' => ['school-admin'],
        ])->assertSessionHas('activation_code');

        $this->assertTrue(User::where('username', 'admin.two')->first()->hasRole('school-admin'));
    }

    public function test_suspending_ends_sessions_and_is_audited(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $teacher = $this->userWithRole('teacher', 'teach1');

        DB::table('sessions')->insert([
            'id' => 'abc123',
            'user_id' => $teacher->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => 'x',
            'last_activity' => time(),
        ]);

        $this->actingAs($admin)->post("/users/{$teacher->uuid}/suspend")->assertRedirect();

        $this->assertSame('suspended', $teacher->fresh()->status);
        $this->assertDatabaseMissing('sessions', ['user_id' => $teacher->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.suspended']);
    }

    public function test_reactivating_restores_the_right_status(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');

        $never = $this->userWithRole('teacher', 'never');
        $never->forceFill(['status' => 'suspended'])->save();

        $activated = $this->userWithRole('teacher', 'activated');
        ActivationCode::create([
            'user_id' => $activated->id,
            'code_hash' => str_repeat('a', 64),
            'expires_at' => now()->addDay(),
            'used_at' => now(),
        ]);
        $activated->forceFill(['status' => 'suspended'])->save();

        $this->actingAs($admin)->post("/users/{$never->uuid}/reactivate");
        $this->actingAs($admin)->post("/users/{$activated->uuid}/reactivate");

        $this->assertSame('pending', $never->fresh()->status);
        $this->assertSame('active', $activated->fresh()->status);
    }

    public function test_nobody_can_suspend_their_own_account(): void
    {
        $boss = $this->userWithRole('super-admin', 'boss');

        $this->actingAs($boss)->post("/users/{$boss->uuid}/suspend")->assertForbidden();
    }

    public function test_the_last_super_admin_cannot_be_suspended(): void
    {
        $sole = $this->userWithRole('super-admin', 'boss');
        $admin = $this->userWithRole('school-admin', 'admin1');

        $this->expectException(ValidationException::class);

        app(AccountService::class)->suspend($admin, $sole);
    }

    public function test_school_admin_can_give_a_teacher_a_second_role(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $teacher = $this->userWithRole('teacher', 'teach1');

        $this->actingAs($admin)->put("/users/{$teacher->uuid}/roles", [
            'roles' => ['teacher', 'parent'],
        ])->assertRedirect();

        $fresh = $teacher->fresh();

        $this->assertTrue($fresh->hasRole('teacher'));
        $this->assertTrue($fresh->hasRole('parent'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.roles_changed']);
    }

    public function test_roles_outside_the_actors_authority_are_rejected(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $teacher = $this->userWithRole('teacher', 'teach1');

        $this->actingAs($admin)->put("/users/{$teacher->uuid}/roles", [
            'roles' => ['teacher', 'super-admin'],
        ])->assertSessionHasErrors();

        $this->assertFalse($teacher->fresh()->hasRole('super-admin'));
    }

    public function test_registrar_cannot_change_roles(): void
    {
        $registrar = $this->userWithRole('registrar', 'registrar1');
        $parent = $this->userWithRole('parent', 'p1');

        $this->actingAs($registrar)->put("/users/{$parent->uuid}/roles", [
            'roles' => ['parent', 'student'],
        ])->assertForbidden();
    }

    public function test_the_activation_code_is_never_written_to_the_audit_log(): void
    {
        $registrar = $this->userWithRole('registrar', 'registrar1');
        $captured = null;

        $this->actingAs($registrar)->post('/users', [
            'name' => 'Sara Parent',
            'username' => 'sara.parent',
            'roles' => ['parent'],
        ])->assertSessionHas('activation_code', function ($code) use (&$captured) {
            $captured = $code;

            return true;
        });

        $log = json_encode(DB::table('audit_logs')->get());

        $this->assertStringNotContainsString($captured, $log);
        $this->assertStringNotContainsString(str_replace('-', '', $captured), $log);
    }

    public function test_user_can_change_their_own_password(): void
    {
        $user = User::factory()->create(['username' => 'u1', 'password' => 'Old-Passw0rd-123']);

        $this->actingAs($user)->put('/account/password', [
            'current_password' => 'Old-Passw0rd-123',
            'password' => 'New-Passw0rd-456',
            'password_confirmation' => 'New-Passw0rd-456',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('New-Passw0rd-456', $user->fresh()->password));
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $user = User::factory()->create(['username' => 'u1', 'password' => 'Old-Passw0rd-123']);

        $this->actingAs($user)->put('/account/password', [
            'current_password' => 'not-my-password',
            'password' => 'New-Passw0rd-456',
            'password_confirmation' => 'New-Passw0rd-456',
        ])->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('Old-Passw0rd-123', $user->fresh()->password));
    }
}