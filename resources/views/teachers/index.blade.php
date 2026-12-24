@extends('layouts.app')

@section('title', 'Teachers')

@section('content')
    <div class="row">
        <h1>Teachers</h1>
        @can('teachers.manage')
            <a class="btn" href="{{ route('teachers.create') }}">Add teacher</a>
        @endcan
    </div>

    <form method="GET" class="card">
        <label for="q">Search name or employee number</label>
        <input id="q" name="q" value="{{ request('q') }}">

        <label for="status">Status</label>
        <select id="status" name="status">
            <option value="">All</option>
            @foreach ($statuses as $option)
                <option value="{{ $option }}" @selected(request('status') === $option)>{{ ucfirst(str_replace('_', ' ', $option)) }}</option>
            @endforeach
        </select>

        <p><button type="submit">Filter</button></p>
    </form>

    <div class="scroll">
        <table>
            <thead>
                <tr><th>Employee no.</th><th>Name</th><th>Phone</th><th>Status</th></tr>
            </thead>
            <tbody>
            @forelse ($teachers as $row)
                <tr>
                    <td>{{ $row->employee_number }}</td>
                    <td><a href="{{ route('teachers.show', $row) }}">{{ $row->full_name }}</a></td>
                    <td>{{ $row->phone ?: '-' }}</td>
                    <td>{{ ucfirst(str_replace('_', ' ', $row->employment_status)) }}</td>
                </tr>
            @empty
                <tr><td colspan="4">No teachers found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <p>{{ $teachers->links() }}</p>
@endsection