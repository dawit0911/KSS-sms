<?php

namespace App\Http\Controllers;

use App\Models\SchoolClass;
use App\Models\Section;
use App\Services\SchoolStructureService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SectionController extends Controller
{
    public function store(Request $request, SchoolClass $schoolClass, SchoolStructureService $structure): RedirectResponse
    {
        Gate::authorize('academic.manage');

        $request->validate(['names' => ['required', 'string', 'max:1000']]);

        $names = SchoolStructureService::splitNames($request->input('names'));
        SchoolStructureService::assertValidNames($names);

        $result = $structure->createSections($schoolClass, $names);

        return back()->with(
            'status',
            "Added {$result['created']} section(s). Skipped {$result['skipped']} that already exist."
        );
    }

    public function update(Request $request, Section $section, SchoolStructureService $structure): RedirectResponse
    {
        Gate::authorize('academic.manage');

        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('sections', 'name')
                    ->where('school_class_id', $section->school_class_id)
                    ->ignore($section->id),
            ],
            'code' => ['nullable', 'string', 'max:20'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:200'],
            'homeroom_teacher' => ['nullable', 'string', 'exists:teachers,uuid'],
        ]);

        $structure->updateSection($section, $data);

        return back()->with('status', 'Section updated.');
    }

    public function toggle(Section $section, SchoolStructureService $structure): RedirectResponse
    {
        Gate::authorize('academic.manage');

        $structure->toggleSection($section);

        return back()->with('status', 'Section status changed.');
    }
}