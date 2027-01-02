<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\ImportBatch;
use App\Services\StudentImportService;
use App\Support\EthiopianDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportController extends Controller
{
    public function index(): View
    {
        $this->authorizeImport();

        return view('imports.students.index', [
            'years' => AcademicYear::where('is_active', true)->orderByDesc('start_date')->get(),
            'batches' => ImportBatch::with('academicYear')->where('type', 'students')->latest('id')->limit(10)->get(),
        ]);
    }

    public function template(StudentImportService $imports): StreamedResponse
    {
        $this->authorizeImport();

        $spreadsheet = $imports->buildTemplate();

        return response()->streamDownload(function () use ($spreadsheet) {
            IOFactory::createWriter($spreadsheet, 'Xlsx')->save('php://output');
        }, 'students-import-template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function store(Request $request, StudentImportService $imports): RedirectResponse
    {
        $this->authorizeImport();

        $data = $request->validate([
            'file' => ['required', 'file', 'max:5120', 'extensions:xlsx'],
            'year' => ['required', 'string', 'exists:academic_years,uuid'],
            'calendar' => ['required', Rule::in(['gregorian', 'ethiopian'])],
        ]);

        $year = AcademicYear::where('uuid', $data['year'])->firstOrFail();

        $batch = $imports->analyse($request->user(), $request->file('file'), $year, $data['calendar']);

        return redirect()->route('imports.show', $batch);
    }

    public function show(ImportBatch $batch): View
    {
        $this->authorizeImport();

        $batch->load('academicYear');
        $open = $batch->status === 'analysed';

        $errorRows = $open
            ? $batch->rows()->where('status', 'error')->orderBy('row_number')->limit(200)->get()
            : collect();

        $warningRows = $open
            ? $batch->rows()->where('status', 'valid')->whereNotNull('warnings')->orderBy('row_number')->limit(100)->get()
            : collect();

        $sample = $open
            ? $batch->rows()->where('status', 'valid')->orderBy('row_number')->limit(15)->get()->map(fn ($row) => [
                'row' => $row->row_number,
                'admission_number' => $row->data['admission_number'],
                'name' => trim($row->data['first_name'].' '.$row->data['middle_name'].' '.$row->data['last_name']),
                'gender' => $row->data['gender'] ? ucfirst($row->data['gender']) : '-',
                'birth' => $row->data['date_of_birth']
                    ? EthiopianDate::both(Carbon::parse($row->data['date_of_birth']))
                    : '-',
                'place' => $row->data['class'].' - '.$row->data['section'],
            ])
            : collect();

        return view('imports.show', [
            'batch' => $batch,
            'errorRows' => $errorRows,
            'warningRows' => $warningRows,
            'sample' => $sample,
        ]);
    }

    public function confirm(Request $request, ImportBatch $batch, StudentImportService $imports): RedirectResponse
    {
        $this->authorizeImport();

        @set_time_limit(0);

        $count = $imports->confirm($request->user(), $batch);

        return redirect()->route('imports.show', $batch)->with('status', "Imported {$count} students.");
    }

    public function discard(ImportBatch $batch, StudentImportService $imports): RedirectResponse
    {
        $this->authorizeImport();

        $imports->discard($batch);

        return redirect()->route('imports.students.index')->with('status', 'Preview discarded.');
    }

    private function authorizeImport(): void
    {
        Gate::authorize('students.import');
        Gate::authorize('enrollments.manage');
    }
}