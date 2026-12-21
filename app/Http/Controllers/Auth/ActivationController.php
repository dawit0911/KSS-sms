<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivationService;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ActivationController extends Controller
{
    public function create(): View
    {
        return view('auth.activate');
    }

    public function store(Request $request, ActivationService $activations, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:40'],
            'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()],
        ]);

        $key = 'activate|'.Str::lower($data['username']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'code' => 'Too many attempts. Please try again later.',
            ]);
        }

        $user = User::where('username', $data['username'])->first();

        // One generic message for every failure, so nothing is revealed.
        if (! $user || ! $activations->redeem($user, $data['code'], $data['password'])) {
            RateLimiter::hit($key, 900);

            $audit->log('auth.activation_failed', null, null, [
                'username' => Str::limit($data['username'], 100, ''),
            ]);

            throw ValidationException::withMessages([
                'code' => 'The username or activation code is not valid, or it has expired or been locked. Ask the school office for a new code.',
            ]);
        }

        RateLimiter::clear($key);

        $audit->log('auth.activated', $user);

        return redirect()->route('login')
            ->with('status', 'Your password is set. You can sign in now.');
    }
}