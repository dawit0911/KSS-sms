@extends('layouts.app')

@section('title', 'Register student')

@section('content')
    <form class="card" method="POST" action="{{ route('students.store') }}">
        @csrf
        <h1>Register student</h1>

        @foreach ($errors->all() as $message)
            <div class="error">{{ $message }}</div>
        @endforeach

        @include('students._form')

        @if ($canEnroll)
            <label for="section">Enroll now in {{ $year?->name ?? 'the current year (none set)' }}</label>
            <select id="section" name="section">
                <option value="">Do not enroll yet</option>
                @foreach ($sections as $option)
                    <option value="{{ $option->uuid }}" @selected(old('section') === $option->uuid)>
                        {{ $option->schoolClass->name }} - {{ $option->name }}
                    </option>
                @endforeach
            </select>
        @endif

        @if ($canCreateAccount)
            <label class="check">
                <input type="checkbox" name="create_account" value="1" @checked(old('create_account', '1'))>
                Create a login account and activation slip
            </label>

            <label for="username">Username (leave empty to use the admission number)</label>
            <input id="username" name="username" value="{{ old('username') }}" autocomplete="off">
        @endif

        <p><button type="submit">Register student</button></p>
    </form>
@endsection