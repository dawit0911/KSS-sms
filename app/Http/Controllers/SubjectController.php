<?php

namespace App\Http\Controllers;

use App\Models\Subject;
use App\Services\SchoolStructureService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SubjectController extends Controller
{
    public function index(): View
    {
        Gate::authorize('academic.view');

        return view('academic.subjects.index', [
            'subjects' => Subject::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, SchoolStructureService $structure): RedirectResponse
    {
        Gate::authorize('academic.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:subjects,name'],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:subjects,code'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $structure->createSubject($data);

        return back()->with('status', 'Subject added.');
    }

    public function update(Request $request, Subject $subject, SchoolStructureService $structure): RedirectResponse
    {
        Gate::authorize('academic.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('subjects', 'name')->ignore($subject->id)],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('subjects', 'code')->ignore($subject->id)],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $structure->updateSubject($subject, $data);

        return back()->with('status', 'Subject updated.');
    }

    public function toggle(Subject $subject, SchoolStructureService $structure): RedirectResponse
    {
        Gate::authorize('academic.manage');

        $structure->toggleSubject($subject);

        return back()->with('status', 'Subject status changed.');
    }
}