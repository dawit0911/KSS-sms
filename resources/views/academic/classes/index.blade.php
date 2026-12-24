@extends('layouts.app')

@section('title', 'Classes and sections')

@section('content')
    <div class="row"><h1>Classes and sections</h1></div>

    @foreach ($errors->all() as $message)
        <div class="error">{{ $message }}</div>
    @endforeach

    @can('academic.manage')
        <details class="card">
            <summary><b>Add classes</b></summary>
            <form method="POST" action="{{ route('classes.store') }}">
                @csrf
                <label for="names">Class names, one per line or separated by commas</label>
                <textarea id="names" name="names" rows="4" placeholder="Grade 1, Grade 2, Grade 3">{{ old('names') }}</textarea>
                <p><button type="submit">Add classes</button></p>
            </form>
        </details>
    @endcan

    @forelse ($classes as $class)
        <div class="card">
            <div class="row">
                <b>{{ $class->name }}</b>
                <div>
                    @if ($class->code) <span class="badge">{{ $class->code }}</span> @endif
                    @unless ($class->is_active) <span class="badge gray">Inactive</span> @endunless
                </div>
            </div>

            <p>
                Sections:
                @forelse ($class->sections as $section)
                                        <span class="badge {{ $section->is_active ? 'green' : 'gray' }}">{{ $section->name }}@if ($section->homeroomTeacher) <small>(homeroom: {{ $section->homeroomTeacher->full_name }})</small>@endif</span>
                @empty
                    none yet
                @endforelse
            </p>

            @can('academic.manage')
                <div class="actions">
                    <form method="POST" action="{{ route('classes.toggle', $class) }}">
                        @csrf
                        <button type="submit" class="gray">{{ $class->is_active ? 'Deactivate class' : 'Activate class' }}</button>
                    </form>
                </div>

                <details>
                    <summary>Edit class</summary>
                    <form method="POST" action="{{ route('classes.update', $class) }}">
                        @csrf
                        @method('PUT')

                        <label>Name</label>
                        <input name="name" value="{{ $class->name }}" required>

                        <label>Code (optional)</label>
                        <input name="code" value="{{ $class->code }}">

                        <label>Order in lists (smaller numbers first)</label>
                        <input name="sort_order" type="number" min="0" max="999" value="{{ $class->sort_order }}" required>

                        <label>Homeroom teacher</label>
                             <select name="homeroom_teacher">
                                 <option value="">None</option>
                                    @foreach ($teachers as $teacher)
                                        <option value="{{ $teacher->uuid }}" @selected($section->homeroomTeacher?->is($teacher))>{{ $teacher->full_name }}</option>
                                    @endforeach
                                </select>

                        <p><button type="submit">Save class</button></p>
                    </form>
                </details>

                <details>
                    <summary>Add sections</summary>
                    <form method="POST" action="{{ route('sections.store', $class) }}">
                        @csrf
                        <label>Section names, separated by commas or lines</label>
                        <textarea name="names" rows="2" placeholder="A, B, C"></textarea>
                        <p><button type="submit">Add sections</button></p>
                    </form>
                </details>

                @if ($class->sections->isNotEmpty())
                    <details>
                        <summary>Edit sections</summary>
                        @foreach ($class->sections as $section)
                            <form method="POST" action="{{ route('sections.update', $section) }}">
                                @csrf
                                @method('PUT')

                                <label>Name</label>
                                <input name="name" value="{{ $section->name }}" required>

                                <label>Code (optional)</label>
                                <input name="code" value="{{ $section->code }}">

                                <label>Capacity (optional)</label>
                                <input name="capacity" type="number" min="1" max="200" value="{{ $section->capacity }}">

                                <p><button type="submit">Save section {{ $section->name }}</button></p>
                            </form>

                            <form method="POST" action="{{ route('sections.toggle', $section) }}">
                                @csrf
                                <button type="submit" class="gray">{{ $section->is_active ? 'Deactivate' : 'Activate' }} section {{ $section->name }}</button>
                            </form>
                            <hr>
                        @endforeach
                    </details>
                @endif
            @endcan
        </div>
    @empty
        <div class="card">No classes yet.</div>
    @endforelse
@endsection