@extends('layouts.app')

@section('title', 'Users')

@section('content')
    <div class="row">
        <h1>User accounts</h1>
        @can('create', \App\Models\User::class)
            <a class="btn" href="{{ route('users.create') }}">New account</a>
        @endcan
    </div>

    <form method="GET" class="row">
        <input name="q" value="{{ request('q') }}" placeholder="Search name or username">
        <button type="submit">Search</button>
    </form>

    <div class="scroll">
        <table>
            <thead>
                <tr><th>Name</th><th>Username</th><th>Roles</th><th>Status</th></tr>
            </thead>
            <tbody>
            @forelse ($users as $row)
                <tr>
                    <td><a href="{{ route('users.show', $row) }}">{{ $row->name }}</a></td>
                    <td>{{ $row->username }}</td>
                    <td>{{ $row->roles->pluck('name')->implode(', ') ?: '-' }}</td>
                    <td>{{ ucfirst($row->status) }}</td>
                </tr>
            @empty
                <tr><td colspan="4">No accounts found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <p>{{ $users->links() }}</p>
@endsection