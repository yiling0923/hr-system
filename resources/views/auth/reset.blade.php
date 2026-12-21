<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Choose Password · LN HR</title>
    <link rel="stylesheet" href="{{ asset('css/hr.css') }}">
</head>
<body>
<div class="lgr lg6">
    <x-auth-panel title="Choose a new<br>password." :items="['At least 10 characters', 'Use letters and numbers', 'Only you will know it. HR cannot see or set it']" />
    <div class="lgm">
        <div class="lgw">
            <h2>Choose Your Password</h2>
            <div class="lgs">At least 10 characters, with letters and numbers.</div>
            @if ($errors->any())
                <div class="lg-err" role="alert"><x-ic name="alert" :size="18" /><b>{{ $errors->first() }}</b></div>
            @endif
            <form method="post" action="{{ route('password.update') }}" style="margin:14px 0 18px">@csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <div class="fld"><label for="email">E-mail</label><input id="email" name="email" type="email" value="{{ old('email', $email) }}" required></div>
                <div class="fld"><label for="password">New Password</label><input id="password" name="password" type="password" autocomplete="new-password" class="{{ $errors->has('password') ? 'bad' : '' }}" required></div>
                <div class="fld"><label for="password_confirmation">Repeat Password</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required></div>
                <button class="btn pri" style="width:100%">Save Password</button>
            </form>
        </div>
    </div>
</div>
</body>
</html>
