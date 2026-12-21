@extends('layouts.app')

@section('title', 'My password')

@section('content')
    <form class="card" method="POST" action="{{ route('password.update') }}">
        @csrf
        @method('PUT')
        <h1>Change my password</h1>

        @foreach (['current_password', 'password'] as $field)
            @error($field)
                <div class="error">{{ $message }}</div>
            @enderror
        @endforeach

        <label for="current_password">Current password</label>
        <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>

        <label for="password">New password (12+ characters, upper and lower case, a number)</label>
        <input id="password" name="password" type="password" autocomplete="new-password" required>

        <label for="password_confirmation">Confirm new password</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>

        <p><button type="submit">Change password</button></p>
    </form>
@endsection