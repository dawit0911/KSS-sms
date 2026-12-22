@extends('layouts.app')

@section('title', 'Class subjects')

@section('content')
    <div class="row"><h1>Subjects taught in each class</h1></div>

    @foreach ($errors->all() as $message)
        <div class="error">{{ $message }}</div>
    @endforeach

    @if (! $year)
        <div class="card">Create an academic year first.</div>
    @else
        <form method="GET" class="card">
            <label for="year">Academic year</label>
            <select id="year" name="year" onchange="this.form.submit()">
                @foreach ($years as $option)
                    <option value="{{ $option->uuid }}" @selected($option->is($year))>
                        {{ $option->name }} ({{ $option->ethiopianLabel() }}){{ $option->is_current ? ' - current' : '' }}
                    </option>
                @endforeach
            </select>
            <noscript><p><button type="submit">Show</button></p></noscript>
        </form>

        @can('academic.manage')
            @if ($years->count() > 1)
                <form method="POST" action="{{ route('class-subjects.copy', $year) }}" class="card">
                    @csrf
                    <label for="from">Copy subjects from another year (only adds what is missing)</label>
                    <select id="from" name="from">
                        @foreach ($years->where('id', '!=', $year->id) as $other)
                            <option value="{{ $other->uuid }}">{{ $other->name }}</option>
                        @endforeach
                    </select>
                    <p><button type="submit">Copy subjects</button></p>
                </form>
            @endif
        @endcan

        @forelse ($classes as $class)
            <form class="card" method="POST" action="{{ route('class-subjects.sync', [$year, $class]) }}">
                @csrf
                @method('PUT')

                <b>{{ $class->name }}</b>

                @forelse ($subjects as $subject)
                    <label class="check">
                        <input type="checkbox" name="subjects[]" value="{{ $subject->uuid }}"
                            @checked(in_array($subject->id, $assigned[$class->id] ?? [], true))
                            @disabled(auth()->user()->cannot('academic.manage'))>
                        {{ $subject->name }} <small>{{ $subject->code }}</small>
                    </label>
                @empty
                    <p>Add subjects first.</p>
                @endforelse

                @can('academic.manage')
                    <p><button type="submit">Save {{ $class->name }}</button></p>
                @endcan
            </form>
        @empty
            <div class="card">Add classes first.</div>
        @endforelse
    @endif
@endsection