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
            $pick = fn (array $names) => Employee::with('department')->whereIn('name', $names)->get()->sortBy(fn ($e) => array_search($e->name, $names))->values();
            $demo = [
                'Leadership' => $pick(['Ah Fa', 'Leon Ong']),
                'HR' => $pick(['Ellie']),
                'Department' => $pick(['Gan Siong Yi']),
                'Staff' => $pick(['Rex', 'Kai Seng (KS)', 'Gary', 'Darren', 'Oswald', 'Winson', 'Syndy']),
            ];
        }

        return view('auth.login', ['demo' => $demo]);
    }

    public function store(Request $request): RedirectResponse
    {
        $cred = $request->validate(['email' => ['required', 'email'], 'password' => ['required']]);

        if (! Auth::attempt($cred, $request->boolean('remember')) || $this->hasLeft()) {
            Auth::logout();
            return back()->withErrors(['email' => 'These details do not match our records.'])->onlyInput('email');
        }

        return $this->signedIn($request);
    }

    private function hasLeft(): bool
    {
        return Auth::user()?->employee?->status === \App\Enums\EmploymentStatus::Exited;
    }

    public function demo(Request $request, Employee $employee): RedirectResponse
    {
        abort_unless(config('hr.demo') && $employee->user && $employee->status !== \App\Enums\EmploymentStatus::Exited, 404);
        Auth::login($employee->user);

        return $this->signedIn($request, 'Signed In (Demo)');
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
