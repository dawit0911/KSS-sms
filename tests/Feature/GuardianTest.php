<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuardianTest extends TestCase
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

    private function makeGuardian(string $phone = '0911223344', string $first = 'Hanna', array $extra = []): Guardian
    {
        return Guardian::create(array_merge([
            'first_name' => $first,
            'last_name' => 'Bekele',
            'phone' => $phone,
        ], $extra))->fresh();
    }

    private function makeStudent(string $number = 'S-001', string $first = 'Abel'): Student
    {
        return Student::create([
            'admission_number' => $number,
            'first_name' => $first,
            'last_name' => 'Tesfaye',
        ])->fresh();
    }

    private function link(Guardian $guardian, Student $student, string $status = 'pending'): void
    {
        $student->guardians()->attach($guardian->id, ['relationship' => 'Mother', 'status' => $status]);
    }

    private function linkStatus(Guardian $guardian, Student $student): ?string
    {
        return $student->fresh()->guardians()->where('parents.id', $guardian->id)->first()?->pivot->status;
    }

    public function test_only_registrar_and_admins_can_open_the_guardian_list(): void
    {
        $this->actingAs($this->userWithRole('teacher', 'teach1'))->get('/guardians')->assertForbidden();
        $this->actingAs($this->userWithRole('academic-head', 'head1'))->get('/guardians')->assertForbidden();
        $this->actingAs($this->userWithRole('parent', 'par1'))->get('/guardians')->assertForbidden();
        $this->actingAs($this->userWithRole('registrar', 'reg1'))->get('/guardians')->assertOk();
        $this->actingAs($this->userWithRole('school-admin', 'admin1'))->get('/guardians')->assertOk();
    }

    public function test_phone_numbers_are_stored_in_one_format_and_duplicates_need_confirmation(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');

        $this->actingAs($registrar)->post('/guardians', [
            'first_name' => 'Hanna',
            'last_name' => 'Bekele',
            'phone' => '+251 911 22 33 44',
        ])->assertRedirect();

        $this->assertSame('0911223344', Guardian::first()->phone);
        $this->assertDatabaseHas('audit_logs', ['action' => 'guardian.created']);

        $other = ['first_name' => 'Other', 'last_name' => 'Person', 'phone' => '0911-223-344'];

        $this->actingAs($registrar)->post('/guardians', $other)->assertSessionHasErrors('duplicate');
        $this->assertSame(1, Guardian::count());

        $this->actingAs($registrar)->post('/guardians', $other + ['confirm_new' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, Guardian::count());
    }

    public function test_a_phone_number_is_required(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');

        $this->actingAs($registrar)->post('/guardians', ['first_name' => 'Hanna', 'last_name' => 'Bekele'])
            ->assertSessionHasErrors('phone');
    }

    public function test_adding_a_new_guardian_from_the_student_page_and_one_primary_contact(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');
        $student = $this->makeStudent();
        $url = "/students/{$student->uuid}/guardians/new";

        $this->actingAs($registrar)->post($url, [
            'first_name' => 'Hanna',
            'last_name' => 'Bekele',
            'phone' => '+251911223344',
            'relationship' => 'Mother',
            'is_primary_contact' => '1',
            'can_receive_notifications' => '1',
        ])->assertSessionHasNoErrors();

        $pivot = $student->fresh()->guardians->first()->pivot;

        $this->assertSame('pending', $pivot->status);
        $this->assertSame('Mother', $pivot->relationship);
        $this->assertTrue($pivot->is_primary_contact);
        $this->assertSame(36, strlen($pivot->uuid));
        $this->assertDatabaseHas('audit_logs', ['action' => 'guardian_link.created']);

        $this->actingAs($registrar)->post($url, [
            'first_name' => 'Bekele',
            'last_name' => 'Alemu',
            'phone' => '0922334455',
            'relationship' => 'Father',
            'is_primary_contact' => '1',
        ])->assertSessionHasNoErrors();

        $guardians = $student->fresh()->guardians;

        $this->assertSame(2, $guardians->count());
        $this->assertSame(1, $guardians->filter(fn ($g) => $g->pivot->is_primary_contact)->count());
        $this->assertSame('Bekele', $guardians->first(fn ($g) => $g->pivot->is_primary_contact)->first_name);
    }

    public function test_a_sibling_can_be_linked_to_an_existing_guardian_by_phone(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');
        $guardian = $this->makeGuardian('0911223344');
        $first = $this->makeStudent('S-001', 'Abel');
        $second = $this->makeStudent('S-002', 'Sara');
        $this->link($guardian, $first);

        $this->actingAs($registrar)->post("/students/{$second->uuid}/guardians/existing", [
            'phone' => '+251 911 22 33 44',
            'relationship' => 'Mother',
            'can_receive_notifications' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, $guardian->students()->count());

        $this->actingAs($registrar)->post("/students/{$second->uuid}/guardians/existing", [
            'phone' => '0999999999',
            'relationship' => 'Mother',
        ])->assertSessionHasErrors('phone');
    }

    public function test_two_guardians_with_the_same_phone_cannot_be_linked_by_phone(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');
        $this->makeGuardian('0911223344', 'Hanna');
        $this->makeGuardian('0911223344', 'Lemlem');
        $student = $this->makeStudent();

        $this->actingAs($registrar)->post("/students/{$student->uuid}/guardians/existing", [
            'phone' => '0911223344',
            'relationship' => 'Mother',
        ])->assertSessionHasErrors('phone');

        $this->assertSame(0, $student->guardians()->count());
    }

    public function test_the_same_guardian_cannot_be_linked_twice(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');
        $guardian = $this->makeGuardian('0911223344');
        $student = $this->makeStudent();
        $this->link($guardian, $student);

        $this->actingAs($registrar)->post("/students/{$student->uuid}/guardians/existing", [
            'phone' => '0911223344',
            'relationship' => 'Mother',
        ])->assertSessionHasErrors('link');
    }

    public function test_an_inactive_guardian_cannot_be_linked(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');
        $guardian = $this->makeGuardian('0911223344');
        $guardian->update(['is_active' => false]);
        $this->makeStudent();

        $this->actingAs($registrar)->post("/guardians/{$guardian->uuid}/students", [
            'admission_number' => 'S-001',
            'relationship' => 'Mother',
        ])->assertSessionHasErrors('guardian');
    }

    public function test_a_student_can_be_linked_from_the_guardian_page(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');
        $guardian = $this->makeGuardian('0911223344');
        $student = $this->makeStudent();

        $this->actingAs($registrar)->post("/guardians/{$guardian->uuid}/students", [
            'admission_number' => 'S-001',
            'relationship' => 'Father',
        ])->assertSessionHasNoErrors();

        $this->assertSame('pending', $this->linkStatus($guardian, $student));

        $this->actingAs($registrar)->post("/guardians/{$guardian->uuid}/students", [
            'admission_number' => 'NOPE',
            'relationship' => 'Father',
        ])->assertSessionHasErrors('admission_number');
    }

    public function test_verifying_a_link_needs_the_identity_check_and_the_right_role(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');
        $guardian = $this->makeGuardian('0911223344');
        $student = $this->makeStudent();
        $this->link($guardian, $student);
        $url = "/students/{$student->uuid}/guardians/{$guardian->uuid}/verify";

        $this->actingAs($registrar)->post($url)->assertSessionHasErrors('identity_checked');
        $this->assertSame('pending', $this->linkStatus($guardian, $student));

        $this->actingAs($registrar)->post($url, ['identity_checked' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('verified', $this->linkStatus($guardian, $student));

        $pivot = $student->fresh()->guardians->first()->pivot;

        $this->assertSame($registrar->id, $pivot->verified_by);
        $this->assertNotNull($pivot->verified_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'guardian_link.verified']);

        $this->actingAs($this->userWithRole('academic-head', 'head1'))->post($url, ['identity_checked' => '1'])
            ->assertForbidden();
        $this->actingAs($this->userWithRole('teacher', 'teach1'))->post($url, ['identity_checked' => '1'])
            ->assertForbidden();
    }

    public function test_revoking_and_relinking_starts_unverified_again(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');
        $guardian = $this->makeGuardian('0911223344');
        $student = $this->makeStudent();
        $this->link($guardian, $student, 'verified');

        $this->actingAs($registrar)->post("/students/{$student->uuid}/guardians/{$guardian->uuid}/revoke");
        $this->assertSame('revoked', $this->linkStatus($guardian, $student));
        $this->assertDatabaseHas('audit_logs', ['action' => 'guardian_link.revoked']);

        $this->actingAs($registrar)->post("/students/{$student->uuid}/guardians/existing", [
            'phone' => '0911223344',
            'relationship' => 'Mother',
        ])->assertSessionHasNoErrors();

        $this->assertSame('pending', $this->linkStatus($guardian, $student));
        $this->assertNull($student->fresh()->guardians->first()->pivot->verified_by);
    }

    public function test_only_verified_links_count_as_verified_students(): void
    {
        $guardian = $this->makeGuardian('0911223344');
        $this->link($guardian, $this->makeStudent('S-001', 'Abel'), 'verified');
        $this->link($guardian, $this->makeStudent('S-002', 'Sara'), 'pending');

        $this->assertSame(2, $guardian->students()->count());
        $this->assertSame(1, $guardian->verifiedStudents()->count());
    }

    public function test_editing_a_link_updates_relationship_and_flags(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');
        $guardian = $this->makeGuardian('0911223344');
        $student = $this->makeStudent();
        $this->link($guardian, $student);

        $this->actingAs($registrar)->put("/students/{$student->uuid}/guardians/{$guardian->uuid}", [
            'relationship' => 'Guardian',
            'is_primary_contact' => '1',
        ])->assertSessionHasNoErrors();

        $pivot = $student->fresh()->guardians->first()->pivot;

        $this->assertSame('Guardian', $pivot->relationship);
        $this->assertTrue($pivot->is_primary_contact);
        $this->assertFalse($pivot->can_receive_notifications);
    }

    public function test_registrar_creates_a_parent_account_using_the_phone_number(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');
        $guardian = $this->makeGuardian('0911223344');

        $this->actingAs($registrar)->post("/guardians/{$guardian->uuid}/account")
            ->assertSessionHas('activation_code');

        $user = User::where('username', '0911223344')->first();

        $this->assertSame('pending', $user->status);
        $this->assertTrue($user->hasRole('parent'));
        $this->assertSame($user->id, $guardian->fresh()->user_id);

        $this->actingAs($registrar)->post("/guardians/{$guardian->uuid}/account", ['username' => 'other.name'])
            ->assertSessionHasErrors('account');
    }

    public function test_a_taken_username_or_a_missing_permission_blocks_account_creation(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');
        $head = $this->userWithRole('academic-head', 'head1');
        $guardian = $this->makeGuardian('0911223344');
        User::factory()->create(['username' => '0911223344']);

        $this->actingAs($registrar)->post("/guardians/{$guardian->uuid}/account")
            ->assertSessionHasErrors('username');

        $this->actingAs($head)->post("/guardians/{$guardian->uuid}/account")->assertForbidden();
    }

    public function test_an_existing_teacher_account_can_be_linked_by_a_school_admin_only(): void
    {
        $admin = $this->userWithRole('school-admin', 'admin1');
        $registrar = $this->userWithRole('registrar', 'reg1');
        $teacherUser = $this->userWithRole('teacher', 't.parent');
        $otherTeacher = $this->userWithRole('teacher', 't.two');
        $guardian = $this->makeGuardian('0911223344');
        $other = $this->makeGuardian('0922334455', 'Lemlem');

        $this->actingAs($registrar)->post("/guardians/{$other->uuid}/link-account", ['username' => 't.two'])
            ->assertSessionHasErrors('username');

        $this->actingAs($admin)->post("/guardians/{$guardian->uuid}/link-account", ['username' => 't.parent'])
            ->assertSessionHasNoErrors();

        $fresh = $teacherUser->fresh();

        $this->assertTrue($fresh->hasRole('teacher'));
        $this->assertTrue($fresh->hasRole('parent'));
        $this->assertSame($fresh->id, $guardian->fresh()->user_id);
        $this->assertFalse($otherTeacher->fresh()->hasRole('parent'));
    }

    public function test_deactivating_a_guardian_ends_parent_access(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');
        $guardian = $this->makeGuardian('0911223344');
        $user = $this->userWithRole('parent', 'par.user');
        $guardian->update(['user_id' => $user->id]);

        $this->actingAs($registrar)->post("/guardians/{$guardian->uuid}/toggle");

        $this->assertFalse($guardian->fresh()->is_active);
        $this->assertSame('suspended', $user->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'guardian.deactivated']);
    }

    public function test_deactivating_keeps_an_account_that_has_another_role(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');
        $guardian = $this->makeGuardian('0911223344');
        $user = $this->userWithRole('parent', 'par.user');
        $user->roles()->attach(Role::where('slug', 'teacher')->value('id'));
        $guardian->update(['user_id' => $user->id]);

        $this->actingAs($registrar)->post("/guardians/{$guardian->uuid}/toggle");

        $fresh = $user->fresh();

        $this->assertSame('active', $fresh->status);
        $this->assertTrue($fresh->hasRole('teacher'));
        $this->assertFalse($fresh->hasRole('parent'));
    }

    public function test_search_finds_guardians_by_name_or_phone(): void
    {
        $registrar = $this->userWithRole('registrar', 'reg1');
        $this->makeGuardian('0911223344', 'Hanna');
        $this->makeGuardian('0922334455', 'Lemlem');

        $this->actingAs($registrar)->get('/guardians?q=Hanna')
            ->assertOk()->assertSee('Hanna')->assertDontSee('Lemlem');

        $this->actingAs($registrar)->get('/guardians?q=%2B251922334455')
            ->assertOk()->assertSee('Lemlem')->assertDontSee('Hanna');
    }
}