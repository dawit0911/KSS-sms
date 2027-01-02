@extends('layouts.app')

@section('title', 'Import students')

@section('content')
    <div class="row"><h1>Import students from Excel</h1></div>

    @foreach ($errors->all() as $message)
        <div class="error">{{ $message }}</div>
    @endforeach

    <div class="card">
        <p><b>1.</b> <a href="{{ route('imports.students.template') }}">Download the template</a> and fill it in. It lists your real classes and sections.</p>
        <p><b>2.</b> Upload the file. You will see a preview first, and nothing is created until you confirm.</p>

        <form method="POST" action="{{ route('imports.students.store') }}" enctype="multipart/form-data">
            @csrf

            <label for="file">Excel file (.xlsx, up to {{ config('kss.import_max_rows') }} students)</label>
            <input id="file" name="file" type="file" accept=".xlsx" required>

            <label for="year">Enroll the students in academic year</label>
            <select id="year" name="year">
                @foreach ($years as $year)
                    <option value="{{ $year->uuid }}" @selected($year->is_current)>{{ $year->name }}{{ $year->is_current ? ' - current' : '' }}</option>
                @endforeach
            </select>

            <label for="calendar">Dates in this file are usually in the</label>
            <select id="calendar" name="calendar">
                <option value="gregorian">Normal (Gregorian) calendar</option>
                <option value="ethiopian">Ethiopian calendar</option>
            </select>
            <small>A calendar column in the file overrides this for a single row.</small>

            <p><button type="submit">Check the file</button></p>
        </form>
    </div>

    <div class="card">
        <h1>Recent imports</h1>

        <div class="scroll">
            <table>
                <thead>
                    <tr><th>File</th><th>Year</th><th>Rows</th><th>Errors</th><th>Status</th></tr>
                </thead>
                <tbody>
                @forelse ($batches as $batch)
                    <tr>
                        <td><a href="{{ route('imports.show', $batch) }}">{{ $batch->file_name }}</a></td>
                        <td>{{ $batch->academicYear->name }}</td>
                        <td>{{ $batch->total_rows }}</td>
                        <td>{{ $batch->error_rows }}</td>
                        <td>{{ ucfirst($batch->status) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">No imports yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection