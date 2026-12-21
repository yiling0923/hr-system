<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Forgot Password · LN HR</title>
    <link rel="stylesheet" href="{{ asset('css/hr.css') }}">
</head>
<body>
<div class="lgr lg6">
    <x-auth-panel title="Forgot your password?<br>It happens." :items="['Enter your work e-mail', 'We send you a secure link', 'Choose a new password', 'Only you will know it. HR cannot see it']" />
    <div class="lgm">
        <div class="lgw">
            <a class="lg-back" href="{{ route('login') }}">← Back to sign in</a>
            <h2>Reset Your Password</h2>
            <div class="lgs">Enter your work e-mail. If it has a login, we send a link to choose a new password.</div>
            @if (session('status'))
                <div class="lg-ok" role="status"><x-ic name="check" :size="18" /><div><b>Check your inbox</b><div class="small">{{ session('status') }}</div></div></div>
            @endif
            @if ($errors->any())
                <div class="lg-err" role="alert"><x-ic name="alert" :size="18" /><b>{{ $errors->first() }}</b></div>
            @endif
            <form method="post" action="{{ route('password.email') }}" style="margin:14px 0 18px">@csrf
                <div class="fld"><label for="email">E-mail</label><input id="email" name="email" type="email" class="{{ $errors->any() ? 'bad' : '' }}" value="{{ old('email') }}" autofocus required></div>
                <button class="btn pri" style="width:100%">Send Reset Link</button>
            </form>
        </div>
    </div>
</div>
</body>
</html>
