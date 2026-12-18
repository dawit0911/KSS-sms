<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Str0ng-Passw0rd!';

    private function makeUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'username' => 'teacher1',
            'password' => self::PASSWORD,
        ], $attributes));
    }

    public function test_login_page_loads(): void
    {
        $this->get('/login')->assertOk()->assertSee('Username');
    }

    public function test_valid_login_redirects_to_dashboard_and_is_audited(): void
    {
        $user = $this->makeUser();

        $this->post('/login', ['username' => 'teacher1', 'password' => self::PASSWORD])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.login',
            'actor_user_id' => $user->id,
        ]);
    }

    public function test_wrong_password_fails_and_is_audited(): void
    {
        $this->makeUser();

        $this->post('/login', ['username' => 'teacher1', 'password' => 'wrong'])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login_failed']);
    }

    public function test_suspended_user_cannot_sign_in(): void
    {
        $this->makeUser(['status' => 'suspended']);

        $this->post('/login', ['username' => 'teacher1', 'password' => self::PASSWORD])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_repeated_failures_lock_the_login_temporarily(): void
    {
        $this->makeUser();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['username' => 'teacher1', 'password' => 'wrong']);
        }

        $this->post('/login', ['username' => 'teacher1', 'password' => self::PASSWORD])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_guests_are_redirected_from_the_dashboard(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_dashboard_shows_name_and_roles(): void
    {
        $this->seed();
        $user = $this->makeUser();
        $user->roles()->attach(Role::where('slug', 'teacher')->value('id'));

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSee($user->name)
            ->assertSee('Teacher');
    }

    public function test_logout_signs_the_user_out(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->post('/logout')->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_gates_follow_the_users_roles(): void
    {
        $this->seed();
        $user = $this->makeUser();
        $user->roles()->attach(Role::where('slug', 'teacher')->value('id'));

        $this->assertTrue(Gate::forUser($user)->allows('marks.enter'));
        $this->assertFalse(Gate::forUser($user)->allows('users.create'));
    }

    public function test_gates_deny_suspended_users_even_with_a_role(): void
    {
        $this->seed();
        $user = $this->makeUser(['status' => 'suspended']);
        $user->roles()->attach(Role::where('slug', 'super-admin')->value('id'));

        $this->assertFalse(Gate::forUser($user)->allows('users.create'));
    }

    public function test_a_suspended_user_with_an_open_session_is_logged_out(): void
    {
        $user = $this->makeUser(['status' => 'suspended']);

        $this->actingAs($user)->get('/dashboard')->assertRedirect('/login');

        $this->assertGuest();
    }
}