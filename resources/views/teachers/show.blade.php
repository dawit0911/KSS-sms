@extends('layouts.app')

@section('title', $teacher->full_name)

@section('content')
    @foreach ($errors->all() as $message)
        <div class="error">{{ $message }}</div>
    @endforeach

    @if (session('activation_code') && $teacher->user)
        <div class="slip">
            <strong>Activation slip</strong> (shown only once)
            <p>Name: <b>{{ $teacher->full_name }}</b></p>
            <p>Username: <b>{{ $teacher->user->username }}</b></p>
            <p>Activation code: <b class="code">{{ session('activation_code') }}</b></p>
            <p>Valid for {{ config('kss.activation_ttl_days') }} days. Activate at: {{ route('activate') }}</p>
            <button type="button" class="noprint" onclick="window.print()">Print slip</button>
        </div>
    @endif

    <div class="card">
        <div class="row">
            <h1>{{ $teacher->full_name }} <small>{{ $teacher->employee_number }}</small></h1>
            <span class="badge {{ $teacher->employment_status === 'active' ? 'green' : 'gray' }}">
                {{ ucfirst(str_replace('_', ' ', $teacher->employment_status)) }}
            </span>
        </div>

        <p>Phone: {{ $teacher->phone ?: '-' }} &middot; Email: {{ $teacher->email ?: '-' }}</p>
        <p>Qualification: {{ $teacher->qualification ?: '-' }} &middot; Specialization: {{ $teacher->specialization ?: '-' }}</p>
        <p>Employed: @dual($teacher->employment_date)</p>

        @can('teachers.manage')
            <details>
                <summary>Edit teacher</summary>
                <form method="POST" action="{{ route('teachers.update', $teacher) }}">
                    @csrf
                    @method('PUT')
                    @include('teachers._form', ['teacher' => $teacher])
                    <p><button type="submit">Save</button></p>
                </form>
            </details>
        @endcan
    </div>

    <div class="card">
        <h1>Login account</h1>

        @if ($teacher->user)
            <p>
                Username: <b>{{ $teacher->user->username }}</b>
                <span class="badge">{{ ucfirst($teacher->user->status) }}</span>
            </p>
            @can('view', $teacher->user)
                <p><a href="{{ route('users.show', $teacher->user) }}">Open account</a></p>
            @endcan
        @elseif ($canCreateAccount && $teacher->employment_status === 'active')
            <details>
                <summary>Create a new login account</summary>
                <form method="POST" action="{{ route('teachers.account', $teacher) }}">
                    @csrf

                    <label for="username">Username</label>
                    <input id="username" name="username"
                           value="{{ old('username', \Illuminate\Support\Str::lower(preg_replace('/[^A-Za-z0-9._-]/', '', $teacher->employee_number))) }}" required>

                    <label for="account_email">Email (optional)</label>
                    <input id="account_email" name="email" type="email" value="{{ old('email', $teacher->email) }}">

                    <p><button type="submit">Create account and activation slip</button></p>
                </form>
            </details>

            <details>
                <summary>Link an existing account instead</summary>
                <form method="POST" action="{{ route('teachers.link', $teacher) }}">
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

    @if ($homeroomSections->isNotEmpty())
        <div class="card">
            <h1>Homeroom</h1>
            @foreach ($homeroomSections as $section)
                <p>{{ $section->schoolClass->name }} - Section {{ $section->name }}</p>
            @endforeach
        </div>
    @endif

    <div class="card">
        <h1>Teaching assignments</h1>

        @if (! $year)
            <p>Create an academic year first.</p>
        @else
            <form method="GET">
                <label for="year">Academic year</label>
                <select id="year" name="year" onchange="this.form.submit()">
                    @foreach ($years as $option)
                        <option value="{{ $option->uuid }}" @selected($option->is($year))>
                            {{ $option->name }}{{ $option->is_current ? ' - current' : '' }}
                        </option>
                    @endforeach
                </select>
                <noscript><p><button type="submit">Show</button></p></noscript>
            </form>

            <div class="scroll">
                <table>
                    <thead>
                        <tr><th>Class</th><th>Section</th><th>Subject</th><th>Status</th><th></th></tr>
                    </thead>
                    <tbody>
                    @forelse ($assignments as $assignment)
                        <tr>
                            <td>{{ $assignment->classSubject->schoolClass->name }}</td>
                            <td>{{ $assignment->section->name }}</td>
                            <td>{{ $assignment->classSubject->subject->name }}</td>
                            <td>
                                <span class="badge {{ $assignment->is_active ? 'green' : 'gray' }}">
                                    {{ $assignment->is_active ? 'Active' : 'Closed' }}
                                </span>
                            </td>
                            <td>
                                @can('assignments.manage')
                                    <form method="POST" action="{{ route('assignments.toggle', $assignment) }}">
                                        @csrf
                                        <button type="submit" class="gray">{{ $assignment->is_active ? 'Close' : 'Reopen' }}</button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No assignments in this year.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            @can('assignments.manage')
                @if ($teacher->employment_status === 'active')
                    <details {{ $selectedClass ? 'open' : '' }}>
                        <summary><b>Add assignments</b></summary>

                        <form method="GET">
                            <input type="hidden" name="year" value="{{ $year->uuid }}">

                            <label for="class">1. Choose a class</label>
                            <select id="class" name="class" onchange="this.form.submit()">
                                <option value="">Select...</option>
                                @foreach ($classes as $option)
                                    <option value="{{ $option->uuid }}" @selected($selectedClass?->is($option))>{{ $option->name }}</option>
                                @endforeach
                            </select>
                            <noscript><p><button type="submit">Show subjects</button></p></noscript>
                        </form>

                        @if ($selectedClass)
                            @if ($classSubjects->isEmpty() || $sections->isEmpty())
                                <p>This class needs subjects for this year and at least one active section first.</p>
                            @else
                                <form method="POST" action="{{ route('assignments.store', $teacher) }}">
                                    @csrf

                                    <label for="class_subject">2. Subject</label>
                                    <select id="class_subject" name="class_subject">
                                        @foreach ($classSubjects as $row)
                                            <option value="{{ $row->uuid }}">{{ $row->subject->name }}</option>
                                        @endforeach
                                    </select>

                                    <label>3. Sections</label>
                                    @foreach ($sections as $section)
                                        <label class="check">
                                            <input type="checkbox" name="sections[]" value="{{ $section->uuid }}">
                                            Section {{ $section->name }}
                                        </label>
                                    @endforeach

                                    <p><button type="submit">Add assignment</button></p>
                                </form>
                            @endif
                        @endif
                    </details>
                @endif
            @endcan
        @endif
    </div>
@endsection