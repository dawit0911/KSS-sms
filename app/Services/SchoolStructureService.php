<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\ClassSubject;
use App\Models\Examination;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\Section;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SchoolStructureService
{
    public function __construct(private AuditLogger $audit) {}

    /** Turns "A, B\nC" into a clean list of unique names (case-insensitive). */
    public static function splitNames(string $text): array
    {
        $unique = [];

        foreach (preg_split('/[\r\n,]+/', $text) ?: [] as $name) {
            $name = trim($name);

            if ($name !== '') {
                $unique[mb_strtolower($name)] ??= $name;
            }
        }

        return array_values($unique);
    }

    public static function assertValidNames(array $names): void
    {
        if ($names === []) {
            throw ValidationException::withMessages(['names' => 'Enter at least one name.']);
        }

        if (count($names) > 60) {
            throw ValidationException::withMessages(['names' => 'Add at most 60 names at a time.']);
        }

        foreach ($names as $name) {
            if (mb_strlen($name) > 100) {
                throw ValidationException::withMessages(['names' => 'Each name must be 100 characters or fewer.']);
            }
        }
    }

    // ---- Classes -------------------------------------------------------

    /** @return array{created: int, skipped: int} */
    public function createClasses(array $names): array
    {
        $created = 0;
        $skipped = 0;

        DB::transaction(function () use ($names, &$created, &$skipped) {
            $order = (int) SchoolClass::max('sort_order');

            foreach ($names as $name) {
                if (SchoolClass::where('name', $name)->exists()) {
                    $skipped++;

                    continue;
                }

                $class = SchoolClass::create(['name' => $name, 'sort_order' => ++$order]);
                $this->audit->log('class.created', $class, null, ['name' => $name]);
                $created++;
            }
        });

        return compact('created', 'skipped');
    }

    public function updateClass(SchoolClass $class, array $data): void
    {
        $old = $class->only(['name', 'code', 'sort_order']);

        $class->update([
            'name' => $data['name'],
            'code' => $data['code'] ?? null,
            'sort_order' => $data['sort_order'],
        ]);

        $this->audit->log('class.updated', $class, $old, $class->only(['name', 'code', 'sort_order']));
    }

    public function toggleClass(SchoolClass $class): void
    {
        if ($class->is_active && $this->hasActiveEnrollments('school_class_id', $class->id)) {
            throw ValidationException::withMessages([
                'class' => 'Students are enrolled in this class this year. Move them first.',
            ]);
        }

        $class->update(['is_active' => ! $class->is_active]);

        $this->audit->log($class->is_active ? 'class.activated' : 'class.deactivated', $class);
    }

    // ---- Sections ------------------------------------------------------

    /** @return array{created: int, skipped: int} */
    public function createSections(SchoolClass $class, array $names): array
    {
        $created = 0;
        $skipped = 0;

        DB::transaction(function () use ($class, $names, &$created, &$skipped) {
            foreach ($names as $name) {
                if ($class->sections()->where('name', $name)->exists()) {
                    $skipped++;

                    continue;
                }

                $section = Section::create(['school_class_id' => $class->id, 'name' => $name]);
                $this->audit->log('section.created', $section, null, [
                    'class' => $class->name,
                    'name' => $name,
                ]);
                $created++;
            }
        });

        return compact('created', 'skipped');
    }

    public function updateSection(Section $section, array $data): void
    {
        $fields = [
            'name' => $data['name'],
            'code' => $data['code'] ?? null,
            'capacity' => $data['capacity'] ?? null,
        ];

        if (array_key_exists('homeroom_teacher', $data)) {
            $homeroomId = null;

            if ($data['homeroom_teacher'] !== null) {
                $homeroomId = Teacher::where('uuid', $data['homeroom_teacher'])
                    ->where('employment_status', 'active')
                    ->value('id');

                if ($homeroomId === null) {
                    throw ValidationException::withMessages([
                        'homeroom_teacher' => 'Choose an active teacher as homeroom teacher.',
                    ]);
                }
            }

            $fields['homeroom_teacher_id'] = $homeroomId;
        }

        $keys = ['name', 'code', 'capacity', 'homeroom_teacher_id'];
        $old = $section->only($keys);

        $section->update($fields);

        $this->audit->log('section.updated', $section, $old, $section->only($keys));
    }   

    public function toggleSection(Section $section): void
    {
        if ($section->is_active && $this->hasActiveEnrollments('section_id', $section->id)) {
            throw ValidationException::withMessages([
                'section' => 'Students are enrolled in this section this year. Move them first.',
            ]);
        }

        $section->update(['is_active' => ! $section->is_active]);

        $this->audit->log($section->is_active ? 'section.activated' : 'section.deactivated', $section);
    }

    // ---- Subjects ------------------------------------------------------

    public function createSubject(array $data): Subject
    {
        $subject = Subject::create([
            'name' => $data['name'],
            'code' => strtoupper($data['code']),
            'description' => $data['description'] ?? null,
        ]);

        $this->audit->log('subject.created', $subject, null, [
            'name' => $subject->name,
            'code' => $subject->code,
        ]);

        return $subject;
    }

    public function updateSubject(Subject $subject, array $data): void
    {
        $old = $subject->only(['name', 'code', 'description']);

        $subject->update([
            'name' => $data['name'],
            'code' => strtoupper($data['code']),
            'description' => $data['description'] ?? null,
        ]);

        $this->audit->log('subject.updated', $subject, $old, $subject->only(['name', 'code', 'description']));
    }

    public function toggleSubject(Subject $subject): void
    {
        if ($subject->is_active) {
            $yearId = AcademicYear::where('is_current', true)->value('id');

            $inUse = $yearId !== null && ClassSubject::where('subject_id', $subject->id)
                ->where('academic_year_id', $yearId)
                ->where('is_active', true)
                ->exists();

            if ($inUse) {
                throw ValidationException::withMessages([
                    'subject' => 'This subject is used by classes in the current year. Remove it from those classes first.',
                ]);
            }
        }

        $subject->update(['is_active' => ! $subject->is_active]);

        $this->audit->log($subject->is_active ? 'subject.activated' : 'subject.deactivated', $subject);
    }

    // ---- Subjects of a class in a year ---------------------------------

    /** @param array<int, string> $subjectUuids */
    public function syncClassSubjects(AcademicYear $year, SchoolClass $class, array $subjectUuids): void
    {
        if (! $year->is_active) {
            throw ValidationException::withMessages(['year' => 'This academic year is inactive.']);
        }

        if (! $class->is_active) {
            throw ValidationException::withMessages(['class' => 'This class is inactive.']);
        }

        $wanted = Subject::whereIn('uuid', $subjectUuids)->where('is_active', true)->pluck('id')->all();

        DB::transaction(function () use ($year, $class, $wanted) {
            $existing = ClassSubject::where('academic_year_id', $year->id)
                ->where('school_class_id', $class->id)
                ->get()
                ->keyBy('subject_id');

            $before = $existing->where('is_active', true)->keys()->all();

            foreach ($existing as $subjectId => $row) {
                if ($row->is_active && ! in_array($subjectId, $wanted, true)) {
                    $this->ensureRemovable($row);
                }
            }

            foreach ($wanted as $subjectId) {
                $row = $existing->get($subjectId);

                if ($row === null) {
                    ClassSubject::create([
                        'academic_year_id' => $year->id,
                        'school_class_id' => $class->id,
                        'subject_id' => $subjectId,
                    ]);
                } elseif (! $row->is_active) {
                    $row->update(['is_active' => true]);
                }
            }

            foreach ($existing as $subjectId => $row) {
                if ($row->is_active && ! in_array($subjectId, $wanted, true)) {
                    $row->update(['is_active' => false]);
                }
            }

            $this->audit->log(
                'class_subjects.updated',
                $class,
                ['year' => $year->name, 'subjects' => $this->codes($before)],
                ['year' => $year->name, 'subjects' => $this->codes($wanted)]
            );
        });
    }

    /** @return int number of subject assignments added or reactivated */
    public function copyClassSubjects(AcademicYear $from, AcademicYear $to): int
    {
        if ($from->is($to)) {
            throw ValidationException::withMessages(['from' => 'Choose a different year to copy from.']);
        }

        if (! $to->is_active) {
            throw ValidationException::withMessages(['year' => 'This academic year is inactive.']);
        }

        $changed = 0;

        DB::transaction(function () use ($from, $to, &$changed) {
            $rows = ClassSubject::where('academic_year_id', $from->id)
                ->where('is_active', true)
                ->whereHas('schoolClass', fn ($query) => $query->where('is_active', true))
                ->whereHas('subject', fn ($query) => $query->where('is_active', true))
                ->get();

            foreach ($rows as $row) {
                $copy = ClassSubject::where('academic_year_id', $to->id)
                    ->where('school_class_id', $row->school_class_id)
                    ->where('subject_id', $row->subject_id)
                    ->first();

                if ($copy === null) {
                    ClassSubject::create([
                        'academic_year_id' => $to->id,
                        'school_class_id' => $row->school_class_id,
                        'subject_id' => $row->subject_id,
                    ]);
                    $changed++;
                } elseif (! $copy->is_active) {
                    $copy->update(['is_active' => true]);
                    $changed++;
                }
            }

            $this->audit->log('class_subjects.copied', $to, null, [
                'from' => $from->name,
                'to' => $to->name,
                'changed' => $changed,
            ]);
        });

        return $changed;
    }

    // ---- Helpers -------------------------------------------------------

    private function ensureRemovable(ClassSubject $row): void
    {
        $name = $row->subject->name;

        if (Examination::where('class_subject_id', $row->id)->exists()) {
            throw ValidationException::withMessages([
                'subjects' => "{$name} already has exams in this class and cannot be removed.",
            ]);
        }

        if (TeacherAssignment::where('class_subject_id', $row->id)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages([
                'subjects' => "{$name} has a teacher assigned in this class. Remove the assignment first.",
            ]);
        }
    }

    private function hasActiveEnrollments(string $column, int $id): bool
    {
        $yearId = AcademicYear::where('is_current', true)->value('id');

        return $yearId !== null && StudentEnrollment::where($column, $id)
            ->where('academic_year_id', $yearId)
            ->where('status', 'active')
            ->exists();
    }

    /** @param array<int, int> $ids */
    private function codes(array $ids): array
    {
        return Subject::whereIn('id', $ids)->orderBy('code')->pluck('code')->all();
    }
}