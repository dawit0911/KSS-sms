<?php

namespace App\Http\Controllers;

use App\Models\Guardian;
use App\Models\Student;
use App\Services\GuardianService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class GuardianLinkController extends Controller
{
    public function storeFromGuardian(Request $request, Guardian $guardian, GuardianService $service): RedirectResponse
    {
        Gate::authorize('guardians.manage');

        $data = $request->validate([
            'admission_number' => ['required', 'string', 'max:50'],
            'relationship' => ['required', Rule::in(GuardianService::RELATIONSHIPS)],
        ]);

        $service->linkStudentByAdmission(
            $request->user(),
            $guardian,
            $data['admission_number'],
            $this->linkAttributes($request, $data)
        );

        return back()->with('status', 'Student linked. Staff must verify the link before the parent can see anything.');
    }

    public function storeNew(Request $request, Student $student, GuardianService $service): RedirectResponse
    {
        Gate::authorize('guardians.manage');

        $data = $request->validate(GuardianService::rules() + [
            'relationship' => ['required', Rule::in(GuardianService::RELATIONSHIPS)],
            'confirm_new' => ['nullable', 'boolean'],
        ]);

        $service->addToStudent($request->user(), $student, $data, $this->linkAttributes($request, $data));

        return back()->with('status', 'Guardian added and linked. Staff must verify the link.');
    }

    public function storeExisting(Request $request, Student $student, GuardianService $service): RedirectResponse
    {
        Gate::authorize('guardians.manage');

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'relationship' => ['required', Rule::in(GuardianService::RELATIONSHIPS)],
        ]);

        $service->linkExistingByPhone(
            $request->user(),
            $student,
            $data['phone'],
            $this->linkAttributes($request, $data)
        );

        return back()->with('status', 'Guardian linked. Staff must verify the link.');
    }

    public function update(Request $request, Student $student, Guardian $guardian, GuardianService $service): RedirectResponse
    {
        Gate::authorize('guardians.manage');

        $data = $request->validate([
            'relationship' => ['required', Rule::in(GuardianService::RELATIONSHIPS)],
        ]);

        $service->updateLink($guardian, $student, $this->linkAttributes($request, $data));

        return back()->with('status', 'Link updated.');
    }

    public function verify(Request $request, Student $student, Guardian $guardian, GuardianService $service): RedirectResponse
    {
        Gate::authorize('guardians.verify_links');

        $request->validate(['identity_checked' => ['accepted']]);

        $service->verify($request->user(), $guardian, $student);

        return back()->with('status', 'Link verified.');
    }

    public function revoke(Student $student, Guardian $guardian, GuardianService $service): RedirectResponse
    {
        Gate::authorize('guardians.verify_links');

        $service->revoke($guardian, $student);

        return back()->with('status', 'Link revoked.');
    }

    private function linkAttributes(Request $request, array $data): array
    {
        return [
            'relationship' => $data['relationship'],
            'is_primary_contact' => $request->boolean('is_primary_contact'),
            'can_receive_notifications' => $request->boolean('can_receive_notifications'),
        ];
    }
}