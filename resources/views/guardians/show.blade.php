@extends('layouts.app')

@section('title', $guardian->full_name)

@section('content')
    @foreach ($errors->all() as $message)
        <div class="error">{{ $message }}</div>
    @endforeach

    @if (session('activation_code') && $guardian->user)
        <div class="slip">
            <strong>Activation slip</strong> (shown only once)
            <p>Name: <b>{{ $guardian->full_name }}</b></p>
            <p>Username: <b>{{ $guardian->user->username }}</b></p>
            <p>Activation code: <b class="code">{{ session('activation_code') }}</b></p>
            <p>Valid for {{ config('kss.activation_ttl_days') }} days. Activate at: {{ route('activate') }}</p>
            <button type="button" class="noprint" onclick="window.print()">Print slip</button>
        </div>
    @endif

    <div class="card">
        <div class="row">
            <h1>{{ $guardian->full_name }}</h1>
            <span class="badge {{ $guardian->is_active ? 'green' : 'gray' }}">{{ $guardian->is_active ? 'Active' : 'Inactive' }}</span>
        </div>

        <p>Phone: {{ $guardian->phone }}{{ $guardian->alternative_phone ? ' / '.$guardian->alternative_phone : '' }}</p>
        <p>Email: {{ $guardian->email ?: '-' }} &middot; Occupation: {{ $guardian->occupation ?: '-' }}</p>
        <p>Address: {{ $guardian->address ?: '-' }}</p>

        @can('guardians.manage')
            <div class="actions">
                <form method="POST" action="{{ route('guardians.toggle', $guardian) }}">
                    @csrf
                    <button type="submit" class="gray">{{ $guardian->is_active ? 'Deactivate' : 'Activate' }}</button>
                </form>
            </div>

            <details>
                <summary>Edit guardian</summary>
                <form method="POST" action="{{ route('guardians.update', $guardian) }}">
                    @csrf
                    @method('PUT')
                    @include('guardians._form', ['guardian' => $guardian])
                    <p><button type="submit">Save</button></p>
                </form>
            </details>
        @endcan
    </div>

    <div class="card">
        <h1>Login account</h1>

        @if ($guardian->user)
            <p>
                Username: <b>{{ $guardian->user->username }}</b>
                <span class="badge">{{ ucfirst($guardian->user->status) }}</span>
            </p>
            @can('view', $guardian->user)
                <p><a href="{{ route('users.show', $guardian->user) }}">Open account</a></p>
            @endcan
        @elseif ($canCreateAccount && $guardian->is_active)
            <details>
                <summary>Create a new login account</summary>
                <form method="POST" action="{{ route('guardians.account', $guardian) }}">
                    @csrf
                    <label for="username">Username (leave empty to use the phone number)</label>
                    <input id="username" name="username" value="{{ old('username') }}" autocomplete="off">
                    <p><button type="submit">Create account and activation slip</button></p>
                </form>
            </details>

            <details>
                <summary>Link an existing account instead</summary>
                <form method="POST" action="{{ route('guardians.link-account', $guardian) }}">
                    @csrf
                    <label for="link_username">Username of the existing account</label>
                    <input id="link_username" name="username" required>
                    <p><button type="submit">Link account</button></p>
                </form>
            </details>
        @else
            <p>No account yet.</p>
        @endif
    </div>

    <div class="card">
        <h1>Children</h1>

        <div class="scroll">
            <table>
                <thead>
                    <tr><th>Student</th><th>Relationship</th><th>Link</th><th></th></tr>
                </thead>
                <tbody>
                @forelse ($guardian->students as $student)
                    <tr>
                        <td>
                            @can('view', $student)
                                <a href="{{ route('students.show', $student) }}">{{ $student->full_name }}</a>
                            @else
                                {{ $student->full_name }}
                            @endcan
                            <small>{{ $student->admission_number }}</small>
                        </td>
                        <td>{{ $student->pivot->relationship }}</td>
                        <td>
                            <span class="badge {{ $student->pivot->status === 'verified' ? 'green' : 'gray' }}">
                                {{ ucfirst($student->pivot->status) }}
                            </span>
                        </td>
                        <td>
                            @can('guardians.verify_links')
                                @if ($student->pivot->status !== 'verified' && $guardian->is_active)
                                    <form method="POST" action="{{ route('guardian-links.verify', [$student, $guardian]) }}">
                                        @csrf
                                        <label class="check">
                                            <input type="checkbox" name="identity_checked" value="1">
                                            Identity checked in person
                                        </label>
                                        <button type="submit">Verify</button>
                                    </form>
                                @endif

                                @if ($student->pivot->status !== 'revoked')
                                    <form method="POST" action="{{ route('guardian-links.revoke', [$student, $guardian]) }}">
                                        @csrf
                                        <button type="submit" class="red">Revoke</button>
                                    </form>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4">No students linked yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @can('guardians.manage')
            @if ($guardian->is_active)
                <details>
                    <summary><b>Link a student</b></summary>
                    <form method="POST" action="{{ route('guardian-links.from-guardian', $guardian) }}">
                        @csrf

                        <label for="admission_number">Admission number of the student</label>
                        <input id="admission_number" name="admission_number" value="{{ old('admission_number') }}" required>

                        <label for="relationship">Relationship</label>
                        <select id="relationship" name="relationship">
                            @foreach ($relationships as $option)
                                <option value="{{ $option }}">{{ $option }}</option>
                            @endforeach
                        </select>

                        <label class="check"><input type="checkbox" name="is_primary_contact" value="1"> Primary contact</label>
                        <label class="check"><input type="checkbox" name="can_receive_notifications" value="1" checked> Receives notifications</label>

                        <p><button type="submit">Link student</button></p>
                    </form>
                </details>
            @endif
        @endcan
    </div>
@endsection