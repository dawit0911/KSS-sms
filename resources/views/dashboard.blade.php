<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard - KSS School Management</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f3f4f6; margin: 0; padding: 1rem; }
        .card { background: #fff; padding: 1.5rem; border-radius: 12px; max-width: 560px; margin: 2rem auto; box-shadow: 0 2px 12px rgba(0,0,0,.08); }
        h1 { font-size: 1.25rem; margin: 0 0 .75rem; }
        button { padding: .6rem 1rem; border: 0; border-radius: 8px; background: #374151; color: #fff; cursor: pointer; }
    </style>
</head>
<body>
<div class="card">
    <h1>Welcome, {{ auth()->user()->name }}</h1>
    <p>Roles: {{ auth()->user()->roles->pluck('name')->implode(', ') ?: 'none' }}</p>

    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit">Sign out</button>
    </form>
</div>
</body>
</html>