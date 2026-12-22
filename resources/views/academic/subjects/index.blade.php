@extends('layouts.app')

@section('title', 'Subjects')

@section('content')
    <div class="row"><h1>Subjects</h1></div>

    @foreach ($errors->all() as $message)
        <div class="error">{{ $message }}</div>
    @endforeach

    @can('academic.manage')
        <details class="card">
            <summary><b>Add a subject</b></summary>
            <form method="POST" action="{{ route('subjects.store') }}">
                @csrf

                <label for="name">Name (example: Mathematics)</label>
                <input id="name" name="name" value="{{ old('name') }}" required>

                <label for="code">Code (example: MATH)</label>
                <input id="code" name="code" value="{{ old('code') }}" required>

                <label for="description">Description (optional)</label>
                <input id="description" name="description" value="{{ old('description') }}">

                <p><button type="submit">Add subject</button></p>
            </form>
        </details>
    @endcan

    @forelse ($subjects as $subject)
        <div class="card">
            <div class="row">
                <b>{{ $subject->name }} <small>{{ $subject->code }}</small></b>
                @unless ($subject->is_active) <span class="badge gray">Inactive</span> @endunless
            </div>

            @if ($subject->description)
                <p>{{ $subject->description }}</p>
            @endif

            @can('academic.manage')
                <div class="actions">
                    <form method="POST" action="{{ route('subjects.toggle', $subject) }}">
                        @csrf
                        <button type="submit" class="gray">{{ $subject->is_active ? 'Deactivate' : 'Activate' }}</button>
                    </form>
                </div>

                <details>
                    <summary>Edit subject</summary>
                    <form method="POST" action="{{ route('subjects.update', $subject) }}">
                        @csrf
                        @method('PUT')

                        <label>Name</label>
                        <input name="name" value="{{ $subject->name }}" required>

                        <label>Code</label>
                        <input name="code" value="{{ $subject->code }}" required>

                        <label>Description (optional)</label>
                        <input name="description" value="{{ $subject->description }}">

                        <p><button type="submit">Save</button></p>
                    </form>
                </details>
            @endcan
        </div>
    @empty
        <div class="card">No subjects yet.</div>
    @endforelse
@endsection