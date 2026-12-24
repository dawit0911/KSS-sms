<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Section;
use App\Models\Student;
use App\Services\StudentService;
use App\Support\SectionOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StudentController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Student::class);

        $year = AcademicYear::where('is_current', true)->first();
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');
        $sections = SectionOptions::active();
        $section = $request->filled('section') ? $sections->firstWhere('uuid', $request->query('section')) : null;

        $query = Student::query()->visibleTo($request->user());

        if ($year) {
            $query->with(['enrollments' => fn ($q) => $q
                ->where('academic_year_id', $year->id)
                ->with(['schoolClass', 'section'])]);

            if ($section) {
                $query->whereHas('enrollments', fn ($q) => $q
                    ->where('academic_year_id', $year->id)
                    ->where('section_id', $section->id)
                    ->where('status', 'active'));
            }
        }

        $students = $query
            ->when($search !== '', fn ($q) => $q->where(
                fn ($w) => $w->where('first_name', 'like', "%{$search}%")
                    ->orWhere('middle_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('admission_number', 'like', "%{$search}%")
            ))
            ->when(in_array($status, StudentService::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->simplePaginate(25)
            ->withQueryString();

        return view('students.index', [
            'students' => $students,
            'year' => $year,
            'sections' => $sections,
            'statuses' => StudentService::STATUSES,
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Student::class);

        return view('students.create', [
            'year' => AcademicYear::where('is_current', true)->first(),
            'sections' => SectionOptions::active(),
            'canCreateAccount' => in_array('student', $request->user()->assignableRoleSlugs(), true),
            'canEnroll' => Gate::allows('enrollments.manage'),
        ]);
    }

    public function store(Request $request, StudentService $service): RedirectResponse
    {
        Gate::authorize('create', Student::class);

        $data = $request->validate($this->rules() + [
            'section' => ['nullable', 'string', 'exists:sections,uuid'],
            'create_account' => ['nullable', 'boolean'],
            'username' => ['nullable', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:users,username'],
        ]);

        $section = ! empty($data['section'])
            ? Section::where('uuid', $data['section'])->firstOrFail()
            : null;

        if ($section) {
            Gate::authorize('enrollments.manage');
        }

        [$student, $code] = $service->create(
            $request->user(),
            $data,
            $section,
            $request->boolean('create_account'),
            $data['username'] ?? null
        );

        $redirect = redirect()->route('students.show', $student)->with('status', 'Student registered.');

        return $code ? $redirect->with('activation_code', $code) : $redirect;
    }

    public function show(Request $request, Student $student): View
    {
        Gate::authorize('view', $student);

        return view('students.show', [
            'student' => $student->load([
                'user',
                'guardians',
                'enrollments' => fn ($query) => $query->with(['academicYear', 'schoolClass', 'section'])->orderByDesc('id'),
            ]),
            'statuses' => StudentService::STATUSES,
            'years' => AcademicYear::where('is_active', true)->orderByDesc('start_date')->get(),
            'currentYear' => AcademicYear::where('is_current', true)->first(),
            'sections' => SectionOptions::active(),
            'canCreateAccount' => in_array('student', $request->user()->assignableRoleSlugs(), true),
        ]);
    }

    public function update(Request $request, Student $student, StudentService $service): RedirectResponse
    {
        Gate::authorize('update', $student);

        $data = $request->validate($this->rules($student) + [
            'status' => ['required', Rule::in(StudentService::STATUSES)],
        ]);

        $result = $service->update($request->user(), $student, $data);

        $message = 'Student updated.';

        if ($result !== []) {
            $message .= " {$result['enrollments_closed']} enrollment(s) closed, account: {$result['account']}.";
        }

        return back()->with('status', $message);
    }

    public function createAccount(Request $request, Student $student, StudentService $service): RedirectResponse
    {
        Gate::authorize('update', $student);

        $data = $request->validate([
            'username' => ['nullable', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:users,username'],
        ]);

        $code = $service->createAccount($request->user(), $student, $data['username'] ?? null);

        return back()
            ->with('activation_code', $code)
            ->with('status', 'Account created. Give the activation slip to the student.');
    }

    private function rules(?Student $student = null): array
    {
        return [
            'admission_number' => ['required', 'string', 'max:50', Rule::unique('students', 'admission_number')->ignore($student?->id)],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'nationality' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:500'],
            'admission_date' => ['nullable', 'date'],
            'confirm_duplicate' => ['nullable', 'boolean'],
        ];
    }
}