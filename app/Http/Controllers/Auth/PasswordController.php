<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/** Forgot password and choose-a-password (used for new people too). */
class PasswordController extends Controller
{
    public function request(): View
    {
        return view('auth.forgot');
    }

    /** The same answer whether or not the e-mail exists, so nobody can find out who has a login. */
    public function email(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $user = User::where('email', $data['email'])->first();
        if ($user && $user->employee?->status->value !== 'Exited') {
            Password::sendResetLink(['email' => $data['email']]);
        }

        return back()->with('status', 'If that e-mail has a login, a link to choose a new password is on its way.');
    }

    public function reset(Request $request, string $token): View
    {
        return view('auth.reset', ['token' => $token, 'email' => $request->query('email', '')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required'], 'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(10)->letters()->numbers()],
        ], ['password.min' => 'Use at least 10 characters.', 'password.confirmed' => 'The two passwords do not match.']);

        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
            Audit::record('Password Set', $user->employee->code, $user->employee->name, $user->employee, actor: $user->employee);
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', 'Your password is set. Sign in with it.')
            : back()->withInput($request->only('email'))->withErrors(['email' => 'This link is not valid any more. Ask HR to send a new one, or use "Forgot password".']);
    }
}
