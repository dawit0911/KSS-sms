<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Services\AcademicCalendarService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AcademicYearController extends Controller
{
    public function index(): View
    {
        Gate::authorize('academic.view');

        return view('academic.years.index', [
            'years' => AcademicYear::orderByDesc('start_date')->get(),
        ]);
    }

    public function store(Request $request, AcademicCalendarService $calendar): RedirectResponse
    {
        Gate::authorize('academic.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', 'unique:academic_years,name'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
        ]);

        $year = $calendar->createYear($data);

        return redirect()->route('years.show', $year)
            ->with('status', 'Academic year created. Now add its two semesters.');
    }

    public function show(AcademicYear $year): View
    {
        Gate::authorize('academic.view');

        return view('academic.years.show', [
            'year' => $year->load(['terms' => fn ($query) => $query->orderBy('start_date')]),
            'termNames' => config('kss.term_names'),
        ]);
    }

    public function update(Request $request, AcademicYear $year, AcademicCalendarService $calendar): RedirectResponse
    {
        Gate::authorize('academic.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('academic_years', 'name')->ignore($year->id)],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
        ]);

        $calendar->updateYear($year, $data);

        return back()->with('status', 'Academic year updated.');
    }

    public function makeCurrent(AcademicYear $year, AcademicCalendarService $calendar): RedirectResponse
    {
        Gate::authorize('academic.manage');

        $calendar->makeYearCurrent($year);

        return back()->with('status', 'This is now the current academic year.');
    }

    public function toggle(AcademicYear $year, AcademicCalendarService $calendar): RedirectResponse
    {
        Gate::authorize('academic.manage');

        $calendar->toggleYear($year);

        return back()->with('status', 'Academic year status changed.');
    }
}