<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\ClassSubject;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Services\SchoolStructureService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ClassSubjectController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('academic.view');

        $years = AcademicYear::orderByDesc('start_date')->get();

        $year = $request->filled('year')
            ? $years->firstWhere('uuid', $request->query('year'))
            : null;

        $year ??= $years->firstWhere('is_current', true) ?? $years->first();

        $assigned = $year
            ? ClassSubject::where('academic_year_id', $year->id)
                ->where('is_active', true)
                ->get()
                ->groupBy('school_class_id')
                ->map(fn ($rows) => $rows->pluck('subject_id')->all())
                ->all()
            : [];

        return view('academic.class-subjects.index', [
            'years' => $years,
            'year' => $year,
            'classes' => SchoolClass::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'subjects' => Subject::where('is_active', true)->orderBy('name')->get(),
            'assigned' => $assigned,
        ]);
    }

    public function sync(
        Request $request,
        AcademicYear $year,
        SchoolClass $schoolClass,
        SchoolStructureService $structure
    ): RedirectResponse {
        Gate::authorize('academic.manage');

        $data = $request->validate([
            'subjects' => ['nullable', 'array'],
            'subjects.*' => ['string', 'exists:subjects,uuid'],
        ]);

        $structure->syncClassSubjects($year, $schoolClass, $data['subjects'] ?? []);

        return back()->with('status', "Subjects saved for {$schoolClass->name}.");
    }

    public function copy(
        Request $request,
        AcademicYear $year,
        SchoolStructureService $structure
    ): RedirectResponse {
        Gate::authorize('academic.manage');

        $data = $request->validate([
            'from' => ['required', 'string', 'exists:academic_years,uuid'],
        ]);

        $from = AcademicYear::where('uuid', $data['from'])->firstOrFail();

        $changed = $structure->copyClassSubjects($from, $year);

        return back()->with('status', "Copied {$changed} subject assignment(s) from {$from->name}.");
    }
}