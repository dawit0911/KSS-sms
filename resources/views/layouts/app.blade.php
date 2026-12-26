<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') - KSS School Management</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f3f4f6; margin: 0; color: #111827; }
        header { background: #1e3a8a; color: #fff; padding: .75rem 1rem; display: flex; flex-wrap: wrap; gap: .75rem 1.5rem; align-items: center; }
        header a { color: #fff; text-decoration: none; margin-right: .75rem; }
        header form { margin-left: auto; }
        main { max-width: 900px; margin: 1rem auto; padding: 0 1rem; }
        h1 { font-size: 1.25rem; margin: 0; }
        .card { background: #fff; padding: 1.25rem; border-radius: 12px; box-shadow: 0 2px 12px rgba(0,0,0,.08); margin-bottom: 1rem; }
        .row { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; justify-content: space-between; margin-bottom: 1rem; }
        .scroll { overflow-x: auto; background: #fff; border-radius: 12px; }
        table { border-collapse: collapse; width: 100%; }
        th, td { text-align: left; padding: .6rem .75rem; border-bottom: 1px solid #e5e7eb; font-size: .9rem; }
        label { display: block; font-size: .875rem; margin: .75rem 0 .25rem; }
        input[type=text], input[type=password], input[type=email], input:not([type]) { width: 100%; box-sizing: border-box; padding: .6rem; border: 1px solid #d1d5db; border-radius: 8px; font-size: 1rem; }
        input[type=date], select { width: 100%; box-sizing: border-box; padding: .6rem; border: 1px solid #d1d5db; border-radius: 8px; font-size: 1rem; background: #fff; }
                input[type=number], textarea { width: 100%; box-sizing: border-box; padding: .6rem; border: 1px solid #d1d5db; border-radius: 8px; font-size: 1rem; font-family: inherit; }
        .check { display: block; margin: .35rem 0; }
        .btn, button { display: inline-block; padding: .55rem 1rem; border: 0; border-radius: 8px; background: #1d4ed8; color: #fff; font-size: .95rem; cursor: pointer; text-decoration: none; }
        .btn.gray, button.gray { background: #4b5563; }
        .btn.red, button.red { background: #b91c1c; }
        .ok { background: #dcfce7; color: #166534; padding: .75rem 1rem; border-radius: 8px; margin-bottom: 1rem; }
        .error { color: #b91c1c; font-size: .875rem; margin: .25rem 0; }
        .slip { border: 2px dashed #1d4ed8; background: #eff6ff; padding: 1rem; border-radius: 12px; margin-bottom: 1rem; }
        .code { font-size: 1.5rem; letter-spacing: .1em; font-family: ui-monospace, monospace; }
        .actions form { display: inline-block; margin: 0 .5rem .5rem 0; }
        .badge { display: inline-block; padding: .1rem .5rem; border-radius: 999px; font-size: .75rem; background: #e5e7eb; color: #374151; margin-right: .25rem; }
        .badge.green { background: #dcfce7; color: #166534; }
        .badge.gray { background: #f3f4f6; color: #6b7280; }
        details summary { cursor: pointer; margin: .5rem 0; }
        small { color: #6b7280; font-weight: normal; }
        @media print { header, .noprint { display: none; } body { background: #fff; } }
    </style>
</head>
<body>
<header>
    <strong>KSS School Management</strong>
    <nav>
        <a href="{{ route('dashboard') }}">Dashboard</a>
        @can('academic.view')
            <a href="{{ route('years.index') }}">Academic years</a>
            <a href="{{ route('classes.index') }}">Classes</a>
            <a href="{{ route('subjects.index') }}">Subjects</a>
            <a href="{{ route('class-subjects.index') }}">Class subjects</a>
        @endcan
        @can('teachers.view')
            <a href="{{ route('teachers.index') }}">Teachers</a>
        @endcan
        @can('students.view')
            <a href="{{ route('students.index') }}">Students</a>
        @endcan
        @can('guardians.view')
            <a href="{{ route('guardians.index') }}">Parents</a>
        @endcan
        @can('viewAny', \App\Models\User::class)
            <a href="{{ route('users.index') }}">Users</a>
        @endcan
        <a href="{{ route('password.edit') }}">My password</a>
    </nav>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="gray">Sign out</button>
    </form>
</header>
<main>
    @if (session('status'))
        <div class="ok noprint">{{ session('status') }}</div>
    @endif

    @yield('content')
</main>
</body>
</html>