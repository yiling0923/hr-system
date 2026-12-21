<?php

namespace Database\Seeders;

use App\Enums\CandidateStage;
use App\Models\Candidate;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeExit;
use App\Models\ProbationExtension;
use App\Models\Interview;
use App\Models\InterviewScorecard;
use App\Models\JobOpening;
use App\Models\Onboarding;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/** Demo recruitment data from the mockup: openings, candidates, interviews and scorecards, plus a few onboarding checklists. */
class DemoRecruitmentSeeder extends Seeder
{
    public function run(): void
    {
        $data = json_decode(file_get_contents(__DIR__.'/data/recruitment.json'), true);
        $emp = fn (string $code) => Employee::where('code', $code)->first();
        $hr = Employee::where('is_hr', true)->first();

        $jobs = [];
        foreach ($data['jobs'] as $j) {
            $jobs[$j['code']] = JobOpening::updateOrCreate(['code' => $j['code']], [
                'title' => $j['title'], 'department_id' => Department::where('code', $j['dept'])->value('id'), 'level' => $j['level'], 'headcount' => $j['heads'],
                'manager_id' => $emp($j['mgr'])?->id, 'status' => $j['status'], 'requested_by' => $hr?->id,
                'decided_by' => $j['status'] === 'Open' ? Employee::where('level', 'GM')->value('id') : null, 'decided_at' => $j['status'] === 'Open' ? now()->subDays(10) : null,
            ]);
        }

        foreach ($data['cands'] as $c) {
            $path = 'resumes/demo-'.$c['code'].'.pdf';
            Storage::disk('local')->put($path, self::tinyPdf($c['name'].' — resume (demo file)'));
            $cand = Candidate::updateOrCreate(['code' => $c['code']], [
                'job_opening_id' => $jobs[$c['job']]->id, 'name' => $c['name'], 'email' => $c['email'], 'phone' => $c['phone'], 'id_type' => 'ic', 'id_number' => $c['ic'],
                'nationality' => 'Malaysian', 'source' => $c['source'], 'expected_salary_sen' => $c['expected'] * 100, 'notice_period' => $c['notice'],
                'resume_path' => $path, 'resume_name' => $c['resume'], 'stage' => CandidateStage::from($c['stage']), 'applied_on' => today()->addDays($c['appliedOff']),
                'reject_reason' => $c['reason'], 'created_by' => $hr?->id,
            ]);
            foreach ($c['ivs'] as $v) {
                $iv = Interview::updateOrCreate(['code' => $v['code']], [
                    'candidate_id' => $cand->id, 'round' => $v['round'], 'starts_at' => today()->addDays($v['dateOff'])->setTimeFromTimeString($v['time']),
                    'mode' => $v['mode'], 'link' => $v['link'], 'place' => $v['place'], 'result' => $v['result'], 'result_by' => $v['result'] ? $emp($v['who'][0])?->id : null,
                    'result_at' => $v['result'] ? today()->addDays($v['dateOff']) : null, 'booked_by' => $hr?->id,
                ]);
                $iv->interviewers()->sync(array_filter(array_map(fn ($code) => $emp($code)?->id, $v['who'])));
                foreach ($v['cards'] as $k) {
                    InterviewScorecard::updateOrCreate(['interview_id' => $iv->id, 'employee_id' => $emp($k['by'])->id], ['score' => $k['score'], 'recommendation' => null, 'scores' => array_fill_keys(array_keys(InterviewScorecard::CRITERIA), $k['score']), 'languages' => ['English' => min(5, $k['score'] + 1)], 'comment' => $k['notes']]);
                }
            }
        }

        // a few joiners with onboarding checklists in different states (done count)
        foreach (['LN-051' => 7, 'LN-027' => 5, 'LN-050' => 3] as $code => $done) {
            if (! ($e = $emp($code)) || $e->onboarding()->exists()) {
                continue;
            }
            $onb = Onboarding::create(['employee_id' => $e->id, 'status' => $done === 7 ? 'Completed' : 'Open', 'completed_at' => $done === 7 ? now()->subDays(5) : null]);
            $i = 0;
            foreach (Onboarding::TASKS as $key => $title) {
                $i++;
                $onb->tasks()->create(['sort' => $i, 'key' => $key, 'title' => $title, 'done_at' => $i <= $done ? now()->subDays(20 - $i) : null, 'done_by' => $i <= $done ? $hr?->id : null]);
            }
        }

        // people already leaving get an exit checklist; one probation has been extended once (as in the mockup)
        foreach (Employee::where('status', 'Exiting')->get() as $e) {
            if ($e->exit()->exists()) {
                continue;
            }
            $e->update(['last_working_day' => $e->last_working_day ?? today()->addDays(10), 'prev_status' => 'Active']);
            $x = EmployeeExit::create(['employee_id' => $e->id, 'reason' => 'Resignation', 'last_working_day' => $e->last_working_day, 'status' => 'Open', 'started_by' => $hr?->id]);
            foreach (EmployeeExit::TASKS as $i => $title) {
                $x->tasks()->create(['sort' => $i + 1, 'title' => $title, 'done_at' => $i < 2 ? now()->subDays(3) : null, 'done_by' => $i < 2 ? $hr?->id : null]);
            }
        }
        if ($cat = $emp('LN-050')) {
            if (! $cat->extensions()->exists() && $cat->period_end) {
                ProbationExtension::create(['employee_id' => $cat->id, 'from_on' => $cat->period_end->copy()->subMonth(), 'to_on' => $cat->period_end, 'months' => 1, 'reason' => 'Needs more time on the customer queue', 'decided_by' => $hr?->id]);
            }
        }
    }

    /** A one-page PDF so the demo resume links open something. */
    public static function tinyPdf(string $text): string
    {
        $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        $stream = "BT /F1 18 Tf 72 720 Td ({$text}) Tj ET";
        $objs = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream", '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
        $pdf = "%PDF-1.4\n";
        $off = [];
        foreach ($objs as $i => $o) {
            $off[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$o}\nendobj\n";
        }
        $x = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objs) + 1)."\n0000000000 65535 f \n";
        foreach ($off as $o) {
            $pdf .= sprintf("%010d 00000 n \n", $o);
        }

        return $pdf."trailer\n<< /Size ".(count($objs) + 1)." /Root 1 0 R >>\nstartxref\n{$x}\n%%EOF";
    }
}
