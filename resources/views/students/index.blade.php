@extends('layouts.app')

@section('title', 'Students')

@section('content')
    <div class="row">
        <h1>Students</h1>
        <div>
            @can('students.import')
                <a class="btn gray" href="{{ route('imports.students.index') }}">Import from Excel</a>
            @endcan
            @can('create', \App\Models\Student::class)
                <a class="btn" href="{{ route('students.create') }}">Register student</a>
            @endcan
        </div>
    </div>
    <form method="GET" class="card">
        <label for="q">Search name or admission number</label>
        <input id="q" name="q" value="{{ request('q') }}">

        <label for="section">Class and section ({{ $year?->name ?? 'no current year' }})</label>
        <select id="section" name="section">
            <option value="">All</option>
            @foreach ($sections as $option)
                <option value="{{ $option->uuid }}" @selected(request('section') === $option->uuid)>
                    {{ $option->schoolClass->name }} - {{ $option->name }}
                </option>
            @endforeach
        </select>

        <label for="status">Status</label>
        <select id="status" name="status">
            <option value="">All</option>
            @foreach ($statuses as $option)
                <option value="{{ $option }}" @selected(request('status') === $option)>{{ ucfirst($option) }}</option>
            @endforeach
        </select>

        <p><button type="submit">Filter</button></p>
    </form>

    <div class="scroll">
        <table>
            <thead>
                <tr><th>Admission no.</th><th>Name</th><th>Class and section</th><th>Status</th></tr>
            </thead>
            <tbody>
            @forelse ($students as $row)
                @php($enrollment = $row->enrollments->first())
                <tr>
                    <td>{{ $row->admission_number }}</td>
                    <td><a href="{{ route('students.show', $row) }}">{{ $row->full_name }}</a></td>
                    <td>{{ $enrollment ? $enrollment->schoolClass->name.' - '.$enrollment->section->name : '-' }}</td>
                    <td>{{ ucfirst($row->status) }}</td>
                </tr>
            @empty
                <tr><td colspan="4">No students found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <p>{{ $students->links() }}</p>
@endsection