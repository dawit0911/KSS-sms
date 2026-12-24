@extends('layouts.app')

@section('title', $student->full_name)

@section('content')
    @foreach ($errors->all() as $message)
        <div class="error">{{ $message }}</div>
    @endforeach

    @if (session('activation_code') && $student->user)
        <div class="slip">
            <strong>Activation slip</strong> (shown only once)
            <p>Name: <b>{{ $student->full_name }}</b></p>
            <p>Username: <b>{{ $student->user->username }}</b></p>
            <p>Activation code: <b class="code">{{ session('activation_code') }}</b></p>
            <p>Valid for {{ config('kss.activation_ttl_days') }} days. Activate at: {{ route('activate') }}</p>
            <button type="button" class="noprint" onclick="window.print()">Print slip</button>
        </div>
    @endif

    <div class="card">
        <div class="row">
            <h1>{{ $student->full_name }} <small>{{ $student->admission_number }}</small></h1>
            <span class="badge {{ $student->status === 'active' ? 'green' : 'gray' }}">{{ ucfirst($student->status) }}</span>
        </div>

        <p>Gender: {{ $student->gender ? ucfirst($student->gender) : '-' }} &middot; Nationality: {{ $student->nationality }}</p>
        <p>Date of birth: @dual($student->date_of_birth)</p>
        <p>Admitted: @dual($student->admission_date)</p>
        <p>Address: {{ $student->address ?: '-' }}</p>

        @can('update', $student)
            <details>
                <summary>Edit student</summary>
                <form method="POST" action="{{ route('students.update', $student) }}">
                    @csrf
                    @method('PUT')
                    @include('students._form', ['student' => $student])
                    <p><button type="submit">Save</button></p>
                </form>
            </details>
        @endcan
    </div>

    <div class="card">
        <h1>Login account</h1>

        @if ($student->user)
            <p>
                Username: <b>{{ $student->user->username }}</b>
                <span class="badge">{{ ucfirst($student->user->status) }}</span>
            </p>
            @can('view', $student->user)
                <p><a href="{{ route('users.show', $student->user) }}">Open account</a></p>
            @endcan
        @elseif ($canCreateAccount && $student->status === 'active')
            @can('update', $student)
                <form method="POST" action="{{ route('students.account', $student) }}">
                    @csrf
                    <label for="username">Username (leave empty to use the admission number)</label>
                    <input id="username" name="username" value="{{ old('username') }}" autocomplete="off">
                    <p><button type="submit">Create account and activation slip</button></p>
                </form>
            @endcan
        @else
            <p>No account.</p>
        @endif
    </div>

    <div class="card">
        <h1>Parents and guardians</h1>
        @forelse ($student->guardians as $guardian)
            <p>
                {{ $guardian->full_name }} ({{ $guardian->pivot->relationship }})
                <span class="badge {{ $guardian->pivot->status === 'verified' ? 'green' : 'gray' }}">{{ ucfirst($guardian->pivot->status) }}</span>
            </p>
        @empty
            <p>No parents or guardians linked yet.</p>
        @endforelse
    </div>

    <div class="card">
        <h1>Enrollments</h1>

        <div class="scroll">
            <table>
                <thead>
                    <tr><th>Year</th><th>Class</th><th>Section</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                @forelse ($student->enrollments as $enrollment)
                    <tr>
                        <td>{{ $enrollment->academicYear->name }}</td>
                        <td>{{ $enrollment->schoolClass->name }}</td>
                        <td>{{ $enrollment->section->name }}</td>
                        <td>{{ ucfirst($enrollment->status) }}</td>
                        <td>
                            @can('enrollments.manage')
                                @if ($enrollment->status === 'active')
                                    <form method="POST" action="{{ route('enrollments.update', $enrollment) }}">
                                        @csrf
                                        @method('PUT')
                                        <select name="section">
                                            @foreach ($sections as $option)
                                                <option value="{{ $option->uuid }}" @selected($option->id === $enrollment->section_id)>
                                                    {{ $option->schoolClass->name }} - {{ $option->name }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="gray">Move</button>
                                    </form>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">Not enrolled in any year yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @can('enrollments.manage')
            @if ($student->status === 'active')
                <details>
                    <summary><b>Enroll in a year</b></summary>
                    <form method="POST" action="{{ route('enrollments.store', $student) }}">
                        @csrf

                        <label>Academic year</label>
                        <select name="year">
                            @foreach ($years as $option)
                                <option value="{{ $option->uuid }}" @selected($currentYear?->is($option))>{{ $option->name }}</option>
                            @endforeach
                        </select>

                        <label>Class and section</label>
                        <select name="section">
                            @foreach ($sections as $option)
                                <option value="{{ $option->uuid }}">{{ $option->schoolClass->name }} - {{ $option->name }}</option>
                            @endforeach
                        </select>

                        <label>Enrollment date (optional, default today)</label>
                        <input name="enrollment_date" type="date">

                        <p><button type="submit">Enroll</button></p>
                    </form>
                </details>

                <details>
                    <summary><b>Promote from an earlier year</b></summary>
                    <form method="POST" action="{{ route('enrollments.promote', $student) }}">
                        @csrf

                        <label>New academic year</label>
                        <select name="year">
                            @foreach ($years as $option)
                                <option value="{{ $option->uuid }}" @selected($currentYear?->is($option))>{{ $option->name }}</option>
                            @endforeach
                        </select>

                        <label>New class and section</label>
                        <select name="section">
                            @foreach ($sections as $option)
                                <option value="{{ $option->uuid }}">{{ $option->schoolClass->name }} - {{ $option->name }}</option>
                            @endforeach
                        </select>

                        <p><button type="submit">Promote</button></p>
                    </form>
                </details>
            @endif
        @endcan
    </div>
@endsection