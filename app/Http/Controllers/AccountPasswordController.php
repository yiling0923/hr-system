<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** Change your own password while signed in. Only you can do it: nobody else can see or set it. */
class AccountPasswordController extends Controller
{
    public function edit(): View
    {
        return view('account.password');
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(10)->letters()->numbers()],
        ], [
            'current_password.current_password' => 'Your current password is not correct.',
            'password.min' => 'Use at least 10 characters.',
            'password.confirmed' => 'The two new passwords do not match.',
            'password.different' => 'Choose a password that is different from the current one.',
        ]);

        $user = Auth::user();
        $user->forceFill(['password' => $request->input('password'), 'remember_token' => Str::random(60)])->save();
        Auth::logoutOtherDevices($request->input('password'));
        Audit::record('Password Changed', $user->employee->code, $user->employee->name, $user->employee, actor: $user->employee);

        return redirect()->route('account.password')->with('ok', 'Your password is changed.');
    }
}
