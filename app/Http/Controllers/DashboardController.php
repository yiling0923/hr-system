<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Employee;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        \App\Support\Lifecycle::processExits();
        $me = Auth::user()->employee->load('department', 'manager');
        $hour = (int) now()->format('G');

        $stats = null;
        if ($me->seesAll()) {
            $stats = [
                'people' => Employee::active()->count(),
                'departments' => Department::where('code', '!=', 'EXEC')->count(),
                'byDepartment' => Department::withCount(['employees' => fn ($q) => $q->active()])->orderByDesc('employees_count')->get(),
            ];
        }

        return view('dashboard', [
            'me' => $me,
            'greeting' => 'Good '.($hour < 12 ? 'Morning' : ($hour < 18 ? 'Afternoon' : 'Evening')).', '.explode(' ', $me->name)[0],
            'stats' => $stats,
        ]);
    }
}
