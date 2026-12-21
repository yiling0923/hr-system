<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Sign In · LN HR</title>
        <link rel="stylesheet" href="{{ asset('css/hr.css') }}">
</head>
<body>
<div class="lgr lg6">
    <x-auth-panel title="Work made<br>simple for everyone." :items="['Request leave in two clicks', 'Track claims from submit to paid', 'See your payslips any time', 'Onboarding steps, never missed']" />
    <div class="lgm">
        <div class="lgw">
            @if ($demo)<span class="lgd"><i></i>Demo Mode</span>@endif
            <h2>Welcome Back</h2>
            <div class="lgs">Sign in with your work e-mail.</div>
            @if (session('status'))<div class="note blue" style="margin:12px 0">{{ session('status') }}</div>@endif
            <form method="post" action="{{ url('/login') }}" style="margin:14px 0 18px">
                @csrf
                @if ($errors->any())
                    <div class="lg-err" role="alert"><x-ic name="alert" :size="18" /><b>{{ $errors->first() }}</b></div>
                @endif
                <div class="fld"><label for="email">E-mail</label><input id="email" name="email" type="email" class="{{ $errors->any() ? 'bad' : '' }}" value="{{ old('email') }}" autocomplete="username" autofocus required></div>
                <div class="fld"><label for="password">Password</label><input id="password" name="password" type="password" class="{{ $errors->any() ? 'bad' : '' }}" autocomplete="current-password" required></div>
                <label class="chk" style="margin-bottom:12px"><input type="checkbox" name="remember" value="1"> Keep Me Signed In</label>
                <button class="btn pri" style="width:100%">Sign In</button>
                <div style="margin-top:10px;text-align:center"><a class="lnk small" href="{{ route('password.request') }}">Forgot password?</a></div>
            </form>
            @if ($demo)
                <div class="lgs" style="margin-top:6px">Demo logins. Everyone's password is <b>{{ $demoPassword }}</b>. Click a row to fill in the form.</div>
                <table class="demo-t" style="width:100%;margin-top:8px;font-size:13px;border-collapse:collapse">
                    @foreach ($demo as $role => $e)
                        <tr style="cursor:pointer;border-top:1px solid var(--line)" onclick="document.getElementById('email').value='{{ $e->user->email }}';document.getElementById('password').value='{{ $demoPassword }}'">
                            <td style="padding:7px 4px;white-space:nowrap"><b>{{ $role }}</b><div class="muted small">{{ $e->name }}</div></td>
                            <td style="padding:7px 4px">{{ $e->user->email }}</td>
                        </tr>
                    @endforeach
                </table>
            @endif
        </div>
    </div>
</div>
</body>
</html>
