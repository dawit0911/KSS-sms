<?php

namespace App\Http\Controllers;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Services\AcademicCalendarService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AcademicTermController extends Controller
{
    public function store(Request $request, AcademicYear $year, AcademicCalendarService $calendar): RedirectResponse
    {
        Gate::authorize('academic.manage');

        $data = $request->validate([
            'name' => [
                'required',
                Rule::in(config('kss.term_names')),
                Rule::unique('academic_terms', 'name')->where('academic_year_id', $year->id),
            ],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
        ]);

        $calendar->createTerm($year, $data);

        return back()->with('status', 'Semester added.');
    }

    public function update(Request $request, AcademicTerm $term, AcademicCalendarService $calendar): RedirectResponse
    {
        Gate::authorize('academic.manage');

        $data = $request->validate([
            'name' => [
                'required',
                Rule::in(config('kss.term_names')),
                Rule::unique('academic_terms', 'name')
                    ->where('academic_year_id', $term->academic_year_id)
                    ->ignore($term->id),
            ],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
        ]);

        $calendar->updateTerm($term, $data);

        return back()->with('status', 'Semester updated.');
    }

    public function makeCurrent(AcademicTerm $term, AcademicCalendarService $calendar): RedirectResponse
    {
        Gate::authorize('academic.manage');

        $calendar->makeTermCurrent($term);

        return back()->with('status', 'This is now the current semester.');
    }

    public function toggle(AcademicTerm $term, AcademicCalendarService $calendar): RedirectResponse
    {
        Gate::authorize('academic.manage');

        $calendar->toggleTerm($term);

        return back()->with('status', 'Semester status changed.');
    }
}