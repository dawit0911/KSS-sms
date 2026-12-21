@extends('layouts.app')

@section('title', 'New account')

@section('content')
    <form class="card" method="POST" action="{{ route('users.store') }}">
        @csrf
        <h1>New account</h1>

        @foreach (['name', 'username', 'email', 'roles'] as $field)
            @error($field)
                <div class="error">{{ $message }}</div>
            @enderror
        @endforeach
        @foreach ($errors->get('roles.*') as $messages)
            @foreach ($messages as $message)
                <div class="error">{{ $message }}</div>
            @endforeach
        @endforeach

        <label for="name">Full name</label>
        <input id="name" name="name" value="{{ old('name') }}" required>

        <label for="username">Username (letters, numbers, dot, dash, underscore)</label>
        <input id="username" name="username" value="{{ old('username') }}" autocomplete="off" required>

        <label for="email">Email (optional)</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}">

        <label>Role</label>
        @foreach ($roles as $role)
            <label class="check">
                <input type="checkbox" name="roles[]" value="{{ $role->slug }}" @checked(in_array($role->slug, old('roles', [])))>
                {{ $role->name }}
            </label>
        @endforeach

        <p>The account stays inactive until the person uses the one-time activation code you will get next.</p>
        <button type="submit">Create account</button>
    </form>
@endsection
