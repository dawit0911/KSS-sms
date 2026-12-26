<?php

namespace App\Http\Controllers;

use App\Models\Guardian;
use App\Services\GuardianService;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class GuardianController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('guardians.view');

        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');
        $phoneTerm = Phone::normalize($search) ?? $search;

        $guardians = Guardian::query()
            ->withCount('students')
            ->when($search !== '', fn ($query) => $query->where(
                fn ($q) => $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('middle_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$phoneTerm}%")
                    ->orWhere('alternative_phone', 'like', "%{$phoneTerm}%")
            ))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->simplePaginate(25)
            ->withQueryString();

        return view('guardians.index', ['guardians' => $guardians]);
    }

    public function create(): View
    {
        Gate::authorize('guardians.manage');

        return view('guardians.create');
    }

    public function store(Request $request, GuardianService $service): RedirectResponse
    {
        Gate::authorize('guardians.manage');

        $data = $request->validate(GuardianService::rules() + [
            'confirm_new' => ['nullable', 'boolean'],
        ]);

        $guardian = $service->create($data);

        return redirect()->route('guardians.show', $guardian)
            ->with('status', 'Guardian added. Link the student next.');
    }

    public function show(Request $request, Guardian $guardian): View
    {
        Gate::authorize('guardians.view');

        return view('guardians.show', [
            'guardian' => $guardian->load(['user', 'students']),
            'relationships' => GuardianService::RELATIONSHIPS,
            'canCreateAccount' => in_array('parent', $request->user()->assignableRoleSlugs(), true)
                && Gate::allows('guardians.manage'),
        ]);
    }

    public function update(Request $request, Guardian $guardian, GuardianService $service): RedirectResponse
    {
        Gate::authorize('guardians.manage');

        $service->update($guardian, $request->validate(GuardianService::rules()));

        return back()->with('status', 'Guardian updated.');
    }

    public function toggle(Request $request, Guardian $guardian, GuardianService $service): RedirectResponse
    {
        Gate::authorize('guardians.manage');

        $account = $service->toggleActive($request->user(), $guardian);

        return back()->with('status', "Guardian status changed. Account: {$account}.");
    }

    public function createAccount(Request $request, Guardian $guardian, GuardianService $service): RedirectResponse
    {
        Gate::authorize('guardians.manage');

        $data = $request->validate([
            'username' => ['nullable', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:users,username'],
        ]);

        $code = $service->createAccount($request->user(), $guardian, $data['username'] ?? null);

        return back()
            ->with('activation_code', $code)
            ->with('status', 'Account created. Give the activation slip to the parent.');
    }

    public function linkAccount(Request $request, Guardian $guardian, GuardianService $service): RedirectResponse
    {
        Gate::authorize('guardians.manage');

        $data = $request->validate(['username' => ['required', 'string', 'max:255']]);

        $service->linkAccount($request->user(), $guardian, $data['username']);

        return back()->with('status', 'Account linked. The account now also has the Parent role.');
    }
}