@extends('layouts.app')

@section('title', 'Parents and guardians')

@section('content')
    <div class="row">
        <h1>Parents and guardians</h1>
        @can('guardians.manage')
            <a class="btn" href="{{ route('guardians.create') }}">Add guardian</a>
        @endcan
    </div>

    <form method="GET" class="card">
        <label for="q">Search name or phone number</label>
        <input id="q" name="q" value="{{ request('q') }}">

        <label for="status">Status</label>
        <select id="status" name="status">
            <option value="">All</option>
            <option value="active" @selected(request('status') === 'active')>Active</option>
            <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
        </select>

        <p><button type="submit">Filter</button></p>
    </form>

    <div class="scroll">
        <table>
            <thead>
                <tr><th>Name</th><th>Phone</th><th>Students</th><th>Status</th></tr>
            </thead>
            <tbody>
            @forelse ($guardians as $row)
                <tr>
                    <td><a href="{{ route('guardians.show', $row) }}">{{ $row->full_name }}</a></td>
                    <td>{{ $row->phone }}</td>
                    <td>{{ $row->students_count }}</td>
                    <td>{{ $row->is_active ? 'Active' : 'Inactive' }}</td>
                </tr>
            @empty
                <tr><td colspan="4">No guardians found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <p>{{ $guardians->links() }}</p>
@endsection