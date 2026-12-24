<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ClassSubject;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentTest extends TestCase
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

    private function structure(bool $currentYear = true): array
    {
        $year = AcademicYear::create([
            'name' => '2026/2027',
            'start_date' => '2026-09-11',
            'end_date' => '2027-07-10',
            'is_current' => $currentYear,
        ]);
        $class = SchoolClass::create(['name' => 'Grade 5', 'sort_order' => 5]);
        $a = Section::create(['school_class_id' => $class->id, 'name' => 'A']);
        $b = Section::create(['school_class_id' => $class->id, 'name' => 'B']);
        $subject = Subject::create(['name' => 'Mathematics', 'code' => 'MATH']);
        $classSubject = ClassSubject::create([
            'academic_year_id' => $year->id,
            'school_class_id' => $class->id,
            'subject_id' => $subject->id,
        ]);

        return compact('year', 'class', 'a', 'b', 'classSubject');
    }

    private function makeStudent(string $number = 'S-001', string $first = 'Abel', array $extra = []): Student
    {
        return Student::create(array_merge([
            'admission_number' => $number,
            'first_name' => $first,
            'last_name' => 'Tesfaye',
        ], $extra))->fresh();
    }

    private function enrollIn(Student $student, AcademicYear $year, Section $section, string $status = 'active'): StudentEnrollment
    {
        return StudentEnrollment::create([
            'student_id' => $student->id,
            'academic_year_id' => $year->id,
            'school_class_id' => $section->school_class_id,
            'section_id' => $section->id,
            'enrollment_date' => '2026-09-15',
            'status' => $status,
        ]);
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'admission_number' => 'S-001',
            'first_name' => 'Abel',
            'last_name' => 'Tesfaye',
            'status' => 'active',
        ], $override);
    }

    public function test_parents_cannot_open_the_list_but_the_registrar_can(): void
    {
        $this->actingAs($this->userWithRole('parent', 'par1'))->get('/students')->assertForbidden();
        $this->actingAs($this->userWithRole('registrar', 'reg1'))->get('/students')->assertOk();
    }

    public function test_a_teacher_only_sees_students_in_their_own_sections(): void
    {
        $s = $this->structure();
        $teacherUser = $this->userWithRole('teacher', 't.user');
        $teacher = Teacher::create([
            'employee_number' => 'T-001',
            'first_name' => 'Marta',
            'last_name' => 'Girma',
            'user_id' => $teacherUser->id,
        ]);

        TeacherAssignment::create([
            'teacher_id' => $teacher->id,
            'class_subject_id' => $s['classSubject']->id,
            'section_id' => $s['a']->id,
        ]);

        $inA = $this->makeStudent('S-001', 'Abel');
        $inB = $this->makeStudent('S-002', 'Berhanu');
        $this->enrollIn($inA, $s['year'], $s['a']);
        $this->enrollIn($inB, $s['year'], $s['b']);

        $this->actingAs($teacherUser)->get('/students')
            ->assertOk()
            ->assertSee('Abel')
            ->assertDontSee('Berhanu');

        $this->actingAs($teacherUser)->get("/students/{$inA->uuid}")->assertOk();
        $this->actingAs($teacherUser)->get("/students/{$inB->uuid}")->assertForbidden();
    }

    public function test_a_teacher_cannot_register_or_enroll_students(): void
    {
        $s = $this->structure();
        $teacher = $this->userWithRole('teacher', 't.user');
        $student = $this->makeStudent();

        $this->actingAs($teacher)->post('/students', $this->payload(['admission_number' => 'S-009']))->assertForbidden();
        $this->actingAs($teacher)->post("/students/{$student->uuid}/enrollments", [
            'year' => $s['year']->uuid,
            'section' => $s['a']->uuid,
        ])->assertForbidden();
    }

    public function test_registrar_registers_a_student_with_enrollment_and_login_account(): void
    {
        $s = $this->structure();
        $registrar = $this->userWithRole('registrar', 'reg1');

        $this->actingAs($registrar)->post('/students', $this->payload([
            'section' => $s['a']->uuid,
            'create_account' => '1',
            'username' => 'abel.001',
        ]))->assertRedirect()->assertSessionHas('activation_code');

        $student = Student::where('admission_number', 'S-001')->first();

        $this->assertSame(1, $student->enrollments()->count());
        $this->assertSame($s['a']->id, $student->enrollments()->first()->section_id);

        $user = $student->user;

        $this->assertSame('pending', $user->status);
        $this->assertTrue($user->hasRole('student'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'student.created']);
    }

    public function test_admission_numbers_are_unique_and_birth_dates_must_be_in_the_past(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');
        $this->makeStudent();

        $this->actingAs($registrar)->post('/students', $this->payload(['first_name' => 'Other']))
            ->assertSessionHasErrors('admission_number');

        $this->actingAs($registrar)->post('/students', $this->payload([
            'admission_number' => 'S-002',
            'date_of_birth' => now()->addDay()->toDateString(),
        ]))->assertSessionHasErrors('date_of_birth');
    }

    public function test_the_same_name_and_birth_date_needs_confirmation(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');
        $this->makeStudent('S-001', 'Abel', ['date_of_birth' => '2015-03-02']);

        $twin = $this->payload(['admission_number' => 'S-002', 'date_of_birth' => '2015-03-02']);

        $this->actingAs($registrar)->post('/students', $twin)->assertSessionHasErrors('duplicate');
        $this->assertSame(1, Student::count());

        $this->actingAs($registrar)->post('/students', $twin + ['confirm_duplicate' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, Student::count());
    }

    public function test_registering_without_a_current_year_creates_nothing(): void
    {
        $s = $this->structure(false);
        $registrar = $this->userWithRole('registrar', 'reg1');

        $this->actingAs($registrar)->post('/students', $this->payload(['section' => $s['a']->uuid]))
            ->assertSessionHasErrors('section');

        $this->assertSame(0, Student::count());
    }

    public function test_enrollment_rules(): void
    {
        $s = $this->structure();
        $registrar = $this->userWithRole('registrar', 'reg1');
        $student = $this->makeStudent();
        $url = "/students/{$student->uuid}/enrollments";
        $payload = ['year' => $s['year']->uuid, 'section' => $s['a']->uuid];

        $this->actingAs($registrar)->post($url, $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, $student->enrollments()->count());

        $this->actingAs($registrar)->post($url, $payload)->assertSessionHasErrors('section');
        $this->assertSame(1, $student->enrollments()->count());

        $s['b']->update(['capacity' => 1]);
        $one = $this->makeStudent('S-010');
        $two = $this->makeStudent('S-011');
        $toB = ['year' => $s['year']->uuid, 'section' => $s['b']->uuid];

        $this->actingAs($registrar)->post("/students/{$one->uuid}/enrollments", $toB)->assertSessionHasNoErrors();
        $this->actingAs($registrar)->post("/students/{$two->uuid}/enrollments", $toB)->assertSessionHasErrors('section');

        $s['a']->update(['is_active' => false]);
        $three = $this->makeStudent('S-012');

        $this->actingAs($registrar)->post("/students/{$three->uuid}/enrollments", $payload)
            ->assertSessionHasErrors('section');
    }

    public function test_moving_a_student_to_another_section(): void
    {
        $s = $this->structure();
        $registrar = $this->userWithRole('registrar', 'reg1');
        $enrollment = $this->enrollIn($this->makeStudent(), $s['year'], $s['a']);

        $this->actingAs($registrar)->put("/enrollments/{$enrollment->uuid}", ['section' => $s['b']->uuid])
            ->assertSessionHasNoErrors();

        $this->assertSame($s['b']->id, $enrollment->fresh()->section_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'enrollment.moved']);
    }

    public function test_promoting_a_student_to_a_new_year(): void
    {
        $s = $this->structure();
        $registrar = $this->userWithRole('registrar', 'reg1');
        $student = $this->makeStudent();

        $old = AcademicYear::create([
            'name' => '2025/2026',
            'start_date' => '2025-09-11',
            'end_date' => '2026-07-10',
        ]);
        $previous = $this->enrollIn($student, $old, $s['a']);

        $payload = ['year' => $s['year']->uuid, 'section' => $s['b']->uuid];

        $this->actingAs($registrar)->post("/students/{$student->uuid}/promote", $payload)
            ->assertSessionHasNoErrors();

        $this->assertSame('promoted', $previous->fresh()->status);
        $this->assertSame(1, StudentEnrollment::where('academic_year_id', $s['year']->id)
            ->where('status', 'active')->count());

        $this->actingAs($registrar)->post("/students/{$student->uuid}/promote", $payload)
            ->assertSessionHasErrors('section');
    }

    public function test_leaving_closes_the_enrollment_and_ends_access(): void
    {
        $s = $this->structure();
        $registrar = $this->userWithRole('registrar', 'reg1');
        $student = $this->makeStudent();
        $enrollment = $this->enrollIn($student, $s['year'], $s['a']);

        $user = $this->userWithRole('student', 'abel.001');
        $student->update(['user_id' => $user->id]);

        $this->actingAs($registrar)->put("/students/{$student->uuid}", $this->payload(['status' => 'withdrawn']))
            ->assertSessionHasNoErrors();

        $this->assertSame('withdrawn', $enrollment->fresh()->status);
        $this->assertSame('suspended', $user->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'student.left_school']);
    }

    public function test_leaving_keeps_the_account_when_there_is_another_role(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');
        $student = $this->makeStudent();

        $user = $this->userWithRole('student', 'abel.001');
        $user->roles()->attach(Role::where('slug', 'parent')->value('id'));
        $student->update(['user_id' => $user->id]);

        $this->actingAs($registrar)->put("/students/{$student->uuid}", $this->payload(['status' => 'transferred']));

        $fresh = $user->fresh();

        $this->assertSame('active', $fresh->status);
        $this->assertFalse($fresh->hasRole('student'));
        $this->assertTrue($fresh->hasRole('parent'));
    }

    public function test_student_account_rules(): void
    {
        $head = $this->userWithRole('academic-head', 'head1');
        $registrar = $this->userWithRole('registrar', 'reg1');
        $student = $this->makeStudent();
        $other = $this->makeStudent('S/003', 'Berhanu');

        $this->actingAs($head)->post("/students/{$student->uuid}/account", ['username' => 'abel.001'])
            ->assertForbidden();

        $this->actingAs($registrar)->post("/students/{$student->uuid}/account", ['username' => 'abel.001'])
            ->assertSessionHas('activation_code');

        $this->actingAs($registrar)->post("/students/{$student->uuid}/account", ['username' => 'abel.002'])
            ->assertSessionHasErrors('account');

        $this->actingAs($registrar)->post("/students/{$other->uuid}/account", ['username' => 'abel.001'])
            ->assertSessionHasErrors('username');

        $this->actingAs($registrar)->post("/students/{$other->uuid}/account")
            ->assertSessionHas('activation_code');

        $this->assertNotNull(User::where('username', 's003')->first());
    }

    public function test_search_and_section_filter(): void
    {
        $s = $this->structure();
        $registrar = $this->userWithRole('registrar', 'reg1');
        $abel = $this->makeStudent('S-001', 'Abel');
        $berhanu = $this->makeStudent('S-002', 'Berhanu');
        $this->enrollIn($abel, $s['year'], $s['a']);
        $this->enrollIn($berhanu, $s['year'], $s['b']);

        $this->actingAs($registrar)->get('/students?q=Abel')
            ->assertOk()->assertSee('Abel')->assertDontSee('Berhanu');

        $this->actingAs($registrar)->get("/students?section={$s['b']->uuid}")
            ->assertOk()->assertSee('Berhanu')->assertDontSee('Abel');
    }
}