<?php

namespace App\Livewire\Admin;

use App\Models\Setting;
use App\Support\Audit;
use App\Support\Company;
use App\Support\WorkCalendar;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** Global settings: company details, time zone, working week and working hours. */
class Settings extends Component
{
    public string $companyName = '';

    public string $productName = '';

    public string $initials = '';

    public string $tagline = '';

    public string $timezone = '';

    /** @var array<int, string> ISO weekdays (1 = Monday) that are working days */
    public array $workDays = [];

    public string $earliest = '';

    public string $latest = '';

    public string $hours = '';

    public string $rewards = '';

    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    public function mount(): void
    {
        abort_unless(Auth::user()->employee->canOpenAdmin(), 403);
        $this->load();
    }

    private function load(): void
    {
        $this->companyName = Company::name();
        $this->productName = Company::product();
        $this->initials = Company::initials();
        $this->tagline = Company::tagline();
        $this->timezone = config('app.timezone');
        $days = array_filter(array_map('intval', explode(',', Setting::get('work_days') ?: '1,2,3,4,5')));
        $this->workDays = array_map('strval', $days ?: [1, 2, 3, 4, 5]);
        $this->rewards = implode("\n", \App\Support\Leave::rewardChoices());
        $this->earliest = config('hr.attendance.earliest');
        $this->latest = config('hr.attendance.latest');
        $this->hours = rtrim(rtrim(number_format(((int) config('hr.attendance.required_minutes')) / 60, 2, '.', ''), '0'), '.');
    }

    public function save(): void
    {
        abort_unless(Auth::user()->employee->canOpenAdmin(), 403);
        $this->companyName = trim($this->companyName);
        $this->productName = trim($this->productName);
        $this->initials = strtoupper(trim($this->initials));
        $this->tagline = trim($this->tagline);
        $this->validate([
            'companyName' => ['required', 'string', 'min:2', 'max:80'],
            'productName' => ['required', 'string', 'min:2', 'max:30'],
            'initials' => ['required', 'string', 'min:1', 'max:3'],
            'tagline' => ['nullable', 'string', 'max:40'],
            'timezone' => ['required', 'in:'.implode(',', \DateTimeZone::listIdentifiers())],
            'workDays' => ['required', 'array', 'min:1'],
            'earliest' => ['required', 'date_format:H:i'],
            'latest' => ['required', 'date_format:H:i', 'after:earliest'],
            'hours' => ['required', 'numeric', 'min:1', 'max:12'],
            'rewards' => ['required', 'string', 'max:600', function ($a, $v, $fail) {
                $n = count(array_filter(array_map('trim', preg_split('/\R/', (string) $v))));
                if ($n < 1 || $n > 10) {
                    $fail('Give between 1 and 10 reward choices, one per line.');
                }
            }],
        ], [
            'workDays.required' => 'Pick at least one working day.', 'workDays.min' => 'Pick at least one working day.',
            'latest.after' => 'The on-time limit must be later than the earliest arrival.',
        ], ['companyName' => 'company name', 'productName' => 'system name', 'earliest' => 'earliest arrival', 'latest' => 'on-time limit', 'hours' => 'hours per day', 'workDays' => 'working days', 'rewards' => 'reward choices']);

        $days = collect($this->workDays)->map(fn ($d) => (int) $d)->filter(fn ($d) => $d >= 1 && $d <= 7)->unique()->sort()->values()->implode(',');
        $new = [
            'company_name' => $this->companyName, 'product_name' => $this->productName, 'company_initials' => $this->initials,
            'company_tagline' => $this->tagline, 'timezone' => $this->timezone, 'work_days' => $days,
            'work_earliest' => $this->earliest, 'work_latest' => $this->latest, 'work_minutes' => (string) (int) round(((float) $this->hours) * 60),
            'birthday_rewards' => implode("\n", array_map(fn ($l) => mb_substr($l, 0, 40), array_values(array_filter(array_map('trim', preg_split('/\R/', $this->rewards)))))),
        ];
        $old = [];
        $changed = [];
        foreach ($new as $k => $v) {
            $was = Setting::whereKey($k)->value('value');
            if ((string) $was !== (string) $v) {
                $old[$k] = $was;
                $changed[$k] = $v;
                Setting::put($k, $v);
            }
        }
        Company::forget();
        WorkCalendar::forget();
        if ($changed) {
            Audit::record('Settings Changed', 'Company Settings', 'Changed: '.implode(', ', array_map(fn ($k) => str_replace('_', ' ', $k), array_keys($changed))), null, $old, $changed);
        }
        config(['app.timezone' => $this->timezone]);
        date_default_timezone_set($this->timezone);
        $this->dispatch('toast', message: $changed ? 'Settings saved' : 'Nothing changed');
    }

    public function backupNow(): void
    {
        abort_unless(Auth::user()->employee->canOpenAdmin(), 403);
        try {
            $name = \App\Support\Backup::run();
        } catch (\Throwable $e) {
            Audit::failure('Backup Failed', 'BACKUP', $e->getMessage());
            $this->dispatch('toast', message: 'Backup failed: '.$e->getMessage(), error: true);

            return;
        }
        Audit::record('Backup Created', $name, 'Made by '.Auth::user()->employee->name);
        $this->dispatch('toast', message: 'Backup saved');
    }

    public function render()
    {
        $zones = collect(\DateTimeZone::listIdentifiers())->groupBy(fn ($z) => explode('/', $z)[0]);

        return view('livewire.admin.settings', ['zones' => $zones, 'days' => self::DAYS, 'backups' => array_slice(\App\Support\Backup::list(), 0, 10)]);
    }
}
