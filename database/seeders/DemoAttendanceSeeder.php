<?php

namespace Database\Seeders;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Support\Attendance;
use App\Support\WorkCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/** Deterministic demo attendance: the last two months up to yesterday, plus a partial "today". */
class DemoAttendanceSeeder extends Seeder
{
    public function run(): void
    {
        $today = CarbonImmutable::today();
        foreach (Employee::active()->orderBy('id')->get() as $e) {
            for ($d = $today->subMonths(2)->startOfMonth(); $d->lt($today); $d = $d->addDay()) {
                if (! WorkCalendar::isWorkday($d) || Attendance::leaveOn($e, $d) === 'full') {
                    continue;
                }
                $seed = ($e->id * 7 + (int) $d->format('j') * 13) % 20;
                if ($seed === 0) {
                    continue; // absent
                }
                [$in, $out] = match (true) {
                    $seed === 1 => ['10:25', '19:00'],
                    $seed === 2 => ['08:40', '15:30'],
                    $seed < 8 => ['09:'.str_pad((string) (($seed * 7) % 60), 2, '0', STR_PAD_LEFT), '18:30'],
                    default => ['08:'.str_pad((string) (($seed * 3) % 60), 2, '0', STR_PAD_LEFT), '17:30'],
                };
                AttendanceRecord::updateOrCreate(['employee_id' => $e->id, 'work_date' => $d->format('Y-m-d')], [
                    'check_in' => $in, 'check_out' => $out, 'late' => Attendance::minutes($in) > Attendance::latest(),
                ]);
            }
            // today: roughly two thirds already in
            if (WorkCalendar::isWorkday($today) && $e->id % 3 !== 0 && Attendance::leaveOn($e, $today) !== 'full') {
                $in = '09:'.str_pad((string) (($e->id * 11) % 60), 2, '0', STR_PAD_LEFT);
                AttendanceRecord::updateOrCreate(['employee_id' => $e->id, 'work_date' => $today->format('Y-m-d')], ['check_in' => $in, 'check_out' => null, 'late' => false]);
            }
        }
    }
}
