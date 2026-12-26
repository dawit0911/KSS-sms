<?php

namespace App\Services;

use App\Models\Guardian;
use App\Models\ParentStudent;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GuardianService
{
    public const RELATIONSHIPS = ['Mother', 'Father', 'Guardian', 'Grandparent', 'Sibling', 'Other'];

    public function __construct(
        private AuditLogger $audit,
        private AccountService $accounts,
    ) {}

    public static function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{6,30}$/'],
            'alternative_phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{6,30}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'occupation' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function create(array $data): Guardian
    {
        $this->ensureNoDuplicate($data);

        $guardian = Guardian::create($this->fields($data) + ['is_active' => true]);

        $this->audit->log('guardian.created', $guardian, null, [
            'name' => $guardian->full_name,
            'phone' => $guardian->phone,
        ]);

        return $guardian;
    }

    public function update(Guardian $guardian, array $data): void
    {
        $fields = $this->fields($data);
        $old = $guardian->only(array_keys($fields));

        $guardian->update($fields);

        $this->audit->log('guardian.updated', $guardian, $old, $guardian->only(array_keys($fields)));
    }

    // ---- Links between guardians and students --------------------------

    /** @param array<string, mixed> $link relationship, is_primary_contact, can_receive_notifications */
    public function addToStudent(User $actor, Student $student, array $guardianData, array $link): Guardian
    {
        return DB::transaction(function () use ($actor, $student, $guardianData, $link) {
            $guardian = $this->create($guardianData);

            $this->link($actor, $guardian, $student, $link);

            return $guardian;
        });
    }

    public function linkExistingByPhone(User $actor, Student $student, string $phone, array $link): Guardian
    {
        $normalized = Phone::normalize($phone);

        $matches = $normalized === null
            ? collect()
            : Guardian::where('is_active', true)
                ->where(fn ($query) => $query->where('phone', $normalized)->orWhere('alternative_phone', $normalized))
                ->get();

        if ($matches->count() !== 1) {
            throw ValidationException::withMessages([
                'phone' => $matches->isEmpty()
                    ? 'No active guardian with that phone number was found.'
                    : 'More than one guardian has that phone number. Open the guardian record and link the student from there.',
            ]);
        }

        $guardian = $matches->first();

        $this->link($actor, $guardian, $student, $link);

        return $guardian;
    }

    public function linkStudentByAdmission(User $actor, Guardian $guardian, string $admissionNumber, array $link): Student
    {
        $student = Student::where('admission_number', $admissionNumber)->first();

        if (! $student) {
            throw ValidationException::withMessages([
                'admission_number' => 'No student with that admission number was found.',
            ]);
        }

        $this->link($actor, $guardian, $student, $link);

        return $student;
    }

    public function link(User $actor, Guardian $guardian, Student $student, array $attrs): void
    {
        if (! $guardian->is_active) {
            throw ValidationException::withMessages(['guardian' => 'This guardian record is inactive.']);
        }

        if ($student->status !== 'active') {
            throw ValidationException::withMessages(['student' => 'The student is not active.']);
        }

        $existing = ParentStudent::where('parent_id', $guardian->id)
            ->where('student_id', $student->id)
            ->first();

        if ($existing && $existing->status !== 'revoked') {
            throw ValidationException::withMessages([
                'link' => 'This guardian is already linked to this student.',
            ]);
        }

        DB::transaction(function () use ($guardian, $student, $attrs, $existing) {
            if (! empty($attrs['is_primary_contact'])) {
                $this->clearPrimary($student);
            }

            // A new or renewed link always starts unverified.
            $values = [
                'relationship' => $attrs['relationship'],
                'is_primary_contact' => (bool) ($attrs['is_primary_contact'] ?? false),
                'can_receive_notifications' => (bool) ($attrs['can_receive_notifications'] ?? true),
                'status' => 'pending',
                'verified_at' => null,
                'verified_by' => null,
            ];

            if ($existing) {
                $student->guardians()->updateExistingPivot($guardian->id, $values);
            } else {
                $student->guardians()->attach($guardian->id, $values);
            }

            $this->audit->log('guardian_link.created', $guardian, null, [
                'student' => $student->admission_number,
                'relationship' => $attrs['relationship'],
            ]);
        });
    }

    public function updateLink(Guardian $guardian, Student $student, array $attrs): void
    {
        $link = $this->findLink($guardian, $student);

        if ($link->status === 'revoked') {
            throw ValidationException::withMessages([
                'link' => 'This link was revoked. Link the guardian again to restore it.',
            ]);
        }

        DB::transaction(function () use ($guardian, $student, $attrs, $link) {
            if (! empty($attrs['is_primary_contact']) && ! $link->is_primary_contact) {
                $this->clearPrimary($student);
            }

            $student->guardians()->updateExistingPivot($guardian->id, [
                'relationship' => $attrs['relationship'],
                'is_primary_contact' => (bool) ($attrs['is_primary_contact'] ?? false),
                'can_receive_notifications' => (bool) ($attrs['can_receive_notifications'] ?? false),
            ]);

            $this->audit->log('guardian_link.updated', $guardian, null, [
                'student' => $student->admission_number,
                'relationship' => $attrs['relationship'],
            ]);
        });
    }

    public function verify(User $actor, Guardian $guardian, Student $student): void
    {
        $link = $this->findLink($guardian, $student);

        if (! $guardian->is_active) {
            throw ValidationException::withMessages(['guardian' => 'This guardian record is inactive.']);
        }

        if ($link->status === 'verified') {
            return;
        }

        $student->guardians()->updateExistingPivot($guardian->id, [
            'status' => 'verified',
            'verified_at' => now(),
            'verified_by' => $actor->id,
        ]);

        $this->audit->log('guardian_link.verified', $guardian, ['status' => $link->status], [
            'status' => 'verified',
            'student' => $student->admission_number,
        ]);
    }

    public function revoke(Guardian $guardian, Student $student): void
    {
        $link = $this->findLink($guardian, $student);

        if ($link->status === 'revoked') {
            return;
        }

        $student->guardians()->updateExistingPivot($guardian->id, ['status' => 'revoked']);

        $this->audit->log('guardian_link.revoked', $guardian, ['status' => $link->status], [
            'status' => 'revoked',
            'student' => $student->admission_number,
        ]);
    }

    // ---- Login accounts ------------------------------------------------

    /** @return string the one-time activation code */
    public function createAccount(User $actor, Guardian $guardian, ?string $username = null): string
    {
        $this->ensureCanReceiveAccount($actor, $guardian);

        $username = $username ?: (string) $guardian->phone;

        if (strlen($username) < 3 || User::where('username', $username)->exists()) {
            throw ValidationException::withMessages([
                'username' => "The username '{$username}' is not available. Choose another one.",
            ]);
        }

        $email = $guardian->email && ! User::where('email', $guardian->email)->exists()
            ? $guardian->email
            : null;

        return DB::transaction(function () use ($actor, $guardian, $username, $email) {
            [$user, $code] = $this->accounts->create($actor, [
                'name' => $guardian->full_name,
                'username' => $username,
                'email' => $email,
                'roles' => ['parent'],
            ]);

            $guardian->update(['user_id' => $user->id]);

            $this->audit->log('guardian.account_created', $guardian, null, ['username' => $user->username]);

            return $code;
        });
    }

    public function linkAccount(User $actor, Guardian $guardian, string $username): void
    {
        $this->ensureCanReceiveAccount($actor, $guardian);

        $user = User::where('username', $username)->first();

        // One message for "not found" and "not allowed", so nothing is revealed.
        if (! $user || ! $actor->canManage($user)) {
            throw ValidationException::withMessages([
                'username' => 'No account with that username could be linked.',
            ]);
        }

        if (Guardian::withTrashed()->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages([
                'username' => 'That account is already linked to a guardian.',
            ]);
        }

        DB::transaction(function () use ($actor, $guardian, $user) {
            $roleId = Role::where('slug', 'parent')->value('id');

            if (! $user->roles()->where('roles.id', $roleId)->exists()) {
                $user->roles()->attach($roleId, ['assigned_by' => $actor->id]);
            }

            $guardian->update(['user_id' => $user->id]);

            $this->audit->log('guardian.account_linked', $guardian, null, ['username' => $user->username]);
        });
    }

    /** @return string what happened to the linked account */
    public function toggleActive(User $actor, Guardian $guardian): string
    {
        if (! $guardian->is_active) {
            $guardian->update(['is_active' => true]);
            $this->audit->log('guardian.activated', $guardian);

            return 'reactivated. Parent access is not restored automatically; give the account the Parent role again if needed';
        }

        $account = 'none';

        DB::transaction(function () use ($actor, $guardian, &$account) {
            $guardian->update(['is_active' => false]);

            $user = $guardian->user;

            if ($user) {
                $user->roles()->detach(Role::where('slug', 'parent')->value('id'));

                if ($user->roles()->doesntExist() && $user->status !== 'suspended') {
                    $this->accounts->suspend($actor, $user);
                    $account = 'suspended';
                } else {
                    $account = 'parent role removed';
                }
            }

            $this->audit->log('guardian.deactivated', $guardian, null, ['account' => $account]);
        });

        return $account;
    }

    // ---- Helpers -------------------------------------------------------

    private function findLink(Guardian $guardian, Student $student): ParentStudent
    {
        $link = ParentStudent::where('parent_id', $guardian->id)
            ->where('student_id', $student->id)
            ->first();

        if (! $link) {
            throw ValidationException::withMessages(['link' => 'These two records are not linked.']);
        }

        return $link;
    }

    private function clearPrimary(Student $student): void
    {
        $student->guardians()->wherePivot('is_primary_contact', true)->get()
            ->each(fn (Guardian $other) => $student->guardians()
                ->updateExistingPivot($other->id, ['is_primary_contact' => false]));
    }

    private function ensureCanReceiveAccount(User $actor, Guardian $guardian): void
    {
        if (! in_array('parent', $actor->assignableRoleSlugs(), true)) {
            throw new AuthorizationException('You may not create parent accounts.');
        }

        if ($guardian->user_id !== null) {
            throw ValidationException::withMessages(['account' => 'This guardian already has an account.']);
        }

        if (! $guardian->is_active) {
            throw ValidationException::withMessages(['account' => 'This guardian record is inactive.']);
        }
    }

    private function ensureNoDuplicate(array $data): void
    {
        if (! empty($data['confirm_new'])) {
            return;
        }

        $phone = Phone::normalize($data['phone'] ?? null);

        if ($phone === null) {
            return;
        }

        $existing = Guardian::where(
            fn ($query) => $query->where('phone', $phone)->orWhere('alternative_phone', $phone)
        )->first();

        if ($existing) {
            throw ValidationException::withMessages([
                'duplicate' => "A guardian with this phone number already exists: {$existing->full_name}. "
                    .'Link that guardian instead, or tick "This is a different person" to add a new one.',
            ]);
        }
    }

    private function fields(array $data): array
    {
        return [
            'first_name' => $data['first_name'],
            'middle_name' => $data['middle_name'] ?? null,
            'last_name' => $data['last_name'],
            'phone' => Phone::normalize($data['phone']),
            'alternative_phone' => Phone::normalize($data['alternative_phone'] ?? null),
            'email' => $data['email'] ?? null,
            'occupation' => $data['occupation'] ?? null,
            'address' => $data['address'] ?? null,
        ];
    }
}