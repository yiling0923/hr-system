<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PublicHoliday;
use App\Support\WorkCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/** Demo public holidays and leave requests from the mockup. */
class DemoTimeSeeder extends Seeder
{
    public function run(): void
    {
        $data = json_decode(file_get_contents(__DIR__.'/data/time.json'), true);
        foreach ($data['hol'] as $h) {
            PublicHoliday::updateOrCreate(['date' => $h['date']], ['name' => $h['name']]);
        }
        WorkCalendar::forget();

        $byName = fn (?string $n) => $n ? Employee::where('name', $n)->first() : null;
        foreach ($data['leave'] as $l) {
            if (LeaveRequest::where('code', $l['id'])->exists() || ! ($e = Employee::where('code', $l['emp'])->first())) {
                continue;
            }
            // land on working days, keeping the number of days from the mockup
            $from = CarbonImmutable::parse(today()->addDays($l['fromOff']));
            while (! WorkCalendar::isWorkday($from)) {
                $from = $from->addDay();
            }
            $to = $from;
            $half = $l['half'];
            for ($n = 1; $n < (int) ceil($l['days']) && ! $half; $n++) {
                $to = $to->addDay();
                while (! WorkCalendar::isWorkday($to)) {
                    $to = $to->addDay();
                }
            }
            $r = new LeaveRequest([
                'code' => $l['id'], 'employee_id' => $e->id, 'type' => $l['type'], 'from_on' => $from, 'to_on' => $to, 'days' => $half ? 0.5 : WorkCalendar::countDays($from, $to),
                'half' => $half, 'reason' => $l['reason'], 'status' => $l['status'], 'auto_recorded' => $l['auto'],
                'decided_by' => $byName($l['by'])?->id, 'decided_at' => $l['status'] === 'Approved' ? now()->subDays(2) : null,
            ]);
            if ($l['type'] === 'Sick') {
                $path = 'mc/demo-'.$l['id'].'.pdf';
                Storage::disk('local')->put($path, DemoRecruitmentSeeder::tinyPdf($e->name.' — medical certificate (demo file)'));
                $r->fill(['mc_path' => $path, 'mc_name' => 'mc-'.strtolower($e->name).'.pdf', 'mc_panel' => true, 'mc_bears_name' => true, 'mc_status' => 'Verified']);
            }
            $r->save();
        }
    }
}
