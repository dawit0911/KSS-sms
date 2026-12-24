@extends('layouts.app')

@section('title', 'Add teacher')

@section('content')
    <form class="card" method="POST" action="{{ route('teachers.store') }}">
        @csrf
        <h1>Add teacher</h1>

        @foreach ($errors->all() as $message)
            <div class="error">{{ $message }}</div>
        @endforeach

        @include('teachers._form')

        <p><button type="submit">Add teacher</button></p>
    </form>
@endsection