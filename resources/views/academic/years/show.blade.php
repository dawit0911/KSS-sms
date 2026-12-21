@extends('layouts.app')

@section('title', $year->name)

@section('content')
    @foreach ($errors->all() as $message)
        <div class="error">{{ $message }}</div>
    @endforeach

    <div class="card">
        <div class="row">
            <h1>{{ $year->name }} <small>{{ $year->ethiopianLabel() }}</small></h1>
            <div>
                @if ($year->is_current) <span class="badge green">Current</span> @endif
                @unless ($year->is_active) <span class="badge gray">Inactive</span> @endunless
            </div>
        </div>

        <p>First day: @dual($year->start_date)</p>
        <p>Last day: @dual($year->end_date)</p>

        @can('academic.manage')
            <div class="actions">
                @unless ($year->is_current)
                    <form method="POST" action="{{ route('years.current', $year) }}">
                        @csrf
                        <button type="submit">Make current year</button>
                    </form>
                @endunless

                <form method="POST" action="{{ route('years.toggle', $year) }}">
                    @csrf
                    <button type="submit" class="gray">{{ $year->is_active ? 'Deactivate' : 'Activate' }}</button>
                </form>
            </div>

            <details>
                <summary>Edit year</summary>
                <form method="POST" action="{{ route('years.update', $year) }}">
                    @csrf
                    @method('PUT')

                    <label>Name</label>
                    <input name="name" value="{{ $year->name }}" required>

                    <label>First day</label>
                    <input name="start_date" type="date" value="{{ $year->start_date->toDateString() }}" required>

                    <label>Last day</label>
                    <input name="end_date" type="date" value="{{ $year->end_date->toDateString() }}" required>

                    <p><button type="submit">Save</button></p>
                </form>
            </details>
        @endcan
    </div>

    <div class="row"><h1>Semesters</h1></div>

    @forelse ($year->terms as $term)
        <div class="card">
            <div class="row">
                <b>{{ $term->name }}</b>
                <div>
                    @if ($term->is_current) <span class="badge green">Current</span> @endif
                    @unless ($term->is_active) <span class="badge gray">Inactive</span> @endunless
                </div>
            </div>

            <p>@dual($term->start_date)<br>to @dual($term->end_date)</p>

            @can('academic.manage')
                <div class="actions">
                    @if ($year->is_current && $term->is_active && ! $term->is_current)
                        <form method="POST" action="{{ route('terms.current', $term) }}">
                            @csrf
                            <button type="submit">Make current semester</button>
                        </form>
                    @endif

                    <form method="POST" action="{{ route('terms.toggle', $term) }}">
                        @csrf
                        <button type="submit" class="gray">{{ $term->is_active ? 'Deactivate' : 'Activate' }}</button>
                    </form>
                </div>

                <details>
                    <summary>Edit semester</summary>
                    <form method="POST" action="{{ route('terms.update', $term) }}">
                        @csrf
                        @method('PUT')

                        <label>Name</label>
                        <select name="name">
                            @foreach ($termNames as $name)
                                <option value="{{ $name }}" @selected($term->name === $name)>{{ $name }}</option>
                            @endforeach
                        </select>

                        <label>First day</label>
                        <input name="start_date" type="date" value="{{ $term->start_date->toDateString() }}" required>

                        <label>Last day</label>
                        <input name="end_date" type="date" value="{{ $term->end_date->toDateString() }}" required>

                        <p><button type="submit">Save</button></p>
                    </form>
                </details>
            @endcan
        </div>
    @empty
        <div class="card">No semesters yet.</div>
    @endforelse

    @can('academic.manage')
        @if ($year->terms->count() < count($termNames))
            <details class="card">
                <summary><b>Add a semester</b></summary>
                <form method="POST" action="{{ route('terms.store', $year) }}">
                    @csrf

                    <label for="term_name">Semester</label>
                    <select id="term_name" name="name">
                        @foreach ($termNames as $name)
                            <option value="{{ $name }}" @selected(old('name') === $name)>{{ $name }}</option>
                        @endforeach
                    </select>

                    <label for="term_start">First day</label>
                    <input id="term_start" name="start_date" type="date" value="{{ old('start_date') }}" required>

                    <label for="term_end">Last day</label>
                    <input id="term_end" name="end_date" type="date" value="{{ old('end_date') }}" required>

                    <p><button type="submit">Add semester</button></p>
                </form>
            </details>
        @endif
    @endcan
@endsection