@extends('layouts.app')

@section('title', $account->name)

@section('content')
    @if (session('activation_code'))
        <div class="slip">
            <strong>Activation slip</strong> (shown only once)
            <p>Name: <b>{{ $account->name }}</b></p>
            <p>Username: <b>{{ $account->username }}</b></p>
            <p>Activation code: <b class="code">{{ session('activation_code') }}</b></p>
            <p>Valid for {{ config('kss.activation_ttl_days') }} days. Activate at: {{ route('activate') }}</p>
            <button type="button" class="noprint" onclick="window.print()">Print slip</button>
        </div>
    @endif

    @error('account')
        <div class="error">{{ $message }}</div>
    @enderror

    <div class="card">
        <h1>{{ $account->name }}</h1>
        <p>Username: <b>{{ $account->username }}</b></p>
        <p>Status: <b>{{ ucfirst($account->status) }}</b></p>
        <p>Roles: {{ $account->roles->pluck('name')->implode(', ') ?: '-' }}</p>
        <p>Last sign-in: {{ $account->last_login_at?->diffForHumans() ?? 'never' }}</p>
    </div>

    <div class="card actions noprint">
        @can('reissueCode', $account)
            @if ($account->status !== 'suspended')
                <form method="POST" action="{{ route('users.code', $account) }}">
                    @csrf
                    <button type="submit">{{ $account->status === 'pending' ? 'Issue new activation code' : 'Issue password reset code' }}</button>
                </form>
            @endif
        @endcan

        @can('suspend', $account)
            @if ($account->status === 'suspended')
                <form method="POST" action="{{ route('users.reactivate', $account) }}">
                    @csrf
                    <button type="submit">Reactivate account</button>
                </form>
            @else
                <form method="POST" action="{{ route('users.suspend', $account) }}">
                    @csrf
                    <button type="submit" class="red">Suspend account</button>
                </form>
            @endif
        @endcan
    </div>

    @can('assignRoles', $account)
        <form class="card noprint" method="POST" action="{{ route('users.roles', $account) }}">
            @csrf
            @method('PUT')
            <h1>Roles</h1>

            @foreach ($errors->get('roles') as $message)
                <div class="error">{{ $message }}</div>
            @endforeach
            @foreach ($errors->get('roles.*') as $messages)
                @foreach ($messages as $message)
                    <div class="error">{{ $message }}</div>
                @endforeach
            @endforeach

            @foreach ($allowedRoles as $role)
                <label class="check">
                    <input type="checkbox" name="roles[]" value="{{ $role->slug }}" @checked($account->roles->contains('id', $role->id))>
                    {{ $role->name }}
                </label>
            @endforeach

            <p><button type="submit">Save roles</button></p>
        </form>
    @endcan
@endsection