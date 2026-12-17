<?php

namespace App\Http\Controllers;

use App\Enums\Level;
use App\Models\Department;
use App\Models\Employee;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** The org chart: everyone can see who is in the company and who leads each department. */
class OrgChartController extends Controller
{
    public function __invoke(): View
    {
        $me = Auth::user()->employee;
        $people = Employee::active()->with('department')->get();
        $count = fn (Level ...$l) => $people->whereIn('level', $l)->count();

        $depts = Department::where('code', '!=', 'EXEC')->orderBy('name')->get()->map(function (Department $d) use ($people) {
            $members = $people->where('department_id', $d->id);
            $head = $members->first(fn ($e) => $e->level === Level::Head);
            $teams = $members->where('level', '!=', Level::Head->value)->groupBy(fn ($e) => $e->team ?? '')->sortKeys()
                ->map(fn ($g) => $g->sortBy([fn ($a, $b) => $a->level->rank() <=> $b->level->rank(), fn ($a, $b) => $a->name <=> $b->name]));

            return ['dept' => $d, 'count' => $members->count(), 'head' => $head, 'teams' => $teams];
        });

        return view('org.index', [
            'me' => $me,
            'total' => $people->count(),
            'tiles' => [
                'Leadership' => $count(Level::Ceo, Level::Gm, Level::Head), 'Senior 2' => $count(Level::Senior2), 'Senior 1' => $count(Level::Senior1),
                'Junior 2' => $count(Level::Junior2), 'Junior 1' => $count(Level::Junior1), 'Interns' => $count(Level::Intern),
            ],
            'ceo' => $people->first(fn ($e) => $e->level === Level::Ceo),
            'gms' => $people->filter(fn ($e) => $e->level === Level::Gm)->values(),
            'depts' => $depts,
        ]);
    }
}
