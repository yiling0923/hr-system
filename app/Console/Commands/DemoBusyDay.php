<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\LeaveRequest;
use Illuminate\Console\Command;

class DemoBusyDay extends Command
{
    protected $signature = 'hr:demo-busy-day {--remove : Take the demo requests away again}';

    protected $description = 'Demo only: puts 7 people on leave on the same day so you can see how the leave calendar fits them. Use --remove to clear it.';

    public function handle(): int
    {
        if ($this->option('remove')) {
            $n = LeaveRequest::where('code', 'like', 'LVD-%')->delete();
            $this->info("Removed {$n} demo requests.");

            return self::SUCCESS;
        }
        LeaveRequest::where('code', 'like', 'LVD-%')->delete();
        $day = today()->addDay();
        while (! \App\Support\WorkCalendar::isWorkday($day)) {
            $day = $day->addDay();
        }
        $types = ['Annual', 'Sick', 'Unpaid', 'Other', 'Annual', 'Annual', 'Sick'];
        $people = Employee::active()->where('level', '!=', \App\Enums\Level::Ceo->value)->orderBy('name')->limit(7)->get();
        foreach ($people as $i => $e) {
            LeaveRequest::create(['code' => 'LVD-'.($i + 1), 'employee_id' => $e->id, 'type' => $types[$i], 'from_on' => $day, 'to_on' => $day, 'days' => 1, 'reason' => 'demo busy day', 'status' => $i % 3 === 2 ? 'Pending' : 'Approved', 'stage' => 1]);
        }
        $this->info($people->count().' people are on leave on '.$day->format('D j M Y').'. Open Leave > Calendar to see it. Remove them with: php artisan hr:demo-busy-day --remove');

        return self::SUCCESS;
    }
}
