<?php

namespace App\Services;

use App\Models\ActivationCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ActivationService
{
    // No 0/O/1/I/L, so codes are easy to read from a printed slip.
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /** Creates a one-time code (replacing any unused one) and returns it. */
    public function issue(User $user, ?User $issuer = null, string $purpose = 'activation'): string
    {
        $plain = '';

        for ($i = 0; $i < 10; $i++) {
            $plain .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        DB::transaction(function () use ($user, $issuer, $purpose, $plain) {
            ActivationCode::where('user_id', $user->id)->whereNull('used_at')->delete();

            ActivationCode::create([
                'user_id' => $user->id,
                'code_hash' => $this->hash($plain),
                'purpose' => $purpose,
                'expires_at' => now()->addDays((int) config('kss.activation_ttl_days')),
                'issued_by' => $issuer?->id,
            ]);
        });

        return substr($plain, 0, 5).'-'.substr($plain, 5);
    }

    /** Sets the password and activates the account if the code is right. */
    public function redeem(User $user, string $input, string $newPassword): bool
    {
        if (! in_array($user->status, ['pending', 'active'], true)) {
            return false;
        }

        $code = ActivationCode::where('user_id', $user->id)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        if (! $code || $code->attempts >= (int) config('kss.activation_max_attempts')) {
            return false;
        }

        if (! hash_equals($code->code_hash, $this->hash($input))) {
            $code->increment('attempts');

            return false;
        }

        DB::transaction(function () use ($user, $code, $newPassword) {
            $user->forceFill([
                'password' => $newPassword,
                'status' => 'active',
                'must_change_password' => false,
                'remember_token' => null,
            ])->save();

            $code->forceFill(['used_at' => now()])->save();
        });

        return true;
    }

    private function hash(string $code): string
    {
        $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));

        return hash_hmac('sha256', $normalized, (string) config('app.key'));
    }
}