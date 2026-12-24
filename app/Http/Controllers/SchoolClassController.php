<?php

namespace App\Http\Controllers;

use App\Models\SchoolClass;
use App\Services\SchoolStructureService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use App\Models\Teacher;

class SchoolClassController extends Controller
{
    public function index(): View
    {
        Gate::authorize('academic.view');

        return view('academic.classes.index', [
            'classes' => SchoolClass::with([
                'sections' => fn ($query) => $query->with('homeroomTeacher')->orderBy('name'),
            ])->orderBy('sort_order')->orderBy('name')->get(),
            'teachers' => Teacher::where('employment_status', 'active')
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->get(),
        ]);
    }

    public function store(Request $request, SchoolStructureService $structure): RedirectResponse
    {
        Gate::authorize('academic.manage');

        $request->validate(['names' => ['required', 'string', 'max:3000']]);

        $names = SchoolStructureService::splitNames($request->input('names'));
        SchoolStructureService::assertValidNames($names);

        $result = $structure->createClasses($names);

        return back()->with(
            'status',
            "Added {$result['created']} class(es). Skipped {$result['skipped']} that already exist."
        );
    }

    public function update(Request $request, SchoolClass $schoolClass, SchoolStructureService $structure): RedirectResponse
    {
        Gate::authorize('academic.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('school_classes', 'name')->ignore($schoolClass->id)],
            'code' => ['nullable', 'string', 'max:20', Rule::unique('school_classes', 'code')->ignore($schoolClass->id)],
            'sort_order' => ['required', 'integer', 'min:0', 'max:999'],
        ]);

        $structure->updateClass($schoolClass, $data);

        return back()->with('status', 'Class updated.');
    }

    public function toggle(SchoolClass $schoolClass, SchoolStructureService $structure): RedirectResponse
    {
        Gate::authorize('academic.manage');

        $structure->toggleClass($schoolClass);

        return back()->with('status', 'Class status changed.');
    }
}