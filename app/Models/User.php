<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuid, Notifiable;

    // status and must_change_password are set by code, never by mass assignment.
    protected $fillable = ['name', 'username', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = [
        'status' => 'active',
        'must_change_password' => false,
    ];

    protected ?Collection $permissionSlugCache = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'must_change_password' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)
            ->withPivot('assigned_by')
            ->withTimestamps();
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function hasRole(string ...$slugs): bool
    {
        return $this->roles
            ->where('is_active', true)
            ->pluck('slug')
            ->intersect($slugs)
            ->isNotEmpty();
    }

    public function hasPermission(string $slug): bool
    {
        return $this->permissionSlugs()->contains($slug);
    }

    /** Union of the permissions of all active roles. */
    public function permissionSlugs(): Collection
    {
        return $this->permissionSlugCache ??= $this->roles()
            ->where('roles.is_active', true)
            ->with('permissions:id,slug')
            ->get()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('slug'))
            ->unique()
            ->values();
    }
        public function activations(): HasMany
    {
        return $this->hasMany(ActivationCode::class);
    }

    /** Role slugs this user may grant, and whose holders they may manage. */
    public function assignableRoleSlugs(): array
    {
        $map = config('permissions.assignable_roles', []);

        return $this->roles
            ->where('is_active', true)
            ->pluck('slug')
            ->flatMap(fn ($slug) => $map[$slug] ?? [])
            ->unique()
            ->values()
            ->all();
    }

    /** May this user manage the target account? Never their own. */
    public function canManage(User $target): bool
    {
        if ($this->is($target)) {
            return false;
        }

        return $target->roles
            ->pluck('slug')
            ->diff($this->assignableRoleSlugs())
            ->isEmpty();
    }

    public function scopeManageableBy($query, User $actor)
    {
        return $query
            ->whereKeyNot($actor->id)
            ->whereDoesntHave(
                'roles',
                fn ($roles) => $roles->whereNotIn('slug', $actor->assignableRoleSlugs())
            );
    }

        public function teacher(): HasOne
    {
        return $this->hasOne(Teacher::class);
    }

    /** Staff roles that may see every student; teachers see only their own sections. */
    public function canViewAllStudents(): bool
    {
        return $this->isActive()
            && $this->hasRole('super-admin', 'school-admin', 'registrar', 'academic-head');
    }
}