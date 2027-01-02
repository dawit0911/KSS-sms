@extends('layouts.app')

@section('title', 'Import preview')

@section('content')
    @foreach ($errors->all() as $message)
        <div class="error">{{ $message }}</div>
    @endforeach

    <div class="card">
        <div class="row">
            <h1>{{ $batch->file_name }}</h1>
            <span class="badge {{ $batch->status === 'imported' ? 'green' : 'gray' }}">{{ ucfirst($batch->status) }}</span>
        </div>

        <p>Academic year: <b>{{ $batch->academicYear->name }}</b> &middot; Default calendar: <b>{{ ucfirst($batch->default_calendar) }}</b></p>
        <p>
            Rows: <b>{{ $batch->total_rows }}</b> &middot;
            Ready: <b>{{ $batch->valid_rows }}</b> &middot;
            With errors: <b>{{ $batch->error_rows }}</b> &middot;
            With warnings: <b>{{ $batch->warning_rows }}</b>
            @if ($batch->status === 'imported')
                &middot; Imported: <b>{{ $batch->imported_rows }}</b>
            @endif
        </p>

        @if ($batch->status === 'analysed')
            @if ((int) $batch->error_rows === 0)
                <p><b>Ready to import.</b> {{ $batch->valid_rows }} students will be created and enrolled. Look at the sample below first, especially the dates.</p>

                <form method="POST" action="{{ route('imports.confirm', $batch) }}">
                    @csrf
                    <button type="submit">Import {{ $batch->valid_rows }} students</button>
                </form>
            @else
                <p><b>Nothing will be imported until every error is fixed.</b> Correct the file and upload it again.</p>
            @endif

            <form method="POST" action="{{ route('imports.discard', $batch) }}">
                @csrf
                <button type="submit" class="gray">Discard this preview</button>
            </form>
        @elseif ($batch->status === 'imported')
            <p>Imported {{ $batch->imported_at?->diffForHumans() }}. The copied personal data was deleted from the preview.</p>
            <p><a href="{{ route('students.index') }}">Open the students list</a></p>
        @else
            <p>This preview was discarded.</p>
        @endif

        <p><a href="{{ route('imports.students.index') }}">Back to imports</a></p>
    </div>

    @if ($errorRows->isNotEmpty())
        <div class="card">
            <h1>Errors (showing {{ $errorRows->count() }} of {{ $batch->error_rows }} rows)</h1>

            <div class="scroll">
                <table>
                    <thead>
                        <tr><th>Row</th><th>Admission no.</th><th>Problems</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($errorRows as $row)
                        <tr>
                            <td>{{ $row->row_number }}</td>
                            <td>{{ $row->data['admission_number'] ?? '-' }}</td>
                            <td>
                                @foreach ($row->errors as $message)
                                    {{ $message }}<br>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($warningRows->isNotEmpty())
        <div class="card">
            <h1>Warnings (these do not block the import)</h1>

            <div class="scroll">
                <table>
                    <thead>
                        <tr><th>Row</th><th>Admission no.</th><th>Note</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($warningRows as $row)
                        <tr>
                            <td>{{ $row->row_number }}</td>
                            <td>{{ $row->data['admission_number'] ?? '-' }}</td>
                            <td>
                                @foreach ($row->warnings as $message)
                                    {{ $message }}<br>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($sample->isNotEmpty())
        <div class="card">
            <h1>Sample of the first {{ $sample->count() }} ready rows</h1>

            <div class="scroll">
                <table>
                    <thead>
                        <tr><th>Row</th><th>Admission no.</th><th>Name</th><th>Gender</th><th>Birth date</th><th>Class and section</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($sample as $row)
                        <tr>
                            <td>{{ $row['row'] }}</td>
                            <td>{{ $row['admission_number'] }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td>{{ $row['gender'] }}</td>
                            <td>{{ $row['birth'] }}</td>
                            <td>{{ $row['place'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection