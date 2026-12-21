<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AcademicCalendarTest extends TestCase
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

    private function year(
        string $name = '2026/2027',
        string $start = '2026-09-11',
        string $end = '2027-07-10',
        bool $current = false,
    ): AcademicYear {
        return AcademicYear::create([
            'name' => $name,
            'start_date' => $start,
            'end_date' => $end,
            'is_current' => $current,
        ]);
    }

    private function term(
        AcademicYear $year,
        string $name,
        string $start,
        string $end,
        bool $current = false,
    ): AcademicTerm {
        return AcademicTerm::create([
            'academic_year_id' => $year->id,
            'name' => $name,
            'start_date' => $start,
            'end_date' => $end,
            'is_current' => $current,
        ]);
    }

    public function test_a_teacher_can_view_but_not_change_the_calendar(): void
    {
        $teacher = $this->userWithRole('teacher', 'teach1');
        $year = $this->year();

        $this->actingAs($teacher)->get('/academic/years')->assertOk()->assertSee('2026/2027');

        $this->actingAs($teacher)->post('/academic/years', [
            'name' => '2027/2028',
            'start_date' => '2027-09-11',
            'end_date' => '2028-07-10',
        ])->assertForbidden();

        $this->actingAs($teacher)->post("/academic/years/{$year->uuid}/current")->assertForbidden();
    }

    public function test_a_parent_cannot_open_the_calendar(): void
    {
        $parent = $this->userWithRole('parent', 'par1');

        $this->actingAs($parent)->get('/academic/years')->assertForbidden();
    }

    public function test_school_admin_creates_a_year_and_it_is_audited(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');

        $this->actingAs($admin)->post('/academic/years', [
            'name' => '2026/2027',
            'start_date' => '2026-09-11',
            'end_date' => '2027-07-10',
        ])->assertRedirect();

        $year = AcademicYear::where('name', '2026/2027')->first();

        $this->assertNotNull($year);
        $this->assertFalse($year->is_current);
        $this->assertDatabaseHas('audit_logs', ['action' => 'academic_year.created']);
    }

    public function test_the_last_day_must_be_after_the_first_day(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');

        $this->actingAs($admin)->post('/academic/years', [
            'name' => '2026/2027',
            'start_date' => '2027-07-10',
            'end_date' => '2026-09-11',
        ])->assertSessionHasErrors('end_date');
    }

    public function test_overlapping_years_are_rejected(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $this->year();

        $this->actingAs($admin)->post('/academic/years', [
            'name' => '2027/2028',
            'start_date' => '2027-06-01',
            'end_date' => '2028-07-10',
        ])->assertSessionHasErrors('start_date');

        $this->assertSame(1, AcademicYear::count());
    }

    public function test_the_year_page_shows_ethiopian_dates(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $year = $this->year();

        $this->actingAs($admin)->get("/academic/years/{$year->uuid}")
            ->assertOk()
            ->assertSee('2019 E.C.')
            ->assertSee('11 Sep 2026 (1 Meskerem 2019 E.C.)')
            ->assertSee('10 Jul 2027 (3 Hamle 2019 E.C.)');
    }

    public function test_semesters_must_fit_the_year_and_not_overlap(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $year = $this->year();
        $url = "/academic/years/{$year->uuid}/terms";

        $this->actingAs($admin)->post($url, [
            'name' => 'Semester 1',
            'start_date' => '2026-09-11',
            'end_date' => '2027-01-31',
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, $year->terms()->count());

        $this->actingAs($admin)->post($url, [
            'name' => 'Semester 2',
            'start_date' => '2027-01-15',
            'end_date' => '2027-07-10',
        ])->assertSessionHasErrors('start_date');

        $this->actingAs($admin)->post($url, [
            'name' => 'Semester 2',
            'start_date' => '2026-08-01',
            'end_date' => '2027-07-10',
        ])->assertSessionHasErrors('start_date');

        $this->actingAs($admin)->post($url, [
            'name' => 'Semester 2',
            'start_date' => '2027-02-08',
            'end_date' => '2027-07-10',
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, $year->terms()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'academic_term.created']);
    }

    public function test_only_the_two_semester_names_are_allowed_and_each_only_once(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $year = $this->year();
        $url = "/academic/years/{$year->uuid}/terms";

        $this->actingAs($admin)->post($url, [
            'name' => 'Quarter 1',
            'start_date' => '2026-09-11',
            'end_date' => '2026-12-01',
        ])->assertSessionHasErrors('name');

        $this->term($year, 'Semester 1', '2026-09-11', '2027-01-31');

        $this->actingAs($admin)->post($url, [
            'name' => 'Semester 1',
            'start_date' => '2027-02-08',
            'end_date' => '2027-07-10',
        ])->assertSessionHasErrors('name');
    }

    public function test_making_a_year_current_clears_the_previous_year_and_semester(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $old = $this->year('2026/2027', '2026-09-11', '2027-07-10', true);
        $oldTerm = $this->term($old, 'Semester 1', '2026-09-11', '2027-01-31', true);
        $new = $this->year('2027/2028', '2027-09-11', '2028-07-10');

        $this->actingAs($admin)->post("/academic/years/{$new->uuid}/current")->assertRedirect();

        $this->assertFalse($old->fresh()->is_current);
        $this->assertTrue($new->fresh()->is_current);
        $this->assertFalse($oldTerm->fresh()->is_current);
        $this->assertDatabaseHas('audit_logs', ['action' => 'academic_year.made_current']);
    }

    public function test_the_current_year_cannot_be_deactivated(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $year = $this->year('2026/2027', '2026-09-11', '2027-07-10', true);

        $this->actingAs($admin)->post("/academic/years/{$year->uuid}/toggle")
            ->assertSessionHasErrors('year');

        $this->assertTrue($year->fresh()->is_active);
    }

    public function test_a_year_that_is_not_current_can_be_deactivated_and_reactivated(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $year = $this->year();

        $this->actingAs($admin)->post("/academic/years/{$year->uuid}/toggle");
        $this->assertFalse($year->fresh()->is_active);

        $this->actingAs($admin)->post("/academic/years/{$year->uuid}/toggle");
        $this->assertTrue($year->fresh()->is_active);
    }

    public function test_a_semester_can_only_be_current_inside_the_current_year(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $year = $this->year();
        $first = $this->term($year, 'Semester 1', '2026-09-11', '2027-01-31');
        $second = $this->term($year, 'Semester 2', '2027-02-08', '2027-07-10');

        $this->actingAs($admin)->post("/academic/terms/{$first->uuid}/current")
            ->assertSessionHasErrors('term');

        $this->actingAs($admin)->post("/academic/years/{$year->uuid}/current");
        $this->actingAs($admin)->post("/academic/terms/{$first->uuid}/current")
            ->assertSessionHasNoErrors();
        $this->assertTrue($first->fresh()->is_current);

        $this->actingAs($admin)->post("/academic/terms/{$second->uuid}/current");
        $this->assertFalse($first->fresh()->is_current);
        $this->assertTrue($second->fresh()->is_current);
    }

    public function test_registrar_cannot_manage_but_academic_head_can(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');
        $head = $this->userWithRole('academic-head', 'head1');

        $payload = [
            'name' => '2026/2027',
            'start_date' => '2026-09-11',
            'end_date' => '2027-07-10',
        ];

        $this->actingAs($registrar)->post('/academic/years', $payload)->assertForbidden();
        $this->actingAs($head)->post('/academic/years', $payload)->assertRedirect();
    }
}