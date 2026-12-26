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
            <div class="card">
                <b>{{ $guardian->full_name }}</b>
                <span class="badge">{{ $guardian->pivot->relationship }}</span>
                <span class="badge {{ $guardian->pivot->status === 'verified' ? 'green' : 'gray' }}">{{ ucfirst($guardian->pivot->status) }}</span>
                @if ($guardian->pivot->is_primary_contact) <span class="badge">Primary contact</span> @endif
                @unless ($guardian->pivot->can_receive_notifications) <span class="badge gray">No notifications</span> @endunless
                @unless ($guardian->is_active) <span class="badge gray">Guardian inactive</span> @endunless

                <p>Phone: {{ $guardian->phone }}</p>

                @can('guardians.view')
                    <p><a href="{{ route('guardians.show', $guardian) }}">Open guardian</a></p>
                @endcan

                @can('guardians.verify_links')
                    <div class="actions">
                        @if ($guardian->pivot->status !== 'verified' && $guardian->is_active)
                            <form method="POST" action="{{ route('guardian-links.verify', [$student, $guardian]) }}">
                                @csrf
                                <label class="check">
                                    <input type="checkbox" name="identity_checked" value="1">
                                    I checked this person's identity in person
                                </label>
                                <button type="submit">Verify link</button>
                            </form>
                        @endif

                        @if ($guardian->pivot->status !== 'revoked')
                            <form method="POST" action="{{ route('guardian-links.revoke', [$student, $guardian]) }}">
                                @csrf
                                <button type="submit" class="red">Revoke link</button>
                            </form>
                        @endif
                    </div>
                @endcan

                @can('guardians.manage')
                    @if ($guardian->pivot->status !== 'revoked')
                        <details>
                            <summary>Edit link</summary>
                            <form method="POST" action="{{ route('guardian-links.update', [$student, $guardian]) }}">
                                @csrf
                                @method('PUT')

                                <label>Relationship</label>
                                <select name="relationship">
                                    @foreach (\App\Services\GuardianService::RELATIONSHIPS as $option)
                                        <option value="{{ $option }}" @selected($guardian->pivot->relationship === $option)>{{ $option }}</option>
                                    @endforeach
                                </select>

                                <label class="check">
                                    <input type="checkbox" name="is_primary_contact" value="1" @checked($guardian->pivot->is_primary_contact)>
                                    Primary contact
                                </label>
                                <label class="check">
                                    <input type="checkbox" name="can_receive_notifications" value="1" @checked($guardian->pivot->can_receive_notifications)>
                                    Receives notifications
                                </label>

                                <p><button type="submit">Save link</button></p>
                            </form>
                        </details>
                    @endif
                @endcan
            </div>
        @empty
            <p>No parents or guardians linked yet.</p>
        @endforelse

        @can('guardians.manage')
            @if ($student->status === 'active')
                <details>
                    <summary><b>Add a new parent or guardian</b></summary>
                    <form method="POST" action="{{ route('guardian-links.new', $student) }}">
                        @csrf

                        <label>First name</label>
                        <input name="first_name" required>

                        <label>Father's name (middle, optional)</label>
                        <input name="middle_name">

                        <label>Grandfather's name (last)</label>
                        <input name="last_name" required>

                        <label>Phone number</label>
                        <input name="phone" required>

                        <label>Relationship</label>
                        <select name="relationship">
                            @foreach (\App\Services\GuardianService::RELATIONSHIPS as $option)
                                <option value="{{ $option }}">{{ $option }}</option>
                            @endforeach
                        </select>

                        <label class="check"><input type="checkbox" name="is_primary_contact" value="1"> Primary contact</label>
                        <label class="check"><input type="checkbox" name="can_receive_notifications" value="1" checked> Receives notifications</label>
                        <label class="check"><input type="checkbox" name="confirm_new" value="1"> This is a different person (only if the phone matches another guardian)</label>

                        <p><button type="submit">Add and link</button></p>
                    </form>
                </details>

                <details>
                    <summary><b>Link an existing parent (for example a brother or sister's parent)</b></summary>
                    <form method="POST" action="{{ route('guardian-links.existing', $student) }}">
                        @csrf

                        <label>Parent's phone number</label>
                        <input name="phone" required>

                        <label>Relationship</label>
                        <select name="relationship">
                            @foreach (\App\Services\GuardianService::RELATIONSHIPS as $option)
                                <option value="{{ $option }}">{{ $option }}</option>
                            @endforeach
                        </select>

                        <label class="check"><input type="checkbox" name="is_primary_contact" value="1"> Primary contact</label>
                        <label class="check"><input type="checkbox" name="can_receive_notifications" value="1" checked> Receives notifications</label>

                        <p><button type="submit">Link parent</button></p>
                    </form>
                </details>
            @endif
        @endcan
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