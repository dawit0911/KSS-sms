<?php

namespace App\Http\Controllers;

use App\Models\ClassSubject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Services\TeacherService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TeacherAssignmentController extends Controller
{
    public function store(Request $request, Teacher $teacher, TeacherService $service): RedirectResponse
    {
        Gate::authorize('assignments.manage');

        $data = $request->validate([
            'class_subject' => ['required', 'string', 'exists:class_subjects,uuid'],
            'sections' => ['required', 'array', 'min:1'],
            'sections.*' => ['string', 'exists:sections,uuid'],
        ]);

        $classSubject = ClassSubject::where('uuid', $data['class_subject'])->firstOrFail();

        $changed = $service->assign($teacher, $classSubject, $data['sections']);

        return back()->with('status', "{$changed} assignment(s) added.");
    }

    public function toggle(TeacherAssignment $assignment, TeacherService $service): RedirectResponse
    {
        Gate::authorize('assignments.manage');

        $service->toggleAssignment($assignment);

        return back()->with('status', 'Assignment status changed.');
    }
}