<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Forgot Password · LN HR</title>
    <script>try{var t=localStorage.getItem('ln-hr-theme');if(t)document.documentElement.dataset.theme=t}catch(e){}</script>
    <link rel="stylesheet" href="{{ asset('css/hr.css') }}">
</head>
<body>
<div class="lgr"><div class="lgm" style="width:100%"><div class="lgw">
    <h2>Forgot Password</h2>
    <div class="lgs">Enter your work e-mail. If it has a login, we send a link to choose a new password.</div>
    @if (session('status'))<div class="note blue" style="margin:12px 0">{{ session('status') }}</div>@endif
    <form method="post" action="{{ route('password.email') }}" style="margin:14px 0 18px">@csrf
        <div class="fld"><label for="email">E-mail</label><input id="email" name="email" type="email" value="{{ old('email') }}" autofocus required>@error('email')<div class="ferr">{{ $message }}</div>@enderror</div>
        <button class="btn pri" style="width:100%">Send Link</button>
    </form>
    <a class="lnk" href="{{ route('login') }}">Back to sign in</a>
</div></div></div>
</body>
</html>
