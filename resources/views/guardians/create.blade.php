@extends('layouts.app')

@section('title', 'Add guardian')

@section('content')
    <form class="card" method="POST" action="{{ route('guardians.store') }}">
        @csrf
        <h1>Add guardian</h1>

        @foreach ($errors->all() as $message)
            <div class="error">{{ $message }}</div>
        @endforeach

        @include('guardians._form')

        <p><button type="submit">Add guardian</button></p>
    </form>
@endsection