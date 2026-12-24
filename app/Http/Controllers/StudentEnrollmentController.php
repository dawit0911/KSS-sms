<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Services\StudentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StudentEnrollmentController extends Controller
{
    public function store(Request $request, Student $student, StudentService $service): RedirectResponse
    {
        Gate::authorize('enrollments.manage');

        $data = $request->validate([
            'year' => ['required', 'string', 'exists:academic_years,uuid'],
            'section' => ['required', 'string', 'exists:sections,uuid'],
            'enrollment_date' => ['nullable', 'date'],
        ]);

        $service->enroll(
            $student,
            AcademicYear::where('uuid', $data['year'])->firstOrFail(),
            Section::where('uuid', $data['section'])->firstOrFail(),
            $data['enrollment_date'] ?? null
        );

        return back()->with('status', 'Student enrolled.');
    }

    public function update(Request $request, StudentEnrollment $enrollment, StudentService $service): RedirectResponse
    {
        Gate::authorize('enrollments.manage');

        $data = $request->validate([
            'section' => ['required', 'string', 'exists:sections,uuid'],
        ]);

        $service->move($enrollment, Section::where('uuid', $data['section'])->firstOrFail());

        return back()->with('status', 'Student moved.');
    }

    public function promote(Request $request, Student $student, StudentService $service): RedirectResponse
    {
        Gate::authorize('enrollments.manage');

        $data = $request->validate([
            'year' => ['required', 'string', 'exists:academic_years,uuid'],
            'section' => ['required', 'string', 'exists:sections,uuid'],
        ]);

        $service->promote(
            $student,
            AcademicYear::where('uuid', $data['year'])->firstOrFail(),
            Section::where('uuid', $data['section'])->firstOrFail()
        );

        return back()->with('status', 'Student promoted.');
    }
}