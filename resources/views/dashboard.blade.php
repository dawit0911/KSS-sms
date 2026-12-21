@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <div class="card">
        <h1>Welcome, {{ auth()->user()->name }}</h1>
        <p>Roles: {{ auth()->user()->roles->pluck('name')->implode(', ') ?: 'none' }}</p>
    </div>
@endsection