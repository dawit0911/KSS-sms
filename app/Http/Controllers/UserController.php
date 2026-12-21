<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\AccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', User::class);

        $search = trim((string) $request->query('q', ''));

        $users = User::query()
            ->manageableBy($request->user())
            ->with('roles')
            ->when($search !== '', fn ($query) => $query->where(
                fn ($q) => $q->where('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
            ))
            ->orderBy('name')
            ->simplePaginate(25)
            ->withQueryString();

        return view('users.index', ['users' => $users]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', User::class);

        return view('users.create', ['roles' => $this->allowedRoles($request->user())]);
    }

    public function store(Request $request, AccountService $accounts): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:users,username'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in($request->user()->assignableRoleSlugs())],
        ]);

        [$user, $code] = $accounts->create($request->user(), $data);

        return redirect()->route('users.show', $user)
            ->with('activation_code', $code)
            ->with('status', 'Account created. Give the activation slip to the user.');
    }

    public function show(Request $request, User $user): View
    {
        Gate::authorize('view', $user);

        return view('users.show', [
            'account' => $user->load('roles'),
            'allowedRoles' => $this->allowedRoles($request->user()),
        ]);
    }

    public function suspend(Request $request, User $user, AccountService $accounts): RedirectResponse
    {
        Gate::authorize('suspend', $user);

        $accounts->suspend($request->user(), $user);

        return back()->with('status', 'Account suspended.');
    }

    public function reactivate(Request $request, User $user, AccountService $accounts): RedirectResponse
    {
        Gate::authorize('suspend', $user);

        $accounts->reactivate($request->user(), $user);

        return back()->with('status', 'Account reactivated.');
    }

    public function issueCode(Request $request, User $user, AccountService $accounts): RedirectResponse
    {
        Gate::authorize('reissueCode', $user);

        $code = $accounts->issueCode($request->user(), $user);

        return back()
            ->with('activation_code', $code)
            ->with('status', 'New activation code issued. The old one no longer works.');
    }

    public function updateRoles(Request $request, User $user, AccountService $accounts): RedirectResponse
    {
        Gate::authorize('assignRoles', $user);

        $data = $request->validate([
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in($request->user()->assignableRoleSlugs())],
        ]);

        $accounts->syncRoles($request->user(), $user, $data['roles']);

        return back()->with('status', 'Roles updated.');
    }

    private function allowedRoles(User $actor)
    {
        return Role::whereIn('slug', $actor->assignableRoleSlugs())
            ->where('is_active', true)
            ->orderBy('id')
            ->get();
    }
}