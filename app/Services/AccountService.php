<?php

namespace App\Services;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountService
{
    public function __construct(
        private ActivationService $activations,
        private AuditLogger $audit,
    ) {}

    /** @return array{0: User, 1: string} the new user and the one-time code */
    public function create(User $actor, array $data): array
    {
        return DB::transaction(function () use ($actor, $data) {
            $user = new User();
            $user->forceFill([
                'name' => $data['name'],
                'username' => $data['username'],
                'email' => $data['email'] ?? null,
                'password' => Str::random(64), // unusable; set for real at activation
                'status' => 'pending',
            ])->save();

            $roles = Role::whereIn('slug', $data['roles'])->get();

            $user->roles()->attach(
                $roles->mapWithKeys(fn (Role $role) => [$role->id => ['assigned_by' => $actor->id]])->all()
            );

            $code = $this->activations->issue($user, $actor);

            $this->audit->log('user.created', $user, null, [
                'username' => $user->username,
                'roles' => $roles->pluck('slug')->all(),
            ]);
            $this->audit->log('user.activation_code_issued', $user);

            return [$user, $code];
        });
    }

    public function issueCode(User $actor, User $target): string
    {
        if ($target->status === 'suspended') {
            throw ValidationException::withMessages([
                'account' => 'Reactivate the account before issuing a code.',
            ]);
        }

        $purpose = $target->status === 'pending' ? 'activation' : 'reset';

        $code = $this->activations->issue($target, $actor, $purpose);

        $this->audit->log('user.activation_code_issued', $target, null, ['purpose' => $purpose]);

        return $code;
    }

    public function suspend(User $actor, User $target): void
    {
        $this->ensureNotLastSuperAdmin($target);

        $old = $target->status;

        $target->forceFill(['status' => 'suspended', 'remember_token' => null])->save();

        // End any open sessions right away.
        DB::table('sessions')->where('user_id', $target->id)->delete();

        $this->audit->log('user.suspended', $target, ['status' => $old], ['status' => 'suspended']);
    }

    public function reactivate(User $actor, User $target): void
    {
        if ($target->status !== 'suspended') {
            return;
        }

        // Someone who never activated goes back to "pending" and needs a new code.
        $activated = $target->activations()->whereNotNull('used_at')->exists();
        $new = $activated ? 'active' : 'pending';

        $target->forceFill(['status' => $new])->save();

        $this->audit->log('user.reactivated', $target, ['status' => 'suspended'], ['status' => $new]);
    }

    public function syncRoles(User $actor, User $target, array $slugs): void
    {
        $wanted = Role::whereIn('slug', array_unique($slugs))->where('is_active', true)->get()->keyBy('slug');
        $current = $target->roles()->get()->keyBy('slug');

        $removed = $current->diffKeys($wanted);
        $added = $wanted->diffKeys($current);

        if ($removed->has('super-admin')) {
            $this->ensureNotLastSuperAdmin($target);
        }

        DB::transaction(function () use ($actor, $target, $added, $removed, $current, $wanted) {
            $target->roles()->detach($removed->pluck('id')->all());

            $target->roles()->attach(
                $added->mapWithKeys(fn (Role $role) => [$role->id => ['assigned_by' => $actor->id]])->all()
            );

            $this->audit->log(
                'user.roles_changed',
                $target,
                ['roles' => $current->keys()->all()],
                ['roles' => $wanted->keys()->all()]
            );
        });

        $target->load('roles');
    }

    private function ensureNotLastSuperAdmin(User $target): void
    {
        $role = Role::where('slug', 'super-admin')->first();

        if (! $role || ! $target->roles()->where('roles.id', $role->id)->exists()) {
            return;
        }

        $another = User::where('status', 'active')
            ->whereKeyNot($target->id)
            ->whereHas('roles', fn ($query) => $query->where('roles.id', $role->id))
            ->exists();

        if (! $another) {
            throw ValidationException::withMessages([
                'account' => 'This is the last active Super Admin and cannot be suspended or changed.',
            ]);
        }
    }
}