<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in - KSS School Management</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f3f4f6; margin: 0; display: flex; min-height: 100vh; align-items: center; justify-content: center; }
        .card { background: #fff; padding: 2rem; border-radius: 12px; width: 100%; max-width: 360px; box-shadow: 0 2px 12px rgba(0,0,0,.08); margin: 1rem; box-sizing: border-box; }
        h1 { font-size: 1.25rem; margin: 0 0 1.25rem; }
        label { display: block; font-size: .875rem; margin: .75rem 0 .25rem; }
        input { width: 100%; box-sizing: border-box; padding: .65rem; border: 1px solid #d1d5db; border-radius: 8px; font-size: 1rem; }
        button { width: 100%; margin-top: 1.25rem; padding: .7rem; border: 0; border-radius: 8px; background: #1d4ed8; color: #fff; font-size: 1rem; cursor: pointer; }
        .error { color: #b91c1c; font-size: .875rem; margin-bottom: .5rem; }
        .ok { background: #dcfce7; color: #166534; padding: .6rem .8rem; border-radius: 8px; margin-bottom: 1rem; font-size: .9rem; }
        .link { text-align: center; margin-top: 1rem; font-size: .9rem; }
    </style>
</head>
<body>
<form class="card" method="POST" action="{{ route('login') }}">
    @csrf
    <h1>KSS School Management</h1>

    @if (session('status'))
        <div class="ok">{{ session('status') }}</div>
    @endif

    @error('username')
        <div class="error">{{ $message }}</div>
    @enderror

    <label for="username">Username</label>
    <input id="username" name="username" value="{{ old('username') }}" autocomplete="username" autofocus required>

    <label for="password">Password</label>
    <input id="password" name="password" type="password" autocomplete="current-password" required>

    <button type="submit">Sign in</button>

    <div class="link"><a href="{{ route('activate') }}">I have an activation code</a></div>
</form>
</body>
</html>