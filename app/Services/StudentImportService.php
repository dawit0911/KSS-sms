<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Support\EthiopianDate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use Throwable;

class StudentImportService
{
    public const HEADER = [
        'admission_number', 'first_name', 'middle_name', 'last_name', 'gender',
        'date_of_birth', 'calendar', 'nationality', 'address', 'admission_date',
        'class', 'section',
    ];

    public const REQUIRED = ['admission_number', 'first_name', 'last_name', 'class', 'section'];

    private const ALIASES = [
        'admission_number' => ['admission_number', 'admission_no', 'admission_num', 'admission'],
        'first_name' => ['first_name', 'firstname'],
        'middle_name' => ['middle_name', 'father_name', 'fathers_name'],
        'last_name' => ['last_name', 'lastname', 'grandfather_name', 'grandfathers_name'],
        'gender' => ['gender', 'sex'],
        'date_of_birth' => ['date_of_birth', 'dob', 'birth_date', 'birthdate'],
        'calendar' => ['calendar', 'date_calendar'],
        'nationality' => ['nationality'],
        'address' => ['address'],
        'admission_date' => ['admission_date', 'date_of_admission'],
        'class' => ['class', 'grade'],
        'section' => ['section'],
    ];

    public function __construct(private AuditLogger $audit) {}

    // ---- Template ------------------------------------------------------

    public function buildTemplate(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();

        $students = $spreadsheet->getActiveSheet();
        $students->setTitle('Students');
        $students->fromArray([
            self::HEADER,
            ['S-0001', 'Abel', 'Tesfaye', 'Bekele', 'male', '2014-03-28', 'gregorian', 'Ethiopian',
                'Shashamane', '2026-09-15', 'Grade 9', 'A'],
        ], null, 'A1');

        // Text format keeps codes like 0012 and dates like 2014-03-28 exactly as typed.
        foreach (['A', 'F', 'J'] as $column) {
            $students->getStyle("{$column}2:{$column}2001")
                ->getNumberFormat()
                ->setFormatCode(NumberFormat::FORMAT_TEXT);
        }

        $students->getStyle('A1:L1')->getFont()->setBold(true);

        foreach (range('A', 'L') as $column) {
            $students->getColumnDimension($column)->setAutoSize(true);
        }

        $lists = $spreadsheet->createSheet();
        $lists->setTitle('Classes and sections');
        $lists->fromArray([['class', 'section']], null, 'A1');
        $lists->getStyle('A1:B1')->getFont()->setBold(true);

        $line = 2;

        foreach (SchoolClass::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get() as $class) {
            foreach ($class->sections()->where('is_active', true)->orderBy('name')->get() as $section) {
                $lists->fromArray([[$class->name, $section->name]], null, "A{$line}");
                $line++;
            }
        }

        $lists->getColumnDimension('A')->setAutoSize(true);
        $lists->getColumnDimension('B')->setAutoSize(true);

        $help = $spreadsheet->createSheet();
        $help->setTitle('Instructions');
        $help->fromArray(array_map(fn ($text) => [$text], [
            'Fill in the Students sheet, one student per row. Keep the headings in row 1.',
            'Required columns: admission_number, first_name, last_name, class, section.',
            'class and section must match the Classes and sections sheet exactly.',
            'gender: male or female (M or F also works). Leave empty if unknown.',
            'Dates: write them as text like 2014-03-28 (year-month-day) or 28/03/2014 (day/month/year).',
            'calendar: gregorian or ethiopian. It applies to both date columns of that row.',
            'If the calendar column is empty, the calendar chosen when uploading is used.',
            'Ethiopian example: 2006-07-19 (19 Megabit 2006). Month 13 (Pagume) has 5 or 6 days.',
            'Do not use formulas. Paste values only.',
            'Keep admission_number as text so numbers such as 0012 keep their zeros.',
            'Nothing is imported until you check the preview and press Import.',
        ]), null, 'A1');
        $help->getColumnDimension('A')->setWidth(110);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    // ---- Step 1: read and check the file -------------------------------

    public function analyse(User $actor, UploadedFile $file, AcademicYear $year, string $defaultCalendar): ImportBatch
    {
        if (! $year->is_active) {
            throw ValidationException::withMessages(['year' => 'This academic year is inactive.']);
        }

        $rows = $this->readRows($file);
        $results = $this->validateRows($rows, $year, $defaultCalendar);

        $errorRows = count(array_filter($results, fn ($result) => $result['errors'] !== []));
        $warningRows = count(array_filter($results, fn ($result) => $result['warnings'] !== []));
        $fileName = Str::limit($file->getClientOriginalName(), 200, '');
        $hash = hash_file('sha256', $file->getRealPath());

        return DB::transaction(function () use ($actor, $year, $defaultCalendar, $results, $errorRows, $warningRows, $fileName, $hash) {
            $batch = ImportBatch::create([
                'type' => 'students',
                'file_name' => $fileName,
                'file_hash' => $hash,
                'uploaded_by' => $actor->id,
                'academic_year_id' => $year->id,
                'default_calendar' => $defaultCalendar,
                'total_rows' => count($results),
                'valid_rows' => count($results) - $errorRows,
                'error_rows' => $errorRows,
                'warning_rows' => $warningRows,
            ]);

            $now = now();

            foreach (array_chunk($results, 200) as $chunk) {
                ImportRow::insert(array_map(fn ($result) => [
                    'import_batch_id' => $batch->id,
                    'row_number' => $result['row'],
                    'status' => $result['errors'] === [] ? 'valid' : 'error',
                    'data' => json_encode($result['data'], JSON_UNESCAPED_UNICODE),
                    'errors' => $result['errors'] === [] ? null : json_encode($result['errors'], JSON_UNESCAPED_UNICODE),
                    'warnings' => $result['warnings'] === [] ? null : json_encode($result['warnings'], JSON_UNESCAPED_UNICODE),
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk));
            }

            $this->audit->log('import.students_analysed', $batch, null, [
                'file' => $fileName,
                'rows' => count($results),
                'errors' => $errorRows,
            ]);

            return $batch;
        });
    }

    // ---- Step 2: create the students -----------------------------------

    public function confirm(User $actor, ImportBatch $batch): int
    {
        if ($batch->status !== 'analysed') {
            throw ValidationException::withMessages(['batch' => 'This import was already finished or discarded.']);
        }

        if ($batch->error_rows > 0) {
            throw ValidationException::withMessages([
                'batch' => 'The file still has errors. Fix them and upload it again. Nothing was imported.',
            ]);
        }

        if ($batch->created_at->lt(now()->subDay())) {
            throw ValidationException::withMessages(['batch' => 'This preview is more than a day old. Upload the file again.']);
        }

        $year = $batch->academicYear;

        if (! $year->is_active) {
            throw ValidationException::withMessages(['batch' => 'The academic year is no longer active.']);
        }

        $rows = $batch->rows()->where('status', 'valid')->orderBy('row_number')->get();

        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['batch' => 'There is nothing to import.']);
        }

        $imported = 0;

        DB::transaction(function () use ($actor, $batch, $year, $rows, &$imported) {
            $this->ensureStillFree($rows, $year);

            $now = now();
            $today = $now->toDateString();

            foreach ($rows->chunk(200) as $chunk) {
                $studentRows = [];

                foreach ($chunk as $row) {
                    $d = $row->data;

                    $studentRows[] = [
                        'uuid' => (string) Str::uuid(),
                        'row_version' => 1,
                        'admission_number' => $d['admission_number'],
                        'first_name' => $d['first_name'],
                        'middle_name' => $d['middle_name'],
                        'last_name' => $d['last_name'],
                        'gender' => $d['gender'],
                        'date_of_birth' => $d['date_of_birth'],
                        'nationality' => $d['nationality'],
                        'address' => $d['address'],
                        'admission_date' => $d['admission_date'],
                        'status' => 'active',
                        'created_by' => $actor->id,
                        'updated_by' => $actor->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                Student::insert($studentRows);

                $ids = Student::whereIn(
                    'admission_number',
                    $chunk->map(fn ($row) => $row->data['admission_number'])->all()
                )->pluck('id', 'admission_number');

                $enrollmentRows = [];

                foreach ($chunk as $row) {
                    $d = $row->data;

                    $enrollmentRows[] = [
                        'uuid' => (string) Str::uuid(),
                        'row_version' => 1,
                        'student_id' => $ids[$d['admission_number']],
                        'academic_year_id' => $year->id,
                        'school_class_id' => $d['school_class_id'],
                        'section_id' => $d['section_id'],
                        'enrollment_date' => $d['admission_date'] ?: $today,
                        'status' => 'active',
                        'created_by' => $actor->id,
                        'updated_by' => $actor->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                StudentEnrollment::insert($enrollmentRows);

                foreach ($chunk as $row) {
                    DB::table('import_rows')->where('id', $row->id)->update([
                        'status' => 'imported',
                        'student_id' => $ids[$row->data['admission_number']],
                        'data' => null,
                        'updated_at' => $now,
                    ]);

                    $imported++;
                }
            }

            $batch->update([
                'status' => 'imported',
                'imported_rows' => $imported,
                'imported_at' => $now,
            ]);

            $this->audit->log('import.students_completed', $batch, null, [
                'file' => $batch->file_name,
                'file_hash' => $batch->file_hash,
                'year' => $year->name,
                'students_created' => $imported,
            ]);
        });

        return $imported;
    }

    public function discard(ImportBatch $batch): void
    {
        if ($batch->status !== 'analysed') {
            throw ValidationException::withMessages(['batch' => 'Only an open preview can be discarded.']);
        }

        DB::transaction(function () use ($batch) {
            $batch->rows()->delete();
            $batch->update(['status' => 'discarded']);

            $this->audit->log('import.students_discarded', $batch);
        });
    }

    // ---- Reading -------------------------------------------------------

    /** @return array<int, array{row: int, values: array<string, mixed>}> */
    private function readRows(UploadedFile $file): array
    {
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);

            $spreadsheet = $reader->load($file->getRealPath());
            $sheet = $spreadsheet->getSheetByName('Students') ?? $spreadsheet->getSheet(0);

            // Raw values, formulas are not calculated, dates arrive as numbers.
            $table = $sheet->toArray(null, false, false, false);
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'file' => 'The file could not be read. Save it as a normal .xlsx workbook and try again.',
            ]);
        }

        $header = array_shift($table) ?? [];
        $map = [];

        foreach ($header as $index => $label) {
            $key = Str::of((string) $label)->lower()->trim()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString();

            foreach (self::ALIASES as $canonical => $aliases) {
                if (in_array($key, $aliases, true) && ! isset($map[$canonical])) {
                    $map[$canonical] = $index;
                }
            }
        }

        $missing = array_values(array_diff(self::REQUIRED, array_keys($map)));

        if ($missing !== []) {
            throw ValidationException::withMessages([
                'file' => 'Missing column(s): '.implode(', ', $missing).'. Download the template and keep its headings.',
            ]);
        }

        $rows = [];

        foreach ($table as $i => $cells) {
            $values = [];

            foreach ($map as $canonical => $index) {
                $values[$canonical] = $cells[$index] ?? null;
            }

            if ($this->isEmptyRow($values)) {
                continue;
            }

            $rows[] = ['row' => $i + 2, 'values' => $values];
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'The file has no student rows.']);
        }

        $max = (int) config('kss.import_max_rows');

        if (count($rows) > $max) {
            throw ValidationException::withMessages([
                'file' => 'The file has '.count($rows)." students. The limit is {$max} per file. Split it into smaller files.",
            ]);
        }

        return $rows;
    }

    // ---- Checking ------------------------------------------------------

    private function validateRows(array $rows, AcademicYear $year, string $defaultCalendar): array
    {
        $classIndex = [];

        foreach (SchoolClass::where('is_active', true)
            ->with(['sections' => fn ($query) => $query->where('is_active', true)])
            ->get() as $class) {
            $classIndex[mb_strtolower($class->name)] = $class;

            if ($class->code) {
                $classIndex[mb_strtolower($class->code)] = $class;
            }
        }

        $used = StudentEnrollment::where('academic_year_id', $year->id)
            ->where('status', 'active')
            ->selectRaw('section_id, count(*) as total')
            ->groupBy('section_id')
            ->pluck('total', 'section_id')
            ->all();

        $numbers = [];

        foreach ($rows as $item) {
            $number = $this->text($item['values']['admission_number'] ?? null);

            if ($number !== null) {
                $numbers[] = $number;
            }
        }

        $existing = [];

        foreach (array_chunk($numbers, 500) as $part) {
            foreach (Student::withTrashed()->whereIn('admission_number', $part)->pluck('admission_number') as $found) {
                $existing[mb_strtolower((string) $found)] = true;
            }
        }

        $today = now()->toDateString();
        $limit = now()->addDays(30)->toDateString();
        $seen = [];
        $results = [];

        foreach ($rows as $item) {
            $v = $item['values'];
            $errors = [];
            $warnings = [];

            foreach ($v as $cell) {
                if (is_string($cell) && str_starts_with(ltrim($cell), '=')) {
                    $errors[] = 'A cell contains a formula. Paste values only.';
                    break;
                }
            }

            // Admission number
            $admission = $this->text($v['admission_number'] ?? null);

            if ($admission === null) {
                $errors[] = 'Admission number is required.';
            } elseif (mb_strlen($admission) > 50) {
                $errors[] = 'Admission number is longer than 50 characters.';
            } else {
                $key = mb_strtolower($admission);

                if (isset($existing[$key])) {
                    $errors[] = "Admission number {$admission} already exists.";
                } elseif (isset($seen[$key])) {
                    $errors[] = "Admission number {$admission} is repeated (first seen in row {$seen[$key]}).";
                } else {
                    $seen[$key] = $item['row'];
                }
            }

            // Names
            $first = $this->text($v['first_name'] ?? null);
            $middle = $this->text($v['middle_name'] ?? null);
            $last = $this->text($v['last_name'] ?? null);

            if ($first === null) {
                $errors[] = 'First name is required.';
            }

            if ($last === null) {
                $errors[] = 'Last name is required.';
            }

            foreach (['First name' => $first, 'Middle name' => $middle, 'Last name' => $last] as $label => $name) {
                if ($name !== null && mb_strlen($name) > 100) {
                    $errors[] = "{$label} is longer than 100 characters.";
                }
            }

            // Gender
            $gender = null;
            $genderText = $this->text($v['gender'] ?? null);

            if ($genderText !== null) {
                $g = mb_strtolower($genderText);
                $gender = in_array($g, ['m', 'male'], true) ? 'male' : (in_array($g, ['f', 'female'], true) ? 'female' : null);

                if ($gender === null) {
                    $errors[] = "Gender '{$genderText}' must be male or female.";
                }
            }

            // Calendar and dates
            $calendar = $defaultCalendar;
            $calendarText = $this->text($v['calendar'] ?? null);

            if ($calendarText !== null) {
                $c = mb_strtolower($calendarText);

                if (in_array($c, ['g', 'gc', 'gregorian', 'ad'], true)) {
                    $calendar = 'gregorian';
                } elseif (in_array($c, ['e', 'ec', 'eth', 'ethiopian'], true)) {
                    $calendar = 'ethiopian';
                } else {
                    $errors[] = "Calendar '{$calendarText}' must be gregorian or ethiopian.";
                }
            }

            $dob = $this->date($v['date_of_birth'] ?? null, $calendar, 'Date of birth', $errors);

            if ($dob !== null && ($dob < '1940-01-01' || $dob >= $today)) {
                $errors[] = "Date of birth {$dob} is not plausible.";
            }

            $admissionDate = $this->date($v['admission_date'] ?? null, $calendar, 'Admission date', $errors);

            if ($admissionDate !== null && ($admissionDate < '1990-01-01' || $admissionDate > $limit)) {
                $errors[] = "Admission date {$admissionDate} is not plausible.";
            }

            // Other text fields
            $nationality = $this->text($v['nationality'] ?? null);
            $address = $this->text($v['address'] ?? null);

            if ($nationality !== null && mb_strlen($nationality) > 100) {
                $errors[] = 'Nationality is longer than 100 characters.';
            }

            if ($address !== null && mb_strlen($address) > 500) {
                $errors[] = 'Address is longer than 500 characters.';
            }

            // Class and section
            $class = null;
            $section = null;
            $classText = $this->text($v['class'] ?? null);
            $sectionText = $this->text($v['section'] ?? null);

            if ($classText === null) {
                $errors[] = 'Class is required.';
            } else {
                $class = $classIndex[mb_strtolower($classText)]
                    ?? (ctype_digit($classText) ? ($classIndex['grade '.$classText] ?? null) : null);

                if (! $class) {
                    $errors[] = "Class '{$classText}' was not found or is inactive.";
                }
            }

            if ($sectionText === null) {
                $errors[] = 'Section is required.';
            } elseif ($class) {
                $section = $class->sections->first(
                    fn ($candidate) => mb_strtolower($candidate->name) === mb_strtolower($sectionText)
                );

                if (! $section) {
                    $errors[] = "Section '{$sectionText}' was not found in {$class->name}.";
                }
            }

            if ($section && $section->capacity !== null && ($used[$section->id] ?? 0) >= $section->capacity) {
                $errors[] = "Section {$class->name} {$section->name} is full ({$section->capacity} students).";
            }

            if ($errors === [] && $section) {
                $used[$section->id] = ($used[$section->id] ?? 0) + 1;
            }

            $results[] = [
                'row' => $item['row'],
                'errors' => $errors,
                'warnings' => $warnings,
                'data' => [
                    'admission_number' => $admission,
                    'first_name' => $first,
                    'middle_name' => $middle,
                    'last_name' => $last,
                    'gender' => $gender,
                    'date_of_birth' => $dob,
                    'nationality' => $nationality ?? 'Ethiopian',
                    'address' => $address,
                    'admission_date' => $admissionDate,
                    'school_class_id' => $class?->id,
                    'section_id' => $section?->id,
                    'class' => $class?->name,
                    'section' => $section?->name,
                    'calendar' => $calendar,
                ],
            ];
        }

        return $this->addDuplicatePersonWarnings($results);
    }

    /** Same name and birth date as an existing student or another row is only a warning. */
    private function addDuplicatePersonWarnings(array $results): array
    {
        $dobs = collect($results)->pluck('data.date_of_birth')->filter()->unique()->values()->all();

        if ($dobs === []) {
            return $results;
        }

        $people = [];

        foreach (array_chunk($dobs, 500) as $part) {
            $students = Student::whereIn('date_of_birth', $part)
                ->get(['admission_number', 'first_name', 'last_name', 'date_of_birth']);

            foreach ($students as $student) {
                $people[mb_strtolower($student->first_name.'|'.$student->last_name.'|'.$student->date_of_birth->toDateString())]
                    = $student->admission_number;
            }
        }

        $inFile = [];

        foreach ($results as $i => $result) {
            $d = $result['data'];

            if (empty($d['date_of_birth']) || empty($d['first_name']) || empty($d['last_name'])) {
                continue;
            }

            $key = mb_strtolower($d['first_name'].'|'.$d['last_name'].'|'.$d['date_of_birth']);

            if (isset($people[$key])) {
                $results[$i]['warnings'][] = "Same name and birth date as existing student {$people[$key]}.";
            }

            if (isset($inFile[$key])) {
                $results[$i]['warnings'][] = "Same name and birth date as row {$inFile[$key]} in this file.";
            } else {
                $inFile[$key] = $result['row'];
            }
        }

        return $results;
    }

    /** Right before creating anything: has the situation changed since the preview? */
    private function ensureStillFree($rows, AcademicYear $year): void
    {
        $numbers = $rows->map(fn ($row) => $row->data['admission_number'])->all();

        foreach (array_chunk($numbers, 500) as $part) {
            if (Student::withTrashed()->whereIn('admission_number', $part)->exists()) {
                throw ValidationException::withMessages([
                    'batch' => 'Some admission numbers were added after the preview was made. Upload the file again.',
                ]);
            }
        }

        $wanted = $rows->groupBy(fn ($row) => $row->data['section_id'])->map->count();
        $sectionIds = $wanted->keys()->all();

        $sections = Section::with('schoolClass')->whereIn('id', $sectionIds)->get()->keyBy('id');

        $current = StudentEnrollment::where('academic_year_id', $year->id)
            ->where('status', 'active')
            ->whereIn('section_id', $sectionIds)
            ->selectRaw('section_id, count(*) as total')
            ->groupBy('section_id')
            ->pluck('total', 'section_id');

        foreach ($wanted as $sectionId => $count) {
            $section = $sections->get($sectionId);

            if (! $section || ! $section->is_active || ! $section->schoolClass->is_active) {
                throw ValidationException::withMessages([
                    'batch' => 'A class or section in the file is no longer active. Upload the file again.',
                ]);
            }

            if ($section->capacity !== null && ($current[$sectionId] ?? 0) + $count > $section->capacity) {
                throw ValidationException::withMessages([
                    'batch' => "{$section->schoolClass->name} section {$section->name} does not have room for {$count} more students.",
                ]);
            }
        }
    }

    // ---- Small helpers -------------------------------------------------

    private function text(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function isEmptyRow(array $values): bool
    {
        foreach ($values as $value) {
            if ($value !== null && trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    private function date(mixed $value, string $calendar, string $label, array &$errors): ?string
    {
        try {
            return $this->parseDate($value, $calendar);
        } catch (InvalidArgumentException $e) {
            $errors[] = "{$label}: ".$e->getMessage();

            return null;
        }
    }

    /** Returns the date as Y-m-d in the Gregorian calendar. */
    private function parseDate(mixed $value, string $calendar): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            // A real Excel date cell: keep the year, month and day exactly as shown.
            try {
                $date = ExcelDate::excelToDateTimeObject($value);
            } catch (Throwable) {
                throw new InvalidArgumentException('not a valid date.');
            }

            [$year, $month, $day] = [(int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j')];
        } else {
            $text = trim((string) $value);

            if (preg_match('/^(\d{4})[\/\-.](\d{1,2})[\/\-.](\d{1,2})$/', $text, $m)) {
                [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            } elseif (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})$/', $text, $m)) {
                [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            } else {
                throw new InvalidArgumentException("'{$text}' must look like 2014-03-28 or 28/03/2014.");
            }
        }

        if ($calendar === 'ethiopian') {
            if ($month < 1 || $month > 13 || $day < 1 || $day > EthiopianDate::daysInMonth($year, $month)) {
                throw new InvalidArgumentException("{$year}-{$month}-{$day} is not a valid Ethiopian date.");
            }

            return EthiopianDate::toGregorian($year, $month, $day)->format('Y-m-d');
        }

        if (! checkdate($month, $day, $year)) {
            throw new InvalidArgumentException("{$year}-{$month}-{$day} is not a valid date.");
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }
}