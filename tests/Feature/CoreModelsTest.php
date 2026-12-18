<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceRevision;
use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Teacher;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class CoreModelsTest extends TestCase
{
    use RefreshDatabase;

    private function makeEnrollment(string $admission = 'A-001'): StudentEnrollment
    {
        $year = AcademicYear::firstOrCreate(
            ['name' => '2026/2027'],
            ['start_date' => '2026-09-01', 'end_date' => '2027-06-30']
        );
        $class = SchoolClass::firstOrCreate(['name' => 'Grade 5']);
        $section = Section::firstOrCreate(['school_class_id' => $class->id, 'name' => 'A']);
        $student = Student::create([
            'admission_number' => $admission,
            'first_name' => 'Abel',
            'last_name' => 'Tesfaye',
        ]);

        return StudentEnrollment::create([
            'student_id' => $student->id,
            'academic_year_id' => $year->id,
            'school_class_id' => $class->id,
            'section_id' => $section->id,
            'enrollment_date' => '2026-09-10',
        ]);
    }

    public function test_uuid_and_row_version_are_maintained(): void
    {
        $year = AcademicYear::create([
            'name' => '2026/2027',
            'start_date' => '2026-09-01',
            'end_date' => '2027-06-30',
        ]);

        $this->assertSame(36, strlen($year->uuid));
        $this->assertSame(1, $year->row_version);

        $year->update(['name' => '2027/2028']);

        $this->assertSame(2, $year->fresh()->row_version);
    }

    public function test_section_has_class_and_homeroom_teacher(): void
    {
        $class = SchoolClass::create(['name' => 'Grade 6']);
        $teacher = Teacher::create([
            'employee_number' => 'T-001',
            'first_name' => 'Marta',
            'last_name' => 'Girma',
        ]);
        $section = Section::create([
            'school_class_id' => $class->id,
            'name' => 'B',
            'homeroom_teacher_id' => $teacher->id,
        ]);

        $this->assertTrue($section->schoolClass->is($class));
        $this->assertTrue($section->homeroomTeacher->is($teacher));
        $this->assertCount(1, $teacher->homeroomSections);
    }

    public function test_guardians_and_students_link_many_to_many_as_pending(): void
    {
        $s1 = Student::create(['admission_number' => 'A-001', 'first_name' => 'Abel', 'last_name' => 'T']);
        $s2 = Student::create(['admission_number' => 'A-002', 'first_name' => 'Sara', 'last_name' => 'T']);
        $mother = Guardian::create(['first_name' => 'Hanna', 'last_name' => 'Bekele']);
        $father = Guardian::create(['first_name' => 'Bekele', 'last_name' => 'Alemu']);

        $mother->students()->attach([
            $s1->id => ['relationship' => 'Mother'],
            $s2->id => ['relationship' => 'Mother'],
        ]);
        $father->students()->attach($s1->id, ['relationship' => 'Father']);

        $this->assertCount(2, $mother->students);
        $this->assertCount(2, $s1->guardians);

        $link = $mother->students->first()->pivot;
        $this->assertSame('pending', $link->status);
        $this->assertSame(36, strlen($link->uuid));
        $this->assertCount(0, $mother->verifiedStudents);
    }

    public function test_attendance_is_unique_per_enrollment_per_day(): void
    {
        $enrollment = $this->makeEnrollment();

        AttendanceRecord::create([
            'student_enrollment_id' => $enrollment->id,
            'attendance_date' => '2026-09-14',
            'status' => 'present',
        ]);

        $this->expectException(QueryException::class);

        AttendanceRecord::create([
            'student_enrollment_id' => $enrollment->id,
            'attendance_date' => '2026-09-14',
            'status' => 'absent',
        ]);
    }

    public function test_attendance_revisions_cannot_be_changed(): void
    {
        $enrollment = $this->makeEnrollment();

        $record = AttendanceRecord::create([
            'student_enrollment_id' => $enrollment->id,
            'attendance_date' => '2026-09-14',
            'status' => 'absent',
        ]);

        $revision = AttendanceRevision::create([
            'attendance_record_id' => $record->id,
            'action' => 'created',
            'new_status' => 'absent',
        ]);

        $this->expectException(LogicException::class);

        $revision->update(['reason' => 'edited later']);
    }

    public function test_audit_log_is_append_only(): void
    {
        $log = AuditLog::create(['action' => 'test.action']);

        $this->assertSame(36, strlen($log->uuid));

        $this->expectException(LogicException::class);

        $log->delete();
    }
}