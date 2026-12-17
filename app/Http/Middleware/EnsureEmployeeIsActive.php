<?php

namespace App\Http\Middleware;

use App\Enums\EmploymentStatus;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Someone who has left the company can no longer use the system, even with a live session. */
class EnsureEmployeeIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $emp = Auth::user()?->employee;
        if ($emp && $emp->status === EmploymentStatus::Exited) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'This account is no longer active.']);
        }

        return $next($request);
    }
}
