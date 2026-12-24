<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Role;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentService
{
    public const STATUSES = ['active', 'transferred', 'graduated', 'withdrawn'];

    public const LEFT_STATUSES = ['transferred', 'graduated', 'withdrawn'];

    public function __construct(
        private AuditLogger $audit,
        private AccountService $accounts,
    ) {}

    /** @return array{0: Student, 1: ?string} the student and an activation code if an account was made */
    public function create(User $actor, array $data, ?Section $section, bool $withAccount, ?string $username): array
    {
        $this->ensureNotDuplicate($data);

        return DB::transaction(function () use ($actor, $data, $section, $withAccount, $username) {
            $student = Student::create($this->fields($data) + ['status' => 'active']);

            $this->audit->log('student.created', $student, null, [
                'admission_number' => $student->admission_number,
                'name' => $student->full_name,
            ]);

            if ($section) {
                $year = AcademicYear::where('is_current', true)->first();

                if (! $year) {
                    throw ValidationException::withMessages([
                        'section' => 'There is no current academic year to enroll the student in.',
                    ]);
                }

                $this->enroll($student, $year, $section, $data['admission_date'] ?? null);
            }

            $code = $withAccount ? $this->createAccount($actor, $student, $username) : null;

            return [$student, $code];
        });
    }

    /** @return array<string, mixed> what happened if the student left, otherwise empty */
    public function update(User $actor, Student $student, array $data): array
    {
        $changedIdentity = $student->first_name !== $data['first_name']
            || $student->last_name !== $data['last_name']
            || $student->date_of_birth?->toDateString() !== ($data['date_of_birth'] ?? null);

        if ($changedIdentity) {
            $this->ensureNotDuplicate($data, $student);
        }

        $oldStatus = $student->status;
        $keys = ['admission_number', 'first_name', 'middle_name', 'last_name', 'gender',
            'date_of_birth', 'nationality', 'address', 'admission_date', 'status'];
        $old = $student->only($keys);
        $result = [];

        DB::transaction(function () use ($actor, $student, $data, $oldStatus, $old, $keys, &$result) {
            $student->update($this->fields($data) + ['status' => $data['status']]);

            $this->audit->log('student.updated', $student, $old, $student->only($keys));

            $leaving = in_array($student->status, self::LEFT_STATUSES, true)
                && ! in_array($oldStatus, self::LEFT_STATUSES, true);

            if ($leaving) {
                $result = $this->handleDeparture($actor, $student);
            }
        });

        return $result;
    }

    /** @return string the one-time activation code */
    public function createAccount(User $actor, Student $student, ?string $username = null): string
    {
        if (! in_array('student', $actor->assignableRoleSlugs(), true)) {
            throw new AuthorizationException('You may not create student accounts.');
        }

        if ($student->user_id !== null) {
            throw ValidationException::withMessages(['account' => 'This student already has an account.']);
        }

        if ($student->status !== 'active') {
            throw ValidationException::withMessages(['account' => 'Only active students can receive an account.']);
        }

        $username = $username ?: strtolower(preg_replace('/[^A-Za-z0-9._-]/', '', $student->admission_number));

        if (strlen($username) < 3 || User::where('username', $username)->exists()) {
            throw ValidationException::withMessages([
                'username' => "The username '{$username}' is not available. Choose another one.",
            ]);
        }

        return DB::transaction(function () use ($actor, $student, $username) {
            [$user, $code] = $this->accounts->create($actor, [
                'name' => $student->full_name,
                'username' => $username,
                'email' => null,
                'roles' => ['student'],
            ]);

            $student->update(['user_id' => $user->id]);

            $this->audit->log('student.account_created', $student, null, ['username' => $user->username]);

            return $code;
        });
    }

    // ---- Enrollments ---------------------------------------------------

    public function enroll(Student $student, AcademicYear $year, Section $section, ?string $date = null): StudentEnrollment
    {
        if ($student->status !== 'active') {
            throw ValidationException::withMessages(['section' => 'Only active students can be enrolled.']);
        }

        $this->ensureCanBePlaced($year, $section);

        $already = StudentEnrollment::withTrashed()
            ->where('student_id', $student->id)
            ->where('academic_year_id', $year->id)
            ->exists();

        if ($already) {
            throw ValidationException::withMessages([
                'section' => 'This student is already enrolled in this academic year. Use "Move" to change the section.',
            ]);
        }

        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'academic_year_id' => $year->id,
            'school_class_id' => $section->school_class_id,
            'section_id' => $section->id,
            'enrollment_date' => $date ?: now()->toDateString(),
        ]);

        $this->audit->log('enrollment.created', $enrollment, null, [
            'student' => $student->full_name,
            'year' => $year->name,
            'class' => $section->schoolClass->name,
            'section' => $section->name,
        ]);

        return $enrollment;
    }

    public function move(StudentEnrollment $enrollment, Section $target): void
    {
        if ($enrollment->status !== 'active') {
            throw ValidationException::withMessages(['section' => 'Only active enrollments can be moved.']);
        }

        $this->ensureCanBePlaced($enrollment->academicYear, $target, $enrollment->id);

        $old = [
            'class' => $enrollment->schoolClass->name,
            'section' => $enrollment->section->name,
        ];

        $enrollment->update([
            'school_class_id' => $target->school_class_id,
            'section_id' => $target->id,
        ]);

        $this->audit->log('enrollment.moved', $enrollment, $old, [
            'class' => $target->schoolClass->name,
            'section' => $target->name,
        ]);
    }

    public function promote(Student $student, AcademicYear $target, Section $section): StudentEnrollment
    {
        $previous = StudentEnrollment::where('student_id', $student->id)
            ->where('status', 'active')
            ->whereHas('academicYear', fn ($query) => $query->where('start_date', '<', $target->start_date))
            ->latest('id')
            ->first();

        if (! $previous) {
            throw ValidationException::withMessages([
                'section' => 'The student has no active enrollment in an earlier year to promote from.',
            ]);
        }

        return DB::transaction(function () use ($student, $target, $section, $previous) {
            $previous->update(['status' => 'promoted']);

            $enrollment = $this->enroll($student, $target, $section);

            $this->audit->log('enrollment.promoted', $enrollment, null, [
                'student' => $student->full_name,
                'from_year' => $previous->academicYear->name,
                'to_year' => $target->name,
            ]);

            return $enrollment;
        });
    }

    // ---- Helpers -------------------------------------------------------

    private function ensureCanBePlaced(AcademicYear $year, Section $section, ?int $exceptEnrollmentId = null): void
    {
        if (! $year->is_active) {
            throw ValidationException::withMessages(['section' => 'This academic year is inactive.']);
        }

        if (! $section->is_active || ! $section->schoolClass->is_active) {
            throw ValidationException::withMessages(['section' => 'Choose an active class and section.']);
        }

        if ($section->capacity !== null) {
            $count = StudentEnrollment::where('section_id', $section->id)
                ->where('academic_year_id', $year->id)
                ->where('status', 'active')
                ->when($exceptEnrollmentId, fn ($query) => $query->whereKeyNot($exceptEnrollmentId))
                ->count();

            if ($count >= $section->capacity) {
                throw ValidationException::withMessages([
                    'section' => "Section {$section->name} is full ({$section->capacity} students).",
                ]);
            }
        }
    }

    private function ensureNotDuplicate(array $data, ?Student $ignore = null): void
    {
        if (! empty($data['confirm_duplicate']) || empty($data['date_of_birth'])) {
            return;
        }

        $exists = Student::query()
            ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->id))
            ->where('first_name', $data['first_name'])
            ->where('last_name', $data['last_name'])
            ->whereDate('date_of_birth', $data['date_of_birth'])
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'duplicate' => 'A student with the same name and date of birth already exists. Tick "This is a different student" to add anyway.',
            ]);
        }
    }

    /** Closes enrollments and ends student access. */
    private function handleDeparture(User $actor, Student $student): array
    {
        $enrollmentStatus = match ($student->status) {
            'transferred' => 'transferred',
            'withdrawn' => 'withdrawn',
            default => 'promoted', // graduated: the school path is completed
        };

        $closed = StudentEnrollment::where('student_id', $student->id)->where('status', 'active')->get();
        $closed->each->update(['status' => $enrollmentStatus]);

        $account = 'none';
        $user = $student->user;

        if ($user) {
            $user->roles()->detach(Role::where('slug', 'student')->value('id'));

            if ($user->roles()->doesntExist() && $user->status !== 'suspended') {
                $this->accounts->suspend($actor, $user);
                $account = 'suspended';
            } else {
                $account = 'student role removed';
            }
        }

        $result = [
            'status' => $student->status,
            'enrollments_closed' => $closed->count(),
            'account' => $account,
        ];

        $this->audit->log('student.left_school', $student, null, $result);

        return $result;
    }

    private function fields(array $data): array
    {
        return [
            'admission_number' => $data['admission_number'],
            'first_name' => $data['first_name'],
            'middle_name' => $data['middle_name'] ?? null,
            'last_name' => $data['last_name'],
            'gender' => $data['gender'] ?? null,
            'date_of_birth' => $data['date_of_birth'] ?? null,
            'nationality' => $data['nationality'] ?? 'Ethiopian',
            'address' => $data['address'] ?? null,
            'admission_date' => $data['admission_date'] ?? null,
        ];
    }
}