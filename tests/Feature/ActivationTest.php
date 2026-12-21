<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ActivationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ActivationTest extends TestCase
{
    use RefreshDatabase;

    private function pendingUser(string $username = 'newuser'): User
    {
        $user = User::factory()->create(['username' => $username]);
        $user->forceFill(['status' => 'pending'])->save();

        return $user;
    }

    public function test_code_has_a_readable_format_and_is_stored_only_as_a_hash(): void
    {
        $code = app(ActivationService::class)->issue($this->pendingUser());

        $this->assertMatchesRegularExpression('/^[A-Z0-9]{5}-[A-Z0-9]{5}$/', $code);

        $stored = DB::table('account_activations')->value('code_hash');
        $this->assertSame(64, strlen($stored));
        $this->assertNotSame(str_replace('-', '', $code), $stored);
    }

    public function test_redeeming_sets_the_password_activates_and_works_only_once(): void
    {
        $service = app(ActivationService::class);
        $user = $this->pendingUser();
        $code = $service->issue($user);

        $this->assertTrue($service->redeem($user, strtolower($code), 'New-Passw0rd-123'));

        $fresh = $user->fresh();
        $this->assertSame('active', $fresh->status);
        $this->assertTrue(Hash::check('New-Passw0rd-123', $fresh->password));

        $this->assertFalse($service->redeem($user, $code, 'Other-Passw0rd-123'));
    }

    public function test_five_wrong_attempts_invalidate_the_code(): void
    {
        $service = app(ActivationService::class);
        $user = $this->pendingUser();
        $code = $service->issue($user);

        for ($i = 0; $i < 5; $i++) {
            $this->assertFalse($service->redeem($user, 'WRONG-CODE1', 'New-Passw0rd-123'));
        }

        $this->assertFalse($service->redeem($user, $code, 'New-Passw0rd-123'));
        $this->assertSame('pending', $user->fresh()->status);
    }

    public function test_an_expired_code_is_rejected(): void
    {
        $service = app(ActivationService::class);
        $user = $this->pendingUser();
        $code = $service->issue($user);

        $this->travel(8)->days();

        $this->assertFalse($service->redeem($user, $code, 'New-Passw0rd-123'));

        $this->travelBack();
    }

    public function test_issuing_a_new_code_cancels_the_old_one(): void
    {
        $service = app(ActivationService::class);
        $user = $this->pendingUser();

        $first = $service->issue($user);
        $second = $service->issue($user);

        $this->assertFalse($service->redeem($user, $first, 'New-Passw0rd-123'));
        $this->assertTrue($service->redeem($user, $second, 'New-Passw0rd-123'));
    }

    public function test_a_suspended_user_cannot_redeem(): void
    {
        $service = app(ActivationService::class);
        $user = $this->pendingUser();
        $code = $service->issue($user);
        $user->forceFill(['status' => 'suspended'])->save();

        $this->assertFalse($service->redeem($user->fresh(), $code, 'New-Passw0rd-123'));
    }

    public function test_activation_page_flow_then_sign_in(): void
    {
        $user = $this->pendingUser('maria');
        $code = app(ActivationService::class)->issue($user);

        $this->get('/activate')->assertOk()->assertSee('Activation code');

        $this->post('/activate', [
            'username' => 'maria',
            'code' => $code,
            'password' => 'New-Passw0rd-123',
            'password_confirmation' => 'New-Passw0rd-123',
        ])->assertRedirect('/login');

        $this->post('/login', ['username' => 'maria', 'password' => 'New-Passw0rd-123'])
            ->assertRedirect(route('dashboard'));
    }

    public function test_a_wrong_code_on_the_page_shows_a_generic_error(): void
    {
        $user = $this->pendingUser('maria');
        app(ActivationService::class)->issue($user);

        $this->post('/activate', [
            'username' => 'maria',
            'code' => 'AAAAA-BBBBB',
            'password' => 'New-Passw0rd-123',
            'password_confirmation' => 'New-Passw0rd-123',
        ])->assertSessionHasErrors('code');

        $this->assertSame('pending', $user->fresh()->status);
    }

    public function test_a_pending_account_cannot_sign_in(): void
    {
        $user = User::factory()->create(['username' => 'pend', 'password' => 'Known-Passw0rd-123']);
        $user->forceFill(['status' => 'pending'])->save();

        $this->post('/login', ['username' => 'pend', 'password' => 'Known-Passw0rd-123'])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }
}