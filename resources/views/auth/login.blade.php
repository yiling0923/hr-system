<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Sign In · LN HR</title>
    <script>try{var t=localStorage.getItem('ln-hr-theme');if(t)document.documentElement.dataset.theme=t}catch(e){}</script>
    <link rel="stylesheet" href="{{ asset('css/hr.css') }}">
</head>
<body>
<div class="lgr">
    <div class="lgp">
        <div class="logo" style="color:#fff;padding:0"><i>LN</i><div>LN HR<small style="color:#fff;opacity:.75">Worldwide Resources</small></div></div>
        <h1>Everything about your people, in one place.</h1>
        <p>Records, leave, attendance, hiring and onboarding for everyone at LN Worldwide Resources.</p>
        <div class="lgf">
            @foreach ([['users', 'Org Chart And Employee Records'], ['calendar', 'Leave, Public Holidays And Attendance'], ['briefcase', 'Recruitment Through To Onboarding'], ['shield', 'Every Action Kept In An Audit History']] as [$i, $t])
                <div><span><x-ic :name="$i" :size="18" /></span>{{ $t }}</div>
            @endforeach
        </div>
        <div class="lgx">LN Worldwide Resources · Internal Use Only</div>
    </div>
    <div class="lgm">
        <div class="lgw">
            @if ($demo)<span class="lgd"><i></i>Demo Mode</span>@endif
            <h2>Welcome Back</h2>
            <div class="lgs">Sign in with your work e-mail.</div>
            @if (session('status'))<div class="note blue" style="margin:12px 0">{{ session('status') }}</div>@endif
            <form method="post" action="{{ url('/login') }}" style="margin:14px 0 18px">
                @csrf
                <div class="fld"><label for="email">E-mail</label><input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" autofocus required></div>
                <div class="fld"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required></div>
                @error('email')<div class="ferr" style="margin:-6px 0 10px">{{ $message }}</div>@enderror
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
