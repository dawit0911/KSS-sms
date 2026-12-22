<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\ClassSubject;
use App\Models\Examination;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolStructureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function userWithRole(string $role, string $username): User
    {
        $user = User::factory()->create(['username' => $username]);
        $user->roles()->attach(Role::where('slug', $role)->value('id'));

        return $user;
    }

    private function year(string $name = '2026/2027', bool $current = false, bool $active = true): AcademicYear
    {
        return AcademicYear::create([
            'name' => $name,
            'start_date' => $name === '2026/2027' ? '2026-09-11' : '2027-09-11',
            'end_date' => $name === '2026/2027' ? '2027-07-10' : '2028-07-10',
            'is_current' => $current,
            'is_active' => $active,
        ]);
    }

    private function subject(string $name, string $code, bool $active = true): Subject
    {
        return Subject::create(['name' => $name, 'code' => $code, 'is_active' => $active]);
    }

    public function test_a_teacher_can_view_but_not_change_the_structure(): void
    {
        $teacher = $this->userWithRole('teacher', 'teach1');
        SchoolClass::create(['name' => 'Grade 1']);

        $this->actingAs($teacher)->get('/academic/classes')->assertOk()->assertSee('Grade 1');
        $this->actingAs($teacher)->get('/academic/subjects')->assertOk();
        $this->actingAs($teacher)->get('/academic/class-subjects')->assertOk();

        $this->actingAs($teacher)->post('/academic/classes', ['names' => 'Grade 2'])->assertForbidden();
        $this->actingAs($teacher)->post('/academic/subjects', ['name' => 'Math', 'code' => 'MATH'])->assertForbidden();
    }

    public function test_bulk_adding_classes_skips_duplicates_and_keeps_the_order(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        SchoolClass::create(['name' => 'Grade 1', 'sort_order' => 1]);

        $this->actingAs($admin)->post('/academic/classes', [
            'names' => "Grade 1\ngrade 2, Grade 3\n\nGrade 2",
        ])->assertRedirect()->assertSessionHas('status');

        $this->assertSame(
            ['Grade 1', 'grade 2', 'Grade 3'],
            SchoolClass::orderBy('sort_order')->pluck('name')->all()
        );
        $this->assertDatabaseHas('audit_logs', ['action' => 'class.created']);
    }

    public function test_a_class_name_must_stay_unique_when_editing(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        SchoolClass::create(['name' => 'Grade 1']);
        $second = SchoolClass::create(['name' => 'Grade 2']);

        $this->actingAs($admin)->put("/academic/classes/{$second->uuid}", [
            'name' => 'Grade 1',
            'sort_order' => 2,
        ])->assertSessionHasErrors('name');
    }

    public function test_sections_are_unique_inside_a_class_only(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $first = SchoolClass::create(['name' => 'Grade 1']);
        $second = SchoolClass::create(['name' => 'Grade 2']);

        $this->actingAs($admin)->post("/academic/classes/{$first->uuid}/sections", ['names' => 'A, B, A']);
        $this->actingAs($admin)->post("/academic/classes/{$first->uuid}/sections", ['names' => 'B, C']);
        $this->actingAs($admin)->post("/academic/classes/{$second->uuid}/sections", ['names' => 'A']);

        $this->assertSame(3, $first->sections()->count());
        $this->assertSame(1, $second->sections()->count());
    }

    public function test_a_class_or_section_with_enrolled_students_cannot_be_deactivated(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $year = $this->year('2026/2027', true);
        $class = SchoolClass::create(['name' => 'Grade 1']);
        $section = Section::create(['school_class_id' => $class->id, 'name' => 'A']);
        $student = Student::create(['admission_number' => 'A-1', 'first_name' => 'Abel', 'last_name' => 'T']);

        $enrollment = StudentEnrollment::create([
            'student_id' => $student->id,
            'academic_year_id' => $year->id,
            'school_class_id' => $class->id,
            'section_id' => $section->id,
            'enrollment_date' => '2026-09-15',
        ]);

        $this->actingAs($admin)->post("/academic/classes/{$class->uuid}/toggle")
            ->assertSessionHasErrors('class');
        $this->actingAs($admin)->post("/academic/sections/{$section->uuid}/toggle")
            ->assertSessionHasErrors('section');

        $enrollment->update(['status' => 'withdrawn']);

        $this->actingAs($admin)->post("/academic/sections/{$section->uuid}/toggle");
        $this->actingAs($admin)->post("/academic/classes/{$class->uuid}/toggle");

        $this->assertFalse($section->fresh()->is_active);
        $this->assertFalse($class->fresh()->is_active);
    }

    public function test_subjects_need_unique_names_and_codes_and_codes_are_uppercased(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');

        $this->actingAs($admin)->post('/academic/subjects', ['name' => 'Mathematics', 'code' => 'math1'])
            ->assertSessionHasNoErrors();

        $this->assertSame('MATH1', Subject::first()->code);

        $this->actingAs($admin)->post('/academic/subjects', ['name' => 'Maths', 'code' => 'MATH1'])
            ->assertSessionHasErrors('code');
        $this->actingAs($admin)->post('/academic/subjects', ['name' => 'Mathematics', 'code' => 'M2'])
            ->assertSessionHasErrors('name');
    }

    public function test_a_subject_used_in_the_current_year_cannot_be_deactivated(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $year = $this->year('2026/2027', true);
        $class = SchoolClass::create(['name' => 'Grade 1']);
        $math = $this->subject('Mathematics', 'MATH');

        ClassSubject::create([
            'academic_year_id' => $year->id,
            'school_class_id' => $class->id,
            'subject_id' => $math->id,
        ]);

        $this->actingAs($admin)->post("/academic/subjects/{$math->uuid}/toggle")
            ->assertSessionHasErrors('subject');

        $this->assertTrue($math->fresh()->is_active);
    }

    public function test_class_subjects_can_be_added_removed_and_restored(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $year = $this->year();
        $class = SchoolClass::create(['name' => 'Grade 1']);
        $math = $this->subject('Mathematics', 'MATH');
        $english = $this->subject('English', 'ENG');
        $url = "/academic/class-subjects/{$year->uuid}/{$class->uuid}";

        $active = fn () => ClassSubject::where('academic_year_id', $year->id)
            ->where('school_class_id', $class->id)
            ->where('is_active', true)
            ->count();

        $this->actingAs($admin)->put($url, ['subjects' => [$math->uuid, $english->uuid]]);
        $this->assertSame(2, $active());

        $this->actingAs($admin)->put($url, ['subjects' => [$math->uuid]]);
        $this->assertSame(1, $active());
        $this->assertSame(2, ClassSubject::count());

        $this->actingAs($admin)->put($url, ['subjects' => [$math->uuid, $english->uuid]]);
        $this->assertSame(2, $active());
        $this->assertSame(2, ClassSubject::count());

        $this->assertDatabaseHas('audit_logs', ['action' => 'class_subjects.updated']);
    }

    public function test_a_subject_with_exams_cannot_be_removed_from_a_class(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $year = $this->year('2026/2027', true);
        $class = SchoolClass::create(['name' => 'Grade 1']);
        $math = $this->subject('Mathematics', 'MATH');

        $classSubject = ClassSubject::create([
            'academic_year_id' => $year->id,
            'school_class_id' => $class->id,
            'subject_id' => $math->id,
        ]);

        $term = AcademicTerm::create([
            'academic_year_id' => $year->id,
            'name' => 'Semester 1',
            'start_date' => '2026-09-11',
            'end_date' => '2027-01-31',
        ]);

        Examination::create([
            'class_subject_id' => $classSubject->id,
            'academic_term_id' => $term->id,
            'name' => 'Midterm',
            'exam_type' => 'Midterm',
            'total_marks' => 100,
        ]);

        $this->actingAs($admin)->put("/academic/class-subjects/{$year->uuid}/{$class->uuid}", [
            'subjects' => [],
        ])->assertSessionHasErrors('subjects');

        $this->assertTrue($classSubject->fresh()->is_active);
    }

    public function test_an_inactive_year_cannot_be_edited(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $year = $this->year('2026/2027', false, false);
        $class = SchoolClass::create(['name' => 'Grade 1']);
        $math = $this->subject('Mathematics', 'MATH');

        $this->actingAs($admin)->put("/academic/class-subjects/{$year->uuid}/{$class->uuid}", [
            'subjects' => [$math->uuid],
        ])->assertSessionHasErrors('year');

        $this->assertSame(0, ClassSubject::count());
    }

    public function test_copying_subjects_from_another_year_adds_only_what_is_missing(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $old = $this->year('2026/2027');
        $new = $this->year('2027/2028');
        $class = SchoolClass::create(['name' => 'Grade 1']);
        $math = $this->subject('Mathematics', 'MATH');
        $english = $this->subject('English', 'ENG');
        $art = $this->subject('Art', 'ART', false);

        foreach ([$math, $english, $art] as $subject) {
            ClassSubject::create([
                'academic_year_id' => $old->id,
                'school_class_id' => $class->id,
                'subject_id' => $subject->id,
            ]);
        }

        $this->actingAs($admin)->post("/academic/class-subjects/{$new->uuid}/copy", ['from' => $old->uuid])
            ->assertRedirect();

        $this->assertSame(2, ClassSubject::where('academic_year_id', $new->id)->count());

        $this->actingAs($admin)->post("/academic/class-subjects/{$new->uuid}/copy", ['from' => $old->uuid]);

        $this->assertSame(2, ClassSubject::where('academic_year_id', $new->id)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'class_subjects.copied']);
    }

    public function test_registrar_cannot_manage_but_academic_head_can(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');
        $head = $this->userWithRole('academic-head', 'head1');

        $this->actingAs($registrar)->post('/academic/classes', ['names' => 'Grade 1'])->assertForbidden();
        $this->actingAs($head)->post('/academic/classes', ['names' => 'Grade 1'])->assertRedirect();

        $this->assertSame(1, SchoolClass::count());
    }
}