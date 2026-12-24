<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\ClassSubject;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Services\TeacherService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TeacherController extends Controller
{
    private const STATUSES = ['active', 'on_leave', 'resigned', 'terminated'];

    public function index(Request $request): View
    {
        Gate::authorize('teachers.view');

        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        $teachers = Teacher::query()
            ->when($search !== '', fn ($query) => $query->where(
                fn ($q) => $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('middle_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('employee_number', 'like', "%{$search}%")
            ))
            ->when(in_array($status, self::STATUSES, true), fn ($query) => $query->where('employment_status', $status))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->simplePaginate(25)
            ->withQueryString();

        return view('teachers.index', ['teachers' => $teachers, 'statuses' => self::STATUSES]);
    }

    public function create(): View
    {
        Gate::authorize('teachers.manage');

        return view('teachers.create');
    }

    public function store(Request $request, TeacherService $service): RedirectResponse
    {
        Gate::authorize('teachers.manage');

        $teacher = $service->create($request->validate($this->rules()));

        return redirect()->route('teachers.show', $teacher)
            ->with('status', 'Teacher added. You can now create a login account and assign classes.');
    }

    public function show(Request $request, Teacher $teacher): View
    {
        Gate::authorize('teachers.view');

        $years = AcademicYear::orderByDesc('start_date')->get();

        $year = $request->filled('year')
            ? $years->firstWhere('uuid', $request->query('year'))
            : null;
        $year ??= $years->firstWhere('is_current', true) ?? $years->first();

        $classes = SchoolClass::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();

        $selectedClass = $request->filled('class')
            ? $classes->firstWhere('uuid', $request->query('class'))
            : null;

        $classSubjects = collect();
        $sections = collect();

        if ($year && $selectedClass) {
            $classSubjects = ClassSubject::with('subject')
                ->where('academic_year_id', $year->id)
                ->where('school_class_id', $selectedClass->id)
                ->where('is_active', true)
                ->get()
                ->sortBy(fn ($row) => $row->subject->name)
                ->values();

            $sections = $selectedClass->sections()->where('is_active', true)->orderBy('name')->get();
        }

        $assignments = $year
            ? $teacher->assignments()
                ->whereHas('classSubject', fn ($query) => $query->where('academic_year_id', $year->id))
                ->with(['classSubject.schoolClass', 'classSubject.subject', 'section'])
                ->get()
                ->sortBy(fn ($row) => sprintf(
                    '%03d-%s-%s',
                    $row->classSubject->schoolClass->sort_order,
                    $row->section->name,
                    $row->classSubject->subject->name
                ))
                ->values()
            : collect();

        return view('teachers.show', [
            'teacher' => $teacher->load('user'),
            'homeroomSections' => $teacher->homeroomSections()->with('schoolClass')->get(),
            'statuses' => self::STATUSES,
            'years' => $years,
            'year' => $year,
            'classes' => $classes,
            'selectedClass' => $selectedClass,
            'classSubjects' => $classSubjects,
            'sections' => $sections,
            'assignments' => $assignments,
            'canCreateAccount' => in_array('teacher', $request->user()->assignableRoleSlugs(), true)
                && Gate::allows('teachers.manage'),
        ]);
    }

    public function update(Request $request, Teacher $teacher, TeacherService $service): RedirectResponse
    {
        Gate::authorize('teachers.manage');

        $data = $request->validate($this->rules($teacher) + [
            'employment_status' => ['required', Rule::in(self::STATUSES)],
        ]);

        $result = $service->update($request->user(), $teacher, $data);

        $message = 'Teacher updated.';

        if ($result !== []) {
            $message .= " {$result['assignments_closed']} assignment(s) closed, "
                ."{$result['homeroom_cleared']} homeroom role(s) cleared, account: {$result['account']}.";
        }

        return back()->with('status', $message);
    }

    public function createAccount(Request $request, Teacher $teacher, TeacherService $service): RedirectResponse
    {
        Gate::authorize('teachers.manage');

        $data = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:users,username'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
        ]);

        $code = $service->createAccount($request->user(), $teacher, $data);

        return back()
            ->with('activation_code', $code)
            ->with('status', 'Account created. Give the activation slip to the teacher.');
    }

    public function linkAccount(Request $request, Teacher $teacher, TeacherService $service): RedirectResponse
    {
        Gate::authorize('teachers.manage');

        $data = $request->validate(['username' => ['required', 'string', 'max:255']]);

        $service->linkAccount($request->user(), $teacher, $data['username']);

        return back()->with('status', 'Account linked. The account now also has the Teacher role.');
    }

    private function rules(?Teacher $teacher = null): array
    {
        return [
            'employee_number' => ['required', 'string', 'max:50', Rule::unique('teachers', 'employee_number')->ignore($teacher?->id)],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{6,30}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'qualification' => ['nullable', 'string', 'max:255'],
            'specialization' => ['nullable', 'string', 'max:255'],
            'employment_date' => ['nullable', 'date'],
        ];
    }
}