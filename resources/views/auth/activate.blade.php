<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Activate account - KSS School Management</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f3f4f6; margin: 0; display: flex; min-height: 100vh; align-items: center; justify-content: center; }
        .card { background: #fff; padding: 2rem; border-radius: 12px; width: 100%; max-width: 380px; box-shadow: 0 2px 12px rgba(0,0,0,.08); margin: 1rem; box-sizing: border-box; }
        h1 { font-size: 1.25rem; margin: 0 0 .5rem; }
        p { font-size: .9rem; color: #4b5563; margin: 0 0 1rem; }
        label { display: block; font-size: .875rem; margin: .75rem 0 .25rem; }
        input { width: 100%; box-sizing: border-box; padding: .65rem; border: 1px solid #d1d5db; border-radius: 8px; font-size: 1rem; }
        button { width: 100%; margin-top: 1.25rem; padding: .7rem; border: 0; border-radius: 8px; background: #1d4ed8; color: #fff; font-size: 1rem; cursor: pointer; }
        .error { color: #b91c1c; font-size: .875rem; margin: .25rem 0; }
        .link { text-align: center; margin-top: 1rem; font-size: .9rem; }
    </style>
</head>
<body>
<form class="card" method="POST" action="{{ route('activate') }}">
    @csrf
    <h1>Activate your account</h1>
    <p>Enter the username and activation code from your slip, then choose a password (at least 12 characters, with upper and lower case letters and a number).</p>

    @foreach (['code', 'username', 'password'] as $field)
        @error($field)
            <div class="error">{{ $message }}</div>
        @enderror
    @endforeach

    <label for="username">Username</label>
    <input id="username" name="username" value="{{ old('username') }}" autocomplete="username" required>

    <label for="code">Activation code</label>
    <input id="code" name="code" value="{{ old('code') }}" autocomplete="off" required>

    <label for="password">New password</label>
    <input id="password" name="password" type="password" autocomplete="new-password" required>

    <label for="password_confirmation">Confirm password</label>
    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>

    <button type="submit">Set password</button>

    <div class="link"><a href="{{ route('login') }}">Back to sign in</a></div>
</form>
</body>
</html>