<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ClassSubject;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTest extends TestCase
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

    private function makeTeacher(string $number = 'T-001', string $first = 'Marta', array $extra = []): Teacher
    {
        return Teacher::create(array_merge([
            'employee_number' => $number,
            'first_name' => $first,
            'last_name' => 'Girma',
        ], $extra))->fresh();
    }

    private function structure(): array
    {
        $year = AcademicYear::create([
            'name' => '2026/2027',
            'start_date' => '2026-09-11',
            'end_date' => '2027-07-10',
            'is_current' => true,
        ]);
        $class = SchoolClass::create(['name' => 'Grade 5']);
        $a = Section::create(['school_class_id' => $class->id, 'name' => 'A']);
        $b = Section::create(['school_class_id' => $class->id, 'name' => 'B']);
        $subject = Subject::create(['name' => 'Mathematics', 'code' => 'MATH']);
        $classSubject = ClassSubject::create([
            'academic_year_id' => $year->id,
            'school_class_id' => $class->id,
            'subject_id' => $subject->id,
        ]);

        return compact('year', 'class', 'a', 'b', 'subject', 'classSubject');
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'employee_number' => 'T-001',
            'first_name' => 'Marta',
            'last_name' => 'Girma',
            'employment_status' => 'active',
        ], $override);
    }

    public function test_only_staff_with_teacher_access_can_open_the_list(): void
    {
        $this->actingAs($this->userWithRole('teacher', 'teach1'))->get('/teachers')->assertForbidden();
        $this->actingAs($this->userWithRole('parent', 'par1'))->get('/teachers')->assertForbidden();
        $this->actingAs($this->userWithRole('registrar', 'reg1'))->get('/teachers')->assertOk();
        $this->actingAs($this->userWithRole('academic-head', 'head1'))->get('/teachers')->assertOk();
    }

    public function test_school_admin_adds_a_teacher_and_the_rules_are_enforced(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');

        $this->actingAs($admin)->post('/teachers', [
            'employee_number' => 'T-001',
            'first_name' => 'Marta',
            'last_name' => 'Girma',
        ])->assertRedirect();

        $teacher = Teacher::where('employee_number', 'T-001')->first();

        $this->assertNotNull($teacher);
        $this->assertSame(36, strlen($teacher->uuid));
        $this->assertDatabaseHas('audit_logs', ['action' => 'teacher.created']);

        $this->actingAs($admin)->post('/teachers', [
            'employee_number' => 'T-001',
            'first_name' => 'Other',
            'last_name' => 'Person',
        ])->assertSessionHasErrors('employee_number');

        $this->actingAs($admin)->post('/teachers', [
            'employee_number' => 'T-002',
            'first_name' => 'Future',
            'last_name' => 'Born',
            'date_of_birth' => now()->addDay()->toDateString(),
        ])->assertSessionHasErrors('date_of_birth');
    }

    public function test_registrar_and_academic_head_can_view_but_not_edit(): void
    {
        $teacher = $this->makeTeacher();

        foreach (['registrar' => 'reg1', 'academic-head' => 'head1'] as $role => $username) {
            $user = $this->userWithRole($role, $username);

            $this->actingAs($user)->get("/teachers/{$teacher->uuid}")->assertOk()->assertSee('Marta');
            $this->actingAs($user)->post('/teachers', $this->payload(['employee_number' => 'T-9']))->assertForbidden();
            $this->actingAs($user)->put("/teachers/{$teacher->uuid}", $this->payload())->assertForbidden();
        }
    }

    public function test_search_finds_teachers_by_name(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $this->makeTeacher('T-001', 'Marta');
        $this->makeTeacher('T-002', 'Lemma');

        $this->actingAs($admin)->get('/teachers?q=Marta')
            ->assertOk()
            ->assertSee('Marta')
            ->assertDontSee('Lemma');
    }

    public function test_admin_creates_a_login_account_for_a_teacher(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $teacher = $this->makeTeacher();

        $this->actingAs($admin)->post("/teachers/{$teacher->uuid}/account", ['username' => 't.001'])
            ->assertRedirect()
            ->assertSessionHas('activation_code');

        $user = User::where('username', 't.001')->first();

        $this->assertSame('pending', $user->status);
        $this->assertTrue($user->hasRole('teacher'));
        $this->assertSame($user->id, $teacher->fresh()->user_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'teacher.account_created']);

        $this->actingAs($admin)->post("/teachers/{$teacher->uuid}/account", ['username' => 't.002'])
            ->assertSessionHasErrors('account');
    }

    public function test_registrar_cannot_create_teacher_accounts(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');
        $teacher = $this->makeTeacher();

        $this->actingAs($registrar)->post("/teachers/{$teacher->uuid}/account", ['username' => 't.001'])
            ->assertForbidden();
    }

    public function test_an_existing_account_can_be_linked_and_keeps_its_other_role(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $teacher = $this->makeTeacher();
        $other = $this->makeTeacher('T-002', 'Lemma');
        $parent = $this->userWithRole('parent', 'p.user');

        $this->actingAs($admin)->post("/teachers/{$teacher->uuid}/link-account", ['username' => 'p.user'])
            ->assertSessionHasNoErrors();

        $fresh = $parent->fresh();

        $this->assertTrue($fresh->hasRole('teacher'));
        $this->assertTrue($fresh->hasRole('parent'));
        $this->assertSame($fresh->id, $teacher->fresh()->user_id);

        $this->actingAs($admin)->post("/teachers/{$other->uuid}/link-account", ['username' => 'p.user'])
            ->assertSessionHasErrors('username');

        $this->actingAs($admin)->post("/teachers/{$other->uuid}/link-account", ['username' => 'nobody'])
            ->assertSessionHasErrors('username');
    }

    public function test_leaving_the_school_closes_assignments_homeroom_and_account(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $s = $this->structure();
        $teacher = $this->makeTeacher();

        $user = $this->userWithRole('teacher', 't.001');
        $teacher->update(['user_id' => $user->id]);

        $assignment = TeacherAssignment::create([
            'teacher_id' => $teacher->id,
            'class_subject_id' => $s['classSubject']->id,
            'section_id' => $s['a']->id,
        ]);
        $s['a']->update(['homeroom_teacher_id' => $teacher->id]);

        $this->actingAs($admin)->put("/teachers/{$teacher->uuid}", $this->payload(['employment_status' => 'resigned']))
            ->assertSessionHasNoErrors();

        $this->assertSame('resigned', $teacher->fresh()->employment_status);
        $this->assertFalse($assignment->fresh()->is_active);
        $this->assertNull($s['a']->fresh()->homeroom_teacher_id);
        $this->assertSame('suspended', $user->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'teacher.left_school']);
    }

    public function test_leaving_keeps_the_account_when_the_person_has_another_role(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $teacher = $this->makeTeacher();

        $user = $this->userWithRole('teacher', 't.001');
        $user->roles()->attach(Role::where('slug', 'parent')->value('id'));
        $teacher->update(['user_id' => $user->id]);

        $this->actingAs($admin)->put("/teachers/{$teacher->uuid}", $this->payload(['employment_status' => 'terminated']));

        $fresh = $user->fresh();

        $this->assertSame('active', $fresh->status);
        $this->assertFalse($fresh->hasRole('teacher'));
        $this->assertTrue($fresh->hasRole('parent'));
    }

    public function test_assignments_are_added_once_and_one_teacher_per_subject_section(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $s = $this->structure();
        $teacher = $this->makeTeacher();
        $other = $this->makeTeacher('T-002', 'Lemma');
        $url = "/teachers/{$teacher->uuid}/assignments";

        $payload = ['class_subject' => $s['classSubject']->uuid, 'sections' => [$s['a']->uuid, $s['b']->uuid]];

        $this->actingAs($admin)->post($url, $payload)->assertSessionHasNoErrors();
        $this->assertSame(2, TeacherAssignment::where('is_active', true)->count());

        $this->actingAs($admin)->post($url, $payload);
        $this->assertSame(2, TeacherAssignment::count());

        $this->actingAs($admin)->post("/teachers/{$other->uuid}/assignments", [
            'class_subject' => $s['classSubject']->uuid,
            'sections' => [$s['a']->uuid],
        ])->assertSessionHasErrors('sections');

        $this->assertSame(2, TeacherAssignment::count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'teacher_assignment.created']);
    }

    public function test_assignment_rules_for_sections_and_teacher_status(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $s = $this->structure();
        $teacher = $this->makeTeacher();
        $onLeave = $this->makeTeacher('T-009', 'Lemma', ['employment_status' => 'on_leave']);

        $otherClass = SchoolClass::create(['name' => 'Grade 6']);
        $foreign = Section::create(['school_class_id' => $otherClass->id, 'name' => 'X']);

        $this->actingAs($admin)->post("/teachers/{$teacher->uuid}/assignments", [
            'class_subject' => $s['classSubject']->uuid,
            'sections' => [$foreign->uuid],
        ])->assertSessionHasErrors('sections');

        $this->actingAs($admin)->post("/teachers/{$onLeave->uuid}/assignments", [
            'class_subject' => $s['classSubject']->uuid,
            'sections' => [$s['a']->uuid],
        ])->assertSessionHasErrors('teacher');

        $this->assertSame(0, TeacherAssignment::count());
    }

    public function test_reopening_an_assignment_is_blocked_when_someone_else_took_the_section(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $s = $this->structure();
        $first = $this->makeTeacher();
        $second = $this->makeTeacher('T-002', 'Lemma');

        $mine = TeacherAssignment::create([
            'teacher_id' => $first->id,
            'class_subject_id' => $s['classSubject']->id,
            'section_id' => $s['a']->id,
        ]);

        $this->actingAs($admin)->post("/assignments/{$mine->uuid}/toggle");
        $this->assertFalse($mine->fresh()->is_active);

        $this->actingAs($admin)->post("/teachers/{$second->uuid}/assignments", [
            'class_subject' => $s['classSubject']->uuid,
            'sections' => [$s['a']->uuid],
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->post("/assignments/{$mine->uuid}/toggle")
            ->assertSessionHasErrors('assignment');

        $this->assertFalse($mine->fresh()->is_active);
    }

    public function test_academic_head_can_assign_but_a_teacher_cannot(): void
    {
        $s = $this->structure();
        $teacher = $this->makeTeacher();
        $url = "/teachers/{$teacher->uuid}/assignments";
        $payload = ['class_subject' => $s['classSubject']->uuid, 'sections' => [$s['a']->uuid]];

        $this->actingAs($this->userWithRole('teacher', 'teach1'))->post($url, $payload)->assertForbidden();
        $this->actingAs($this->userWithRole('academic-head', 'head1'))->post($url, $payload)
            ->assertSessionHasNoErrors();

        $this->assertSame(1, TeacherAssignment::where('is_active', true)->count());
    }

    public function test_a_homeroom_teacher_can_be_set_and_cleared_on_a_section(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $s = $this->structure();
        $teacher = $this->makeTeacher();
        $onLeave = $this->makeTeacher('T-009', 'Lemma', ['employment_status' => 'on_leave']);
        $url = "/academic/sections/{$s['a']->uuid}";

        $this->actingAs($admin)->put($url, ['name' => 'A', 'homeroom_teacher' => $teacher->uuid])
            ->assertSessionHasNoErrors();
        $this->assertSame($teacher->id, $s['a']->fresh()->homeroom_teacher_id);

        $this->actingAs($admin)->put($url, ['name' => 'A', 'homeroom_teacher' => $onLeave->uuid])
            ->assertSessionHasErrors('homeroom_teacher');
        $this->assertSame($teacher->id, $s['a']->fresh()->homeroom_teacher_id);

        $this->actingAs($admin)->put($url, ['name' => 'A', 'homeroom_teacher' => ''])
            ->assertSessionHasNoErrors();
        $this->assertNull($s['a']->fresh()->homeroom_teacher_id);
    }
}