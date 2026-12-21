@extends('layouts.app')

@section('title', 'Academic years')

@section('content')
    <div class="row">
        <h1>Academic years</h1>
    </div>

    @foreach ($errors->all() as $message)
        <div class="error">{{ $message }}</div>
    @endforeach

    @can('academic.manage')
        <details class="card">
            <summary><b>New academic year</b></summary>
            <form method="POST" action="{{ route('years.store') }}">
                @csrf
                <label for="name">Name (example: 2026/2027)</label>
                <input id="name" name="name" value="{{ old('name') }}" required>

                <label for="start_date">First day</label>
                <input id="start_date" name="start_date" type="date" value="{{ old('start_date') }}" required>

                <label for="end_date">Last day</label>
                <input id="end_date" name="end_date" type="date" value="{{ old('end_date') }}" required>

                <p><button type="submit">Create year</button></p>
            </form>
        </details>
    @endcan

    <div class="scroll">
        <table>
            <thead>
                <tr><th>Year</th><th>First day</th><th>Last day</th><th>Status</th></tr>
            </thead>
            <tbody>
            @forelse ($years as $year)
                <tr>
                    <td>
                        <a href="{{ route('years.show', $year) }}">{{ $year->name }}</a><br>
                        <small>{{ $year->ethiopianLabel() }}</small>
                    </td>
                    <td>@dual($year->start_date)</td>
                    <td>@dual($year->end_date)</td>
                    <td>
                        @if ($year->is_current) <span class="badge green">Current</span> @endif
                        @unless ($year->is_active) <span class="badge gray">Inactive</span> @endunless
                    </td>
                </tr>
            @empty
                <tr><td colspan="4">No academic years yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection