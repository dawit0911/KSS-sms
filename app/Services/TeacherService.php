<?php

namespace App\Services;

use App\Models\ClassSubject;
use App\Models\Role;
use App\Models\Section;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TeacherService
{
    public const LEFT_STATUSES = ['resigned', 'terminated'];

    public function __construct(
        private AuditLogger $audit,
        private AccountService $accounts,
    ) {}

    public function create(array $data): Teacher
    {
        $teacher = Teacher::create($this->fields($data));

        $this->audit->log('teacher.created', $teacher, null, [
            'employee_number' => $teacher->employee_number,
            'name' => $teacher->full_name,
        ]);

        return $teacher;
    }

    /**
     * @return array<string, mixed> what happened if the teacher left the school, otherwise empty
     */
    public function update(User $actor, Teacher $teacher, array $data): array
    {
        $oldStatus = $teacher->employment_status;
        $keys = array_keys($this->fields($data));
        $old = $teacher->only($keys);
        $result = [];

        DB::transaction(function () use ($actor, $teacher, $data, $oldStatus, $old, $keys, &$result) {
            $teacher->update($this->fields($data));

            $this->audit->log('teacher.updated', $teacher, $old, $teacher->only($keys));

            $leaving = in_array($teacher->employment_status, self::LEFT_STATUSES, true)
                && ! in_array($oldStatus, self::LEFT_STATUSES, true);

            if ($leaving) {
                $result = $this->handleDeparture($actor, $teacher);
            }
        });

        return $result;
    }

    // ---- Login accounts ------------------------------------------------

    /** @return string the one-time activation code */
    public function createAccount(User $actor, Teacher $teacher, array $data): string
    {
        $this->ensureCanReceiveAccount($actor, $teacher);

        return DB::transaction(function () use ($actor, $teacher, $data) {
            [$user, $code] = $this->accounts->create($actor, [
                'name' => $teacher->full_name,
                'username' => $data['username'],
                'email' => $data['email'] ?? null,
                'roles' => ['teacher'],
            ]);

            $teacher->update(['user_id' => $user->id]);

            $this->audit->log('teacher.account_created', $teacher, null, ['username' => $user->username]);

            return $code;
        });
    }

    public function linkAccount(User $actor, Teacher $teacher, string $username): void
    {
        $this->ensureCanReceiveAccount($actor, $teacher);

        $user = User::where('username', $username)->first();

        // One message for "not found" and "not allowed", so nothing is revealed.
        if (! $user || ! $actor->canManage($user)) {
            throw ValidationException::withMessages([
                'username' => 'No account with that username could be linked.',
            ]);
        }

        if (Teacher::withTrashed()->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages([
                'username' => 'That account is already linked to a teacher.',
            ]);
        }

        DB::transaction(function () use ($actor, $teacher, $user) {
            $roleId = Role::where('slug', 'teacher')->value('id');

            if (! $user->roles()->where('roles.id', $roleId)->exists()) {
                $user->roles()->attach($roleId, ['assigned_by' => $actor->id]);
            }

            $teacher->update(['user_id' => $user->id]);

            $this->audit->log('teacher.account_linked', $teacher, null, ['username' => $user->username]);
        });
    }

    // ---- Teaching assignments ------------------------------------------

    /** @param array<int, string> $sectionUuids @return int number of assignments added or reactivated */
    public function assign(Teacher $teacher, ClassSubject $classSubject, array $sectionUuids): int
    {
        if ($teacher->employment_status !== 'active') {
            throw ValidationException::withMessages([
                'teacher' => 'Only active teachers can receive assignments.',
            ]);
        }

        if (! $classSubject->is_active || ! $classSubject->academicYear->is_active) {
            throw ValidationException::withMessages([
                'class_subject' => 'This subject is not active for this class and year.',
            ]);
        }

        $uuids = array_values(array_unique($sectionUuids));

        $sections = Section::whereIn('uuid', $uuids)
            ->where('school_class_id', $classSubject->school_class_id)
            ->where('is_active', true)
            ->get();

        if ($sections->isEmpty() || $sections->count() !== count($uuids)) {
            throw ValidationException::withMessages([
                'sections' => 'Choose active sections of the same class.',
            ]);
        }

        $changed = 0;

        DB::transaction(function () use ($teacher, $classSubject, $sections, &$changed) {
            foreach ($sections as $section) {
                $this->ensureSectionIsFree($classSubject->id, $section, $teacher->id, 'sections');

                $row = TeacherAssignment::where('teacher_id', $teacher->id)
                    ->where('class_subject_id', $classSubject->id)
                    ->where('section_id', $section->id)
                    ->first();

                if ($row === null) {
                    $row = TeacherAssignment::create([
                        'teacher_id' => $teacher->id,
                        'class_subject_id' => $classSubject->id,
                        'section_id' => $section->id,
                    ]);
                } elseif (! $row->is_active) {
                    $row->update(['is_active' => true]);
                } else {
                    continue;
                }

                $this->audit->log('teacher_assignment.created', $row, null, [
                    'teacher' => $teacher->full_name,
                    'class' => $classSubject->schoolClass->name,
                    'subject' => $classSubject->subject->name,
                    'section' => $section->name,
                ]);

                $changed++;
            }
        });

        return $changed;
    }

    public function toggleAssignment(TeacherAssignment $assignment): void
    {
        if (! $assignment->is_active) {
            if ($assignment->teacher->employment_status !== 'active') {
                throw ValidationException::withMessages([
                    'assignment' => 'Only active teachers can receive assignments.',
                ]);
            }

            $this->ensureSectionIsFree(
                $assignment->class_subject_id,
                $assignment->section,
                $assignment->teacher_id,
                'assignment'
            );
        }

        $assignment->update(['is_active' => ! $assignment->is_active]);

        $this->audit->log(
            $assignment->is_active ? 'teacher_assignment.activated' : 'teacher_assignment.deactivated',
            $assignment
        );
    }

    // ---- Helpers -------------------------------------------------------

    private function ensureSectionIsFree(int $classSubjectId, Section $section, int $teacherId, string $errorKey): void
    {
        $taken = TeacherAssignment::with('teacher')
            ->where('class_subject_id', $classSubjectId)
            ->where('section_id', $section->id)
            ->where('is_active', true)
            ->where('teacher_id', '!=', $teacherId)
            ->first();

        if ($taken) {
            throw ValidationException::withMessages([
                $errorKey => "Section {$section->name} already has {$taken->teacher->full_name} for this subject.",
            ]);
        }
    }

    private function ensureCanReceiveAccount(User $actor, Teacher $teacher): void
    {
        if (! in_array('teacher', $actor->assignableRoleSlugs(), true)) {
            throw new AuthorizationException('You may not create teacher accounts.');
        }

        if ($teacher->user_id !== null) {
            throw ValidationException::withMessages([
                'account' => 'This teacher already has an account.',
            ]);
        }

        if ($teacher->employment_status !== 'active') {
            throw ValidationException::withMessages([
                'account' => 'Only active teachers can receive an account.',
            ]);
        }
    }

    /** Closes assignments, clears homeroom roles and ends teacher access. */
    private function handleDeparture(User $actor, Teacher $teacher): array
    {
        $assignments = $teacher->assignments()->where('is_active', true)->get();
        $assignments->each->update(['is_active' => false]);

        $sections = Section::where('homeroom_teacher_id', $teacher->id)->get();
        $sections->each->update(['homeroom_teacher_id' => null]);

        $account = 'none';
        $user = $teacher->user;

        if ($user) {
            $user->roles()->detach(Role::where('slug', 'teacher')->value('id'));

            if ($user->roles()->doesntExist() && $user->status !== 'suspended') {
                $this->accounts->suspend($actor, $user);
                $account = 'suspended';
            } else {
                $account = 'teacher role removed';
            }
        }

        $result = [
            'assignments_closed' => $assignments->count(),
            'homeroom_cleared' => $sections->count(),
            'account' => $account,
        ];

        $this->audit->log('teacher.left_school', $teacher, null, $result);

        return $result;
    }

    private function fields(array $data): array
    {
        return [
            'employee_number' => $data['employee_number'],
            'first_name' => $data['first_name'],
            'middle_name' => $data['middle_name'] ?? null,
            'last_name' => $data['last_name'],
            'gender' => $data['gender'] ?? null,
            'date_of_birth' => $data['date_of_birth'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
            'qualification' => $data['qualification'] ?? null,
            'specialization' => $data['specialization'] ?? null,
            'employment_date' => $data['employment_date'] ?? null,
            'employment_status' => $data['employment_status'] ?? 'active',
        ];
    }
}