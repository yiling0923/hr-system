<x-layouts.app title="Change Password">
    <div class="top">
        <div><h1>Change Password</h1><p class="sub">Only you can set it. At least 10 characters, with letters and numbers.</p></div>
    </div>
    <div class="card" style="max-width:520px;padding:20px 24px">
        @if (session('ok'))<div class="lg-ok" role="status" style="margin-top:0"><x-ic name="check" :size="18" /><b>{{ session('ok') }}</b></div>@endif
        @if ($errors->any())<div class="lg-err" role="alert" style="margin-top:0"><x-ic name="alert" :size="18" /><b>{{ $errors->first() }}</b></div>@endif
        <form method="post" action="{{ route('account.password.update') }}">@csrf
            <div class="fld"><label for="current_password">Current Password<span class="req">*</span></label><input id="current_password" name="current_password" type="password" autocomplete="current-password" class="{{ $errors->has('current_password') ? 'bad' : '' }}" required></div>
            <div class="fld"><label for="password">New Password<span class="req">*</span></label><input id="password" name="password" type="password" autocomplete="new-password" class="{{ $errors->has('password') ? 'bad' : '' }}" required></div>
            <div class="fld"><label for="password_confirmation">Repeat New Password<span class="req">*</span></label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required></div>
            <button class="btn pri">Save Password</button>
            <p class="muted small" style="margin:10px 0 0">You will be signed out on any other device.</p>
        </form>
    </div>
</x-layouts.app>
