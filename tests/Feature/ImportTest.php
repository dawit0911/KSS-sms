<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Services\StudentImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ImportTest extends TestCase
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

    private function structure(): array
    {
        $year = AcademicYear::create([
            'name' => '2026/2027',
            'start_date' => '2026-09-11',
            'end_date' => '2027-07-10',
            'is_current' => true,
        ]);
        $class = SchoolClass::create(['name' => 'Grade 9', 'sort_order' => 9]);
        $a = Section::create(['school_class_id' => $class->id, 'name' => 'A']);
        $b = Section::create(['school_class_id' => $class->id, 'name' => 'B']);

        return compact('year', 'class', 'a', 'b');
    }

    private function row(array $override = []): array
    {
        return array_merge([
            'admission_number' => 'S-001',
            'first_name' => 'Abel',
            'middle_name' => 'Tesfaye',
            'last_name' => 'Bekele',
            'gender' => 'male',
            'date_of_birth' => '2014-03-28',
            'calendar' => 'gregorian',
            'nationality' => null,
            'address' => null,
            'admission_date' => '2026-09-15',
            'class' => 'Grade 9',
            'section' => 'A',
        ], $override);
    }

    private function file(array $rows, ?array $header = null): UploadedFile
    {
        $header ??= StudentImportService::HEADER;
        $data = [$header];

        foreach ($rows as $row) {
            $data[] = array_map(fn ($column) => $row[$column] ?? null, $header);
        }

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getActiveSheet()->fromArray($data, null, 'A1');

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.Str::uuid().'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $content = file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent('students.xlsx', $content);
    }

    private function upload(User $user, array $rows, array $s, string $calendar = 'gregorian', ?array $header = null)
    {
        return $this->actingAs($user)->post('/imports/students', [
            'file' => $this->file($rows, $header),
            'year' => $s['year']->uuid,
            'calendar' => $calendar,
        ]);
    }

    private function dobOf(string $admission): ?string
    {
        return ImportRow::all()
            ->first(fn ($row) => ($row->data['admission_number'] ?? null) === $admission)
            ->data['date_of_birth'];
    }

    public function test_only_import_staff_can_open_the_import_pages(): void
    {
        $this->structure();

        foreach (['teacher' => 't1', 'academic-head' => 'h1', 'parent' => 'p1'] as $role => $username) {
            $user = $this->userWithRole($role, $username);

            $this->actingAs($user)->get('/imports/students')->assertForbidden();
            $this->actingAs($user)->get('/imports/students/template')->assertForbidden();
        }

        $this->actingAs($this->userWithRole('registrar', 'reg1'))->get('/imports/students')->assertOk();
        $this->actingAs($this->userWithRole('school-admin', 'admin1'))->get('/imports/students')->assertOk();
    }

    public function test_the_template_is_a_real_excel_file(): void
    {
        $this->structure();
        $registrar = $this->userWithRole('registrar', 'reg1');

        $response = $this->actingAs($registrar)->get('/imports/students/template');

        $response->assertOk();
        $this->assertStringStartsWith('PK', $response->streamedContent());
    }

    public function test_a_clean_file_is_previewed_then_imported(): void
    {
        $s = $this->structure();
        $registrar = $this->userWithRole('registrar', 'reg1');

        $response = $this->upload($registrar, [
            $this->row(),
            $this->row(['admission_number' => 'S-002', 'first_name' => 'Sara', 'gender' => 'F', 'section' => 'B']),
            $this->row(['admission_number' => 1223, 'first_name' => 'Lemma', 'section' => 'a']),
        ], $s);

        $batch = ImportBatch::first();

        $response->assertRedirect("/imports/{$batch->uuid}");
        $this->assertSame('analysed', $batch->status);
        $this->assertSame(3, $batch->valid_rows);
        $this->assertSame(0, $batch->error_rows);
        $this->assertSame(0, Student::count());

        $this->actingAs($registrar)->get("/imports/{$batch->uuid}")
            ->assertOk()
            ->assertSee('Ready to import');

        $this->actingAs($registrar)->post("/imports/{$batch->uuid}/confirm")->assertSessionHasNoErrors();

        $this->assertSame(3, Student::count());
        $this->assertSame(3, StudentEnrollment::where('academic_year_id', $s['year']->id)->where('status', 'active')->count());

        $abel = Student::where('admission_number', 'S-001')->first();

        $this->assertSame(36, strlen($abel->uuid));
        $this->assertSame(1, $abel->row_version);
        $this->assertSame($registrar->id, $abel->created_by);
        $this->assertSame('2014-03-28', $abel->date_of_birth->toDateString());
        $this->assertSame('Ethiopian', $abel->nationality);
        $this->assertSame('female', Student::where('admission_number', 'S-002')->value('gender'));
        $this->assertNotNull(Student::where('admission_number', '1223')->first());

        $this->assertSame('imported', $batch->fresh()->status);
        $this->assertSame(3, $batch->fresh()->imported_rows);
        $this->assertSame(0, ImportRow::whereNotNull('data')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'import.students_completed']);
    }

    public function test_every_kind_of_row_problem_is_reported_and_blocks_the_import(): void
    {
        $s = $this->structure();
        $registrar = $this->userWithRole('registrar', 'reg1');
        Student::create(['admission_number' => 'S-EXIST', 'first_name' => 'Old', 'last_name' => 'Record']);

        $this->upload($registrar, [
            $this->row(),
            $this->row(['first_name' => 'Again']),
            $this->row(['admission_number' => 'S-EXIST']),
            $this->row(['admission_number' => 'S-004', 'class' => 'Grade 99']),
            $this->row(['admission_number' => 'S-005', 'section' => 'Z']),
            $this->row(['admission_number' => 'S-006', 'gender' => 'x']),
            $this->row(['admission_number' => 'S-007', 'date_of_birth' => '2099-01-01']),
            $this->row(['admission_number' => 'S-008', 'first_name' => null]),
            $this->row(['admission_number' => 'S-009', 'date_of_birth' => 'not a date']),
        ], $s);

        $batch = ImportBatch::first();

        $this->assertSame(9, $batch->total_rows);
        $this->assertSame(8, $batch->error_rows);
        $this->assertSame(1, $batch->valid_rows);
        $this->assertSame(8, ImportRow::where('status', 'error')->count());

        $this->actingAs($registrar)->post("/imports/{$batch->uuid}/confirm")->assertSessionHasErrors('batch');

        $this->assertSame(1, Student::count());
        $this->assertSame('analysed', $batch->fresh()->status);
    }

    public function test_a_file_without_a_required_column_is_refused(): void
    {
        $s = $this->structure();
        $registrar = $this->userWithRole('registrar', 'reg1');

        $this->upload(
            $registrar,
            [$this->row()],
            $s,
            'gregorian',
            array_values(array_diff(StudentImportService::HEADER, ['section']))
        )->assertSessionHasErrors('file');

        $this->assertSame(0, ImportBatch::count());
    }

    public function test_the_row_limit_is_enforced(): void
    {
        $s = $this->structure();
        $registrar = $this->userWithRole('registrar', 'reg1');
        config(['kss.import_max_rows' => 2]);

        $this->upload($registrar, [
            $this->row(),
            $this->row(['admission_number' => 'S-002']),
            $this->row(['admission_number' => 'S-003']),
        ], $s)->assertSessionHasErrors('file');

        $this->assertSame(0, ImportBatch::count());
    }

    public function test_ethiopian_and_gregorian_dates_are_converted_per_row(): void
    {
        $s = $this->structure();
        $registrar = $this->userWithRole('registrar', 'reg1');

        $this->upload($registrar, [
            $this->row(['admission_number' => 'E-1', 'date_of_birth' => '2010-05-14', 'calendar' => 'ethiopian', 'admission_date' => null]),
            $this->row(['admission_number' => 'E-2', 'date_of_birth' => '14/05/2010', 'calendar' => null, 'admission_date' => null]),
            $this->row(['admission_number' => 'E-3', 'date_of_birth' => '2010-13-06', 'calendar' => 'ethiopian', 'admission_date' => null]),
            $this->row(['admission_number' => 'E-4', 'date_of_birth' => '2011-13-06', 'calendar' => 'ethiopian', 'admission_date' => null]),
            $this->row(['admission_number' => 'E-5', 'date_of_birth' => '2014-03-28', 'calendar' => 'gregorian', 'admission_date' => null]),
        ], $s, 'ethiopian');

        $this->assertSame('2018-01-22', $this->dobOf('E-1'));
        $this->assertSame('2018-01-22', $this->dobOf('E-2'));
        $this->assertSame('2019-09-11', $this->dobOf('E-4'));
        $this->assertSame('2014-03-28', $this->dobOf('E-5'));

        // 2010 is not an Ethiopian leap year, so Pagume has only 5 days.
        $this->assertSame(1, ImportRow::where('status', 'error')->count());
        $this->assertSame('E-3', ImportRow::where('status', 'error')->first()->data['admission_number']);
    }

    public function test_a_full_section_blocks_extra_rows(): void
    {
        $s = $this->structure();
        $registrar = $this->userWithRole('registrar', 'reg1');
        $s['a']->update(['capacity' => 2]);

        $existing = Student::create(['admission_number' => 'S-OLD', 'first_name' => 'Old', 'last_name' => 'Record']);
        StudentEnrollment::create([
            'student_id' => $existing->id,
            'academic_year_id' => $s['year']->id,
            'school_class_id' => $s['class']->id,
            'section_id' => $s['a']->id,
            'enrollment_date' => '2026-09-15',
        ]);

        $this->upload($registrar, [
            $this->row(),
            $this->row(['admission_number' => 'S-002']),
        ], $s);

        $batch = ImportBatch::first();

        $this->assertSame(1, $batch->valid_rows);
        $this->assertSame(1, $batch->error_rows);
    }

    public function test_formulas_are_refused(): void
    {
        $s = $this->structure();
        $registrar = $this->userWithRole('registrar', 'reg1');

        $this->upload($registrar, [$this->row(['first_name' => '=1+1'])], $s);

        $this->assertSame(1, ImportBatch::first()->error_rows);
        $this->assertStringContainsString('formula', ImportRow::first()->errors[0]);
    }

    public function test_the_same_name_and_birth_date_is_only_a_warning(): void
    {
        $s = $this->structure();
        $registrar = $this->userWithRole('registrar', 'reg1');

        Student::create([
            'admission_number' => 'S-OLD',
            'first_name' => 'Abel',
            'last_name' => 'Bekele',
            'date_of_birth' => '2014-03-28',
        ]);

        $this->upload($registrar, [$this->row(['admission_number' => 'S-NEW'])], $s);

        $batch = ImportBatch::first();

        $this->assertSame(0, $batch->error_rows);
        $this->assertSame(1, $batch->warning_rows);

        $this->actingAs($registrar)->post("/imports/{$batch->uuid}/confirm")->assertSessionHasNoErrors();

        $this->assertSame(2, Student::count());
    }

    public function test_confirming_checks_again_for_new_duplicates(): void
    {
        $s = $this->structure();
        $registrar = $this->userWithRole('registrar', 'reg1');

        $this->upload($registrar, [$this->row()], $s);
        $batch = ImportBatch::first();

        Student::create(['admission_number' => 'S-001', 'first_name' => 'Someone', 'last_name' => 'Else']);

        $this->actingAs($registrar)->post("/imports/{$batch->uuid}/confirm")->assertSessionHasErrors('batch');

        $this->assertSame(1, Student::count());
        $this->assertSame('analysed', $batch->fresh()->status);
    }

    public function test_a_discarded_preview_is_emptied_and_cannot_be_imported(): void
    {
        $s = $this->structure();
        $registrar = $this->userWithRole('registrar', 'reg1');

        $this->upload($registrar, [$this->row()], $s);
        $batch = ImportBatch::first();

        $this->actingAs($registrar)->post("/imports/{$batch->uuid}/discard")->assertRedirect();

        $this->assertSame('discarded', $batch->fresh()->status);
        $this->assertSame(0, ImportRow::count());

        $this->actingAs($registrar)->post("/imports/{$batch->uuid}/confirm")->assertSessionHasErrors('batch');
        $this->assertSame(0, Student::count());
    }

    public function test_an_old_preview_cannot_be_confirmed(): void
    {
        $s = $this->structure();
        $registrar = $this->userWithRole('registrar', 'reg1');

        $this->upload($registrar, [$this->row()], $s);
        $batch = ImportBatch::first();

        $this->travel(2)->days();

        $this->actingAs($registrar)->post("/imports/{$batch->uuid}/confirm")->assertSessionHasErrors('batch');

        $this->travelBack();

        $this->assertSame(0, Student::count());
    }

    public function test_old_unconfirmed_previews_are_pruned(): void
    {
        $s = $this->structure();

        $batch = ImportBatch::create([
            'type' => 'students',
            'file_name' => 'old.xlsx',
            'file_hash' => str_repeat('a', 64),
            'academic_year_id' => $s['year']->id,
        ]);
        ImportRow::create(['import_batch_id' => $batch->id, 'row_number' => 2, 'data' => ['first_name' => 'X']]);
        $batch->forceFill(['created_at' => now()->subDays(8)])->save();

        $this->artisan('kss:prune-imports')->assertSuccessful();

        $this->assertSame('discarded', $batch->fresh()->status);
        $this->assertSame(0, ImportRow::count());
    }
}