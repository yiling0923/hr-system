<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Choose Password · LN HR</title>
    <script>try{var t=localStorage.getItem('ln-hr-theme');if(t)document.documentElement.dataset.theme=t}catch(e){}</script>
    <link rel="stylesheet" href="{{ asset('css/hr.css') }}">
</head>
<body>
<div class="lgr"><div class="lgm" style="width:100%"><div class="lgw">
    <h2>Choose Your Password</h2>
    <div class="lgs">At least 10 characters, with letters and numbers. Only you will know it: HR cannot see or set it.</div>
    <form method="post" action="{{ route('password.update') }}" style="margin:14px 0 18px">@csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="fld"><label for="email">E-mail</label><input id="email" name="email" type="email" value="{{ old('email', $email) }}" required>@error('email')<div class="ferr">{{ $message }}</div>@enderror</div>
        <div class="fld"><label for="password">New Password</label><input id="password" name="password" type="password" autocomplete="new-password" required>@error('password')<div class="ferr">{{ $message }}</div>@enderror</div>
        <div class="fld"><label for="password_confirmation">Repeat Password</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required></div>
        <button class="btn pri" style="width:100%">Save Password</button>
    </form>
</div></div></div>
</body>
</html>
