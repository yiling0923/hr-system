<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(): View
    {
        $demo = [];
        if (config('hr.demo')) {
            foreach (['CEO' => 'Ah Fa', 'General Manager' => 'Leon Ong', 'HR' => 'Ellie', 'Head Of Dept' => 'Gan Siong Yi', 'Staff' => 'Rex'] as $role => $name) {
                if ($e = Employee::with('user')->where('name', $name)->first()) {
                    if ($e->user) {
                        $demo[$role] = $e;
                    }
                }
            }
            if ($admin = \App\Models\User::with('employee')->where('email', 'admin1@ln-worldwide.example')->first()) {
                $demo['System Admin'] = $admin->employee;
                $demo['System Admin']->setRelation('user', $admin);
            }
        }

        return view('auth.login', ['demo' => $demo, 'demoPassword' => 'password']);
    }

    public function store(Request $request): RedirectResponse
    {
        $cred = $request->validate(['email' => ['required', 'email'], 'password' => ['required']]);

        if (! Auth::attempt($cred, $request->boolean('remember')) || $this->hasLeft()) {
            Auth::logout();
            Audit::failure('Sign In Failed', $cred['email'], 'Wrong e-mail or password, or the person has left the company', actor: null);

            return back()->withErrors(['email' => 'Wrong e-mail or password. Please try again.'])->onlyInput('email');
        }

        return $this->signedIn($request);
    }

    private function hasLeft(): bool
    {
        return Auth::user()?->employee?->status === \App\Enums\EmploymentStatus::Exited;
    }

    public function destroy(Request $request): RedirectResponse
    {
        Audit::record('Signed Out', Auth::user()->employee->code, null, Auth::user()->employee);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function signedIn(Request $request, string $action = 'Signed In'): RedirectResponse
    {
        $request->session()->regenerate();
        $emp = Auth::user()->employee;
        $request->session()->put('ci_prompt', true);
        Audit::record($action, $emp->code, null, $emp);

        return redirect()->intended(route('dashboard'));
    }
}
